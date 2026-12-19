# Plugin Core Data Access Policy

## Default boundary

- Plugins own and may write their own tables. Table names must use the normalized plugin prefix: `{lowercase-plugin-name}_`.
- Plugins may reference Core identifiers (for example, store a Core user ID) as opaque values. A plugin migration must not create, alter, drop, or rename Core tables.
- Plugins must not query Core tables directly through `DB`, `Schema`, PDO, a Core Eloquent model, or a resolved database connection.
- Core-owned reads go through the injected `App\Contracts\Plugins\CorePluginApi` contract.
- Core-owned writes are not included in the default plugin API. A future write API must expose narrow business operations, explicit capabilities, and Core-side authorization.

## API behavior

The current API exposes:
- `currentUser()`: the authenticated user's ID and display name only; no email, password, token, role, or internal authorization state.
- `publicUserProfile($id)`: public display identity only; no email or private account fields.
- `readablePost($id)`: post content only after the shared Core post authorization service permits the current actor.
- `visibleDomain($id)`: domain identifier only after the shared Core domain authorization service permits the current actor.

The actor is resolved inside Core from the active authentication guard. A plugin cannot pass an arbitrary actor ID to these read methods. Results are scalar arrays, not Eloquent models or query builders.

## Installation and enablement audit

The Core plugin auditor rejects common direct database access patterns, direct Core model imports, and migrations that alter Core tables or create tables outside the plugin prefix. The same audit runs before plugin migrations and before a plugin service provider is loaded.

Static analysis is a guardrail, not a security sandbox. PHP plugins currently execute in the Core Laravel process and can potentially bypass static checks with dynamic code, reflection, or other runtime techniques. Do not install untrusted plugins. Strong isolation requires a separate process/service and restricted database credentials.

## Plugin author example

Inject the contract rather than using Core models or the database facade:

```php
use App\Contracts\Plugins\CorePluginApi;

final class ExampleFeature
{
    public function __construct(private readonly CorePluginApi $core)
    {
    }

    public function postForCurrentActor(int $postId): ?array
    {
        return $this->core->readablePost($postId);
    }
}
```
