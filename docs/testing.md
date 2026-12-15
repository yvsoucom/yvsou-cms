

## API domain trash lifecycle and grant-target audit — 15 December 2026

### Findings and remediation

The API's domain trash operation marked a domain inactive, and public listing/detail and post authorization already treated trashed domains as unavailable. A follow-up audit found that several owner-scoped API operations still resolved the trashed domain without checking its lifecycle state. Consequently, an owner could continue reading or mutating its membership and permission-grant records after trashing the domain; the domain update endpoint could also still change ordinary settings on a trashed domain.

Remediation on dev-4:
- Domain update and repeated trash operations now resolve only active domains; trashed domains return HTTP 404.
- Domain membership administration (member/request lists, approval, and removal) now rejects trashed domains with HTTP 404.
- Domain grant list/create/delete operations now reject trashed or non-primary source domains with HTTP 404.
- A group grant target must itself be an active primary domain; trashed and non-primary targets fail validation with HTTP 422.
- Existing member and grant rows are retained when a domain is trashed. This is a lifecycle visibility/control boundary, not a destructive cleanup operation.

Coverage:
- `tests/Feature/Api/DomainTrashLifecycleApiSecurityTest.php`: verifies trashed-domain denial across membership, grant, update, and trash endpoints; verifies retained membership/grant rows; and verifies that group grants cannot target trashed or non-primary domains.

Code/test commit: `2e30ecad7237d737c73b30ab23ded6a78b49eb13` on `dev-4`.

CI for this commit was started and is pending at the time of this documentation update. Do not treat this audit as CI-verified until the application, database compatibility, and SPDX workflows have completed successfully.
