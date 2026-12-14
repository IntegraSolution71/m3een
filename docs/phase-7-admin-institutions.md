# Phase 7: Super Admin and institutions

Builds on phases 2 to 6 (`docs/phase-2-foundation.md` to `docs/phase-6-billing.md`). Two halves:

1. **The Super Admin console** on `admin.m3een.io`: the academy directory, suspension, custom domains, usage, payment
   monitoring, support tickets, the platform audit log, security monitoring, platform settings, and safe support access.
2. **Institution features** on each academy's host: branches and departments, staff invitations, custom roles,
   reports by branch and finance.

Billing pages for staff (plans, academy terms, invoices, revenue) were built in phase 6 and are linked from the console,
not duplicated.

## New tables

| Table                     | Tenant table | Purpose                                                                                                        |
| ------------------------- | ------------ | -------------------------------------------------------------------------------------------------------------- |
| `platform_settings`       | No           | Key/value settings edited by staff. The app role cannot delete or truncate it. A saved value replaces config.  |
| `support_tickets`         | Yes          | Ticket number (unique across M3een), subject, category, priority, status (open, answered, closed), assignee.   |
| `support_ticket_messages` | Yes          | Messages from the academy or from staff. Only staff messages can be internal. Append-only (no update, delete). |
| `support_access_grants`   | Yes          | Requests and grants of read-only access: reason, hours (1 to 168), status, who decided, expiry, revocation.    |
| `academy_invitations`     | Yes          | Staff invitations: lowercase e-mail, role, branch, department, SHA-256 of the token, expiry, accepted or not.  |

Every tenant table has `tenant_id`, forced row-level security with the `tenant_isolation` policy, and composite foreign
keys to the same academy's rows.

Staff read across academies only through `SECURITY DEFINER` functions owned by `m3een_resolver`, each with a fixed
`search_path`. They return metadata and totals, never message bodies, credentials, students or orders:
`m3een_platform_tenant_directory`, `_domains`, `_payment_totals`, `_gateway_health`, `_ticket_queue`,
`_support_grants`, `_audit_events` (platform rows only, `tenant_id IS NULL`) and `_auth_failures`. Anything inside one
academy is read in that academy's own scope (`AcademyScope`), so row-level security still applies.

## Staff permissions (`config/m3een/roles.php`, platform roles)

| Page (admin.m3een.io)                   | Super Admin | Finance  | Support | Permission                                          |
| --------------------------------------- | ----------- | -------- | ------- | --------------------------------------------------- |
| Academies list and one academy          | Yes         | Yes      | Yes     | staff                                               |
| Create an academy for a customer        | Yes         | No       | No      | `platform.tenants.manage`                           |
| Suspend or reactivate                   | Yes         | No       | No      | `platform.tenants.manage` or `overrides.manage`     |
| Domains (list) / check a domain again   | Yes / Yes   | Yes / No | Yes/Yes | `domains.manage` or `usage.view` / `domains.manage` |
| Usage against the plan                  | Yes         | Yes      | Yes     | `platform.usage.view`                               |
| Payment monitoring                      | Yes         | Yes      | Yes     | `payments.monitor` or `payments.view`               |
| Ticket desk                             | Yes         | No       | Yes     | `platform.tickets.manage`                           |
| Platform audit log, security monitoring | Yes         | No       | Yes     | `platform.audit.view` or `audit.manage`             |
| Platform settings                       | Yes         | No       | No      | `platform.configure`                                |
| Ask an academy for support access       | Yes         | Yes      | Yes     | `platform.academy_data.access`                      |

Academy owners and members are never staff; every admin route also needs two-factor sign-in.

## Safe support access

1. Staff ask with a reason (at least 10 characters) and a number of hours. An academy has at most one open request.
2. People with `support_access.approve` (the owner) get an in-app notification and answer on
   `/manage/support-access`, which needs a recently confirmed password. They can approve for fewer hours, decline,
   offer access without being asked, or revoke access at any time.
3. While access is in force, staff open a read-only view of members, courses, orders, gateway connections (never
   credentials) and the academy's audit log. The grant is checked on every request, so a revoked or expired grant
   stops the next page.
4. Each page opened is written to the academy's own audit log (`support.viewed`, with the staff user as actor) and
   listed on the academy's support access page.

The longest grant is a platform setting (default 72 hours, at most 168). There is no impersonation and no way for
staff to change academy data through this view.

## Support tickets

Academies open tickets on `/manage/support` (`support.tickets`: scope `all` sees every ticket of the academy, scope
`own` only the person's own). Staff answer on the ticket desk; the first staff reply assigns the ticket. Staff can add
internal notes, which the academy never sees. Staff names are hidden from the academy ("M3een support"). A staff reply
notifies the person who opened the ticket. Support pages stay open while an academy is suspended or read-only.

## Platform settings

New academies open or closed, which academy types can sign up by themselves, the support e-mail shown to academies, a
notice shown on every page (Arabic and English), and the longest support access. Every change is in the platform audit
log (`platform.settings_updated`).

## Institutions

| Page (academy host)    | Who                                                                                                                                                                                                                                                      |
| ---------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `/manage/organization` | Institutions only (404 for individual teachers). `branches.manage`: academy-wide creates and removes branches and picks managers; a branch manager edits only their own branch and its departments. A branch or department with staff cannot be removed. |
| `/manage/staff`        | `staff.manage`. Invite by e-mail, give and remove roles, suspend members. Branch managers see and act only in their branches.                                                                                                                            |
| `/manage/roles`        | Owner only (`roles.manage`). Custom roles, copied from a built-in role or empty, with a scope per permission. The owner role cannot be changed; built-in roles cannot be removed; a role in use cannot be removed.                                       |
| `/manage/reports`      | `reports.view` (all or branch): staff, courses, published courses, students, new enrollments, completion, attendance and average exam score per branch. Money only for financial roles.                                                                  |
| `/manage/finance`      | Financial roles: paid, refunded and net per branch and currency, the ledger per month, what is waiting (refunds, reconciliation issues, failed webhooks). CSV export needs `exports.financial` and the advanced reports feature.                         |

Rules for giving roles (`StaffRoles`, used by the staff page, invitations and the `/api/v1` members endpoints):

- only an owner makes someone an owner, and the last owner stays;
- a person who is not the owner can only give a role whose permissions they hold themselves (managing something
  includes viewing it);
- a branch-scoped manager cannot give a role that works across the whole academy, nor any role outside their branch;
- teacher seats count against `max_teachers`; every other staff role, custom roles included, counts against
  `max_staff`.

This closes a gap from phase 2: a branch manager could previously give the academy admin role limited to their branch
and gain academy-wide permissions through it.

Only the owner can hold `roles.manage`, `support_access.approve`, `subscription.manage` and `gateways.manage`; custom
roles cannot include them.

Invitations: a random 48-character token is e-mailed and only its SHA-256 is stored. The link works for 7 days and once.
It is accepted only by a signed-in account with the same, verified e-mail address. A new invitation for the same
address and role replaces the open one. Seats are checked when inviting and again when accepting.

## Changes to earlier phases

- Two new academy permissions, `roles.manage` (owner) and `support.tickets` (owner and academy admin academy-wide;
  other staff roles for their own tickets). The migration adds them to every existing academy's built-in roles.
- `UsageMeter` counts custom roles as staff seats.
- The members API (`/api/v1/members/{id}/roles`) now uses the same no-escalation rules.
- `POST app.m3een.io/academies` follows the platform settings (signups open, allowed types).

## Tests

| File                                                      | What it proves                                                                                                                                                                                    |
| --------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `tests/Feature/Platform/SuperAdminConsoleTest.php`        | Every admin page per staff role, owners refused, directory counts, creating and suspending academies, domains, usage, payments, settings, platform-only audit.                                    |
| `tests/Feature/Platform/SupportAccessTest.php`            | No grant no access (super admin too), request → approve (fewer hours) → views logged → revoke, expiry, hour limits, decline, withdraw, owner and password needed.                                 |
| `tests/Feature/Platform/SupportTicketTest.php`            | Ticket back and forth, internal notes hidden, assignment, own-scope staff, students refused, support open while suspended.                                                                        |
| `tests/Feature/Organization/InstitutionStructureTest.php` | Branches and departments, manager assignment, branch-manager limits, individual academies have no organization page.                                                                              |
| `tests/Feature/Organization/StaffAndRolesTest.php`        | Invitations (address match, single use, expiry, revoke, seats), no-escalation rules, owner rules, custom roles and locked permissions.                                                            |
| `tests/Feature/Organization/InstitutionReportsTest.php`   | Reports per branch and branch-manager view, finance roles, export needs the plan feature, export is audited.                                                                                      |
| `tests/Feature/Isolation/PlatformAdminIsolationTest.php`  | RLS on the 4 new tenant tables, composite keys, 404 for another academy's ids on every new address (academy and admin hosts), definer functions return metadata only, settings cannot be deleted. |

402 tests pass (2026-12-10). The migration's backfill of the two new permissions was also run by hand against an
academy created before the migration: all 8 grants were added.

## Not done or not verified

- **No impersonation.** Support sees a read-only view of five sections; anything else needs the academy to share it.
- **Tickets have no e-mail channel.** Replies notify in the app (and by e-mail where the person's notification settings
  send e-mail); there is no inbound e-mail to open or answer a ticket, and no attachments.
- **Finance staff cannot propose plan overrides for approval yet** (`platform.overrides.propose` is in the matrix, but
  no approval flow is built). Finance uses the phase 6 billing pages.
- **Streaming bandwidth is still not metered** from Bunny, so usage shows 0 for it.
- **Storage usage is only what earlier phases record**; there is no reconciliation against the storage provider.
- **Security monitoring reads the audit log only.** There is no alerting, no IP blocking and no external monitoring
  yet (phase 9).
- **The ticket desk loads the whole queue** (no paging); fine for now, needs paging at scale.
- The open product question from phase 6 is unchanged: read-only academies still block student submissions.
