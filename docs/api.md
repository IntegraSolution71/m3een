# API documentation

Deliverable 10. M3een has three kinds of HTTP interface: the **academy API** (`/api/v1`, JSON, token), **incoming
webhooks** from outside services, and **outgoing webhooks** to an academy's own systems. Screens use Inertia and are not
a public API.

## 1. Academy API (`/api/v1`)

- **Base URL**: the academy's own host, for example `https://nile.m3een.io/api/v1`. The API does not exist on
  `app.m3een.io` or `admin.m3een.io`.
- **Authentication**: `Authorization: Bearer <token>`. A token belongs to one person in one academy and is refused on
  any other academy's host.
- **Getting a token**: `POST /settings/api-tokens` on the academy host, from a signed-in session with a recently
  confirmed password, body `{"name": "my-integration"}`. Answer `201 {"token": "...", "expires_at": "..."}`. The token
  is shown once and expires after 90 days. Needs the plan feature `api_access`. There is **no screen** for this yet;
  it is called from the browser session.
- **Middleware**: academy zone, Sanctum token, active membership, two-factor rules, 120 requests per minute.
- **Errors**: JSON. Another academy's id answers `404 {"message": "Not found."}` without naming the model. Missing
  permission: 403. Validation: 422 with `errors`. Plan limit: 403 with `entitlement` and `limit`. Read-only academy: 423.
- **Shapes**: every answer wraps its result in `data`. Times are ISO 8601. Money is in minor units (`price_minor`,
  piastres or cents) with `currency`.

### Endpoints

| Method and path                                   | Permission                                          | Answer                                                                                                                                                                    |
| ------------------------------------------------- | --------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `GET /me`                                         | member                                              | `user` (id, name, email, locale), `academy` (id, name, slug, type, status), `membership` (id, roles, permissions)                                                         |
| `GET /roles`                                      | `staff.manage`                                      | Roles: id, key, name, is_system, `permissions` (key → scope)                                                                                                              |
| `GET /members`                                    | `staff.manage` (branch managers see their branches) | Members: id, status, joined_at, user, roles (assignment_id, role, branch_id, department_id)                                                                               |
| `GET /members/{membership}`                       | same                                                | One member                                                                                                                                                                |
| `POST /members/{membership}/roles`                | `staff.manage`, no-escalation rules                 | Body `role` (key), optional `branch_id`, `department_id`. `201 {"data": {"id": ...}}`                                                                                     |
| `DELETE /members/{membership}/roles/{assignment}` | same; the last owner stays                          | 204                                                                                                                                                                       |
| `GET /branches`                                   | `branches.manage` (branch managers: own branches)   | Branches: id, name (`{ar, en}`), address, phone, manager_membership_id                                                                                                    |
| `POST /branches`                                  | `branches.manage` academy-wide                      | Body `name.ar` or `name.en`, optional `address`, `phone`. 201                                                                                                             |
| `GET /branches/{branch}`                          | `branches.manage` on that branch                    | One branch                                                                                                                                                                |
| `PUT/PATCH /branches/{branch}`                    | same                                                | Partial update allowed                                                                                                                                                    |
| `DELETE /branches/{branch}`                       | `branches.manage` academy-wide                      | 204                                                                                                                                                                       |
| `GET /courses`                                    | `courses.edit` (scoped: own, assigned, branch, all) | Courses: id, slug, title, subtitle, status, visibility, level, language, price_minor, currency, sequential, access_days, category_id, subject_id, branch_id, published_at |
| `GET /courses/{course}`                           | may edit the course                                 | One course                                                                                                                                                                |
| `GET /courses/{course}/enrollments`               | `students.view` or `students.manage` on the course  | Enrollments: id, student_membership_id, course_id, source, status, progress_percent, starts_at, expires_at, completed_at                                                  |
| `POST /courses/{course}/enrollments`              | `students.manage` on the course                     | Body `email` (an existing member), optional `expires_at` (after today). `201` with the enrollment; 422 if no member has that e-mail                                       |
| `GET /audit-logs`                                 | `audit.view`                                        | Paginated (25), optional `?action=` prefix filter: id, action, entity_type, entity_id, before, after, ip, created_at, actor_name                                          |

Example:

```
curl -H "Authorization: Bearer $TOKEN" -H "Accept: application/json" https://nile.m3een.io/api/v1/me
```

## 2. Incoming webhooks (on `app.m3een.io`, no session, no CSRF)

| Path                                                                        | From                      | Verification                                                                                                                 |
| --------------------------------------------------------------------------- | ------------------------- | ---------------------------------------------------------------------------------------------------------------------------- |
| `POST /webhooks/payments/{paymob,fawry,stripe,paypal}/{gateway account id}` | The academy's own gateway | Provider signature with that account's secret; same 401 for unknown id or bad signature                                      |
| `POST /webhooks/billing/{provider}`                                         | Bedaya's own gateway      | Bedaya's webhook secret                                                                                                      |
| `POST /webhooks/zoom/{connection id}`                                       | The academy's Zoom app    | `x-zm-signature` HMAC with the app's secret token, 5-minute window; answers `endpoint.url_validation`                        |
| `POST /webhooks/video`                                                      | Bunny Stream              | `X-BunnyStream-Signature` HMAC-SHA256 of the body with the library's read-only key; also caption status 9/11 for transcripts |
| `GET/POST /webhooks/messaging/{twilio,whatsapp}/{account id}`               | Twilio, Meta              | `X-Twilio-Signature`; `X-Hub-Signature-256` and Meta's verify-token handshake                                                |

There is no webhook for transfer payments (provider `manual`): `/webhooks/payments/manual/...` returns 404; staff approve
receipts in the app. Each event is stored once per provider event id; repeats change nothing. Details: `docs/payment-gateway-spec.md`,
`docs/phase-4-live-notifications.md`, `docs/phase-4-courses.md`, `docs/phase-8-growth.md`.

## 3. Outgoing webhooks (to the academy's systems)

Set up by the owner or admin at `/manage/webhooks` (plan feature `api_access`, up to 5 endpoints, HTTPS on port 443 or
8443, no private or reserved addresses, no redirects).

- **Events**: `order.paid`, `order.refunded`, `enrollment.created`, `student.joined`, `results.released`, and a manual
  `ping`.
- **Headers**: `X-M3een-Event`, `X-M3een-Delivery` (unique id), `X-M3een-Timestamp`, and
  `X-M3een-Signature: sha256=<hex HMAC-SHA256 of "<timestamp>.<raw body>" with the endpoint secret>`.
- **Verify** by computing the same HMAC over the timestamp, a dot and the raw body, comparing in constant time, and
  refusing old timestamps.
- **Retries** after 1, 5, 30, 120 and 720 minutes; the endpoint is switched off after 20 failures in a row. Any 2xx
  answer counts as delivered.
- The secret is shown once on creation or rotation; changing the URL or rotating needs the password.

## Not built yet

A token management screen, write endpoints for courses, lessons, exams and orders, an OpenAPI file, and API usage
limits per plan beyond the feature flag.
