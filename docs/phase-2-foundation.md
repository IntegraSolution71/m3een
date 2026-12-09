# Phase 2: multi-tenant foundation and identity

Implements P2 of the approved phase 1 architecture doc: tenants and memberships, one global login, MFA,
the roles and permissions matrix, the audit log, and an automated cross-tenant isolation suite.

## Tenant isolation, layer by layer

| Layer               | Mechanism                                                                                                                                                                       | Test                                               |
| ------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------- |
| Database            | Every tenant table has `tenant_id`, `ENABLE` + `FORCE ROW LEVEL SECURITY`, policy `tenant_isolation` on `app.tenant_id` (USING and WITH CHECK)                                  | `RowLevelSecurityCatalogTest`, `NoTenantScopeTest` |
| Database roles      | App runs as `m3een_app` (NOBYPASSRLS, owns nothing). Migrations run as `m3een_migrator`. Host lookup runs through a SECURITY DEFINER function owned by NOLOGIN `m3een_resolver` | `RowLevelSecurityCatalogTest`                      |
| References          | Composite foreign keys `(tenant_id, x_id) → (tenant_id, id)`                                                                                                                    | `CompositeForeignKeyTest`                          |
| Request             | `ResolveTenant` resolves the host, then runs the whole request in one transaction with `SET LOCAL app.tenant_id / app.user_id`                                                  | `HostResolutionTest`, `CrossTenantApiTest`         |
| Application         | `BelongsToTenant` global scope throws without a tenant in scope; writes for another tenant throw                                                                                | `NoTenantScopeTest`                                |
| API                 | Every `/api/v1` route is swept with academy A's token against academy B's ids                                                                                                   | `CrossTenantApiTest`                               |
| Sessions and tokens | Host-only cookies, session bound to its zone, Sanctum tokens carry `tenant_id`                                                                                                  | `TokensAndSessionsTest`                            |
| Background jobs     | `TenantJob` trait captures the tenant at dispatch; `ScopeToTenant` middleware restores it                                                                                       | `TenantJobTest`                                    |
| Audit log           | Append-only (trigger), monthly partitions, own RLS policy; platform events (`tenant_id` NULL) invisible to academies                                                            | `AuditLogTest`                                     |

Not in P2, so not yet covered: file and video storage (signed URLs), payment webhooks, exports and reports,
search, support access grants (P7). These get isolation tests when they are built.

## Roles and permissions

The matrix lives as data in `config/m3een/permissions.php` (55 permissions) and `config/m3een/roles.php`
(9 academy roles, 3 platform roles). Each academy gets its own copy of the default roles on creation.
Grants carry a scope: `all`, `branch`, `own`, `assigned`, `self` or `children`. Every permission is a Laravel Gate.

MFA (TOTP) is required for academy owners on their academy and for Bedaya staff on the admin host.

## Deviations from the phase 1 doc

1. `role_permissions` has a `scope` column, so one role can hold `courses.edit` for its branch only.
2. MFA columns use Fortify's names (`two_factor_secret`, encrypted by Laravel) instead of `mfa_secret_enc`.
3. The separate `m3een_platform` database role for the admin console is deferred. In P2 the admin zone uses the
   same app role and sees only platform-level rows (`tenant_id` NULL in the audit log).
4. Host resolution uses a SECURITY DEFINER function (`m3een_resolve_host`) instead of a BYPASSRLS connection,
   so the app never holds a connection that can bypass RLS.
5. On the central host, academy links use the `<slug>.m3een.io` address, because custom domains are only
   readable inside the academy's own scope.
6. `audit_logs.actor_user_id` has no foreign key: the log is immutable, so a key would block deleting a user.

## Open items for P3

- Custom domains: verification flow, Cloudflare for SaaS hostnames, SSL.
- Branding (logo, colors, fonts) and the academy homepage.
- Invitations for staff instead of the current "join as student, owner promotes" flow.
