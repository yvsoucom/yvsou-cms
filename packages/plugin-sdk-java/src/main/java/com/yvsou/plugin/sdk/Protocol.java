/*
 * SPDX-FileCopyrightText: 2027 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
package com.yvsou.plugin.sdk;

import java.nio.charset.StandardCharsets;
import java.security.*;
import java.util.*;

/**
 * Pure Java 17 implementation of YVSOU Plugin Protocol v1 transcript and
 * Ed25519 primitives. HTTP, durable key storage, and scheduling belong to adapters.
 */
public final class Protocol {
    public static final String REGISTRATION_VERSION = "yvsou-plugin-registration-v1";
    public static final String POLL_VERSION = "yvsou-plugin-registration-poll-v1";
    public static final String METADATA_VERSION = "yvsou-plugin-runtime-metadata-v1";
    public static final String REQUEST_VERSION = "yvsou-plugin-request-v1";
    public static final String RECEIPT_VERSION = "yvsou-plugin-approval-v1";
    private static final Base64.Encoder B64 = Base64.getUrlEncoder().withoutPadding();
    private static final Base64.Decoder B64D = Base64.getUrlDecoder();

    private Protocol() {}

    public static KeyPair newIdentity() {
        try {
            KeyPairGenerator generator = KeyPairGenerator.getInstance("Ed25519");
            return generator.generateKeyPair();
        } catch (GeneralSecurityException e) {
            throw new IllegalStateException("Ed25519 is unavailable", e);
        }
    }

    /** Java Ed25519 X.509 SubjectPublicKeyInfo ends in the 32 raw public-key bytes. */
    public static byte[] rawPublicKey(PublicKey key) {
        byte[] encoded = key.getEncoded();
        if (encoded == null || encoded.length < 32) throw new IllegalArgumentException("Invalid Ed25519 public key");
        return Arrays.copyOfRange(encoded, encoded.length - 32, encoded.length);
    }

    public static String keyId(PublicKey key) {
        return hex(sha256(rawPublicKey(key))).substring(0, 32);
    }

    public static String encode(byte[] bytes) { return B64.encodeToString(bytes); }

    public static byte[] decode(String value) {
        if (value == null || value.isEmpty() || !value.matches("[A-Za-z0-9_-]+")) {
            throw new IllegalArgumentException("Invalid Base64url value");
        }
        try { return B64D.decode(value); }
        catch (IllegalArgumentException e) { throw new IllegalArgumentException("Invalid Base64url value", e); }
    }

    public static String canonicalJson(Object value) {
        StringBuilder out = new StringBuilder();
        appendJson(out, value);
        return out.toString();
    }

    public static String registrationTranscript(LinkedHashMap<String, Object> details,
                                                String publicKey, String nonce, long timestamp) {
        assertNonceTimestamp(nonce, timestamp);
        if (decode(publicKey).length != 32) throw new IllegalArgumentException("Invalid Ed25519 public key");
        List<String> expected = List.of("display_name", "description", "version", "operator",
                "deployment_type", "requested_scopes");
        if (!new ArrayList<>(details.keySet()).equals(expected)
                || !Set.of("local", "remote").contains(details.get("deployment_type"))
                || !(details.get("requested_scopes") instanceof List<?>)) {
            throw new IllegalArgumentException("Registration details do not match protocol v1");
        }
        LinkedHashMap<String, Object> transcript = new LinkedHashMap<>();
        transcript.put("protocol", REGISTRATION_VERSION);
        transcript.put("details", details);
        transcript.put("public_key", publicKey);
        transcript.put("nonce", nonce);
        transcript.put("timestamp", timestamp);
        return canonicalJson(transcript);
    }

    public static String pollTranscript(String registrationId, String keyId, String nonce, long timestamp) {
        assertIdentity(registrationId, keyId);
        assertNonceTimestamp(nonce, timestamp);
        LinkedHashMap<String, Object> value = new LinkedHashMap<>();
        value.put("protocol", POLL_VERSION);
        value.put("registration_id", registrationId);
        value.put("key_id", keyId);
        value.put("nonce", nonce);
        value.put("timestamp", timestamp);
        return canonicalJson(value);
    }

    public static String metadataTranscript(String registrationId, String keyId,
                                            LinkedHashMap<String, Object> metadata,
                                            String nonce, long timestamp) {
        assertIdentity(registrationId, keyId);
        assertNonceTimestamp(nonce, timestamp);
        LinkedHashMap<String, Object> value = new LinkedHashMap<>();
        value.put("protocol", METADATA_VERSION);
        value.put("registration_id", registrationId);
        value.put("key_id", keyId);
        value.put("metadata", metadata);
        value.put("nonce", nonce);
        value.put("timestamp", timestamp);
        return canonicalJson(value);
    }

    public static String requestTranscript(String method, String pathAndQuery, byte[] body,
                                           String registrationId, String keyId, long timestamp,
                                           String nonce, String audience) {
        String verb = method == null ? "" : method.toUpperCase(Locale.ROOT);
        if (!verb.matches("[A-Z]{3,10}")) throw new IllegalArgumentException("Invalid HTTP method");
        if (pathAndQuery == null || !pathAndQuery.startsWith("/") || pathAndQuery.contains("#")
                || pathAndQuery.contains("\r") || pathAndQuery.contains("\n")) {
            throw new IllegalArgumentException("Invalid HTTP request target");
        }
        assertIdentity(registrationId, keyId);
        assertNonceTimestamp(nonce, timestamp);
        if (audience == null || audience.isEmpty() || audience.length() > 255
                || audience.contains("\r") || audience.contains("\n")) {
            throw new IllegalArgumentException("Invalid Core audience");
        }
        return canonicalJson(List.of(REQUEST_VERSION, verb, pathAndQuery, hex(sha256(body)),
                registrationId, keyId, Long.toString(timestamp), nonce, audience));
    }

    public static String sign(String transcript, PrivateKey privateKey) {
        try {
            Signature signer = Signature.getInstance("Ed25519");
            signer.initSign(privateKey);
            signer.update(transcript.getBytes(StandardCharsets.UTF_8));
            return encode(signer.sign());
        } catch (GeneralSecurityException e) {
            throw new IllegalStateException("Ed25519 signing failed", e);
        }
    }

    public static boolean verify(String transcript, String signature, PublicKey publicKey) {
        try {
            byte[] raw = decode(signature);
            if (raw.length != 64) return false;
            Signature verifier = Signature.getInstance("Ed25519");
            verifier.initVerify(publicKey);
            verifier.update(transcript.getBytes(StandardCharsets.UTF_8));
            return verifier.verify(raw);
        } catch (GeneralSecurityException | IllegalArgumentException e) {
            return false;
        }
    }

    public static boolean verifyReceipt(LinkedHashMap<String, Object> receipt,
                                        String signature, PublicKey pinnedCoreKey) {
        if (!RECEIPT_VERSION.equals(receipt.get("protocol"))
                || !keyId(pinnedCoreKey).equals(receipt.get("core_key_id"))) return false;
        return verify(canonicalJson(receipt), signature, pinnedCoreKey);
    }

    private static void assertIdentity(String registrationId, String keyId) {
        if (registrationId == null || !registrationId.matches("[A-Za-z0-9][A-Za-z0-9._:-]{0,127}")
                || keyId == null || !keyId.matches("[a-f0-9]{32}")) {
            throw new IllegalArgumentException("Invalid registration or key identity");
        }
    }

    private static void assertNonceTimestamp(String nonce, long timestamp) {
        if (timestamp <= 0 || nonce == null || !nonce.matches("[A-Za-z0-9_-]{16,128}")) {
            throw new IllegalArgumentException("Invalid protocol timestamp or nonce");
        }
    }

    private static byte[] sha256(byte[] bytes) {
        try { return MessageDigest.getInstance("SHA-256").digest(bytes); }
        catch (NoSuchAlgorithmException e) { throw new IllegalStateException(e); }
    }

    private static String hex(byte[] bytes) {
        return HexFormat.of().formatHex(bytes);
    }

    private static void appendJson(StringBuilder out, Object value) {
        if (value == null) { out.append("null"); return; }
        if (value instanceof String s) { appendString(out, s); return; }
        if (value instanceof Boolean || value instanceof Byte || value instanceof Short
                || value instanceof Integer || value instanceof Long) { out.append(value); return; }
        if (value instanceof List<?> list) {
            out.append('[');
            for (int i = 0; i < list.size(); i++) {
                if (i > 0) out.append(',');
                appendJson(out, list.get(i));
            }
            out.append(']');
            return;
        }
        if (value instanceof Map<?, ?> map) {
            out.append('{');
            boolean first = true;
            for (Map.Entry<?, ?> entry : map.entrySet()) {
                if (!(entry.getKey() instanceof String key)) throw new IllegalArgumentException("JSON object keys must be strings");
                if (!first) out.append(',');
                first = false;
                appendString(out, key);
                out.append(':');
                appendJson(out, entry.getValue());
            }
            out.append('}');
            return;
        }
        throw new IllegalArgumentException("Protocol JSON supports only strings, integers, booleans, null, lists and ordered maps");
    }

    private static void appendString(StringBuilder out, String value) {
        out.append('"');
        for (int i = 0; i < value.length(); i++) {
            char c = value.charAt(i);
            switch (c) {
                case '"' -> out.append("\\\"");
                case '\\' -> out.append("\\\\");
                case '\b' -> out.append("\\b");
                case '\f' -> out.append("\\f");
                case '\n' -> out.append("\\n");
                case '\r' -> out.append("\\r");
                case '\t' -> out.append("\\t");
                default -> {
                    if (c < 0x20) out.append(String.format("\\u%04x", (int) c));
                    else out.append(c);
                }
            }
        }
        out.append('"');
    }
}
