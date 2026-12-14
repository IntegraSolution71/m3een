# Roles and permissions matrix

Generated from `config/m3een/permissions.php` and `config/m3een/roles.php` (the code is the source of truth). Regenerate with `php docs/tools/roles-matrix.php . > docs/roles-and-permissions.md` after changing either file.

Each academy gets its own copy of the academy roles when it is created. Owners of institutions can add custom roles (`/manage/roles`). Four permissions can only ever be held by the owner: `roles.manage`, `support_access.approve`, `subscription.manage` and `gateways.manage`.

## Scopes

| Scope    | Meaning                                                                                                                |
| -------- | ---------------------------------------------------------------------------------------------------------------------- |
| All      | The whole academy                                                                                                      |
| Branch   | The member's branch (institutions)                                                                                     |
| Own      | Courses, classes or records the member owns (for teachers: courses where they are lead instructor, classes they teach) |
| Assigned | Courses or classes the member is assigned to                                                                           |
| Self     | The member's own records                                                                                               |
| Children | Records of the member's verified children (parents)                                                                    |

## Academy roles

Role availability: Owner (individual, institution); Academy admin (institution); Branch manager (institution); Teacher (institution); Teaching assistant (individual, institution); Accountant (institution); Support staff (institution); Student (individual, institution); Parent (individual, institution).

| Permission               | Description                                                | Owner | Academy admin | Branch manager | Teacher | Teaching assistant | Accountant | Support staff | Student | Parent   |
| ------------------------ | ---------------------------------------------------------- | ----- | ------------- | -------------- | ------- | ------------------ | ---------- | ------------- | ------- | -------- |
| `settings.manage`        | Academy settings and branding                              | All   | All           |                |         |                    |            |               |         |          |
| `domains.manage`         | Manage custom domain and email identity                    | All   |               |                |         |                    |            |               |         |          |
| `domains.view`           | View custom domain and email identity                      |       | All           |                |         |                    |            |               |         |          |
| `subscription.manage`    | Manage the M3een subscription and invoices                 | All   |               |                |         |                    |            |               |         |          |
| `subscription.view`      | View the M3een subscription and invoices                   |       | All           |                |         |                    | All        |               |         |          |
| `gateways.manage`        | Manage payment gateway accounts                            | All   |               |                |         |                    |            |               |         |          |
| `gateways.view`          | View payment gateway accounts                              |       |               |                |         |                    | All        |               |         |          |
| `staff.manage`           | Manage staff and role assignments                          | All   | All           | Branch         |         |                    |            |               |         |          |
| `branches.manage`        | Manage branches and departments                            | All   | All           | Branch         |         |                    |            |               |         |          |
| `roles.manage`           | Create roles and change what each role may do              | All   |               |                |         |                    |            |               |         |          |
| `students.manage`        | Manage students and enrollments                            | All   | All           | Branch         |         |                    |            | All           |         |          |
| `students.view`          | View students and enrollments                              |       |               |                | Own     | Assigned           | All        |               | Self    | Children |
| `guardians.manage`       | Manage parent and child links                              | All   | All           | Branch         |         |                    |            | All           |         |          |
| `guardians.request`      | Request a parent and child link                            |       |               |                |         |                    |            |               |         | Self     |
| `courses.edit`           | Create and edit courses                                    | All   | All           | Branch         | Own     | Assigned           |            |               |         |          |
| `courses.publish`        | Publish courses and set prices                             | All   | All           | Branch         |         |                    |            |               |         |          |
| `media.upload`           | Upload video and files                                     | All   | All           | Branch         | Own     | Assigned           |            |               |         |          |
| `attendance.manage`      | Manage class schedules and attendance                      | All   | All           | Branch         | Own     | Assigned           |            |               |         |          |
| `attendance.view`        | View class schedules and attendance                        |       |               |                |         |                    |            | All           | Self    | Children |
| `assessments.manage`     | Manage question banks and exams                            | All   | All           | Branch         | Own     | Assigned           |            |               |         |          |
| `assessments.take`       | Take exams                                                 |       |               |                |         |                    |            |               | Self    |          |
| `grading.manage`         | Grade work and publish results                             | All   | All           | Branch         | Own     | Assigned           |            |               |         |          |
| `results.view`           | View results                                               |       |               |                |         |                    |            |               | Self    | Children |
| `live.manage`            | Manage live sessions                                       | All   | All           | Branch         | Own     | Assigned           |            |               |         |          |
| `live.view`              | View live sessions                                         |       |               |                |         |                    |            | All           |         |          |
| `live.join`              | Join live sessions when enrolled                           |       |               |                |         |                    |            |               | Self    |          |
| `orders.manage`          | Manage orders and transactions                             | All   |               |                |         |                    | All        |               |         |          |
| `orders.view`            | View orders and transactions                               |       | All           | Branch         |         |                    |            | All           | Self    | Self     |
| `receipts.review`        | Review manual payment receipts                             | All   | All           | Branch         |         |                    | All        | All           |         |          |
| `refunds.approve`        | Approve and issue refunds                                  | All   |               |                |         |                    | All        |               |         |          |
| `refunds.request`        | Request a refund                                           |       | All           | Branch         |         |                    |            | All           | Self    | Self     |
| `marketing.manage`       | Manage coupons and marketing                               | All   | All           | Branch         |         |                    |            |               |         |          |
| `announcements.manage`   | Send announcements and messages                            | All   | All           | Branch         | Own     | Assigned           |            | All           |         |          |
| `announcements.receive`  | Receive announcements and messages                         |       |               |                |         |                    |            |               | Self    | Self     |
| `reports.view`           | View reports                                               | All   | All           | Branch         | Own     |                    |            |               | Self    | Children |
| `reports.financial`      | View financial reports                                     |       |               |                |         |                    | All        |               |         |          |
| `exports.run`            | Export data                                                | All   | All           |                |         |                    |            |               | Self    |          |
| `exports.financial`      | Export financial data                                      |       |               |                |         |                    | All        |               |         |          |
| `audit.view`             | View the audit log                                         | All   | All           |                |         |                    |            |               |         |          |
| `support.tickets`        | Contact M3een support (own tickets, or all with scope all) | All   | All           | Own            | Own     | Own                | Own        | Own           |         |          |
| `support_access.approve` | Approve Bedaya support access                              | All   |               |                |         |                    |            |               |         |          |

## Platform roles (Bedaya staff, admin.m3een.io)

Given with `php artisan m3een:staff <email> <role>`. Two-factor sign-in is always required.

| Permission                     | Description                                                | Super Admin | Finance | Support |
| ------------------------------ | ---------------------------------------------------------- | ----------- | ------- | ------- |
| `platform.tenants.manage`      | Create, suspend and reactivate academies                   | Yes         |         |         |
| `platform.plans.manage`        | Manage plans, prices, add-ons and feature flags            | Yes         |         |         |
| `platform.plans.view`          | View plans, prices, add-ons and feature flags              |             | Yes     |         |
| `platform.overrides.manage`    | Approve per-academy overrides and enterprise terms         | Yes         |         |         |
| `platform.overrides.propose`   | Propose per-academy overrides (needs Super Admin approval) |             | Yes     |         |
| `platform.billing.manage`      | Manage Bedaya invoices, revenue and SaaS refunds           |             | Yes     |         |
| `platform.billing.view`        | View Bedaya invoices, revenue and SaaS refunds             | Yes         |         |         |
| `platform.payments.monitor`    | Monitor payments (totals only)                             | Yes         | Yes     |         |
| `platform.payments.view`       | View payment monitoring (totals only)                      |             |         | Yes     |
| `platform.domains.manage`      | Manage custom domains and certificates                     | Yes         |         | Yes     |
| `platform.usage.view`          | View usage and storage monitoring                          | Yes         | Yes     | Yes     |
| `platform.tickets.manage`      | Handle support tickets                                     | Yes         |         | Yes     |
| `platform.audit.manage`        | Audit logs and security alerts                             | Yes         |         |         |
| `platform.audit.view`          | View audit logs and security alerts                        |             |         | Yes     |
| `platform.configure`           | Platform configuration                                     | Yes         |         |         |
| `platform.academy_data.access` | Open an academy's data (only with an active support grant) | Yes         | Yes     | Yes     |
