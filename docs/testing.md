

## API domain trash lifecycle and grant-target audit — 15 December 2026

### Findings and remediation

The API's domain trash operation marked a domain inactive, and public listing/detail and post authorization already treated trashed domains as unavailable. A follow-up audit found that several owner-scoped API operations still resolved the trashed domain without checking its lifecycle state. Consequently, an owner could continue reading or mutating its membership and permission-grant records after trashing the domain; the domain update endpoint could also still change ordinary settings on a trashed domain.

Remediation on dev-4:
- Domain update and repeated trash operations now resolve only active domains; trashed domains return HTTP 404.
- Domain membership administration (member/request lists, approval, and removal) now rejects trashed domains with HTTP 404.
- Domain grant list/create/delete operations now reject trashed or non-primary source domains with HTTP 404.
- A group grant target must itself be an active primary domain; trashed and non-primary targets fail validation with HTTP 422.
- Existing member and grant rows are retained when a domain is trashed. This is a lifecycle visibility/control boundary, not a destructive cleanup operation.
- The OpenAPI document now describes the 404 lifecycle responses and 422 validation response for invalid group grant targets.

Coverage:
- `tests/Feature/Api/DomainTrashLifecycleApiSecurityTest.php`: verifies trashed-domain denial across membership, grant, update, and trash endpoints; verifies retained membership/grant rows; and verifies that group grants cannot target trashed or non-primary domains.

Code/test commit: `2e30ecad7237d737c73b30ab23ded6a78b49eb13` on `dev-4`.

### Verified CI

The verified workflow head includes this code/test change and the following documentation update: `bc3de719e1aacdc56ce5113425b5a232fee5e573` on `dev-4`.

- **464 PHPUnit tests passed, 1,459 assertions**, including both tests in `DomainTrashLifecycleApiSecurityTest`.
- PHP syntax scan, generated-test quality guard, and Laravel route registration passed.
- Frontend unit tests: **3 passed**; production asset build passed.
- Playwright browser tests: **3 passed**.
- Complete installer and schema compatibility passed on **MySQL 8.4** and **PostgreSQL 17**.
- SPDX header compliance passed.

Workflow evidence:
- [Application test suite run 49500253924](https://github.com/yvsoucom/yvsou-cms/actions/runs/49500253924)
- [Database installer compatibility run 49500253802](https://github.com/yvsoucom/yvsou-cms/actions/runs/49500253802)
- [SPDX compliance run 49500253797](https://github.com/yvsoucom/yvsou-cms/actions/runs/49500253797)

The earlier workflow attempt on the isolated code/test commit was cancelled when the documentation commit superseded it; the successful runs above tested the final combined branch head.
