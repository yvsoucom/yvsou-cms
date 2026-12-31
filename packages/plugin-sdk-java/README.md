# YVSOU Plugin SDK for Java

Java 17+ protocol primitives implementing the same YVSOU Plugin Registration Protocol v1 as the PHP SDK.

The module has no runtime third-party dependencies. It uses the JDK Ed25519 implementation and provides transcript construction, Base64url encoding, key IDs, signatures, and pinned Core receipt verification. Spring Boot and plain Java applications use the same core class; framework adapters supply HTTPS transport, durable key storage, and scheduled polling.

Normative contract: [protocol-v1.md](../../../docs/plugins/protocol-v1.md).

Run tests with `mvn test`. This source currently lives in the Core monorepo and has not yet been published to Maven Central or a standalone artifact repository.
