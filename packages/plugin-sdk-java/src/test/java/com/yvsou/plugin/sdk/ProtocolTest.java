/*
 * SPDX-FileCopyrightText: 2027 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later
 */
package com.yvsou.plugin.sdk;

import org.junit.jupiter.api.Test;
import java.nio.charset.StandardCharsets;
import java.security.KeyPair;
import java.util.LinkedHashMap;
import java.util.List;
import static org.junit.jupiter.api.Assertions.*;

class ProtocolTest {
    @Test
    void requestTranscriptMatchesTheSharedWireContractAndEd25519Verifies() {
        KeyPair pair = Protocol.newIdentity();
        String keyId = Protocol.keyId(pair.getPublic());
        String nonce = Protocol.encode(new byte[24]);
        String transcript = Protocol.requestTranscript("get", "/api/v1/plugins/core/identity",
                new byte[0], "00000000-0000-4000-8000-000000000001", keyId,
                1800000000L, nonce, "https://core.example.test");
        assertEquals("[\"yvsou-plugin-request-v1\",\"GET\",\"/api/v1/plugins/core/identity\",\"e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855\",\"00000000-0000-4000-8000-000000000001\",\"" + keyId + "\",\"1800000000\",\"" + nonce + "\",\"https://core.example.test\"]", transcript);
        String signature = Protocol.sign(transcript, pair.getPrivate());
        assertTrue(Protocol.verify(transcript, signature, pair.getPublic()));
        assertFalse(Protocol.verify(transcript + "x", signature, pair.getPublic()));
    }

    @Test
    void registrationTranscriptPreservesProtocolMemberOrder() {
        KeyPair pair = Protocol.newIdentity();
        LinkedHashMap<String, Object> details = new LinkedHashMap<>();
        details.put("display_name", "Example");
        details.put("description", "");
        details.put("version", "1.0.0");
        details.put("operator", "");
        details.put("deployment_type", "remote");
        details.put("requested_scopes", List.of("identity.read"));
        String transcript = Protocol.registrationTranscript(details,
                Protocol.encode(Protocol.rawPublicKey(pair.getPublic())),
                Protocol.encode(new byte[24]), 1800000000L);
        assertTrue(transcript.startsWith("{\"protocol\":\"yvsou-plugin-registration-v1\",\"details\":"));
        assertTrue(transcript.contains("\"deployment_type\":\"remote\",\"requested_scopes\":[\"identity.read\"]"));
    }

    @Test
    void receiptVerificationRequiresPinnedCoreKey() {
        KeyPair core = Protocol.newIdentity();
        LinkedHashMap<String, Object> receipt = new LinkedHashMap<>();
        receipt.put("protocol", Protocol.RECEIPT_VERSION);
        receipt.put("core_key_id", Protocol.keyId(core.getPublic()));
        receipt.put("registration_id", "00000000-0000-4000-8000-000000000001");
        receipt.put("plugin_key_id", "0123456789abcdef0123456789abcdef");
        receipt.put("deployment_type", "remote");
        receipt.put("status", "registered");
        receipt.put("approved_scopes", List.of("identity.read"));
        receipt.put("issued_at", 1800000000L);
        String signature = Protocol.sign(Protocol.canonicalJson(receipt), core.getPrivate());
        assertTrue(Protocol.verifyReceipt(receipt, signature, core.getPublic()));
        assertFalse(Protocol.verifyReceipt(receipt, signature, Protocol.newIdentity().getPublic()));
    }
}
