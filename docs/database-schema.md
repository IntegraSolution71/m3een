# Database schema

Deliverable 4. Generated from a database migrated with every migration in `database/migrations` (regenerate with
`docs/tools/schema-doc.sh` after a schema change). PostgreSQL 16. Conventions: UUID keys on M3een tables, money in
integer minor units with a `char(3)` currency, `created_at`/`updated_at` timestamps.

**Tenant tables** carry `tenant_id`, have forced row-level security with the `tenant_isolation` policy, and use
composite foreign keys `(tenant_id, x_id)`. See `docs/tenant-isolation.md`.

## Summary

111 tables (monthly audit log partitions not counted); 93 with forced row-level security.

| Table                           | Tenant table (RLS) | Columns |
| ------------------------------- | ------------------ | ------- |
| `academy_invitations`           | Yes                | 14      |
| `academy_ledger_entries`        | Yes                | 13      |
| `academy_settings`              | Yes                | 39      |
| `addon_prices`                  | No                 | 7       |
| `addons`                        | No                 | 11      |
| `ai_requests`                   | Yes                | 14      |
| `announcements`                 | Yes                | 15      |
| `assessment_extra_attempts`     | Yes                | 8       |
| `assessment_questions`          | Yes                | 10      |
| `assessments`                   | Yes                | 23      |
| `attempt_answers`               | Yes                | 15      |
| `attempts`                      | Yes                | 18      |
| `attendance_records`            | Yes                | 10      |
| `audit_logs`                    | Yes                | 13      |
| `billing_settings`              | No                 | 5       |
| `branches`                      | Yes                | 9       |
| `bundle_items`                  | Yes                | 7       |
| `bundles`                       | Yes                | 14      |
| `cache`                         | No                 | 3       |
| `cache_locks`                   | No                 | 3       |
| `certificate_templates`         | Yes                | 12      |
| `certificates`                  | Yes                | 15      |
| `class_group_members`           | Yes                | 6       |
| `class_groups`                  | Yes                | 10      |
| `class_sessions`                | Yes                | 12      |
| `coupon_redemptions`            | Yes                | 8       |
| `coupons`                       | Yes                | 17      |
| `course_categories`             | Yes                | 8       |
| `course_instructors`            | Yes                | 8       |
| `course_prerequisites`          | Yes                | 6       |
| `course_reviews`                | Yes                | 11      |
| `course_sections`               | Yes                | 7       |
| `courses`                       | Yes                | 32      |
| `departments`                   | Yes                | 7       |
| `enrollments`                   | Yes                | 18      |
| `failed_jobs`                   | No                 | 7       |
| `files`                         | Yes                | 11      |
| `guardian_invites`              | Yes                | 9       |
| `guardian_links`                | Yes                | 8       |
| `help_request_messages`         | Yes                | 9       |
| `help_requests`                 | Yes                | 16      |
| `integration_accounts`          | Yes                | 14      |
| `job_batches`                   | No                 | 10      |
| `jobs`                          | No                 | 7       |
| `lesson_answers`                | Yes                | 8       |
| `lesson_progress`               | Yes                | 9       |
| `lesson_questions`              | Yes                | 11      |
| `lesson_resources`              | Yes                | 7       |
| `lessons`                       | Yes                | 24      |
| `library_files`                 | Yes                | 9       |
| `library_posts`                 | Yes                | 15      |
| `live_session_attendees`        | Yes                | 13      |
| `live_sessions`                 | Yes                | 24      |
| `marketing_links`               | Yes                | 15      |
| `media_assets`                  | Yes                | 14      |
| `membership_roles`              | Yes                | 8       |
| `memberships`                   | Yes                | 8       |
| `message_deliveries`            | Yes                | 16      |
| `migrations`                    | No                 | 3       |
| `notification_preferences`      | Yes                | 9       |
| `notifications`                 | Yes                | 10      |
| `order_items`                   | Yes                | 12      |
| `orders`                        | Yes                | 30      |
| `page_views_daily`              | Yes                | 5       |
| `pages`                         | Yes                | 10      |
| `password_reset_tokens`         | No                 | 3       |
| `payment_gateway_accounts`      | Yes                | 14      |
| `payment_receipts`              | Yes                | 14      |
| `payment_reconciliation_issues` | Yes                | 13      |
| `payment_transactions`          | Yes                | 18      |
| `payment_webhook_events`        | Yes                | 14      |
| `permissions`                   | No                 | 6       |
| `personal_access_tokens`        | Yes                | 11      |
| `placement_band_courses`        | Yes                | 7       |
| `placement_bands`               | Yes                | 8       |
| `placement_results`             | Yes                | 11      |
| `plan_entitlements`             | No                 | 6       |
| `plan_prices`                   | No                 | 8       |
| `plans`                         | No                 | 12      |
| `platform_ledger_entries`       | Yes                | 12      |
| `platform_settings`             | No                 | 5       |
| `platform_staff`                | No                 | 5       |
| `question_banks`                | Yes                | 8       |
| `question_options`              | Yes                | 8       |
| `questions`                     | Yes                | 14      |
| `refunds`                       | Yes                | 17      |
| `role_permissions`              | Yes                | 7       |
| `roles`                         | Yes                | 7       |
| `saas_invoice_lines`            | Yes                | 12      |
| `saas_invoices`                 | Yes                | 28      |
| `saas_payments`                 | Yes                | 14      |
| `saas_webhook_events`           | Yes                | 12      |
| `sessions`                      | No                 | 6       |
| `student_devices`               | Yes                | 11      |
| `student_profiles`              | Yes                | 10      |
| `subjects`                      | Yes                | 7       |
| `subscription_addons`           | Yes                | 8       |
| `subscription_events`           | Yes                | 10      |
| `subscriptions`                 | Yes                | 28      |
| `support_access_grants`         | Yes                | 14      |
| `support_ticket_messages`       | Yes                | 8       |
| `support_tickets`               | Yes                | 13      |
| `teacher_profiles`              | Yes                | 11      |
| `tenant_domains`                | Yes                | 15      |
| `tenant_entitlement_overrides`  | Yes                | 9       |
| `tenants`                       | Yes                | 10      |
| `usage_counters`                | Yes                | 7       |
| `users`                         | No                 | 15      |
| `webhook_deliveries`            | Yes                | 13      |
| `webhook_endpoints`             | Yes                | 12      |
| `weekly_summaries`              | Yes                | 6       |

## Tables

### `academy_invitations`

| Column                   | Type                        | Null | Default |
| ------------------------ | --------------------------- | ---- | ------- |
| `id`                     | uuid                        | no   |         |
| `tenant_id`              | uuid                        | no   |         |
| `email`                  | character varying(255)      | no   |         |
| `role_id`                | uuid                        | no   |         |
| `branch_id`              | uuid                        | yes  |         |
| `department_id`          | uuid                        | yes  |         |
| `token_hash`             | character(64)               | no   |         |
| `invited_by`             | uuid                        | yes  |         |
| `expires_at`             | timestamp without time zone | no   |         |
| `accepted_at`            | timestamp without time zone | yes  |         |
| `accepted_membership_id` | uuid                        | yes  |         |
| `revoked_at`             | timestamp without time zone | yes  |         |
| `created_at`             | timestamp without time zone | yes  |         |
| `updated_at`             | timestamp without time zone | yes  |         |

Constraints:

- `academy_invitations_email_lower: CHECK (((email)::text = lower((email)::text)))`
- `academy_invitations_accepted_membership_id_tenant_fk: FOREIGN KEY (tenant_id, accepted_membership_id) REFERENCES memberships(tenant_id, id) ON DELETE SET NULL (accepted_membership_id)`
- `academy_invitations_branch_id_tenant_fk: FOREIGN KEY (tenant_id, branch_id) REFERENCES branches(tenant_id, id) ON DELETE CASCADE`
- `academy_invitations_department_id_tenant_fk: FOREIGN KEY (tenant_id, department_id) REFERENCES departments(tenant_id, id) ON DELETE CASCADE`
- `academy_invitations_invited_by_tenant_fk: FOREIGN KEY (tenant_id, invited_by) REFERENCES memberships(tenant_id, id) ON DELETE SET NULL (invited_by)`
- `academy_invitations_role_id_tenant_fk: FOREIGN KEY (tenant_id, role_id) REFERENCES roles(tenant_id, id) ON DELETE CASCADE`
- `academy_invitations_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `academy_invitations_tenant_id_id_unique: UNIQUE (tenant_id, id)`
- `academy_invitations_token_hash_unique: UNIQUE (token_hash)`

### `academy_ledger_entries`

| Column           | Type                        | Null | Default           |
| ---------------- | --------------------------- | ---- | ----------------- |
| `id`             | uuid                        | no   |                   |
| `tenant_id`      | uuid                        | no   |                   |
| `entry_type`     | character varying(16)       | no   |                   |
| `order_id`       | uuid                        | yes  |                   |
| `transaction_id` | uuid                        | yes  |                   |
| `refund_id`      | uuid                        | yes  |                   |
| `amount_minor`   | bigint                      | no   |                   |
| `currency`       | character(3)                | no   |                   |
| `provider`       | character varying(16)       | yes  |                   |
| `memo`           | character varying(300)      | yes  |                   |
| `created_by`     | uuid                        | yes  |                   |
| `occurred_at`    | timestamp without time zone | no   |                   |
| `created_at`     | timestamp without time zone | no   | CURRENT_TIMESTAMP |

Constraints:

- `academy_ledger_entries_sign_check: CHECK (((((entry_type)::text = 'sale'::text) AND (amount_minor > 0)) OR (((entry_type)::text = ANY ((ARRAY['gateway_fee'::character varying, 'refund'::character varying, 'commission'::character varying])::text[])) AND (amount_minor < 0)) OR (((entry_type)::text = 'adjustment'::text) AND (amount_minor <> 0))))`
- `academy_ledger_entries_type_check: CHECK (((entry_type)::text = ANY ((ARRAY['sale'::character varying, 'gateway_fee'::character varying, 'refund'::character varying, 'commission'::character varying, 'adjustment'::character varying])::text[])))`
- `academy_ledger_entries_order_id_tenant_fk: FOREIGN KEY (tenant_id, order_id) REFERENCES orders(tenant_id, id) ON DELETE RESTRICT`
- `academy_ledger_entries_refund_id_tenant_fk: FOREIGN KEY (tenant_id, refund_id) REFERENCES refunds(tenant_id, id) ON DELETE RESTRICT`
- `academy_ledger_entries_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE RESTRICT`
- `academy_ledger_entries_transaction_id_tenant_fk: FOREIGN KEY (tenant_id, transaction_id) REFERENCES payment_transactions(tenant_id, id) ON DELETE RESTRICT`
- `academy_ledger_entries_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `academy_settings`

| Column                  | Type                        | Null | Default                                   |
| ----------------------- | --------------------------- | ---- | ----------------------------------------- |
| `id`                    | uuid                        | no   |                                           |
| `tenant_id`             | uuid                        | no   |                                           |
| `tagline`               | character varying(160)      | yes  |                                           |
| `description`           | text                        | yes  |                                           |
| `logo_file_id`          | uuid                        | yes  |                                           |
| `favicon_file_id`       | uuid                        | yes  |                                           |
| `primary_color`         | character varying(7)        | no   | '#0F766E'::character varying              |
| `accent_color`          | character varying(7)        | no   | '#F59E0B'::character varying              |
| `heading_font`          | character varying(32)       | no   | 'ibm-plex-sans-arabic'::character varying |
| `body_font`             | character varying(32)       | no   | 'ibm-plex-sans-arabic'::character varying |
| `contact_email`         | character varying(255)      | yes  |                                           |
| `contact_phone`         | character varying(32)       | yes  |                                           |
| `contact_whatsapp`      | character varying(32)       | yes  |                                           |
| `contact_address`       | character varying(500)      | yes  |                                           |
| `social_links`          | jsonb                       | no   | '{}'::jsonb                               |
| `email_from_name`       | character varying(120)      | yes  |                                           |
| `email_reply_to`        | character varying(255)      | yes  |                                           |
| `show_m3een_footer`     | boolean                     | no   | true                                      |
| `created_at`            | timestamp without time zone | yes  |                                           |
| `updated_at`            | timestamp without time zone | yes  |                                           |
| `ga_measurement_id`     | character varying(20)       | yes  |                                           |
| `meta_pixel_id`         | character varying(20)       | yes  |                                           |
| `secondary_color`       | character varying(7)        | no   | '#2563EB'::character varying              |
| `hero_image_file_id`    | uuid                        | yes  |                                           |
| `footer_about`          | character varying(500)      | yes  |                                           |
| `show_in_showcase`      | boolean                     | no   | false                                     |
| `site_template`         | character varying(20)       | no   | 'classic'::character varying              |
| `device_limit`          | smallint                    | yes  |                                           |
| `grade_levels`          | jsonb                       | no   | '[]'::jsonb                               |
| `reviews_enabled`       | boolean                     | no   | true                                      |
| `announcement_text`     | character varying(200)      | yes  |                                           |
| `announcement_url`      | character varying(500)      | yes  |                                           |
| `announcement_until`    | timestamp without time zone | yes  |                                           |
| `video_watermark`       | boolean                     | no   | false                                     |
| `at_risk_inactive_days` | smallint                    | no   | '7'::smallint                             |
| `at_risk_parent_alerts` | boolean                     | no   | false                                     |
| `ai_enabled`            | boolean                     | no   | false                                     |
| `ai_student_daily_cap`  | smallint                    | no   | '30'::smallint                            |
| `ai_parent_summaries`   | boolean                     | no   | false                                     |

Constraints:

- `academy_settings_ai_cap_check: CHECK (((ai_student_daily_cap >= 0) AND (ai_student_daily_cap <= 200)))`
- `academy_settings_at_risk_days_check: CHECK (((at_risk_inactive_days >= 3) AND (at_risk_inactive_days <= 60)))`
- `academy_settings_colors_check: CHECK ((((primary_color)::text ~ '^#[0-9A-F]{6}$'::text) AND ((accent_color)::text ~ '^#[0-9A-F]{6}$'::text)))`
- `academy_settings_device_limit_check: CHECK (((device_limit IS NULL) OR ((device_limit >= 1) AND (device_limit <= 10))))`
- `academy_settings_ga_check: CHECK (((ga_measurement_id IS NULL) OR ((ga_measurement_id)::text ~ '^G-[A-Z0-9]{4,16}$'::text)))`
- `academy_settings_grade_levels_check: CHECK (((jsonb_typeof(grade_levels) = 'array'::text) AND (jsonb_array_length(grade_levels) <= 30)))`
- `academy_settings_pixel_check: CHECK (((meta_pixel_id IS NULL) OR ((meta_pixel_id)::text ~ '^[0-9]{6,20}$'::text)))`
- `academy_settings_secondary_color_check: CHECK (((secondary_color)::text ~ '^#[0-9A-F]{6}$'::text))`
- `academy_settings_site_template_check: CHECK (((site_template)::text = ANY ((ARRAY['classic'::character varying, 'bold'::character varying, 'minimal'::character varying, 'school'::character varying, 'creator'::character varying])::text[])))`
- `academy_settings_favicon_file_id_tenant_fk: FOREIGN KEY (tenant_id, favicon_file_id) REFERENCES files(tenant_id, id) ON DELETE SET NULL (favicon_file_id)`
- `academy_settings_hero_image_file_id_tenant_fk: FOREIGN KEY (tenant_id, hero_image_file_id) REFERENCES files(tenant_id, id) ON DELETE SET NULL (hero_image_file_id)`
- `academy_settings_logo_file_id_tenant_fk: FOREIGN KEY (tenant_id, logo_file_id) REFERENCES files(tenant_id, id) ON DELETE SET NULL (logo_file_id)`
- `academy_settings_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `academy_settings_tenant_id_id_unique: UNIQUE (tenant_id, id)`
- `academy_settings_tenant_id_unique: UNIQUE (tenant_id)`

### `addon_prices`

| Column         | Type                        | Null | Default |
| -------------- | --------------------------- | ---- | ------- |
| `id`           | uuid                        | no   |         |
| `addon_id`     | uuid                        | no   |         |
| `currency`     | character(3)                | no   |         |
| `interval`     | character varying(8)        | no   |         |
| `amount_minor` | bigint                      | no   |         |
| `created_at`   | timestamp without time zone | yes  |         |
| `updated_at`   | timestamp without time zone | yes  |         |

Constraints:

- `addon_prices_interval_check: CHECK ((("interval")::text = ANY ((ARRAY['month'::character varying, 'year'::character varying])::text[])))`
- `addon_prices_addon_id_foreign: FOREIGN KEY (addon_id) REFERENCES addons(id) ON DELETE CASCADE`
- `addon_prices_addon_id_currency_interval_unique: UNIQUE (addon_id, currency, "interval")`

### `addons`

| Column            | Type                        | Null | Default                     |
| ----------------- | --------------------------- | ---- | --------------------------- |
| `id`              | uuid                        | no   |                             |
| `code`            | character varying(32)       | no   |                             |
| `name`            | jsonb                       | no   |                             |
| `entitlement_key` | character varying(48)       | no   |                             |
| `increment`       | bigint                      | no   |                             |
| `plan_codes`      | jsonb                       | no   |                             |
| `max_quantity`    | smallint                    | no   | '20'::smallint              |
| `status`          | character varying(12)       | no   | 'active'::character varying |
| `sort_order`      | smallint                    | no   | '0'::smallint               |
| `created_at`      | timestamp without time zone | yes  |                             |
| `updated_at`      | timestamp without time zone | yes  |                             |

Constraints:

- `addons_code_check: CHECK (((code)::text ~ '^[a-z0-9_]{2,32}$'::text))`
- `addons_increment_check: CHECK ((increment > 0))`
- `addons_status_check: CHECK (((status)::text = ANY ((ARRAY['active'::character varying, 'archived'::character varying])::text[])))`
- `addons_code_unique: UNIQUE (code)`

### `ai_requests`

| Column               | Type                        | Null | Default      |
| -------------------- | --------------------------- | ---- | ------------ |
| `id`                 | uuid                        | no   |              |
| `tenant_id`          | uuid                        | no   |              |
| `membership_id`      | uuid                        | yes  |              |
| `feature`            | character varying(32)       | no   |              |
| `model`              | character varying(64)       | no   |              |
| `status`             | character varying(12)       | no   |              |
| `error`              | character varying(64)       | yes  |              |
| `input_tokens`       | integer                     | no   | 0            |
| `output_tokens`      | integer                     | no   | 0            |
| `cache_read_tokens`  | integer                     | no   | 0            |
| `cache_write_tokens` | integer                     | no   | 0            |
| `credits`            | numeric                     | no   | '0'::numeric |
| `duration_ms`        | integer                     | no   | 0            |
| `created_at`         | timestamp without time zone | no   |              |

Constraints:

- `ai_requests_credits_check: CHECK ((credits >= (0)::numeric))`
- `ai_requests_status_check: CHECK (((status)::text = ANY ((ARRAY['ok'::character varying, 'refused'::character varying, 'error'::character varying])::text[])))`
- `ai_requests_membership_id_tenant_fk: FOREIGN KEY (tenant_id, membership_id) REFERENCES memberships(tenant_id, id) ON DELETE SET NULL (membership_id)`
- `ai_requests_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `ai_requests_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `announcements`

| Column                 | Type                        | Null | Default |
| ---------------------- | --------------------------- | ---- | ------- |
| `id`                   | uuid                        | no   |         |
| `tenant_id`            | uuid                        | no   |         |
| `author_membership_id` | uuid                        | yes  |         |
| `audience`             | character varying(16)       | no   |         |
| `course_id`            | uuid                        | yes  |         |
| `class_group_id`       | uuid                        | yes  |         |
| `include_parents`      | boolean                     | no   | false   |
| `title`                | character varying(200)      | no   |         |
| `body`                 | text                        | no   |         |
| `send_email`           | boolean                     | no   | false   |
| `recipients_count`     | integer                     | no   | 0       |
| `published_at`         | timestamp without time zone | yes  |         |
| `created_at`           | timestamp without time zone | yes  |         |
| `updated_at`           | timestamp without time zone | yes  |         |
| `send_messages`        | boolean                     | no   | false   |

Constraints:

- `announcements_audience_check: CHECK (((audience)::text = ANY ((ARRAY['academy'::character varying, 'students'::character varying, 'parents'::character varying, 'staff'::character varying, 'course'::character varying, 'class'::character varying])::text[])))`
- `announcements_target_check: CHECK (((((audience)::text = 'course'::text) = (course_id IS NOT NULL)) AND (((audience)::text = 'class'::text) = (class_group_id IS NOT NULL))))`
- `announcements_author_membership_id_tenant_fk: FOREIGN KEY (tenant_id, author_membership_id) REFERENCES memberships(tenant_id, id) ON DELETE SET NULL (author_membership_id)`
- `announcements_class_group_id_tenant_fk: FOREIGN KEY (tenant_id, class_group_id) REFERENCES class_groups(tenant_id, id) ON DELETE CASCADE`
- `announcements_course_id_tenant_fk: FOREIGN KEY (tenant_id, course_id) REFERENCES courses(tenant_id, id) ON DELETE CASCADE`
- `announcements_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `announcements_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `assessment_extra_attempts`

| Column                  | Type                        | Null | Default |
| ----------------------- | --------------------------- | ---- | ------- |
| `id`                    | uuid                        | no   |         |
| `tenant_id`             | uuid                        | no   |         |
| `assessment_id`         | uuid                        | no   |         |
| `student_membership_id` | uuid                        | no   |         |
| `granted_by`            | uuid                        | yes  |         |
| `reason`                | character varying(500)      | yes  |         |
| `created_at`            | timestamp without time zone | yes  |         |
| `updated_at`            | timestamp without time zone | yes  |         |

Constraints:

- `assessment_extra_attempts_assessment_id_tenant_fk: FOREIGN KEY (tenant_id, assessment_id) REFERENCES assessments(tenant_id, id) ON DELETE CASCADE`
- `assessment_extra_attempts_granted_by_tenant_fk: FOREIGN KEY (tenant_id, granted_by) REFERENCES memberships(tenant_id, id) ON DELETE SET NULL (granted_by)`
- `assessment_extra_attempts_student_membership_id_tenant_fk: FOREIGN KEY (tenant_id, student_membership_id) REFERENCES memberships(tenant_id, id) ON DELETE CASCADE`
- `assessment_extra_attempts_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `assessment_extra_attempts_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `assessment_questions`

| Column             | Type                        | Null | Default |
| ------------------ | --------------------------- | ---- | ------- |
| `id`               | uuid                        | no   |         |
| `tenant_id`        | uuid                        | no   |         |
| `course_id`        | uuid                        | no   |         |
| `assessment_id`    | uuid                        | no   |         |
| `question_id`      | uuid                        | no   |         |
| `position`         | integer                     | no   | 0       |
| `points`           | numeric                     | yes  |         |
| `created_at`       | timestamp without time zone | yes  |         |
| `updated_at`       | timestamp without time zone | yes  |         |
| `award_full_marks` | boolean                     | no   | false   |

Constraints:

- `assessment_questions_points_check: CHECK (((points IS NULL) OR (points > (0)::numeric)))`
- `assessment_questions_assessment_fk: FOREIGN KEY (tenant_id, course_id, assessment_id) REFERENCES assessments(tenant_id, course_id, id) ON DELETE CASCADE`
- `assessment_questions_question_fk: FOREIGN KEY (tenant_id, course_id, question_id) REFERENCES questions(tenant_id, course_id, id) ON DELETE RESTRICT`
- `assessment_questions_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `assessment_questions_tenant_id_assessment_id_question_id_unique: UNIQUE (tenant_id, assessment_id, question_id)`
- `assessment_questions_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `assessments`

| Column                 | Type                        | Null | Default                        |
| ---------------------- | --------------------------- | ---- | ------------------------------ |
| `id`                   | uuid                        | no   |                                |
| `tenant_id`            | uuid                        | no   |                                |
| `course_id`            | uuid                        | no   |                                |
| `lesson_id`            | uuid                        | yes  |                                |
| `title`                | character varying(200)      | no   |                                |
| `instructions`         | text                        | yes  |                                |
| `type`                 | character varying(16)       | no   | 'quiz'::character varying      |
| `status`               | character varying(16)       | no   | 'draft'::character varying     |
| `time_limit_minutes`   | smallint                    | yes  |                                |
| `attempts_allowed`     | smallint                    | yes  | '1'::smallint                  |
| `shuffle_questions`    | boolean                     | no   | false                          |
| `shuffle_options`      | boolean                     | no   | false                          |
| `pass_percent`         | smallint                    | yes  |                                |
| `opens_at`             | timestamp without time zone | yes  |                                |
| `closes_at`            | timestamp without time zone | yes  |                                |
| `results_release`      | character varying(16)       | no   | 'immediate'::character varying |
| `show_answers`         | boolean                     | no   | false                          |
| `results_published_at` | timestamp without time zone | yes  |                                |
| `created_by`           | uuid                        | yes  |                                |
| `created_at`           | timestamp without time zone | yes  |                                |
| `updated_at`           | timestamp without time zone | yes  |                                |
| `deleted_at`           | timestamp without time zone | yes  |                                |
| `public_code`          | character varying(16)       | yes  |                                |

Constraints:

- `assessments_attempts_check: CHECK (((attempts_allowed IS NULL) OR (attempts_allowed > 0)))`
- `assessments_pass_check: CHECK (((pass_percent IS NULL) OR ((pass_percent >= 0) AND (pass_percent <= 100))))`
- `assessments_placement_no_lesson_check: CHECK ((((type)::text <> 'placement'::text) OR (lesson_id IS NULL)))`
- `assessments_release_check: CHECK (((results_release)::text = ANY ((ARRAY['immediate'::character varying, 'manual'::character varying])::text[])))`
- `assessments_status_check: CHECK (((status)::text = ANY ((ARRAY['draft'::character varying, 'published'::character varying, 'closed'::character varying])::text[])))`
- `assessments_time_check: CHECK (((time_limit_minutes IS NULL) OR (time_limit_minutes > 0)))`
- `assessments_type_check: CHECK (((type)::text = ANY ((ARRAY['quiz'::character varying, 'exam'::character varying, 'assignment'::character varying, 'placement'::character varying])::text[])))`
- `assessments_window_check: CHECK (((opens_at IS NULL) OR (closes_at IS NULL) OR (closes_at > opens_at)))`
- `assessments_course_id_tenant_fk: FOREIGN KEY (tenant_id, course_id) REFERENCES courses(tenant_id, id) ON DELETE CASCADE`
- `assessments_created_by_tenant_fk: FOREIGN KEY (tenant_id, created_by) REFERENCES memberships(tenant_id, id) ON DELETE SET NULL (created_by)`
- `assessments_lesson_same_course_fk: FOREIGN KEY (tenant_id, course_id, lesson_id) REFERENCES lessons(tenant_id, course_id, id) ON DELETE SET NULL (lesson_id)`
- `assessments_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `assessments_tenant_id_course_id_id_unique: UNIQUE (tenant_id, course_id, id)`
- `assessments_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `attempt_answers`

| Column                | Type                        | Null | Default |
| --------------------- | --------------------------- | ---- | ------- |
| `id`                  | uuid                        | no   |         |
| `tenant_id`           | uuid                        | no   |         |
| `attempt_id`          | uuid                        | no   |         |
| `question_id`         | uuid                        | no   |         |
| `selected_option_ids` | jsonb                       | yes  |         |
| `text`                | text                        | yes  |         |
| `file_id`             | uuid                        | yes  |         |
| `points`              | numeric                     | no   |         |
| `auto_score`          | numeric                     | yes  |         |
| `manual_score`        | numeric                     | yes  |         |
| `feedback`            | text                        | yes  |         |
| `graded_by`           | uuid                        | yes  |         |
| `graded_at`           | timestamp without time zone | yes  |         |
| `created_at`          | timestamp without time zone | yes  |         |
| `updated_at`          | timestamp without time zone | yes  |         |

Constraints:

- `attempt_answers_score_check: CHECK ((((auto_score IS NULL) OR ((auto_score >= (0)::numeric) AND (auto_score <= points))) AND ((manual_score IS NULL) OR ((manual_score >= (0)::numeric) AND (manual_score <= points)))))`
- `attempt_answers_attempt_id_tenant_fk: FOREIGN KEY (tenant_id, attempt_id) REFERENCES attempts(tenant_id, id) ON DELETE CASCADE`
- `attempt_answers_file_id_tenant_fk: FOREIGN KEY (tenant_id, file_id) REFERENCES files(tenant_id, id) ON DELETE SET NULL (file_id)`
- `attempt_answers_graded_by_tenant_fk: FOREIGN KEY (tenant_id, graded_by) REFERENCES memberships(tenant_id, id) ON DELETE SET NULL (graded_by)`
- `attempt_answers_question_id_tenant_fk: FOREIGN KEY (tenant_id, question_id) REFERENCES questions(tenant_id, id) ON DELETE RESTRICT`
- `attempt_answers_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `attempt_answers_tenant_id_attempt_id_question_id_unique: UNIQUE (tenant_id, attempt_id, question_id)`
- `attempt_answers_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `attempts`

| Column                  | Type                        | Null | Default                          |
| ----------------------- | --------------------------- | ---- | -------------------------------- |
| `id`                    | uuid                        | no   |                                  |
| `tenant_id`             | uuid                        | no   |                                  |
| `assessment_id`         | uuid                        | no   |                                  |
| `student_membership_id` | uuid                        | no   |                                  |
| `number`                | smallint                    | no   |                                  |
| `status`                | character varying(16)       | no   | 'in_progress'::character varying |
| `started_at`            | timestamp without time zone | no   |                                  |
| `deadline_at`           | timestamp without time zone | yes  |                                  |
| `submitted_at`          | timestamp without time zone | yes  |                                  |
| `auto_submitted`        | boolean                     | no   | false                            |
| `layout`                | jsonb                       | no   |                                  |
| `score`                 | numeric                     | yes  |                                  |
| `max_score`             | numeric                     | no   | '0'::numeric                     |
| `passed`                | boolean                     | yes  |                                  |
| `graded_at`             | timestamp without time zone | yes  |                                  |
| `graded_by`             | uuid                        | yes  |                                  |
| `created_at`            | timestamp without time zone | yes  |                                  |
| `updated_at`            | timestamp without time zone | yes  |                                  |

Constraints:

- `attempts_status_check: CHECK (((status)::text = ANY ((ARRAY['in_progress'::character varying, 'submitted'::character varying, 'graded'::character varying])::text[])))`
- `attempts_assessment_id_tenant_fk: FOREIGN KEY (tenant_id, assessment_id) REFERENCES assessments(tenant_id, id) ON DELETE CASCADE`
- `attempts_graded_by_tenant_fk: FOREIGN KEY (tenant_id, graded_by) REFERENCES memberships(tenant_id, id) ON DELETE SET NULL (graded_by)`
- `attempts_student_membership_id_tenant_fk: FOREIGN KEY (tenant_id, student_membership_id) REFERENCES memberships(tenant_id, id) ON DELETE CASCADE`
- `attempts_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `attempts_tenant_id_assessment_id_student_membership_id_number_u: UNIQUE (tenant_id, assessment_id, student_membership_id, number)`
- `attempts_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `attendance_records`

| Column                  | Type                        | Null | Default                     |
| ----------------------- | --------------------------- | ---- | --------------------------- |
| `id`                    | uuid                        | no   |                             |
| `tenant_id`             | uuid                        | no   |                             |
| `class_session_id`      | uuid                        | no   |                             |
| `student_membership_id` | uuid                        | no   |                             |
| `status`                | character varying(16)       | no   |                             |
| `source`                | character varying(16)       | no   | 'manual'::character varying |
| `note`                  | character varying(300)      | yes  |                             |
| `marked_by`             | uuid                        | yes  |                             |
| `created_at`            | timestamp without time zone | yes  |                             |
| `updated_at`            | timestamp without time zone | yes  |                             |

Constraints:

- `attendance_records_source_check: CHECK (((source)::text = ANY ((ARRAY['manual'::character varying, 'zoom'::character varying])::text[])))`
- `attendance_records_status_check: CHECK (((status)::text = ANY ((ARRAY['present'::character varying, 'late'::character varying, 'absent'::character varying, 'excused'::character varying])::text[])))`
- `attendance_records_class_session_id_tenant_fk: FOREIGN KEY (tenant_id, class_session_id) REFERENCES class_sessions(tenant_id, id) ON DELETE CASCADE`
- `attendance_records_marked_by_tenant_fk: FOREIGN KEY (tenant_id, marked_by) REFERENCES memberships(tenant_id, id) ON DELETE SET NULL (marked_by)`
- `attendance_records_student_membership_id_tenant_fk: FOREIGN KEY (tenant_id, student_membership_id) REFERENCES memberships(tenant_id, id) ON DELETE CASCADE`
- `attendance_records_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `attendance_records_tenant_id_class_session_id_student_membershi: UNIQUE (tenant_id, class_session_id, student_membership_id)`
- `attendance_records_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `audit_logs`

| Column          | Type                     | Null | Default |
| --------------- | ------------------------ | ---- | ------- |
| `id`            | uuid                     | no   |         |
| `tenant_id`     | uuid                     | yes  |         |
| `actor_user_id` | uuid                     | yes  |         |
| `acting_as`     | uuid                     | yes  |         |
| `action`        | character varying(64)    | no   |         |
| `entity_type`   | character varying(64)    | yes  |         |
| `entity_id`     | character varying(64)    | yes  |         |
| `before`        | jsonb                    | yes  |         |
| `after`         | jsonb                    | yes  |         |
| `ip`            | inet                     | yes  |         |
| `user_agent`    | character varying(512)   | yes  |         |
| `request_id`    | character varying(64)    | yes  |         |
| `created_at`    | timestamp with time zone | no   | now()   |

Constraints:

- `audit_logs_tenant_id_fkey: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE RESTRICT`

### `billing_settings`

| Column       | Type                        | Null | Default |
| ------------ | --------------------------- | ---- | ------- |
| `key`        | character varying(48)       | no   |         |
| `value`      | jsonb                       | no   |         |
| `updated_by` | uuid                        | yes  |         |
| `created_at` | timestamp without time zone | yes  |         |
| `updated_at` | timestamp without time zone | yes  |         |

### `branches`

| Column                  | Type                        | Null | Default |
| ----------------------- | --------------------------- | ---- | ------- |
| `id`                    | uuid                        | no   |         |
| `tenant_id`             | uuid                        | no   |         |
| `name`                  | jsonb                       | no   |         |
| `address`               | character varying(255)      | yes  |         |
| `phone`                 | character varying(32)       | yes  |         |
| `manager_membership_id` | uuid                        | yes  |         |
| `created_at`            | timestamp without time zone | yes  |         |
| `updated_at`            | timestamp without time zone | yes  |         |
| `deleted_at`            | timestamp without time zone | yes  |         |

Constraints:

- `branches_manager_membership_id_tenant_fk: FOREIGN KEY (tenant_id, manager_membership_id) REFERENCES memberships(tenant_id, id) ON DELETE SET NULL (manager_membership_id)`
- `branches_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `branches_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `bundle_items`

| Column       | Type                        | Null | Default |
| ------------ | --------------------------- | ---- | ------- |
| `id`         | uuid                        | no   |         |
| `tenant_id`  | uuid                        | no   |         |
| `bundle_id`  | uuid                        | no   |         |
| `course_id`  | uuid                        | no   |         |
| `position`   | integer                     | no   | 0       |
| `created_at` | timestamp without time zone | yes  |         |
| `updated_at` | timestamp without time zone | yes  |         |

Constraints:

- `bundle_items_bundle_id_tenant_fk: FOREIGN KEY (tenant_id, bundle_id) REFERENCES bundles(tenant_id, id) ON DELETE CASCADE`
- `bundle_items_course_id_tenant_fk: FOREIGN KEY (tenant_id, course_id) REFERENCES courses(tenant_id, id) ON DELETE CASCADE`
- `bundle_items_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `bundle_items_tenant_id_bundle_id_course_id_unique: UNIQUE (tenant_id, bundle_id, course_id)`
- `bundle_items_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `bundles`

| Column         | Type                        | Null | Default                    |
| -------------- | --------------------------- | ---- | -------------------------- |
| `id`           | uuid                        | no   |                            |
| `tenant_id`    | uuid                        | no   |                            |
| `slug`         | character varying(120)      | no   |                            |
| `title`        | character varying(200)      | no   |                            |
| `description`  | text                        | yes  |                            |
| `price_minor`  | bigint                      | no   | '0'::bigint                |
| `currency`     | character(3)                | no   | 'EGP'::bpchar              |
| `status`       | character varying(16)       | no   | 'draft'::character varying |
| `access_days`  | smallint                    | yes  |                            |
| `published_at` | timestamp without time zone | yes  |                            |
| `created_at`   | timestamp without time zone | yes  |                            |
| `updated_at`   | timestamp without time zone | yes  |                            |
| `deleted_at`   | timestamp without time zone | yes  |                            |
| `renews`       | boolean                     | no   | false                      |

Constraints:

- `bundles_currency_check: CHECK ((currency ~ '^[A-Z]{3}$'::text))`
- `bundles_renews_period_check: CHECK (((NOT renews) OR (access_days IS NOT NULL)))`
- `bundles_slug_check: CHECK (((slug)::text ~ '^[^\s/?#]+$'::text))`
- `bundles_status_check: CHECK (((status)::text = ANY ((ARRAY['draft'::character varying, 'published'::character varying, 'archived'::character varying])::text[])))`
- `bundles_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `bundles_tenant_id_id_unique: UNIQUE (tenant_id, id)`
- `bundles_tenant_id_slug_unique: UNIQUE (tenant_id, slug)`

### `cache`

| Column       | Type                   | Null | Default |
| ------------ | ---------------------- | ---- | ------- |
| `key`        | character varying(255) | no   |         |
| `value`      | text                   | no   |         |
| `expiration` | bigint                 | no   |         |

### `cache_locks`

| Column       | Type                   | Null | Default |
| ------------ | ---------------------- | ---- | ------- |
| `key`        | character varying(255) | no   |         |
| `owner`      | character varying(255) | no   |         |
| `expiration` | bigint                 | no   |         |

### `certificate_templates`

| Column            | Type                        | Null | Default                 |
| ----------------- | --------------------------- | ---- | ----------------------- |
| `id`              | uuid                        | no   |                         |
| `tenant_id`       | uuid                        | no   |                         |
| `name`            | character varying(120)      | no   |                         |
| `heading`         | character varying(160)      | no   |                         |
| `body`            | text                        | no   |                         |
| `signature_name`  | character varying(120)      | yes  |                         |
| `signature_title` | character varying(120)      | yes  |                         |
| `accent_color`    | character varying(7)        | yes  |                         |
| `locale`          | character varying(5)        | no   | 'ar'::character varying |
| `is_default`      | boolean                     | no   | false                   |
| `created_at`      | timestamp without time zone | yes  |                         |
| `updated_at`      | timestamp without time zone | yes  |                         |

Constraints:

- `certificate_templates_color_check: CHECK (((accent_color IS NULL) OR ((accent_color)::text ~ '^#[0-9a-fA-F]{6}$'::text)))`
- `certificate_templates_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `certificate_templates_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `certificates`

| Column                  | Type                        | Null | Default |
| ----------------------- | --------------------------- | ---- | ------- |
| `id`                    | uuid                        | no   |         |
| `tenant_id`             | uuid                        | no   |         |
| `enrollment_id`         | uuid                        | no   |         |
| `student_membership_id` | uuid                        | no   |         |
| `course_id`             | uuid                        | no   |         |
| `template_id`           | uuid                        | yes  |         |
| `serial`                | character varying(24)       | no   |         |
| `student_name`          | character varying(200)      | no   |         |
| `course_title`          | character varying(200)      | no   |         |
| `issued_at`             | timestamp without time zone | no   |         |
| `issued_by`             | uuid                        | yes  |         |
| `revoked_at`            | timestamp without time zone | yes  |         |
| `revoked_reason`        | character varying(300)      | yes  |         |
| `created_at`            | timestamp without time zone | yes  |         |
| `updated_at`            | timestamp without time zone | yes  |         |

Constraints:

- `certificates_course_id_tenant_fk: FOREIGN KEY (tenant_id, course_id) REFERENCES courses(tenant_id, id) ON DELETE RESTRICT`
- `certificates_enrollment_id_tenant_fk: FOREIGN KEY (tenant_id, enrollment_id) REFERENCES enrollments(tenant_id, id) ON DELETE RESTRICT`
- `certificates_issued_by_tenant_fk: FOREIGN KEY (tenant_id, issued_by) REFERENCES memberships(tenant_id, id) ON DELETE SET NULL (issued_by)`
- `certificates_student_membership_id_tenant_fk: FOREIGN KEY (tenant_id, student_membership_id) REFERENCES memberships(tenant_id, id) ON DELETE CASCADE`
- `certificates_template_id_tenant_fk: FOREIGN KEY (tenant_id, template_id) REFERENCES certificate_templates(tenant_id, id) ON DELETE SET NULL (template_id)`
- `certificates_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `certificates_tenant_id_enrollment_id_unique: UNIQUE (tenant_id, enrollment_id)`
- `certificates_tenant_id_id_unique: UNIQUE (tenant_id, id)`
- `certificates_tenant_id_serial_unique: UNIQUE (tenant_id, serial)`

### `class_group_members`

| Column                  | Type                        | Null | Default |
| ----------------------- | --------------------------- | ---- | ------- |
| `id`                    | uuid                        | no   |         |
| `tenant_id`             | uuid                        | no   |         |
| `class_group_id`        | uuid                        | no   |         |
| `student_membership_id` | uuid                        | no   |         |
| `created_at`            | timestamp without time zone | yes  |         |
| `updated_at`            | timestamp without time zone | yes  |         |

Constraints:

- `class_group_members_class_group_id_tenant_fk: FOREIGN KEY (tenant_id, class_group_id) REFERENCES class_groups(tenant_id, id) ON DELETE CASCADE`
- `class_group_members_student_membership_id_tenant_fk: FOREIGN KEY (tenant_id, student_membership_id) REFERENCES memberships(tenant_id, id) ON DELETE CASCADE`
- `class_group_members_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `class_group_members_tenant_id_class_group_id_student_membership: UNIQUE (tenant_id, class_group_id, student_membership_id)`
- `class_group_members_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `class_groups`

| Column                  | Type                        | Null | Default |
| ----------------------- | --------------------------- | ---- | ------- |
| `id`                    | uuid                        | no   |         |
| `tenant_id`             | uuid                        | no   |         |
| `name`                  | character varying(160)      | no   |         |
| `course_id`             | uuid                        | yes  |         |
| `branch_id`             | uuid                        | yes  |         |
| `teacher_membership_id` | uuid                        | yes  |         |
| `location`              | character varying(200)      | yes  |         |
| `created_at`            | timestamp without time zone | yes  |         |
| `updated_at`            | timestamp without time zone | yes  |         |
| `deleted_at`            | timestamp without time zone | yes  |         |

Constraints:

- `class_groups_branch_id_tenant_fk: FOREIGN KEY (tenant_id, branch_id) REFERENCES branches(tenant_id, id) ON DELETE SET NULL (branch_id)`
- `class_groups_course_id_tenant_fk: FOREIGN KEY (tenant_id, course_id) REFERENCES courses(tenant_id, id) ON DELETE SET NULL (course_id)`
- `class_groups_teacher_membership_id_tenant_fk: FOREIGN KEY (tenant_id, teacher_membership_id) REFERENCES memberships(tenant_id, id) ON DELETE SET NULL (teacher_membership_id)`
- `class_groups_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `class_groups_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `class_sessions`

| Column                  | Type                        | Null | Default                        |
| ----------------------- | --------------------------- | ---- | ------------------------------ |
| `id`                    | uuid                        | no   |                                |
| `tenant_id`             | uuid                        | no   |                                |
| `class_group_id`        | uuid                        | no   |                                |
| `teacher_membership_id` | uuid                        | yes  |                                |
| `title`                 | character varying(200)      | yes  |                                |
| `starts_at`             | timestamp without time zone | no   |                                |
| `ends_at`               | timestamp without time zone | no   |                                |
| `location`              | character varying(200)      | yes  |                                |
| `live_session_id`       | uuid                        | yes  |                                |
| `status`                | character varying(16)       | no   | 'scheduled'::character varying |
| `created_at`            | timestamp without time zone | yes  |                                |
| `updated_at`            | timestamp without time zone | yes  |                                |

Constraints:

- `class_sessions_status_check: CHECK (((status)::text = ANY ((ARRAY['scheduled'::character varying, 'cancelled'::character varying])::text[])))`
- `class_sessions_time_check: CHECK ((ends_at > starts_at))`
- `class_sessions_class_group_id_tenant_fk: FOREIGN KEY (tenant_id, class_group_id) REFERENCES class_groups(tenant_id, id) ON DELETE CASCADE`
- `class_sessions_live_session_id_tenant_fk: FOREIGN KEY (tenant_id, live_session_id) REFERENCES live_sessions(tenant_id, id) ON DELETE SET NULL (live_session_id)`
- `class_sessions_teacher_membership_id_tenant_fk: FOREIGN KEY (tenant_id, teacher_membership_id) REFERENCES memberships(tenant_id, id) ON DELETE SET NULL (teacher_membership_id)`
- `class_sessions_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `class_sessions_tenant_id_class_group_id_id_unique: UNIQUE (tenant_id, class_group_id, id)`
- `class_sessions_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `coupon_redemptions`

| Column           | Type                        | Null | Default           |
| ---------------- | --------------------------- | ---- | ----------------- |
| `id`             | uuid                        | no   |                   |
| `tenant_id`      | uuid                        | no   |                   |
| `coupon_id`      | uuid                        | no   |                   |
| `membership_id`  | uuid                        | no   |                   |
| `order_id`       | uuid                        | yes  |                   |
| `discount_minor` | bigint                      | no   |                   |
| `currency`       | character(3)                | no   |                   |
| `created_at`     | timestamp without time zone | no   | CURRENT_TIMESTAMP |

Constraints:

- `coupon_redemptions_coupon_id_tenant_fk: FOREIGN KEY (tenant_id, coupon_id) REFERENCES coupons(tenant_id, id) ON DELETE CASCADE`
- `coupon_redemptions_membership_id_tenant_fk: FOREIGN KEY (tenant_id, membership_id) REFERENCES memberships(tenant_id, id) ON DELETE CASCADE`
- `coupon_redemptions_order_id_tenant_fk: FOREIGN KEY (tenant_id, order_id) REFERENCES orders(tenant_id, id) ON DELETE SET NULL (order_id)`
- `coupon_redemptions_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `coupon_redemptions_tenant_id_coupon_id_membership_id_unique: UNIQUE (tenant_id, coupon_id, membership_id)`
- `coupon_redemptions_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `coupons`

| Column        | Type                        | Null | Default                  |
| ------------- | --------------------------- | ---- | ------------------------ |
| `id`          | uuid                        | no   |                          |
| `tenant_id`   | uuid                        | no   |                          |
| `code`        | character varying(32)       | no   |                          |
| `description` | character varying(200)      | yes  |                          |
| `kind`        | character varying(8)        | no   |                          |
| `value`       | bigint                      | no   |                          |
| `currency`    | character(3)                | yes  |                          |
| `applies_to`  | character varying(8)        | no   | 'all'::character varying |
| `course_id`   | uuid                        | yes  |                          |
| `bundle_id`   | uuid                        | yes  |                          |
| `max_uses`    | integer                     | yes  |                          |
| `starts_at`   | timestamp without time zone | yes  |                          |
| `ends_at`     | timestamp without time zone | yes  |                          |
| `is_active`   | boolean                     | no   | true                     |
| `created_by`  | uuid                        | yes  |                          |
| `created_at`  | timestamp without time zone | yes  |                          |
| `updated_at`  | timestamp without time zone | yes  |                          |

Constraints:

- `coupons_code_check: CHECK (((code)::text ~ '^[A-Z0-9_-]{3,32}$'::text))`
- `coupons_dates_check: CHECK (((ends_at IS NULL) OR (starts_at IS NULL) OR (ends_at > starts_at)))`
- `coupons_kind_check: CHECK (((((kind)::text = 'percent'::text) AND ((value >= 1) AND (value <= 100)) AND (currency IS NULL)) OR (((kind)::text = 'fixed'::text) AND (value > 0) AND (currency ~ '^[A-Z]{3}$'::text))))`
- `coupons_target_check: CHECK (((((applies_to)::text = 'all'::text) AND (course_id IS NULL) AND (bundle_id IS NULL)) OR (((applies_to)::text = 'course'::text) AND (course_id IS NOT NULL) AND (bundle_id IS NULL)) OR (((applies_to)::text = 'bundle'::text) AND (bundle_id IS NOT NULL) AND (course_id IS NULL))))`
- `coupons_bundle_id_tenant_fk: FOREIGN KEY (tenant_id, bundle_id) REFERENCES bundles(tenant_id, id) ON DELETE CASCADE`
- `coupons_course_id_tenant_fk: FOREIGN KEY (tenant_id, course_id) REFERENCES courses(tenant_id, id) ON DELETE CASCADE`
- `coupons_created_by_tenant_fk: FOREIGN KEY (tenant_id, created_by) REFERENCES memberships(tenant_id, id) ON DELETE SET NULL (created_by)`
- `coupons_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `coupons_tenant_id_code_unique: UNIQUE (tenant_id, code)`
- `coupons_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `course_categories`

| Column       | Type                        | Null | Default |
| ------------ | --------------------------- | ---- | ------- |
| `id`         | uuid                        | no   |         |
| `tenant_id`  | uuid                        | no   |         |
| `parent_id`  | uuid                        | yes  |         |
| `name`       | character varying(120)      | no   |         |
| `slug`       | character varying(80)       | no   |         |
| `sort_order` | integer                     | no   | 0       |
| `created_at` | timestamp without time zone | yes  |         |
| `updated_at` | timestamp without time zone | yes  |         |

Constraints:

- `course_categories_slug_check: CHECK (((slug)::text ~ '^[^\s/?#]+$'::text))`
- `course_categories_parent_id_tenant_fk: FOREIGN KEY (tenant_id, parent_id) REFERENCES course_categories(tenant_id, id) ON DELETE SET NULL (parent_id)`
- `course_categories_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `course_categories_tenant_id_id_unique: UNIQUE (tenant_id, id)`
- `course_categories_tenant_id_slug_unique: UNIQUE (tenant_id, slug)`

### `course_instructors`

| Column                  | Type                        | Null | Default                   |
| ----------------------- | --------------------------- | ---- | ------------------------- |
| `id`                    | uuid                        | no   |                           |
| `tenant_id`             | uuid                        | no   |                           |
| `course_id`             | uuid                        | no   |                           |
| `membership_id`         | uuid                        | no   |                           |
| `role`                  | character varying(16)       | no   | 'lead'::character varying |
| `created_at`            | timestamp without time zone | yes  |                           |
| `updated_at`            | timestamp without time zone | yes  |                           |
| `revenue_share_percent` | numeric                     | yes  |                           |

Constraints:

- `course_instructors_role_check: CHECK (((role)::text = ANY ((ARRAY['lead'::character varying, 'assistant'::character varying])::text[])))`
- `course_instructors_share_check: CHECK (((revenue_share_percent IS NULL) OR ((revenue_share_percent > (0)::numeric) AND (revenue_share_percent <= (100)::numeric))))`
- `course_instructors_course_id_tenant_fk: FOREIGN KEY (tenant_id, course_id) REFERENCES courses(tenant_id, id) ON DELETE CASCADE`
- `course_instructors_membership_id_tenant_fk: FOREIGN KEY (tenant_id, membership_id) REFERENCES memberships(tenant_id, id) ON DELETE CASCADE`
- `course_instructors_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `course_instructors_tenant_id_course_id_membership_id_unique: UNIQUE (tenant_id, course_id, membership_id)`
- `course_instructors_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `course_prerequisites`

| Column               | Type                        | Null | Default |
| -------------------- | --------------------------- | ---- | ------- |
| `id`                 | uuid                        | no   |         |
| `tenant_id`          | uuid                        | no   |         |
| `course_id`          | uuid                        | no   |         |
| `required_course_id` | uuid                        | no   |         |
| `created_at`         | timestamp without time zone | yes  |         |
| `updated_at`         | timestamp without time zone | yes  |         |

Constraints:

- `course_prerequisites_not_self: CHECK ((course_id <> required_course_id))`
- `course_prerequisites_course_id_tenant_fk: FOREIGN KEY (tenant_id, course_id) REFERENCES courses(tenant_id, id) ON DELETE CASCADE`
- `course_prerequisites_required_course_id_tenant_fk: FOREIGN KEY (tenant_id, required_course_id) REFERENCES courses(tenant_id, id) ON DELETE CASCADE`
- `course_prerequisites_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `course_prerequisites_tenant_id_course_id_required_course_id_uni: UNIQUE (tenant_id, course_id, required_course_id)`
- `course_prerequisites_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `course_reviews`

| Column                  | Type                        | Null | Default |
| ----------------------- | --------------------------- | ---- | ------- |
| `id`                    | uuid                        | no   |         |
| `tenant_id`             | uuid                        | no   |         |
| `course_id`             | uuid                        | no   |         |
| `student_membership_id` | uuid                        | no   |         |
| `rating`                | smallint                    | no   |         |
| `body`                  | text                        | yes  |         |
| `hidden_at`             | timestamp without time zone | yes  |         |
| `hidden_by`             | uuid                        | yes  |         |
| `hidden_reason`         | character varying(200)      | yes  |         |
| `created_at`            | timestamp without time zone | yes  |         |
| `updated_at`            | timestamp without time zone | yes  |         |

Constraints:

- `course_reviews_rating_check: CHECK (((rating >= 1) AND (rating <= 5)))`
- `course_reviews_course_id_tenant_fk: FOREIGN KEY (tenant_id, course_id) REFERENCES courses(tenant_id, id) ON DELETE CASCADE`
- `course_reviews_hidden_by_tenant_fk: FOREIGN KEY (tenant_id, hidden_by) REFERENCES memberships(tenant_id, id) ON DELETE SET NULL (hidden_by)`
- `course_reviews_student_membership_id_tenant_fk: FOREIGN KEY (tenant_id, student_membership_id) REFERENCES memberships(tenant_id, id) ON DELETE CASCADE`
- `course_reviews_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `course_reviews_tenant_id_course_id_student_membership_id_unique: UNIQUE (tenant_id, course_id, student_membership_id)`
- `course_reviews_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `course_sections`

| Column       | Type                        | Null | Default |
| ------------ | --------------------------- | ---- | ------- |
| `id`         | uuid                        | no   |         |
| `tenant_id`  | uuid                        | no   |         |
| `course_id`  | uuid                        | no   |         |
| `title`      | character varying(200)      | no   |         |
| `position`   | integer                     | no   | 0       |
| `created_at` | timestamp without time zone | yes  |         |
| `updated_at` | timestamp without time zone | yes  |         |

Constraints:

- `course_sections_course_id_tenant_fk: FOREIGN KEY (tenant_id, course_id) REFERENCES courses(tenant_id, id) ON DELETE CASCADE`
- `course_sections_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `course_sections_tenant_id_course_id_id_unique: UNIQUE (tenant_id, course_id, id)`
- `course_sections_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `courses`

| Column                    | Type                        | Null | Default                     |
| ------------------------- | --------------------------- | ---- | --------------------------- |
| `id`                      | uuid                        | no   |                             |
| `tenant_id`               | uuid                        | no   |                             |
| `slug`                    | character varying(120)      | no   |                             |
| `title`                   | character varying(200)      | no   |                             |
| `subtitle`                | character varying(300)      | yes  |                             |
| `description`             | text                        | yes  |                             |
| `cover_file_id`           | uuid                        | yes  |                             |
| `category_id`             | uuid                        | yes  |                             |
| `subject_id`              | uuid                        | yes  |                             |
| `branch_id`               | uuid                        | yes  |                             |
| `department_id`           | uuid                        | yes  |                             |
| `owner_membership_id`     | uuid                        | yes  |                             |
| `level`                   | character varying(16)       | no   | 'all'::character varying    |
| `language`                | character varying(5)        | no   | 'ar'::character varying     |
| `status`                  | character varying(16)       | no   | 'draft'::character varying  |
| `visibility`              | character varying(16)       | no   | 'public'::character varying |
| `price_minor`             | bigint                      | no   | '0'::bigint                 |
| `currency`                | character(3)                | no   | 'EGP'::bpchar               |
| `sequential`              | boolean                     | no   | false                       |
| `access_days`             | smallint                    | yes  |                             |
| `published_at`            | timestamp without time zone | yes  |                             |
| `created_at`              | timestamp without time zone | yes  |                             |
| `updated_at`              | timestamp without time zone | yes  |                             |
| `deleted_at`              | timestamp without time zone | yes  |                             |
| `certificate_enabled`     | boolean                     | no   | false                       |
| `certificate_template_id` | uuid                        | yes  |                             |
| `compare_price_minor`     | bigint                      | yes  |                             |
| `outcomes`                | jsonb                       | no   | '[]'::jsonb                 |
| `requirements`            | jsonb                       | no   | '[]'::jsonb                 |
| `audience`                | jsonb                       | no   | '[]'::jsonb                 |
| `grade`                   | character varying(80)       | yes  |                             |
| `promo_video_url`         | character varying(300)      | yes  |                             |

Constraints:

- `courses_currency_check: CHECK ((currency ~ '^[A-Z]{3}$'::text))`
- `courses_level_check: CHECK (((level)::text = ANY ((ARRAY['all'::character varying, 'beginner'::character varying, 'intermediate'::character varying, 'advanced'::character varying])::text[])))`
- `courses_slug_check: CHECK (((slug)::text ~ '^[^\s/?#]+$'::text))`
- `courses_status_check: CHECK (((status)::text = ANY ((ARRAY['draft'::character varying, 'published'::character varying, 'archived'::character varying])::text[])))`
- `courses_visibility_check: CHECK (((visibility)::text = ANY ((ARRAY['public'::character varying, 'unlisted'::character varying, 'private'::character varying])::text[])))`
- `courses_branch_id_tenant_fk: FOREIGN KEY (tenant_id, branch_id) REFERENCES branches(tenant_id, id) ON DELETE SET NULL (branch_id)`
- `courses_category_id_tenant_fk: FOREIGN KEY (tenant_id, category_id) REFERENCES course_categories(tenant_id, id) ON DELETE SET NULL (category_id)`
- `courses_certificate_template_id_tenant_fk: FOREIGN KEY (tenant_id, certificate_template_id) REFERENCES certificate_templates(tenant_id, id) ON DELETE SET NULL (certificate_template_id)`
- `courses_cover_file_id_tenant_fk: FOREIGN KEY (tenant_id, cover_file_id) REFERENCES files(tenant_id, id) ON DELETE SET NULL (cover_file_id)`
- `courses_department_id_tenant_fk: FOREIGN KEY (tenant_id, department_id) REFERENCES departments(tenant_id, id) ON DELETE SET NULL (department_id)`
- `courses_owner_membership_id_tenant_fk: FOREIGN KEY (tenant_id, owner_membership_id) REFERENCES memberships(tenant_id, id) ON DELETE SET NULL (owner_membership_id)`
- `courses_subject_id_tenant_fk: FOREIGN KEY (tenant_id, subject_id) REFERENCES subjects(tenant_id, id) ON DELETE SET NULL (subject_id)`
- `courses_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `courses_tenant_id_id_unique: UNIQUE (tenant_id, id)`
- `courses_tenant_id_slug_unique: UNIQUE (tenant_id, slug)`

### `departments`

| Column       | Type                        | Null | Default |
| ------------ | --------------------------- | ---- | ------- |
| `id`         | uuid                        | no   |         |
| `tenant_id`  | uuid                        | no   |         |
| `branch_id`  | uuid                        | no   |         |
| `name`       | jsonb                       | no   |         |
| `created_at` | timestamp without time zone | yes  |         |
| `updated_at` | timestamp without time zone | yes  |         |
| `deleted_at` | timestamp without time zone | yes  |         |

Constraints:

- `departments_branch_id_tenant_fk: FOREIGN KEY (tenant_id, branch_id) REFERENCES branches(tenant_id, id) ON DELETE CASCADE`
- `departments_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `departments_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `enrollments`

| Column                  | Type                        | Null | Default                     |
| ----------------------- | --------------------------- | ---- | --------------------------- |
| `id`                    | uuid                        | no   |                             |
| `tenant_id`             | uuid                        | no   |                             |
| `student_membership_id` | uuid                        | no   |                             |
| `course_id`             | uuid                        | no   |                             |
| `source`                | character varying(16)       | no   |                             |
| `order_id`              | uuid                        | yes  |                             |
| `enrolled_by`           | uuid                        | yes  |                             |
| `status`                | character varying(16)       | no   | 'active'::character varying |
| `starts_at`             | timestamp without time zone | no   |                             |
| `expires_at`            | timestamp without time zone | yes  |                             |
| `completed_at`          | timestamp without time zone | yes  |                             |
| `progress_percent`      | smallint                    | no   | '0'::smallint               |
| `last_lesson_id`        | uuid                        | yes  |                             |
| `last_activity_at`      | timestamp without time zone | yes  |                             |
| `created_at`            | timestamp without time zone | yes  |                             |
| `updated_at`            | timestamp without time zone | yes  |                             |
| `bundle_id`             | uuid                        | yes  |                             |
| `renewal_reminded_at`   | timestamp without time zone | yes  |                             |

Constraints:

- `enrollments_progress_check: CHECK (((progress_percent >= 0) AND (progress_percent <= 100)))`
- `enrollments_source_check: CHECK (((source)::text = ANY ((ARRAY['manual'::character varying, 'free'::character varying, 'order'::character varying, 'coupon'::character varying])::text[])))`
- `enrollments_status_check: CHECK (((status)::text = ANY ((ARRAY['active'::character varying, 'completed'::character varying, 'expired'::character varying, 'revoked'::character varying])::text[])))`
- `enrollments_bundle_id_tenant_fk: FOREIGN KEY (tenant_id, bundle_id) REFERENCES bundles(tenant_id, id) ON DELETE SET NULL (bundle_id)`
- `enrollments_course_id_tenant_fk: FOREIGN KEY (tenant_id, course_id) REFERENCES courses(tenant_id, id) ON DELETE RESTRICT`
- `enrollments_enrolled_by_tenant_fk: FOREIGN KEY (tenant_id, enrolled_by) REFERENCES memberships(tenant_id, id) ON DELETE SET NULL (enrolled_by)`
- `enrollments_last_lesson_id_tenant_fk: FOREIGN KEY (tenant_id, last_lesson_id) REFERENCES lessons(tenant_id, id) ON DELETE SET NULL (last_lesson_id)`
- `enrollments_order_id_tenant_fk: FOREIGN KEY (tenant_id, order_id) REFERENCES orders(tenant_id, id) ON DELETE SET NULL (order_id)`
- `enrollments_student_membership_id_tenant_fk: FOREIGN KEY (tenant_id, student_membership_id) REFERENCES memberships(tenant_id, id) ON DELETE CASCADE`
- `enrollments_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `enrollments_tenant_id_id_unique: UNIQUE (tenant_id, id)`
- `enrollments_tenant_id_student_membership_id_course_id_unique: UNIQUE (tenant_id, student_membership_id, course_id)`

### `failed_jobs`

| Column       | Type                        | Null | Default                                 |
| ------------ | --------------------------- | ---- | --------------------------------------- |
| `id`         | bigint                      | no   | nextval('failed_jobs_id_seq'::regclass) |
| `uuid`       | character varying(255)      | no   |                                         |
| `connection` | character varying(255)      | no   |                                         |
| `queue`      | character varying(255)      | no   |                                         |
| `payload`    | text                        | no   |                                         |
| `exception`  | text                        | no   |                                         |
| `failed_at`  | timestamp without time zone | no   | CURRENT_TIMESTAMP                       |

Constraints:

- `failed_jobs_uuid_unique: UNIQUE (uuid)`

### `files`

| Column          | Type                        | Null | Default |
| --------------- | --------------------------- | ---- | ------- |
| `id`            | uuid                        | no   |         |
| `tenant_id`     | uuid                        | no   |         |
| `disk`          | character varying(32)       | no   |         |
| `storage_key`   | character varying(512)      | no   |         |
| `purpose`       | character varying(32)       | no   |         |
| `original_name` | character varying(255)      | yes  |         |
| `mime`          | character varying(127)      | no   |         |
| `size_bytes`    | bigint                      | no   |         |
| `uploaded_by`   | uuid                        | yes  |         |
| `created_at`    | timestamp without time zone | yes  |         |
| `updated_at`    | timestamp without time zone | yes  |         |

Constraints:

- `files_purpose_check: CHECK (((purpose)::text = ANY ((ARRAY['logo'::character varying, 'favicon'::character varying, 'page_image'::character varying, 'course_cover'::character varying, 'lesson_file'::character varying, 'lesson_resource'::character varying, 'teacher_photo'::character varying, 'answer_file'::character varying, 'payment_receipt'::character varying, 'library_cover'::character varying, 'library_file'::character varying])::text[])))`
- `files_storage_key_no_traversal: CHECK ((((storage_key)::text !~~ '%..%'::text) AND ((storage_key)::text !~~ '%\\%'::text) AND ((storage_key)::text !~~ '%//%'::text)))`
- `files_storage_key_prefix: CHECK (((storage_key)::text ~~ (('tenants/'::text \|\| (tenant_id)::text) \|\| '/%'::text)))`
- `files_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `files_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `guardian_invites`

| Column                  | Type                        | Null | Default |
| ----------------------- | --------------------------- | ---- | ------- |
| `id`                    | uuid                        | no   |         |
| `tenant_id`             | uuid                        | no   |         |
| `student_membership_id` | uuid                        | no   |         |
| `code_hash`             | character(64)               | no   |         |
| `expires_at`            | timestamp without time zone | no   |         |
| `used_at`               | timestamp without time zone | yes  |         |
| `used_by`               | uuid                        | yes  |         |
| `created_at`            | timestamp without time zone | yes  |         |
| `updated_at`            | timestamp without time zone | yes  |         |

Constraints:

- `guardian_invites_student_membership_id_tenant_fk: FOREIGN KEY (tenant_id, student_membership_id) REFERENCES memberships(tenant_id, id) ON DELETE CASCADE`
- `guardian_invites_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `guardian_invites_used_by_tenant_fk: FOREIGN KEY (tenant_id, used_by) REFERENCES memberships(tenant_id, id) ON DELETE SET NULL (used_by)`
- `guardian_invites_tenant_id_code_hash_unique: UNIQUE (tenant_id, code_hash)`
- `guardian_invites_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `guardian_links`

| Column                  | Type                        | Null | Default |
| ----------------------- | --------------------------- | ---- | ------- |
| `id`                    | uuid                        | no   |         |
| `tenant_id`             | uuid                        | no   |         |
| `parent_membership_id`  | uuid                        | no   |         |
| `student_membership_id` | uuid                        | no   |         |
| `relationship`          | character varying(32)       | yes  |         |
| `verified_at`           | timestamp without time zone | yes  |         |
| `created_at`            | timestamp without time zone | yes  |         |
| `updated_at`            | timestamp without time zone | yes  |         |

Constraints:

- `guardian_links_parent_membership_id_tenant_fk: FOREIGN KEY (tenant_id, parent_membership_id) REFERENCES memberships(tenant_id, id) ON DELETE CASCADE`
- `guardian_links_student_membership_id_tenant_fk: FOREIGN KEY (tenant_id, student_membership_id) REFERENCES memberships(tenant_id, id) ON DELETE CASCADE`
- `guardian_links_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `guardian_links_tenant_id_parent_membership_id_student_membershi: UNIQUE (tenant_id, parent_membership_id, student_membership_id)`

### `help_request_messages`

| Column                 | Type                        | Null | Default |
| ---------------------- | --------------------------- | ---- | ------- |
| `id`                   | uuid                        | no   |         |
| `tenant_id`            | uuid                        | no   |         |
| `help_request_id`      | uuid                        | no   |         |
| `author_membership_id` | uuid                        | yes  |         |
| `by_staff`             | boolean                     | no   | false   |
| `internal`             | boolean                     | no   | false   |
| `body`                 | text                        | no   |         |
| `created_at`           | timestamp without time zone | yes  |         |
| `updated_at`           | timestamp without time zone | yes  |         |

Constraints:

- `help_request_messages_internal_check: CHECK (((NOT internal) OR by_staff))`
- `help_request_messages_author_membership_id_tenant_fk: FOREIGN KEY (tenant_id, author_membership_id) REFERENCES memberships(tenant_id, id) ON DELETE SET NULL (author_membership_id)`
- `help_request_messages_help_request_id_tenant_fk: FOREIGN KEY (tenant_id, help_request_id) REFERENCES help_requests(tenant_id, id) ON DELETE CASCADE`
- `help_request_messages_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `help_request_messages_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `help_requests`

| Column            | Type                        | Null | Default                   |
| ----------------- | --------------------------- | ---- | ------------------------- |
| `id`              | uuid                        | no   |                           |
| `tenant_id`       | uuid                        | no   |                           |
| `reference`       | character varying(12)       | no   |                           |
| `membership_id`   | uuid                        | yes  |                           |
| `name`            | character varying(120)      | no   |                           |
| `email`           | character varying(254)      | no   |                           |
| `phone`           | character varying(40)       | yes  |                           |
| `category`        | character varying(20)       | no   |                           |
| `subject`         | character varying(200)      | no   |                           |
| `status`          | character varying(12)       | no   | 'open'::character varying |
| `assigned_to`     | uuid                        | yes  |                           |
| `token_hashes`    | character varying(330)      | no   |                           |
| `last_message_at` | timestamp without time zone | no   |                           |
| `closed_at`       | timestamp without time zone | yes  |                           |
| `created_at`      | timestamp without time zone | yes  |                           |
| `updated_at`      | timestamp without time zone | yes  |                           |

Constraints:

- `help_requests_category_check: CHECK (((category)::text = ANY ((ARRAY['enrollment'::character varying, 'payment'::character varying, 'technical'::character varying, 'other'::character varying])::text[])))`
- `help_requests_status_check: CHECK (((status)::text = ANY ((ARRAY['open'::character varying, 'answered'::character varying, 'closed'::character varying])::text[])))`
- `help_requests_assigned_to_tenant_fk: FOREIGN KEY (tenant_id, assigned_to) REFERENCES memberships(tenant_id, id) ON DELETE SET NULL (assigned_to)`
- `help_requests_membership_id_tenant_fk: FOREIGN KEY (tenant_id, membership_id) REFERENCES memberships(tenant_id, id) ON DELETE SET NULL (membership_id)`
- `help_requests_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `help_requests_tenant_id_id_unique: UNIQUE (tenant_id, id)`
- `help_requests_tenant_id_reference_unique: UNIQUE (tenant_id, reference)`

### `integration_accounts`

| Column                   | Type                        | Null | Default                      |
| ------------------------ | --------------------------- | ---- | ---------------------------- |
| `id`                     | uuid                        | no   |                              |
| `tenant_id`              | uuid                        | no   |                              |
| `provider`               | character varying(16)       | no   |                              |
| `status`                 | character varying(16)       | no   | 'pending'::character varying |
| `credentials_enc`        | text                        | no   |                              |
| `webhook_secret_enc`     | text                        | yes  |                              |
| `external_account_email` | character varying(255)      | yes  |                              |
| `last_error`             | character varying(500)      | yes  |                              |
| `verified_at`            | timestamp without time zone | yes  |                              |
| `connected_by`           | uuid                        | yes  |                              |
| `created_at`             | timestamp without time zone | yes  |                              |
| `updated_at`             | timestamp without time zone | yes  |                              |
| `settings`               | jsonb                       | no   | '{}'::jsonb                  |
| `is_enabled`             | boolean                     | no   | true                         |

Constraints:

- `integration_accounts_provider_check: CHECK (((provider)::text = ANY ((ARRAY['zoom'::character varying, 'twilio'::character varying, 'whatsapp'::character varying, 'cequens'::character varying, 'smsmisr'::character varying])::text[])))`
- `integration_accounts_status_check: CHECK (((status)::text = ANY ((ARRAY['pending'::character varying, 'active'::character varying, 'failed'::character varying])::text[])))`
- `integration_accounts_connected_by_tenant_fk: FOREIGN KEY (tenant_id, connected_by) REFERENCES memberships(tenant_id, id) ON DELETE SET NULL (connected_by)`
- `integration_accounts_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `integration_accounts_tenant_id_id_unique: UNIQUE (tenant_id, id)`
- `integration_accounts_tenant_id_provider_unique: UNIQUE (tenant_id, provider)`

### `job_batches`

| Column           | Type                   | Null | Default |
| ---------------- | ---------------------- | ---- | ------- |
| `id`             | character varying(255) | no   |         |
| `name`           | character varying(255) | no   |         |
| `total_jobs`     | integer                | no   |         |
| `pending_jobs`   | integer                | no   |         |
| `failed_jobs`    | integer                | no   |         |
| `failed_job_ids` | text                   | no   |         |
| `options`        | text                   | yes  |         |
| `cancelled_at`   | integer                | yes  |         |
| `created_at`     | integer                | no   |         |
| `finished_at`    | integer                | yes  |         |

### `jobs`

| Column         | Type                   | Null | Default                          |
| -------------- | ---------------------- | ---- | -------------------------------- |
| `id`           | bigint                 | no   | nextval('jobs_id_seq'::regclass) |
| `queue`        | character varying(255) | no   |                                  |
| `payload`      | text                   | no   |                                  |
| `attempts`     | smallint               | no   |                                  |
| `reserved_at`  | integer                | yes  |                                  |
| `available_at` | integer                | no   |                                  |
| `created_at`   | integer                | no   |                                  |

### `lesson_answers`

| Column                 | Type                        | Null | Default |
| ---------------------- | --------------------------- | ---- | ------- |
| `id`                   | uuid                        | no   |         |
| `tenant_id`            | uuid                        | no   |         |
| `question_id`          | uuid                        | no   |         |
| `author_membership_id` | uuid                        | no   |         |
| `body`                 | text                        | no   |         |
| `by_staff`             | boolean                     | no   | false   |
| `created_at`           | timestamp without time zone | yes  |         |
| `updated_at`           | timestamp without time zone | yes  |         |

Constraints:

- `lesson_answers_author_membership_id_tenant_fk: FOREIGN KEY (tenant_id, author_membership_id) REFERENCES memberships(tenant_id, id) ON DELETE CASCADE`
- `lesson_answers_question_id_tenant_fk: FOREIGN KEY (tenant_id, question_id) REFERENCES lesson_questions(tenant_id, id) ON DELETE CASCADE`
- `lesson_answers_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `lesson_answers_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `lesson_progress`

| Column            | Type                        | Null | Default                      |
| ----------------- | --------------------------- | ---- | ---------------------------- |
| `id`              | uuid                        | no   |                              |
| `tenant_id`       | uuid                        | no   |                              |
| `enrollment_id`   | uuid                        | no   |                              |
| `lesson_id`       | uuid                        | no   |                              |
| `status`          | character varying(16)       | no   | 'started'::character varying |
| `seconds_watched` | integer                     | no   | 0                            |
| `completed_at`    | timestamp without time zone | yes  |                              |
| `created_at`      | timestamp without time zone | yes  |                              |
| `updated_at`      | timestamp without time zone | yes  |                              |

Constraints:

- `lesson_progress_status_check: CHECK (((status)::text = ANY ((ARRAY['started'::character varying, 'completed'::character varying])::text[])))`
- `lesson_progress_enrollment_id_tenant_fk: FOREIGN KEY (tenant_id, enrollment_id) REFERENCES enrollments(tenant_id, id) ON DELETE CASCADE`
- `lesson_progress_lesson_id_tenant_fk: FOREIGN KEY (tenant_id, lesson_id) REFERENCES lessons(tenant_id, id) ON DELETE CASCADE`
- `lesson_progress_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `lesson_progress_tenant_id_enrollment_id_lesson_id_unique: UNIQUE (tenant_id, enrollment_id, lesson_id)`
- `lesson_progress_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `lesson_questions`

| Column                 | Type                        | Null | Default |
| ---------------------- | --------------------------- | ---- | ------- |
| `id`                   | uuid                        | no   |         |
| `tenant_id`            | uuid                        | no   |         |
| `course_id`            | uuid                        | no   |         |
| `lesson_id`            | uuid                        | no   |         |
| `author_membership_id` | uuid                        | no   |         |
| `body`                 | text                        | no   |         |
| `answered_at`          | timestamp without time zone | yes  |         |
| `hidden_at`            | timestamp without time zone | yes  |         |
| `hidden_by`            | uuid                        | yes  |         |
| `created_at`           | timestamp without time zone | yes  |         |
| `updated_at`           | timestamp without time zone | yes  |         |

Constraints:

- `lesson_questions_author_membership_id_tenant_fk: FOREIGN KEY (tenant_id, author_membership_id) REFERENCES memberships(tenant_id, id) ON DELETE CASCADE`
- `lesson_questions_course_id_tenant_fk: FOREIGN KEY (tenant_id, course_id) REFERENCES courses(tenant_id, id) ON DELETE CASCADE`
- `lesson_questions_hidden_by_tenant_fk: FOREIGN KEY (tenant_id, hidden_by) REFERENCES memberships(tenant_id, id) ON DELETE SET NULL (hidden_by)`
- `lesson_questions_lesson_id_tenant_fk: FOREIGN KEY (tenant_id, lesson_id) REFERENCES lessons(tenant_id, id) ON DELETE CASCADE`
- `lesson_questions_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `lesson_questions_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `lesson_resources`

| Column       | Type                        | Null | Default |
| ------------ | --------------------------- | ---- | ------- |
| `id`         | uuid                        | no   |         |
| `tenant_id`  | uuid                        | no   |         |
| `lesson_id`  | uuid                        | no   |         |
| `file_id`    | uuid                        | no   |         |
| `title`      | character varying(200)      | no   |         |
| `created_at` | timestamp without time zone | yes  |         |
| `updated_at` | timestamp without time zone | yes  |         |

Constraints:

- `lesson_resources_file_id_tenant_fk: FOREIGN KEY (tenant_id, file_id) REFERENCES files(tenant_id, id) ON DELETE CASCADE`
- `lesson_resources_lesson_id_tenant_fk: FOREIGN KEY (tenant_id, lesson_id) REFERENCES lessons(tenant_id, id) ON DELETE CASCADE`
- `lesson_resources_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `lesson_resources_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `lessons`

| Column                    | Type                        | Null | Default                    |
| ------------------------- | --------------------------- | ---- | -------------------------- |
| `id`                      | uuid                        | no   |                            |
| `tenant_id`               | uuid                        | no   |                            |
| `course_id`               | uuid                        | no   |                            |
| `section_id`              | uuid                        | no   |                            |
| `title`                   | character varying(200)      | no   |                            |
| `type`                    | character varying(16)       | no   |                            |
| `body`                    | text                        | yes  |                            |
| `media_asset_id`          | uuid                        | yes  |                            |
| `file_id`                 | uuid                        | yes  |                            |
| `position`                | integer                     | no   | 0                          |
| `is_preview`              | boolean                     | no   | false                      |
| `drip_after_days`         | smallint                    | yes  |                            |
| `duration_seconds`        | integer                     | yes  |                            |
| `status`                  | character varying(16)       | no   | 'draft'::character varying |
| `created_at`              | timestamp without time zone | yes  |                            |
| `updated_at`              | timestamp without time zone | yes  |                            |
| `embed_url`               | character varying(500)      | yes  |                            |
| `transcript`              | text                        | yes  |                            |
| `transcript_status`       | character varying(12)       | yes  |                            |
| `transcript_language`     | character(2)                | yes  |                            |
| `transcript_requested_at` | timestamp without time zone | yes  |                            |
| `summary`                 | text                        | yes  |                            |
| `summary_published`       | boolean                     | no   | false                      |
| `summary_updated_at`      | timestamp without time zone | yes  |                            |

Constraints:

- `lessons_status_check: CHECK (((status)::text = ANY ((ARRAY['draft'::character varying, 'published'::character varying])::text[])))`
- `lessons_transcript_status_check: CHECK (((transcript_status IS NULL) OR ((transcript_status)::text = ANY ((ARRAY['requested'::character varying, 'ready'::character varying, 'failed'::character varying])::text[]))))`
- `lessons_type_check: CHECK (((type)::text = ANY ((ARRAY['video'::character varying, 'text'::character varying, 'file'::character varying, 'live'::character varying, 'quiz'::character varying, 'embed'::character varying])::text[])))`
- `lessons_course_id_tenant_fk: FOREIGN KEY (tenant_id, course_id) REFERENCES courses(tenant_id, id) ON DELETE CASCADE`
- `lessons_file_id_tenant_fk: FOREIGN KEY (tenant_id, file_id) REFERENCES files(tenant_id, id) ON DELETE SET NULL (file_id)`
- `lessons_media_asset_id_tenant_fk: FOREIGN KEY (tenant_id, media_asset_id) REFERENCES media_assets(tenant_id, id) ON DELETE SET NULL (media_asset_id)`
- `lessons_section_same_course_fk: FOREIGN KEY (tenant_id, course_id, section_id) REFERENCES course_sections(tenant_id, course_id, id) ON DELETE CASCADE`
- `lessons_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `lessons_tenant_id_course_id_id_unique: UNIQUE (tenant_id, course_id, id)`
- `lessons_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `library_files`

| Column       | Type                        | Null | Default |
| ------------ | --------------------------- | ---- | ------- |
| `id`         | uuid                        | no   |         |
| `tenant_id`  | uuid                        | no   |         |
| `post_id`    | uuid                        | no   |         |
| `file_id`    | uuid                        | no   |         |
| `title`      | character varying(200)      | no   |         |
| `position`   | integer                     | no   | 0       |
| `downloads`  | integer                     | no   | 0       |
| `created_at` | timestamp without time zone | yes  |         |
| `updated_at` | timestamp without time zone | yes  |         |

Constraints:

- `library_files_file_id_tenant_fk: FOREIGN KEY (tenant_id, file_id) REFERENCES files(tenant_id, id) ON DELETE CASCADE`
- `library_files_post_id_tenant_fk: FOREIGN KEY (tenant_id, post_id) REFERENCES library_posts(tenant_id, id) ON DELETE CASCADE`
- `library_files_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `library_files_tenant_id_file_id_unique: UNIQUE (tenant_id, file_id)`
- `library_files_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `library_posts`

| Column                 | Type                        | Null | Default                       |
| ---------------------- | --------------------------- | ---- | ----------------------------- |
| `id`                   | uuid                        | no   |                               |
| `tenant_id`            | uuid                        | no   |                               |
| `kind`                 | character varying(10)       | no   | 'article'::character varying  |
| `slug`                 | character varying(120)      | no   |                               |
| `title`                | character varying(200)      | no   |                               |
| `excerpt`              | character varying(400)      | yes  |                               |
| `body`                 | text                        | yes  |                               |
| `category`             | character varying(60)       | yes  |                               |
| `cover_file_id`        | uuid                        | yes  |                               |
| `files_for`            | character varying(10)       | no   | 'everyone'::character varying |
| `status`               | character varying(10)       | no   | 'draft'::character varying    |
| `published_at`         | timestamp without time zone | yes  |                               |
| `author_membership_id` | uuid                        | yes  |                               |
| `created_at`           | timestamp without time zone | yes  |                               |
| `updated_at`           | timestamp without time zone | yes  |                               |

Constraints:

- `library_posts_files_for_check: CHECK (((files_for)::text = ANY ((ARRAY['everyone'::character varying, 'members'::character varying])::text[])))`
- `library_posts_kind_check: CHECK (((kind)::text = ANY ((ARRAY['article'::character varying, 'resource'::character varying])::text[])))`
- `library_posts_status_check: CHECK (((status)::text = ANY ((ARRAY['draft'::character varying, 'published'::character varying])::text[])))`
- `library_posts_author_membership_id_tenant_fk: FOREIGN KEY (tenant_id, author_membership_id) REFERENCES memberships(tenant_id, id) ON DELETE SET NULL (author_membership_id)`
- `library_posts_cover_file_id_tenant_fk: FOREIGN KEY (tenant_id, cover_file_id) REFERENCES files(tenant_id, id) ON DELETE SET NULL (cover_file_id)`
- `library_posts_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `library_posts_tenant_id_id_unique: UNIQUE (tenant_id, id)`
- `library_posts_tenant_id_slug_unique: UNIQUE (tenant_id, slug)`

### `live_session_attendees`

| Column            | Type                        | Null | Default     |
| ----------------- | --------------------------- | ---- | ----------- |
| `id`              | uuid                        | no   |             |
| `tenant_id`       | uuid                        | no   |             |
| `live_session_id` | uuid                        | no   |             |
| `membership_id`   | uuid                        | yes  |             |
| `participant_key` | character varying(255)      | no   |             |
| `display_name`    | character varying(200)      | yes  |             |
| `first_joined_at` | timestamp without time zone | yes  |             |
| `last_left_at`    | timestamp without time zone | yes  |             |
| `segments`        | jsonb                       | no   | '{}'::jsonb |
| `minutes`         | integer                     | no   | 0           |
| `clicked_join_at` | timestamp without time zone | yes  |             |
| `created_at`      | timestamp without time zone | yes  |             |
| `updated_at`      | timestamp without time zone | yes  |             |

Constraints:

- `live_session_attendees_live_session_id_tenant_fk: FOREIGN KEY (tenant_id, live_session_id) REFERENCES live_sessions(tenant_id, id) ON DELETE CASCADE`
- `live_session_attendees_membership_id_tenant_fk: FOREIGN KEY (tenant_id, membership_id) REFERENCES memberships(tenant_id, id) ON DELETE SET NULL (membership_id)`
- `live_session_attendees_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `live_session_attendees_tenant_id_id_unique: UNIQUE (tenant_id, id)`
- `live_session_attendees_tenant_id_live_session_id_participant_ke: UNIQUE (tenant_id, live_session_id, participant_key)`

### `live_sessions`

| Column                   | Type                        | Null | Default                        |
| ------------------------ | --------------------------- | ---- | ------------------------------ |
| `id`                     | uuid                        | no   |                                |
| `tenant_id`              | uuid                        | no   |                                |
| `title`                  | character varying(200)      | no   |                                |
| `description`            | text                        | yes  |                                |
| `course_id`              | uuid                        | yes  |                                |
| `class_group_id`         | uuid                        | yes  |                                |
| `class_session_id`       | uuid                        | yes  |                                |
| `host_membership_id`     | uuid                        | yes  |                                |
| `starts_at`              | timestamp without time zone | no   |                                |
| `duration_minutes`       | smallint                    | no   |                                |
| `provider`               | character varying(16)       | no   |                                |
| `provider_meeting_id`    | character varying(64)       | yes  |                                |
| `join_url`               | text                        | yes  |                                |
| `passcode_enc`           | text                        | yes  |                                |
| `status`                 | character varying(16)       | no   | 'scheduled'::character varying |
| `started_at`             | timestamp without time zone | yes  |                                |
| `ended_at`               | timestamp without time zone | yes  |                                |
| `recording_url`          | text                        | yes  |                                |
| `recording_passcode_enc` | text                        | yes  |                                |
| `recording_ready_at`     | timestamp without time zone | yes  |                                |
| `reminder_sent_at`       | timestamp without time zone | yes  |                                |
| `created_by`             | uuid                        | yes  |                                |
| `created_at`             | timestamp without time zone | yes  |                                |
| `updated_at`             | timestamp without time zone | yes  |                                |

Constraints:

- `live_sessions_audience_check: CHECK (((course_id IS NOT NULL) OR (class_group_id IS NOT NULL)))`
- `live_sessions_duration_check: CHECK (((duration_minutes >= 5) AND (duration_minutes <= 600)))`
- `live_sessions_provider_check: CHECK (((provider)::text = ANY ((ARRAY['zoom'::character varying, 'link'::character varying])::text[])))`
- `live_sessions_status_check: CHECK (((status)::text = ANY ((ARRAY['scheduled'::character varying, 'live'::character varying, 'ended'::character varying, 'cancelled'::character varying])::text[])))`
- `live_sessions_class_group_id_tenant_fk: FOREIGN KEY (tenant_id, class_group_id) REFERENCES class_groups(tenant_id, id) ON DELETE CASCADE`
- `live_sessions_class_session_fk: FOREIGN KEY (tenant_id, class_group_id, class_session_id) REFERENCES class_sessions(tenant_id, class_group_id, id) ON DELETE SET NULL (class_session_id)`
- `live_sessions_course_id_tenant_fk: FOREIGN KEY (tenant_id, course_id) REFERENCES courses(tenant_id, id) ON DELETE CASCADE`
- `live_sessions_created_by_tenant_fk: FOREIGN KEY (tenant_id, created_by) REFERENCES memberships(tenant_id, id) ON DELETE SET NULL (created_by)`
- `live_sessions_host_membership_id_tenant_fk: FOREIGN KEY (tenant_id, host_membership_id) REFERENCES memberships(tenant_id, id) ON DELETE SET NULL (host_membership_id)`
- `live_sessions_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `live_sessions_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `marketing_links`

| Column         | Type                        | Null | Default                   |
| -------------- | --------------------------- | ---- | ------------------------- |
| `id`           | uuid                        | no   |                           |
| `tenant_id`    | uuid                        | no   |                           |
| `slug`         | character varying(40)       | no   |                           |
| `name`         | character varying(120)      | no   |                           |
| `target`       | character varying(8)        | no   | 'home'::character varying |
| `course_id`    | uuid                        | yes  |                           |
| `bundle_id`    | uuid                        | yes  |                           |
| `utm_source`   | character varying(60)       | yes  |                           |
| `utm_medium`   | character varying(60)       | yes  |                           |
| `utm_campaign` | character varying(60)       | yes  |                           |
| `clicks`       | bigint                      | no   | '0'::bigint               |
| `is_active`    | boolean                     | no   | true                      |
| `created_by`   | uuid                        | yes  |                           |
| `created_at`   | timestamp without time zone | yes  |                           |
| `updated_at`   | timestamp without time zone | yes  |                           |

Constraints:

- `marketing_links_slug_check: CHECK (((slug)::text ~ '^[a-z0-9][a-z0-9-]{1,39}$'::text))`
- `marketing_links_target_check: CHECK (((((target)::text = 'home'::text) AND (course_id IS NULL) AND (bundle_id IS NULL)) OR (((target)::text = 'course'::text) AND (course_id IS NOT NULL) AND (bundle_id IS NULL)) OR (((target)::text = 'bundle'::text) AND (bundle_id IS NOT NULL) AND (course_id IS NULL))))`
- `marketing_links_bundle_id_tenant_fk: FOREIGN KEY (tenant_id, bundle_id) REFERENCES bundles(tenant_id, id) ON DELETE CASCADE`
- `marketing_links_course_id_tenant_fk: FOREIGN KEY (tenant_id, course_id) REFERENCES courses(tenant_id, id) ON DELETE CASCADE`
- `marketing_links_created_by_tenant_fk: FOREIGN KEY (tenant_id, created_by) REFERENCES memberships(tenant_id, id) ON DELETE SET NULL (created_by)`
- `marketing_links_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `marketing_links_tenant_id_id_unique: UNIQUE (tenant_id, id)`
- `marketing_links_tenant_id_slug_unique: UNIQUE (tenant_id, slug)`

### `media_assets`

| Column                | Type                        | Null | Default                        |
| --------------------- | --------------------------- | ---- | ------------------------------ |
| `id`                  | uuid                        | no   |                                |
| `tenant_id`           | uuid                        | no   |                                |
| `kind`                | character varying(16)       | no   | 'video'::character varying     |
| `provider`            | character varying(16)       | no   |                                |
| `provider_library_id` | character varying(64)       | yes  |                                |
| `provider_asset_id`   | character varying(64)       | no   |                                |
| `title`               | character varying(200)      | no   |                                |
| `status`              | character varying(16)       | no   | 'uploading'::character varying |
| `duration_seconds`    | integer                     | yes  |                                |
| `size_bytes`          | bigint                      | yes  |                                |
| `uploaded_by`         | uuid                        | yes  |                                |
| `status_changed_at`   | timestamp without time zone | yes  |                                |
| `created_at`          | timestamp without time zone | yes  |                                |
| `updated_at`          | timestamp without time zone | yes  |                                |

Constraints:

- `media_assets_kind_check: CHECK (((kind)::text = 'video'::text))`
- `media_assets_status_check: CHECK (((status)::text = ANY ((ARRAY['uploading'::character varying, 'processing'::character varying, 'ready'::character varying, 'failed'::character varying])::text[])))`
- `media_assets_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `media_assets_provider_provider_asset_id_unique: UNIQUE (provider, provider_asset_id)`
- `media_assets_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `membership_roles`

| Column          | Type                        | Null | Default |
| --------------- | --------------------------- | ---- | ------- |
| `id`            | uuid                        | no   |         |
| `tenant_id`     | uuid                        | no   |         |
| `membership_id` | uuid                        | no   |         |
| `role_id`       | uuid                        | no   |         |
| `branch_id`     | uuid                        | yes  |         |
| `department_id` | uuid                        | yes  |         |
| `created_at`    | timestamp without time zone | yes  |         |
| `updated_at`    | timestamp without time zone | yes  |         |

Constraints:

- `membership_roles_branch_id_tenant_fk: FOREIGN KEY (tenant_id, branch_id) REFERENCES branches(tenant_id, id) ON DELETE CASCADE`
- `membership_roles_department_id_tenant_fk: FOREIGN KEY (tenant_id, department_id) REFERENCES departments(tenant_id, id) ON DELETE CASCADE`
- `membership_roles_membership_id_tenant_fk: FOREIGN KEY (tenant_id, membership_id) REFERENCES memberships(tenant_id, id) ON DELETE CASCADE`
- `membership_roles_role_id_tenant_fk: FOREIGN KEY (tenant_id, role_id) REFERENCES roles(tenant_id, id) ON DELETE CASCADE`
- `membership_roles_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `membership_roles_unique: UNIQUE NULLS NOT DISTINCT (tenant_id, membership_id, role_id, branch_id, department_id)`

### `memberships`

| Column       | Type                        | Null | Default                     |
| ------------ | --------------------------- | ---- | --------------------------- |
| `id`         | uuid                        | no   |                             |
| `tenant_id`  | uuid                        | no   |                             |
| `user_id`    | uuid                        | no   |                             |
| `status`     | character varying(16)       | no   | 'active'::character varying |
| `invited_by` | uuid                        | yes  |                             |
| `joined_at`  | timestamp without time zone | yes  |                             |
| `created_at` | timestamp without time zone | yes  |                             |
| `updated_at` | timestamp without time zone | yes  |                             |

Constraints:

- `memberships_status_check: CHECK (((status)::text = ANY ((ARRAY['invited'::character varying, 'active'::character varying, 'suspended'::character varying])::text[])))`
- `memberships_invited_by_tenant_fk: FOREIGN KEY (tenant_id, invited_by) REFERENCES memberships(tenant_id, id) ON DELETE SET NULL (invited_by)`
- `memberships_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `memberships_user_id_foreign: FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE`
- `memberships_tenant_id_id_unique: UNIQUE (tenant_id, id)`
- `memberships_tenant_id_user_id_unique: UNIQUE (tenant_id, user_id)`

### `message_deliveries`

| Column                   | Type                        | Null | Default                      |
| ------------------------ | --------------------------- | ---- | ---------------------------- |
| `id`                     | uuid                        | no   |                              |
| `tenant_id`              | uuid                        | no   |                              |
| `notification_id`        | uuid                        | yes  |                              |
| `membership_id`          | uuid                        | no   |                              |
| `channel`                | character varying(10)       | no   |                              |
| `via`                    | character varying(10)       | no   | 'academy'::character varying |
| `integration_account_id` | uuid                        | yes  |                              |
| `to_hint`                | character varying(8)        | no   |                              |
| `status`                 | character varying(10)       | no   | 'queued'::character varying  |
| `provider_message_id`    | character varying(120)      | yes  |                              |
| `error`                  | character varying(300)      | yes  |                              |
| `not_before`             | timestamp without time zone | yes  |                              |
| `sent_at`                | timestamp without time zone | yes  |                              |
| `delivered_at`           | timestamp without time zone | yes  |                              |
| `created_at`             | timestamp without time zone | yes  |                              |
| `updated_at`             | timestamp without time zone | yes  |                              |

Constraints:

- `message_deliveries_channel_check: CHECK (((channel)::text = ANY ((ARRAY['sms'::character varying, 'whatsapp'::character varying])::text[])))`
- `message_deliveries_status_check: CHECK (((status)::text = ANY ((ARRAY['queued'::character varying, 'sent'::character varying, 'delivered'::character varying, 'read'::character varying, 'failed'::character varying, 'skipped'::character varying])::text[])))`
- `message_deliveries_via_check: CHECK (((via)::text = ANY ((ARRAY['academy'::character varying, 'platform'::character varying])::text[])))`
- `message_deliveries_integration_account_id_tenant_fk: FOREIGN KEY (tenant_id, integration_account_id) REFERENCES integration_accounts(tenant_id, id) ON DELETE SET NULL (integration_account_id)`
- `message_deliveries_membership_id_tenant_fk: FOREIGN KEY (tenant_id, membership_id) REFERENCES memberships(tenant_id, id) ON DELETE CASCADE`
- `message_deliveries_notification_id_tenant_fk: FOREIGN KEY (tenant_id, notification_id) REFERENCES notifications(tenant_id, id) ON DELETE SET NULL (notification_id)`
- `message_deliveries_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `message_deliveries_tenant_id_id_unique: UNIQUE (tenant_id, id)`
- `message_deliveries_tenant_id_notification_id_channel_unique: UNIQUE (tenant_id, notification_id, channel)`

### `migrations`

| Column      | Type                   | Null | Default                                |
| ----------- | ---------------------- | ---- | -------------------------------------- |
| `id`        | integer                | no   | nextval('migrations_id_seq'::regclass) |
| `migration` | character varying(255) | no   |                                        |
| `batch`     | integer                | no   |                                        |

### `notification_preferences`

| Column                 | Type                        | Null | Default     |
| ---------------------- | --------------------------- | ---- | ----------- |
| `id`                   | uuid                        | no   |             |
| `tenant_id`            | uuid                        | no   |             |
| `membership_id`        | uuid                        | no   |             |
| `email_enabled`        | boolean                     | no   | true        |
| `email_muted_types`    | jsonb                       | no   | '[]'::jsonb |
| `created_at`           | timestamp without time zone | yes  |             |
| `updated_at`           | timestamp without time zone | yes  |             |
| `sms_opted_in_at`      | timestamp without time zone | yes  |             |
| `whatsapp_opted_in_at` | timestamp without time zone | yes  |             |

Constraints:

- `notification_preferences_membership_id_tenant_fk: FOREIGN KEY (tenant_id, membership_id) REFERENCES memberships(tenant_id, id) ON DELETE CASCADE`
- `notification_preferences_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `notification_preferences_tenant_id_id_unique: UNIQUE (tenant_id, id)`
- `notification_preferences_tenant_id_membership_id_unique: UNIQUE (tenant_id, membership_id)`

### `notifications`

| Column          | Type                        | Null | Default |
| --------------- | --------------------------- | ---- | ------- |
| `id`            | uuid                        | no   |         |
| `tenant_id`     | uuid                        | no   |         |
| `membership_id` | uuid                        | no   |         |
| `type`          | character varying(40)       | no   |         |
| `data`          | jsonb                       | no   |         |
| `url`           | character varying(500)      | yes  |         |
| `read_at`       | timestamp without time zone | yes  |         |
| `emailed_at`    | timestamp without time zone | yes  |         |
| `created_at`    | timestamp without time zone | yes  |         |
| `updated_at`    | timestamp without time zone | yes  |         |

Constraints:

- `notifications_membership_id_tenant_fk: FOREIGN KEY (tenant_id, membership_id) REFERENCES memberships(tenant_id, id) ON DELETE CASCADE`
- `notifications_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `notifications_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `order_items`

| Column             | Type                        | Null | Default       |
| ------------------ | --------------------------- | ---- | ------------- |
| `id`               | uuid                        | no   |               |
| `tenant_id`        | uuid                        | no   |               |
| `order_id`         | uuid                        | no   |               |
| `item_type`        | character varying(10)       | no   |               |
| `course_id`        | uuid                        | yes  |               |
| `bundle_id`        | uuid                        | yes  |               |
| `title`            | character varying(200)      | no   |               |
| `unit_price_minor` | bigint                      | no   |               |
| `quantity`         | smallint                    | no   | '1'::smallint |
| `total_minor`      | bigint                      | no   |               |
| `created_at`       | timestamp without time zone | yes  |               |
| `updated_at`       | timestamp without time zone | yes  |               |

Constraints:

- `order_items_type_check: CHECK (((((item_type)::text = 'course'::text) AND (course_id IS NOT NULL) AND (bundle_id IS NULL)) OR (((item_type)::text = 'bundle'::text) AND (bundle_id IS NOT NULL) AND (course_id IS NULL))))`
- `order_items_bundle_id_tenant_fk: FOREIGN KEY (tenant_id, bundle_id) REFERENCES bundles(tenant_id, id) ON DELETE RESTRICT`
- `order_items_course_id_tenant_fk: FOREIGN KEY (tenant_id, course_id) REFERENCES courses(tenant_id, id) ON DELETE RESTRICT`
- `order_items_order_id_tenant_fk: FOREIGN KEY (tenant_id, order_id) REFERENCES orders(tenant_id, id) ON DELETE CASCADE`
- `order_items_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `order_items_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `orders`

| Column                  | Type                        | Null | Default                      |
| ----------------------- | --------------------------- | ---- | ---------------------------- |
| `id`                    | uuid                        | no   |                              |
| `tenant_id`             | uuid                        | no   |                              |
| `number`                | character varying(20)       | no   |                              |
| `student_membership_id` | uuid                        | no   |                              |
| `branch_id`             | uuid                        | yes  |                              |
| `status`                | character varying(20)       | no   | 'pending'::character varying |
| `subtotal_minor`        | bigint                      | no   |                              |
| `discount_minor`        | bigint                      | no   | '0'::bigint                  |
| `total_minor`           | bigint                      | no   |                              |
| `currency`              | character(3)                | no   |                              |
| `gateway_account_id`    | uuid                        | yes  |                              |
| `provider`              | character varying(16)       | yes  |                              |
| `mode`                  | character varying(8)        | yes  |                              |
| `gateway_ref`           | character varying(120)      | yes  |                              |
| `gateway_order_ref`     | character varying(120)      | yes  |                              |
| `checkout_url`          | text                        | yes  |                              |
| `paid_minor`            | bigint                      | no   | '0'::bigint                  |
| `refunded_minor`        | bigint                      | no   | '0'::bigint                  |
| `commission_minor`      | bigint                      | no   | '0'::bigint                  |
| `failure_reason`        | character varying(300)      | yes  |                              |
| `expires_at`            | timestamp without time zone | yes  |                              |
| `paid_at`               | timestamp without time zone | yes  |                              |
| `fulfilled_at`          | timestamp without time zone | yes  |                              |
| `last_checked_at`       | timestamp without time zone | yes  |                              |
| `locale`                | character varying(5)        | no   | 'ar'::character varying      |
| `created_at`            | timestamp without time zone | yes  |                              |
| `updated_at`            | timestamp without time zone | yes  |                              |
| `coupon_id`             | uuid                        | yes  |                              |
| `marketing_link_id`     | uuid                        | yes  |                              |
| `payer_membership_id`   | uuid                        | yes  |                              |

Constraints:

- `orders_currency_check: CHECK ((currency ~ '^[A-Z]{3}$'::text))`
- `orders_refund_check: CHECK ((refunded_minor <= paid_minor))`
- `orders_status_check: CHECK (((status)::text = ANY ((ARRAY['pending'::character varying, 'paid'::character varying, 'failed'::character varying, 'cancelled'::character varying, 'expired'::character varying, 'refunded'::character varying, 'partially_refunded'::character varying])::text[])))`
- `orders_total_check: CHECK (((total_minor = (subtotal_minor - discount_minor)) AND (total_minor > 0)))`
- `orders_branch_id_tenant_fk: FOREIGN KEY (tenant_id, branch_id) REFERENCES branches(tenant_id, id) ON DELETE SET NULL (branch_id)`
- `orders_coupon_id_tenant_fk: FOREIGN KEY (tenant_id, coupon_id) REFERENCES coupons(tenant_id, id) ON DELETE SET NULL (coupon_id)`
- `orders_gateway_account_id_tenant_fk: FOREIGN KEY (tenant_id, gateway_account_id) REFERENCES payment_gateway_accounts(tenant_id, id) ON DELETE SET NULL (gateway_account_id)`
- `orders_marketing_link_id_tenant_fk: FOREIGN KEY (tenant_id, marketing_link_id) REFERENCES marketing_links(tenant_id, id) ON DELETE SET NULL (marketing_link_id)`
- `orders_payer_membership_id_tenant_fk: FOREIGN KEY (tenant_id, payer_membership_id) REFERENCES memberships(tenant_id, id) ON DELETE SET NULL (payer_membership_id)`
- `orders_student_membership_id_tenant_fk: FOREIGN KEY (tenant_id, student_membership_id) REFERENCES memberships(tenant_id, id) ON DELETE RESTRICT`
- `orders_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `orders_tenant_id_id_unique: UNIQUE (tenant_id, id)`
- `orders_tenant_id_number_unique: UNIQUE (tenant_id, number)`

### `page_views_daily`

| Column       | Type                 | Null | Default |
| ------------ | -------------------- | ---- | ------- |
| `tenant_id`  | uuid                 | no   |         |
| `subject`    | character varying(8) | no   |         |
| `subject_id` | uuid                 | no   |         |
| `day`        | date                 | no   |         |
| `views`      | integer              | no   | 0       |

Constraints:

- `page_views_daily_subject_check: CHECK (((subject)::text = ANY ((ARRAY['home'::character varying, 'course'::character varying, 'bundle'::character varying])::text[])))`
- `page_views_daily_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`

### `pages`

| Column         | Type                        | Null | Default                        |
| -------------- | --------------------------- | ---- | ------------------------------ |
| `id`           | uuid                        | no   |                                |
| `tenant_id`    | uuid                        | no   |                                |
| `slug`         | character varying(64)       | no   |                                |
| `locale`       | character varying(5)        | no   |                                |
| `title`        | character varying(160)      | no   |                                |
| `blocks`       | jsonb                       | no   | '[]'::jsonb                    |
| `status`       | character varying(16)       | no   | 'published'::character varying |
| `published_at` | timestamp without time zone | yes  |                                |
| `created_at`   | timestamp without time zone | yes  |                                |
| `updated_at`   | timestamp without time zone | yes  |                                |

Constraints:

- `pages_slug_check: CHECK (((slug)::text ~ '^[a-z0-9-]+$'::text))`
- `pages_status_check: CHECK (((status)::text = ANY ((ARRAY['draft'::character varying, 'published'::character varying])::text[])))`
- `pages_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `pages_tenant_id_id_unique: UNIQUE (tenant_id, id)`
- `pages_tenant_id_slug_locale_unique: UNIQUE (tenant_id, slug, locale)`

### `password_reset_tokens`

| Column       | Type                        | Null | Default |
| ------------ | --------------------------- | ---- | ------- |
| `email`      | citext                      | no   |         |
| `token`      | character varying(255)      | no   |         |
| `created_at` | timestamp without time zone | yes  |         |

### `payment_gateway_accounts`

| Column               | Type                        | Null | Default                      |
| -------------------- | --------------------------- | ---- | ---------------------------- |
| `id`                 | uuid                        | no   |                              |
| `tenant_id`          | uuid                        | no   |                              |
| `provider`           | character varying(16)       | no   |                              |
| `mode`               | character varying(8)        | no   | 'test'::character varying    |
| `status`             | character varying(16)       | no   | 'pending'::character varying |
| `credentials_enc`    | text                        | no   |                              |
| `webhook_secret_enc` | text                        | yes  |                              |
| `is_enabled`         | boolean                     | no   | true                         |
| `label`              | character varying(100)      | yes  |                              |
| `last_error`         | character varying(500)      | yes  |                              |
| `verified_at`        | timestamp without time zone | yes  |                              |
| `connected_by`       | uuid                        | yes  |                              |
| `created_at`         | timestamp without time zone | yes  |                              |
| `updated_at`         | timestamp without time zone | yes  |                              |

Constraints:

- `payment_gateway_accounts_mode_check: CHECK (((mode)::text = ANY ((ARRAY['test'::character varying, 'live'::character varying])::text[])))`
- `payment_gateway_accounts_provider_check: CHECK (((provider)::text = ANY ((ARRAY['paymob'::character varying, 'fawry'::character varying, 'stripe'::character varying, 'paypal'::character varying, 'manual'::character varying])::text[])))`
- `payment_gateway_accounts_status_check: CHECK (((status)::text = ANY ((ARRAY['pending'::character varying, 'active'::character varying, 'failed'::character varying])::text[])))`
- `payment_gateway_accounts_connected_by_tenant_fk: FOREIGN KEY (tenant_id, connected_by) REFERENCES memberships(tenant_id, id) ON DELETE SET NULL (connected_by)`
- `payment_gateway_accounts_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `payment_gateway_accounts_tenant_id_id_unique: UNIQUE (tenant_id, id)`
- `payment_gateway_accounts_tenant_id_provider_unique: UNIQUE (tenant_id, provider)`

### `payment_receipts`

| Column             | Type                        | Null | Default                        |
| ------------------ | --------------------------- | ---- | ------------------------------ |
| `id`               | uuid                        | no   |                                |
| `tenant_id`        | uuid                        | no   |                                |
| `order_id`         | uuid                        | no   |                                |
| `file_id`          | uuid                        | yes  |                                |
| `method`           | character varying(16)       | no   |                                |
| `sender_reference` | character varying(100)      | yes  |                                |
| `note`             | character varying(500)      | yes  |                                |
| `status`           | character varying(12)       | no   | 'submitted'::character varying |
| `submitted_by`     | uuid                        | yes  |                                |
| `reviewed_by`      | uuid                        | yes  |                                |
| `reviewed_at`      | timestamp without time zone | yes  |                                |
| `rejection_reason` | character varying(500)      | yes  |                                |
| `created_at`       | timestamp without time zone | yes  |                                |
| `updated_at`       | timestamp without time zone | yes  |                                |

Constraints:

- `payment_receipts_method_check: CHECK (((method)::text = ANY ((ARRAY['instapay'::character varying, 'wallet'::character varying, 'bank'::character varying, 'other'::character varying])::text[])))`
- `payment_receipts_rejection_check: CHECK ((((status)::text <> 'rejected'::text) OR (rejection_reason IS NOT NULL)))`
- `payment_receipts_status_check: CHECK (((status)::text = ANY ((ARRAY['submitted'::character varying, 'approved'::character varying, 'rejected'::character varying])::text[])))`
- `payment_receipts_file_id_tenant_fk: FOREIGN KEY (tenant_id, file_id) REFERENCES files(tenant_id, id) ON DELETE SET NULL (file_id)`
- `payment_receipts_order_id_tenant_fk: FOREIGN KEY (tenant_id, order_id) REFERENCES orders(tenant_id, id) ON DELETE RESTRICT`
- `payment_receipts_reviewed_by_tenant_fk: FOREIGN KEY (tenant_id, reviewed_by) REFERENCES memberships(tenant_id, id) ON DELETE SET NULL (reviewed_by)`
- `payment_receipts_submitted_by_tenant_fk: FOREIGN KEY (tenant_id, submitted_by) REFERENCES memberships(tenant_id, id) ON DELETE SET NULL (submitted_by)`
- `payment_receipts_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `payment_receipts_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `payment_reconciliation_issues`

| Column            | Type                        | Null | Default |
| ----------------- | --------------------------- | ---- | ------- |
| `id`              | uuid                        | no   |         |
| `tenant_id`       | uuid                        | no   |         |
| `order_id`        | uuid                        | no   |         |
| `kind`            | character varying(24)       | no   |         |
| `expected`        | character varying(200)      | yes  |         |
| `actual`          | character varying(200)      | yes  |         |
| `gateway_ref`     | character varying(120)      | yes  |         |
| `detected_at`     | timestamp without time zone | no   |         |
| `resolved_at`     | timestamp without time zone | yes  |         |
| `resolved_by`     | uuid                        | yes  |         |
| `resolution_note` | character varying(500)      | yes  |         |
| `created_at`      | timestamp without time zone | yes  |         |
| `updated_at`      | timestamp without time zone | yes  |         |

Constraints:

- `payment_reconciliation_issues_kind_check: CHECK (((kind)::text = ANY ((ARRAY['amount_mismatch'::character varying, 'currency_mismatch'::character varying, 'status_mismatch'::character varying, 'duplicate_payment'::character varying, 'paid_after_close'::character varying, 'refund_mismatch'::character varying])::text[])))`
- `payment_reconciliation_issues_order_id_tenant_fk: FOREIGN KEY (tenant_id, order_id) REFERENCES orders(tenant_id, id) ON DELETE CASCADE`
- `payment_reconciliation_issues_resolved_by_tenant_fk: FOREIGN KEY (tenant_id, resolved_by) REFERENCES memberships(tenant_id, id) ON DELETE SET NULL (resolved_by)`
- `payment_reconciliation_issues_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `payment_reconciliation_issues_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `payment_transactions`

| Column               | Type                        | Null | Default |
| -------------------- | --------------------------- | ---- | ------- |
| `id`                 | uuid                        | no   |         |
| `tenant_id`          | uuid                        | no   |         |
| `order_id`           | uuid                        | no   |         |
| `gateway_account_id` | uuid                        | yes  |         |
| `refund_id`          | uuid                        | yes  |         |
| `provider`           | character varying(16)       | no   |         |
| `type`               | character varying(8)        | no   |         |
| `gateway_ref`        | character varying(120)      | no   |         |
| `amount_minor`       | bigint                      | no   |         |
| `fee_minor`          | bigint                      | yes  |         |
| `currency`           | character(3)                | no   |         |
| `status`             | character varying(12)       | no   |         |
| `confirmed_by`       | character varying(10)       | no   |         |
| `payment_method`     | character varying(40)       | yes  |         |
| `raw`                | jsonb                       | yes  |         |
| `occurred_at`        | timestamp without time zone | no   |         |
| `created_at`         | timestamp without time zone | yes  |         |
| `updated_at`         | timestamp without time zone | yes  |         |

Constraints:

- `payment_transactions_confirmed_check: CHECK (((confirmed_by)::text = ANY ((ARRAY['webhook'::character varying, 'query'::character varying, 'api'::character varying, 'staff'::character varying])::text[])))`
- `payment_transactions_status_check: CHECK (((status)::text = ANY ((ARRAY['succeeded'::character varying, 'pending'::character varying, 'failed'::character varying])::text[])))`
- `payment_transactions_type_check: CHECK (((type)::text = ANY ((ARRAY['charge'::character varying, 'refund'::character varying])::text[])))`
- `payment_transactions_gateway_account_id_tenant_fk: FOREIGN KEY (tenant_id, gateway_account_id) REFERENCES payment_gateway_accounts(tenant_id, id) ON DELETE SET NULL (gateway_account_id)`
- `payment_transactions_order_id_tenant_fk: FOREIGN KEY (tenant_id, order_id) REFERENCES orders(tenant_id, id) ON DELETE RESTRICT`
- `payment_transactions_refund_id_tenant_fk: FOREIGN KEY (tenant_id, refund_id) REFERENCES refunds(tenant_id, id) ON DELETE SET NULL (refund_id)`
- `payment_transactions_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `payment_transactions_tenant_id_id_unique: UNIQUE (tenant_id, id)`
- `payment_transactions_tenant_id_provider_type_gateway_ref_unique: UNIQUE (tenant_id, provider, type, gateway_ref)`

### `payment_webhook_events`

| Column               | Type                        | Null | Default                       |
| -------------------- | --------------------------- | ---- | ----------------------------- |
| `id`                 | uuid                        | no   |                               |
| `tenant_id`          | uuid                        | no   |                               |
| `gateway_account_id` | uuid                        | yes  |                               |
| `provider`           | character varying(16)       | no   |                               |
| `event_id`           | character varying(160)      | no   |                               |
| `event_type`         | character varying(80)       | yes  |                               |
| `order_id`           | uuid                        | yes  |                               |
| `payload`            | jsonb                       | no   |                               |
| `status`             | character varying(12)       | no   | 'received'::character varying |
| `attempts`           | smallint                    | no   | '0'::smallint                 |
| `last_error`         | character varying(500)      | yes  |                               |
| `processed_at`       | timestamp without time zone | yes  |                               |
| `created_at`         | timestamp without time zone | yes  |                               |
| `updated_at`         | timestamp without time zone | yes  |                               |

Constraints:

- `payment_webhook_events_status_check: CHECK (((status)::text = ANY ((ARRAY['received'::character varying, 'processed'::character varying, 'ignored'::character varying, 'failed'::character varying])::text[])))`
- `payment_webhook_events_gateway_account_id_tenant_fk: FOREIGN KEY (tenant_id, gateway_account_id) REFERENCES payment_gateway_accounts(tenant_id, id) ON DELETE SET NULL (gateway_account_id)`
- `payment_webhook_events_order_id_tenant_fk: FOREIGN KEY (tenant_id, order_id) REFERENCES orders(tenant_id, id) ON DELETE SET NULL (order_id)`
- `payment_webhook_events_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `payment_webhook_events_tenant_id_id_unique: UNIQUE (tenant_id, id)`
- `payment_webhook_events_tenant_id_provider_event_id_unique: UNIQUE (tenant_id, provider, event_id)`

### `permissions`

| Column        | Type                        | Null | Default |
| ------------- | --------------------------- | ---- | ------- |
| `key`         | character varying(64)       | no   |         |
| `realm`       | character varying(16)       | no   |         |
| `module`      | character varying(32)       | no   |         |
| `description` | jsonb                       | no   |         |
| `created_at`  | timestamp without time zone | yes  |         |
| `updated_at`  | timestamp without time zone | yes  |         |

Constraints:

- `permissions_realm_check: CHECK (((realm)::text = ANY ((ARRAY['academy'::character varying, 'platform'::character varying])::text[])))`

### `personal_access_tokens`

| Column           | Type                        | Null | Default                                            |
| ---------------- | --------------------------- | ---- | -------------------------------------------------- |
| `id`             | bigint                      | no   | nextval('personal_access_tokens_id_seq'::regclass) |
| `tenant_id`      | uuid                        | no   |                                                    |
| `tokenable_type` | character varying(255)      | no   |                                                    |
| `tokenable_id`   | uuid                        | no   |                                                    |
| `name`           | text                        | no   |                                                    |
| `token`          | character varying(64)       | no   |                                                    |
| `abilities`      | text                        | yes  |                                                    |
| `last_used_at`   | timestamp without time zone | yes  |                                                    |
| `expires_at`     | timestamp without time zone | yes  |                                                    |
| `created_at`     | timestamp without time zone | yes  |                                                    |
| `updated_at`     | timestamp without time zone | yes  |                                                    |

Constraints:

- `personal_access_tokens_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `personal_access_tokens_token_unique: UNIQUE (token)`

### `placement_band_courses`

| Column       | Type                        | Null | Default       |
| ------------ | --------------------------- | ---- | ------------- |
| `id`         | uuid                        | no   |               |
| `tenant_id`  | uuid                        | no   |               |
| `band_id`    | uuid                        | no   |               |
| `course_id`  | uuid                        | no   |               |
| `position`   | smallint                    | no   | '0'::smallint |
| `created_at` | timestamp without time zone | yes  |               |
| `updated_at` | timestamp without time zone | yes  |               |

Constraints:

- `placement_band_courses_band_id_tenant_fk: FOREIGN KEY (tenant_id, band_id) REFERENCES placement_bands(tenant_id, id) ON DELETE CASCADE`
- `placement_band_courses_course_id_tenant_fk: FOREIGN KEY (tenant_id, course_id) REFERENCES courses(tenant_id, id) ON DELETE CASCADE`
- `placement_band_courses_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `placement_band_courses_tenant_id_band_id_course_id_unique: UNIQUE (tenant_id, band_id, course_id)`
- `placement_band_courses_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `placement_bands`

| Column          | Type                        | Null | Default |
| --------------- | --------------------------- | ---- | ------- |
| `id`            | uuid                        | no   |         |
| `tenant_id`     | uuid                        | no   |         |
| `assessment_id` | uuid                        | no   |         |
| `min_percent`   | smallint                    | no   |         |
| `label`         | character varying(120)      | no   |         |
| `message`       | text                        | yes  |         |
| `created_at`    | timestamp without time zone | yes  |         |
| `updated_at`    | timestamp without time zone | yes  |         |

Constraints:

- `placement_bands_percent_check: CHECK (((min_percent >= 0) AND (min_percent <= 100)))`
- `placement_bands_assessment_id_tenant_fk: FOREIGN KEY (tenant_id, assessment_id) REFERENCES assessments(tenant_id, id) ON DELETE CASCADE`
- `placement_bands_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `placement_bands_tenant_id_assessment_id_min_percent_unique: UNIQUE (tenant_id, assessment_id, min_percent)`
- `placement_bands_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `placement_results`

| Column          | Type                        | Null | Default |
| --------------- | --------------------------- | ---- | ------- |
| `id`            | uuid                        | no   |         |
| `tenant_id`     | uuid                        | no   |         |
| `assessment_id` | uuid                        | no   |         |
| `membership_id` | uuid                        | yes  |         |
| `band_id`       | uuid                        | yes  |         |
| `score`         | numeric                     | no   |         |
| `max_score`     | numeric                     | no   |         |
| `percent`       | smallint                    | no   |         |
| `answers`       | jsonb                       | no   |         |
| `created_at`    | timestamp without time zone | yes  |         |
| `updated_at`    | timestamp without time zone | yes  |         |

Constraints:

- `placement_results_percent_check: CHECK (((percent >= 0) AND (percent <= 100)))`
- `placement_results_assessment_id_tenant_fk: FOREIGN KEY (tenant_id, assessment_id) REFERENCES assessments(tenant_id, id) ON DELETE CASCADE`
- `placement_results_band_id_tenant_fk: FOREIGN KEY (tenant_id, band_id) REFERENCES placement_bands(tenant_id, id) ON DELETE SET NULL (band_id)`
- `placement_results_membership_id_tenant_fk: FOREIGN KEY (tenant_id, membership_id) REFERENCES memberships(tenant_id, id) ON DELETE SET NULL (membership_id)`
- `placement_results_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `placement_results_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `plan_entitlements`

| Column       | Type                        | Null | Default |
| ------------ | --------------------------- | ---- | ------- |
| `id`         | uuid                        | no   |         |
| `plan_id`    | uuid                        | no   |         |
| `key`        | character varying(48)       | no   |         |
| `value`      | bigint                      | yes  |         |
| `created_at` | timestamp without time zone | yes  |         |
| `updated_at` | timestamp without time zone | yes  |         |

Constraints:

- `plan_entitlements_value_check: CHECK (((value IS NULL) OR (value >= 0)))`
- `plan_entitlements_plan_id_foreign: FOREIGN KEY (plan_id) REFERENCES plans(id) ON DELETE CASCADE`
- `plan_entitlements_plan_id_key_unique: UNIQUE (plan_id, key)`

### `plan_prices`

| Column         | Type                        | Null | Default |
| -------------- | --------------------------- | ---- | ------- |
| `id`           | uuid                        | no   |         |
| `plan_id`      | uuid                        | no   |         |
| `currency`     | character(3)                | no   |         |
| `interval`     | character varying(8)        | no   |         |
| `amount_minor` | bigint                      | no   |         |
| `is_active`    | boolean                     | no   | true    |
| `created_at`   | timestamp without time zone | yes  |         |
| `updated_at`   | timestamp without time zone | yes  |         |

Constraints:

- `plan_prices_currency_check: CHECK ((currency ~ '^[A-Z]{3}$'::text))`
- `plan_prices_interval_check: CHECK ((("interval")::text = ANY ((ARRAY['month'::character varying, 'year'::character varying])::text[])))`
- `plan_prices_plan_id_foreign: FOREIGN KEY (plan_id) REFERENCES plans(id) ON DELETE CASCADE`
- `plan_prices_plan_id_currency_interval_unique: UNIQUE (plan_id, currency, "interval")`

### `plans`

| Column        | Type                        | Null | Default                     |
| ------------- | --------------------------- | ---- | --------------------------- |
| `id`          | uuid                        | no   |                             |
| `code`        | character varying(32)       | no   |                             |
| `name`        | jsonb                       | no   |                             |
| `description` | jsonb                       | yes  |                             |
| `tenant_type` | character varying(16)       | yes  |                             |
| `is_public`   | boolean                     | no   | true                        |
| `is_trial`    | boolean                     | no   | false                       |
| `is_custom`   | boolean                     | no   | false                       |
| `status`      | character varying(12)       | no   | 'active'::character varying |
| `sort_order`  | smallint                    | no   | '0'::smallint               |
| `created_at`  | timestamp without time zone | yes  |                             |
| `updated_at`  | timestamp without time zone | yes  |                             |

Constraints:

- `plans_code_check: CHECK (((code)::text ~ '^[a-z0-9_]{2,32}$'::text))`
- `plans_status_check: CHECK (((status)::text = ANY ((ARRAY['active'::character varying, 'archived'::character varying])::text[])))`
- `plans_tenant_type_check: CHECK (((tenant_type IS NULL) OR ((tenant_type)::text = ANY ((ARRAY['individual'::character varying, 'institution'::character varying])::text[]))))`
- `plans_code_unique: UNIQUE (code)`

### `platform_ledger_entries`

| Column         | Type                        | Null | Default           |
| -------------- | --------------------------- | ---- | ----------------- |
| `id`           | uuid                        | no   |                   |
| `tenant_id`    | uuid                        | no   |                   |
| `entry_type`   | character varying(12)       | no   |                   |
| `revenue_type` | character varying(12)       | no   |                   |
| `invoice_id`   | uuid                        | yes  |                   |
| `payment_id`   | uuid                        | yes  |                   |
| `amount_minor` | bigint                      | no   |                   |
| `currency`     | character(3)                | no   |                   |
| `memo`         | character varying(300)      | yes  |                   |
| `created_by`   | uuid                        | yes  |                   |
| `occurred_at`  | timestamp without time zone | no   |                   |
| `created_at`   | timestamp without time zone | no   | CURRENT_TIMESTAMP |

Constraints:

- `platform_ledger_entries_revenue_check: CHECK (((revenue_type)::text = ANY ((ARRAY['subscription'::character varying, 'addon'::character varying, 'service'::character varying])::text[])))`
- `platform_ledger_entries_sign_check: CHECK (((((entry_type)::text = 'charge'::text) AND (amount_minor > 0)) OR (((entry_type)::text = 'refund'::text) AND (amount_minor < 0)) OR (((entry_type)::text = 'adjustment'::text) AND (amount_minor <> 0))))`
- `platform_ledger_entries_type_check: CHECK (((entry_type)::text = ANY ((ARRAY['charge'::character varying, 'refund'::character varying, 'adjustment'::character varying])::text[])))`
- `platform_ledger_entries_invoice_id_tenant_fk: FOREIGN KEY (tenant_id, invoice_id) REFERENCES saas_invoices(tenant_id, id) ON DELETE RESTRICT`
- `platform_ledger_entries_payment_id_tenant_fk: FOREIGN KEY (tenant_id, payment_id) REFERENCES saas_payments(tenant_id, id) ON DELETE RESTRICT`
- `platform_ledger_entries_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE RESTRICT`
- `platform_ledger_entries_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `platform_settings`

| Column       | Type                        | Null | Default |
| ------------ | --------------------------- | ---- | ------- |
| `key`        | character varying(64)       | no   |         |
| `value`      | jsonb                       | yes  |         |
| `updated_by` | uuid                        | yes  |         |
| `created_at` | timestamp without time zone | yes  |         |
| `updated_at` | timestamp without time zone | yes  |         |

### `platform_staff`

| Column         | Type                        | Null | Default |
| -------------- | --------------------------- | ---- | ------- |
| `user_id`      | uuid                        | no   |         |
| `role`         | character varying(16)       | no   |         |
| `mfa_enforced` | boolean                     | no   | true    |
| `created_at`   | timestamp without time zone | yes  |         |
| `updated_at`   | timestamp without time zone | yes  |         |

Constraints:

- `platform_staff_role_check: CHECK (((role)::text = ANY ((ARRAY['super_admin'::character varying, 'finance'::character varying, 'support'::character varying])::text[])))`
- `platform_staff_user_id_foreign: FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE`

### `question_banks`

| Column        | Type                        | Null | Default |
| ------------- | --------------------------- | ---- | ------- |
| `id`          | uuid                        | no   |         |
| `tenant_id`   | uuid                        | no   |         |
| `course_id`   | uuid                        | no   |         |
| `title`       | character varying(200)      | no   |         |
| `description` | text                        | yes  |         |
| `created_by`  | uuid                        | yes  |         |
| `created_at`  | timestamp without time zone | yes  |         |
| `updated_at`  | timestamp without time zone | yes  |         |

Constraints:

- `question_banks_course_id_tenant_fk: FOREIGN KEY (tenant_id, course_id) REFERENCES courses(tenant_id, id) ON DELETE CASCADE`
- `question_banks_created_by_tenant_fk: FOREIGN KEY (tenant_id, created_by) REFERENCES memberships(tenant_id, id) ON DELETE SET NULL (created_by)`
- `question_banks_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `question_banks_tenant_id_course_id_id_unique: UNIQUE (tenant_id, course_id, id)`
- `question_banks_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `question_options`

| Column        | Type                        | Null | Default |
| ------------- | --------------------------- | ---- | ------- |
| `id`          | uuid                        | no   |         |
| `tenant_id`   | uuid                        | no   |         |
| `question_id` | uuid                        | no   |         |
| `text`        | text                        | no   |         |
| `is_correct`  | boolean                     | no   | false   |
| `position`    | integer                     | no   | 0       |
| `created_at`  | timestamp without time zone | yes  |         |
| `updated_at`  | timestamp without time zone | yes  |         |

Constraints:

- `question_options_question_id_tenant_fk: FOREIGN KEY (tenant_id, question_id) REFERENCES questions(tenant_id, id) ON DELETE CASCADE`
- `question_options_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `question_options_tenant_id_id_unique: UNIQUE (tenant_id, id)`
- `question_options_tenant_id_question_id_id_unique: UNIQUE (tenant_id, question_id, id)`

### `questions`

| Column             | Type                        | Null | Default      |
| ------------------ | --------------------------- | ---- | ------------ |
| `id`               | uuid                        | no   |              |
| `tenant_id`        | uuid                        | no   |              |
| `course_id`        | uuid                        | no   |              |
| `bank_id`          | uuid                        | no   |              |
| `type`             | character varying(16)       | no   |              |
| `body`             | text                        | no   |              |
| `explanation`      | text                        | yes  |              |
| `points`           | numeric                     | no   | '1'::numeric |
| `accepted_answers` | jsonb                       | yes  |              |
| `position`         | integer                     | no   | 0            |
| `created_at`       | timestamp without time zone | yes  |              |
| `updated_at`       | timestamp without time zone | yes  |              |
| `deleted_at`       | timestamp without time zone | yes  |              |
| `topic`            | character varying(80)       | yes  |              |

Constraints:

- `questions_points_check: CHECK ((points > (0)::numeric))`
- `questions_type_check: CHECK (((type)::text = ANY ((ARRAY['single'::character varying, 'multiple'::character varying, 'true_false'::character varying, 'short'::character varying, 'essay'::character varying, 'file'::character varying])::text[])))`
- `questions_bank_same_course_fk: FOREIGN KEY (tenant_id, course_id, bank_id) REFERENCES question_banks(tenant_id, course_id, id) ON DELETE CASCADE`
- `questions_course_id_tenant_fk: FOREIGN KEY (tenant_id, course_id) REFERENCES courses(tenant_id, id) ON DELETE CASCADE`
- `questions_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `questions_tenant_id_course_id_id_unique: UNIQUE (tenant_id, course_id, id)`
- `questions_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `refunds`

| Column           | Type                        | Null | Default                        |
| ---------------- | --------------------------- | ---- | ------------------------------ |
| `id`             | uuid                        | no   |                                |
| `tenant_id`      | uuid                        | no   |                                |
| `order_id`       | uuid                        | no   |                                |
| `amount_minor`   | bigint                      | no   |                                |
| `currency`       | character(3)                | no   |                                |
| `reason`         | character varying(500)      | no   |                                |
| `status`         | character varying(12)       | no   | 'requested'::character varying |
| `revoke_access`  | boolean                     | no   | true                           |
| `requested_by`   | uuid                        | yes  |                                |
| `decided_by`     | uuid                        | yes  |                                |
| `decision_note`  | character varying(500)      | yes  |                                |
| `gateway_ref`    | character varying(120)      | yes  |                                |
| `failure_reason` | character varying(500)      | yes  |                                |
| `decided_at`     | timestamp without time zone | yes  |                                |
| `completed_at`   | timestamp without time zone | yes  |                                |
| `created_at`     | timestamp without time zone | yes  |                                |
| `updated_at`     | timestamp without time zone | yes  |                                |

Constraints:

- `refunds_amount_check: CHECK ((amount_minor > 0))`
- `refunds_status_check: CHECK (((status)::text = ANY ((ARRAY['requested'::character varying, 'rejected'::character varying, 'processing'::character varying, 'succeeded'::character varying, 'failed'::character varying])::text[])))`
- `refunds_decided_by_tenant_fk: FOREIGN KEY (tenant_id, decided_by) REFERENCES memberships(tenant_id, id) ON DELETE SET NULL (decided_by)`
- `refunds_order_id_tenant_fk: FOREIGN KEY (tenant_id, order_id) REFERENCES orders(tenant_id, id) ON DELETE RESTRICT`
- `refunds_requested_by_tenant_fk: FOREIGN KEY (tenant_id, requested_by) REFERENCES memberships(tenant_id, id) ON DELETE SET NULL (requested_by)`
- `refunds_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `refunds_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `role_permissions`

| Column           | Type                        | Null | Default                  |
| ---------------- | --------------------------- | ---- | ------------------------ |
| `id`             | uuid                        | no   |                          |
| `tenant_id`      | uuid                        | no   |                          |
| `role_id`        | uuid                        | no   |                          |
| `permission_key` | character varying(64)       | no   |                          |
| `scope`          | character varying(16)       | no   | 'all'::character varying |
| `created_at`     | timestamp without time zone | yes  |                          |
| `updated_at`     | timestamp without time zone | yes  |                          |

Constraints:

- `role_permissions_scope_check: CHECK (((scope)::text = ANY ((ARRAY['all'::character varying, 'branch'::character varying, 'own'::character varying, 'assigned'::character varying, 'self'::character varying, 'children'::character varying])::text[])))`
- `role_permissions_permission_key_foreign: FOREIGN KEY (permission_key) REFERENCES permissions(key) ON UPDATE CASCADE`
- `role_permissions_role_id_tenant_fk: FOREIGN KEY (tenant_id, role_id) REFERENCES roles(tenant_id, id) ON DELETE CASCADE`
- `role_permissions_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `role_permissions_tenant_id_role_id_permission_key_unique: UNIQUE (tenant_id, role_id, permission_key)`

### `roles`

| Column       | Type                        | Null | Default |
| ------------ | --------------------------- | ---- | ------- |
| `id`         | uuid                        | no   |         |
| `tenant_id`  | uuid                        | no   |         |
| `key`        | character varying(64)       | no   |         |
| `name`       | jsonb                       | no   |         |
| `is_system`  | boolean                     | no   | false   |
| `created_at` | timestamp without time zone | yes  |         |
| `updated_at` | timestamp without time zone | yes  |         |

Constraints:

- `roles_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `roles_tenant_id_id_unique: UNIQUE (tenant_id, id)`
- `roles_tenant_id_key_unique: UNIQUE (tenant_id, key)`

### `saas_invoice_lines`

| Column         | Type                        | Null | Default |
| -------------- | --------------------------- | ---- | ------- |
| `id`           | uuid                        | no   |         |
| `tenant_id`    | uuid                        | no   |         |
| `invoice_id`   | uuid                        | no   |         |
| `kind`         | character varying(8)        | no   |         |
| `plan_id`      | uuid                        | yes  |         |
| `addon_id`     | uuid                        | yes  |         |
| `description`  | jsonb                       | no   |         |
| `quantity`     | integer                     | no   | 1       |
| `unit_minor`   | bigint                      | no   |         |
| `amount_minor` | bigint                      | no   |         |
| `created_at`   | timestamp without time zone | yes  |         |
| `updated_at`   | timestamp without time zone | yes  |         |

Constraints:

- `saas_invoice_lines_kind_check: CHECK (((kind)::text = ANY ((ARRAY['plan'::character varying, 'addon'::character varying, 'service'::character varying])::text[])))`
- `saas_invoice_lines_addon_fk: FOREIGN KEY (addon_id) REFERENCES addons(id) ON DELETE RESTRICT`
- `saas_invoice_lines_invoice_id_tenant_fk: FOREIGN KEY (tenant_id, invoice_id) REFERENCES saas_invoices(tenant_id, id) ON DELETE CASCADE`
- `saas_invoice_lines_plan_fk: FOREIGN KEY (plan_id) REFERENCES plans(id) ON DELETE RESTRICT`
- `saas_invoice_lines_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE RESTRICT`
- `saas_invoice_lines_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `saas_invoices`

| Column              | Type                        | Null | Default                   |
| ------------------- | --------------------------- | ---- | ------------------------- |
| `id`                | uuid                        | no   |                           |
| `tenant_id`         | uuid                        | no   |                           |
| `subscription_id`   | uuid                        | no   |                           |
| `number`            | character varying(24)       | no   |                           |
| `purpose`           | character varying(12)       | no   |                           |
| `status`            | character varying(8)        | no   | 'open'::character varying |
| `currency`          | character(3)                | no   |                           |
| `subtotal_minor`    | bigint                      | no   |                           |
| `credit_minor`      | bigint                      | no   | '0'::bigint               |
| `total_minor`       | bigint                      | no   |                           |
| `plan_id`           | uuid                        | yes  |                           |
| `interval`          | character varying(8)        | yes  |                           |
| `period_start`      | timestamp without time zone | yes  |                           |
| `period_end`        | timestamp without time zone | yes  |                           |
| `due_at`            | timestamp without time zone | no   |                           |
| `paid_at`           | timestamp without time zone | yes  |                           |
| `voided_at`         | timestamp without time zone | yes  |                           |
| `paid_via`          | character varying(16)       | yes  |                           |
| `provider`          | character varying(16)       | yes  |                           |
| `gateway_ref`       | character varying(120)      | yes  |                           |
| `gateway_order_ref` | character varying(120)      | yes  |                           |
| `checkout_url`      | text                        | yes  |                           |
| `last_checked_at`   | timestamp without time zone | yes  |                           |
| `review_reason`     | character varying(24)       | yes  |                           |
| `notes`             | character varying(1000)     | yes  |                           |
| `issued_by`         | uuid                        | yes  |                           |
| `created_at`        | timestamp without time zone | yes  |                           |
| `updated_at`        | timestamp without time zone | yes  |                           |

Constraints:

- `saas_invoices_paid_via_check: CHECK (((paid_via IS NULL) OR ((paid_via)::text = ANY ((ARRAY['gateway'::character varying, 'bank_transfer'::character varying, 'cash'::character varying, 'credit'::character varying])::text[]))))`
- `saas_invoices_period_check: CHECK ((((purpose)::text <> ALL ((ARRAY['new_period'::character varying, 'renewal'::character varying])::text[])) OR ((plan_id IS NOT NULL) AND ("interval" IS NOT NULL) AND (period_start IS NOT NULL) AND (period_end > period_start))))`
- `saas_invoices_purpose_check: CHECK (((purpose)::text = ANY ((ARRAY['new_period'::character varying, 'renewal'::character varying, 'addon'::character varying, 'service'::character varying])::text[])))`
- `saas_invoices_review_check: CHECK (((review_reason IS NULL) OR ((review_reason)::text = ANY ((ARRAY['amount_mismatch'::character varying, 'currency_mismatch'::character varying, 'paid_twice'::character varying, 'paid_after_void'::character varying])::text[]))))`
- `saas_invoices_status_check: CHECK (((status)::text = ANY ((ARRAY['open'::character varying, 'paid'::character varying, 'void'::character varying])::text[])))`
- `saas_invoices_total_check: CHECK ((total_minor = (subtotal_minor - credit_minor)))`
- `saas_invoices_plan_fk: FOREIGN KEY (plan_id) REFERENCES plans(id) ON DELETE RESTRICT`
- `saas_invoices_subscription_id_tenant_fk: FOREIGN KEY (tenant_id, subscription_id) REFERENCES subscriptions(tenant_id, id) ON DELETE RESTRICT`
- `saas_invoices_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE RESTRICT`
- `saas_invoices_number_unique: UNIQUE (number)`
- `saas_invoices_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `saas_payments`

| Column         | Type                        | Null | Default |
| -------------- | --------------------------- | ---- | ------- |
| `id`           | uuid                        | no   |         |
| `tenant_id`    | uuid                        | no   |         |
| `invoice_id`   | uuid                        | no   |         |
| `method`       | character varying(16)       | no   |         |
| `provider`     | character varying(16)       | yes  |         |
| `reference`    | character varying(120)      | no   |         |
| `amount_minor` | bigint                      | no   |         |
| `currency`     | character(3)                | no   |         |
| `confirmed_by` | character varying(8)        | no   |         |
| `recorded_by`  | uuid                        | yes  |         |
| `raw`          | jsonb                       | yes  |         |
| `occurred_at`  | timestamp without time zone | no   |         |
| `created_at`   | timestamp without time zone | yes  |         |
| `updated_at`   | timestamp without time zone | yes  |         |

Constraints:

- `saas_payments_amount_check: CHECK ((amount_minor > 0))`
- `saas_payments_confirmed_check: CHECK (((confirmed_by)::text = ANY ((ARRAY['webhook'::character varying, 'query'::character varying, 'manual'::character varying])::text[])))`
- `saas_payments_method_check: CHECK (((method)::text = ANY ((ARRAY['gateway'::character varying, 'bank_transfer'::character varying, 'cash'::character varying])::text[])))`
- `saas_payments_invoice_id_tenant_fk: FOREIGN KEY (tenant_id, invoice_id) REFERENCES saas_invoices(tenant_id, id) ON DELETE RESTRICT`
- `saas_payments_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE RESTRICT`
- `saas_payments_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `saas_webhook_events`

| Column         | Type                        | Null | Default                       |
| -------------- | --------------------------- | ---- | ----------------------------- |
| `id`           | uuid                        | no   |                               |
| `tenant_id`    | uuid                        | no   |                               |
| `provider`     | character varying(16)       | no   |                               |
| `event_id`     | character varying(160)      | no   |                               |
| `event_type`   | character varying(80)       | yes  |                               |
| `invoice_id`   | uuid                        | yes  |                               |
| `payload`      | jsonb                       | no   |                               |
| `status`       | character varying(12)       | no   | 'received'::character varying |
| `last_error`   | character varying(500)      | yes  |                               |
| `processed_at` | timestamp without time zone | yes  |                               |
| `created_at`   | timestamp without time zone | yes  |                               |
| `updated_at`   | timestamp without time zone | yes  |                               |

Constraints:

- `saas_webhook_events_status_check: CHECK (((status)::text = ANY ((ARRAY['received'::character varying, 'processed'::character varying, 'ignored'::character varying, 'failed'::character varying])::text[])))`
- `saas_webhook_events_invoice_id_tenant_fk: FOREIGN KEY (tenant_id, invoice_id) REFERENCES saas_invoices(tenant_id, id) ON DELETE SET NULL (invoice_id)`
- `saas_webhook_events_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `saas_webhook_events_provider_event_id_unique: UNIQUE (provider, event_id)`
- `saas_webhook_events_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `sessions`

| Column          | Type                   | Null | Default |
| --------------- | ---------------------- | ---- | ------- |
| `id`            | character varying(255) | no   |         |
| `user_id`       | uuid                   | yes  |         |
| `ip_address`    | character varying(45)  | yes  |         |
| `user_agent`    | text                   | yes  |         |
| `payload`       | text                   | no   |         |
| `last_activity` | integer                | no   |         |

### `student_devices`

| Column          | Type                        | Null | Default |
| --------------- | --------------------------- | ---- | ------- |
| `id`            | uuid                        | no   |         |
| `tenant_id`     | uuid                        | no   |         |
| `membership_id` | uuid                        | no   |         |
| `token_hash`    | character(64)               | no   |         |
| `label`         | character varying(120)      | no   |         |
| `first_seen_at` | timestamp without time zone | no   |         |
| `last_seen_at`  | timestamp without time zone | no   |         |
| `removed_at`    | timestamp without time zone | yes  |         |
| `removed_by`    | uuid                        | yes  |         |
| `created_at`    | timestamp without time zone | yes  |         |
| `updated_at`    | timestamp without time zone | yes  |         |

Constraints:

- `student_devices_membership_id_tenant_fk: FOREIGN KEY (tenant_id, membership_id) REFERENCES memberships(tenant_id, id) ON DELETE CASCADE`
- `student_devices_removed_by_tenant_fk: FOREIGN KEY (tenant_id, removed_by) REFERENCES memberships(tenant_id, id) ON DELETE SET NULL (removed_by)`
- `student_devices_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `student_devices_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `student_profiles`

| Column          | Type                        | Null | Default |
| --------------- | --------------------------- | ---- | ------- |
| `id`            | uuid                        | no   |         |
| `tenant_id`     | uuid                        | no   |         |
| `membership_id` | uuid                        | no   |         |
| `phone`         | character varying(32)       | yes  |         |
| `birth_date`    | date                        | yes  |         |
| `grade`         | character varying(80)       | yes  |         |
| `school`        | character varying(160)      | yes  |         |
| `notes`         | text                        | yes  |         |
| `created_at`    | timestamp without time zone | yes  |         |
| `updated_at`    | timestamp without time zone | yes  |         |

Constraints:

- `student_profiles_membership_id_tenant_fk: FOREIGN KEY (tenant_id, membership_id) REFERENCES memberships(tenant_id, id) ON DELETE CASCADE`
- `student_profiles_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `student_profiles_tenant_id_id_unique: UNIQUE (tenant_id, id)`
- `student_profiles_tenant_id_membership_id_unique: UNIQUE (tenant_id, membership_id)`

### `subjects`

| Column       | Type                        | Null | Default |
| ------------ | --------------------------- | ---- | ------- |
| `id`         | uuid                        | no   |         |
| `tenant_id`  | uuid                        | no   |         |
| `name`       | character varying(120)      | no   |         |
| `slug`       | character varying(80)       | no   |         |
| `sort_order` | integer                     | no   | 0       |
| `created_at` | timestamp without time zone | yes  |         |
| `updated_at` | timestamp without time zone | yes  |         |

Constraints:

- `subjects_slug_check: CHECK (((slug)::text ~ '^[^\s/?#]+$'::text))`
- `subjects_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `subjects_tenant_id_id_unique: UNIQUE (tenant_id, id)`
- `subjects_tenant_id_slug_unique: UNIQUE (tenant_id, slug)`

### `subscription_addons`

| Column               | Type                        | Null | Default |
| -------------------- | --------------------------- | ---- | ------- |
| `id`                 | uuid                        | no   |         |
| `tenant_id`          | uuid                        | no   |         |
| `subscription_id`    | uuid                        | no   |         |
| `addon_id`           | uuid                        | no   |         |
| `quantity`           | smallint                    | no   |         |
| `scheduled_quantity` | smallint                    | yes  |         |
| `created_at`         | timestamp without time zone | yes  |         |
| `updated_at`         | timestamp without time zone | yes  |         |

Constraints:

- `subscription_addons_quantity_check: CHECK ((quantity >= 0))`
- `subscription_addons_addon_fk: FOREIGN KEY (addon_id) REFERENCES addons(id) ON DELETE RESTRICT`
- `subscription_addons_subscription_id_tenant_fk: FOREIGN KEY (tenant_id, subscription_id) REFERENCES subscriptions(tenant_id, id) ON DELETE CASCADE`
- `subscription_addons_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `subscription_addons_tenant_id_id_unique: UNIQUE (tenant_id, id)`
- `subscription_addons_tenant_id_subscription_id_addon_id_unique: UNIQUE (tenant_id, subscription_id, addon_id)`

### `subscription_events`

| Column            | Type                        | Null | Default           |
| ----------------- | --------------------------- | ---- | ----------------- |
| `id`              | uuid                        | no   |                   |
| `tenant_id`       | uuid                        | no   |                   |
| `subscription_id` | uuid                        | no   |                   |
| `type`            | character varying(32)       | no   |                   |
| `from_status`     | character varying(12)       | yes  |                   |
| `to_status`       | character varying(12)       | yes  |                   |
| `data`            | jsonb                       | yes  |                   |
| `actor_user_id`   | uuid                        | yes  |                   |
| `occurred_at`     | timestamp without time zone | no   |                   |
| `created_at`      | timestamp without time zone | no   | CURRENT_TIMESTAMP |

Constraints:

- `subscription_events_subscription_id_tenant_fk: FOREIGN KEY (tenant_id, subscription_id) REFERENCES subscriptions(tenant_id, id) ON DELETE CASCADE`
- `subscription_events_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `subscription_events_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `subscriptions`

| Column                 | Type                        | Null | Default                         |
| ---------------------- | --------------------------- | ---- | ------------------------------- |
| `id`                   | uuid                        | no   |                                 |
| `tenant_id`            | uuid                        | no   |                                 |
| `plan_id`              | uuid                        | no   |                                 |
| `status`               | character varying(12)       | no   |                                 |
| `kind`                 | character varying(12)       | no   | 'self_serve'::character varying |
| `interval`             | character varying(8)        | yes  |                                 |
| `currency`             | character(3)                | no   | 'EGP'::bpchar                   |
| `price_override_minor` | bigint                      | yes  |                                 |
| `period_amount_minor`  | bigint                      | no   | '0'::bigint                     |
| `current_period_start` | timestamp without time zone | yes  |                                 |
| `current_period_end`   | timestamp without time zone | yes  |                                 |
| `trial_ends_at`        | timestamp without time zone | yes  |                                 |
| `grace_ends_at`        | timestamp without time zone | yes  |                                 |
| `read_only_ends_at`    | timestamp without time zone | yes  |                                 |
| `auto_renew`           | boolean                     | no   | true                            |
| `cancel_at_period_end` | boolean                     | no   | false                           |
| `cancel_reason`        | character varying(500)      | yes  |                                 |
| `scheduled_plan_id`    | uuid                        | yes  |                                 |
| `scheduled_interval`   | character varying(8)        | yes  |                                 |
| `contract_reference`   | character varying(120)      | yes  |                                 |
| `contract_notes`       | text                        | yes  |                                 |
| `locked_at`            | timestamp without time zone | yes  |                                 |
| `lock_reason`          | character varying(500)      | yes  |                                 |
| `cancelled_at`         | timestamp without time zone | yes  |                                 |
| `suspended_at`         | timestamp without time zone | yes  |                                 |
| `activated_at`         | timestamp without time zone | yes  |                                 |
| `created_at`           | timestamp without time zone | yes  |                                 |
| `updated_at`           | timestamp without time zone | yes  |                                 |

Constraints:

- `subscriptions_interval_check: CHECK ((("interval" IS NULL) OR (("interval")::text = ANY ((ARRAY['month'::character varying, 'year'::character varying])::text[]))))`
- `subscriptions_kind_check: CHECK (((kind)::text = ANY ((ARRAY['self_serve'::character varying, 'manual'::character varying, 'enterprise'::character varying])::text[])))`
- `subscriptions_period_check: CHECK (((current_period_end IS NULL) OR (current_period_start IS NULL) OR (current_period_end > current_period_start)))`
- `subscriptions_scheduled_interval_check: CHECK (((scheduled_interval IS NULL) OR ((scheduled_interval)::text = ANY ((ARRAY['month'::character varying, 'year'::character varying])::text[]))))`
- `subscriptions_status_check: CHECK (((status)::text = ANY ((ARRAY['trialing'::character varying, 'active'::character varying, 'past_due'::character varying, 'read_only'::character varying, 'suspended'::character varying, 'cancelled'::character varying])::text[])))`
- `subscriptions_plan_fk: FOREIGN KEY (plan_id) REFERENCES plans(id) ON DELETE RESTRICT`
- `subscriptions_scheduled_plan_fk: FOREIGN KEY (scheduled_plan_id) REFERENCES plans(id) ON DELETE SET NULL`
- `subscriptions_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE RESTRICT`
- `subscriptions_tenant_id_id_unique: UNIQUE (tenant_id, id)`
- `subscriptions_tenant_id_unique: UNIQUE (tenant_id)`

### `support_access_grants`

| Column         | Type                        | Null | Default                        |
| -------------- | --------------------------- | ---- | ------------------------------ |
| `id`           | uuid                        | no   |                                |
| `tenant_id`    | uuid                        | no   |                                |
| `requested_by` | uuid                        | yes  |                                |
| `reason`       | character varying(500)      | no   |                                |
| `ticket_id`    | uuid                        | yes  |                                |
| `hours`        | smallint                    | no   |                                |
| `status`       | character varying(10)       | no   | 'requested'::character varying |
| `decided_by`   | uuid                        | yes  |                                |
| `decided_at`   | timestamp without time zone | yes  |                                |
| `expires_at`   | timestamp without time zone | yes  |                                |
| `revoked_by`   | uuid                        | yes  |                                |
| `revoked_at`   | timestamp without time zone | yes  |                                |
| `created_at`   | timestamp without time zone | yes  |                                |
| `updated_at`   | timestamp without time zone | yes  |                                |

Constraints:

- `support_access_grants_active_has_expiry: CHECK ((((status)::text <> 'active'::text) OR (expires_at IS NOT NULL)))`
- `support_access_grants_hours_check: CHECK (((hours >= 1) AND (hours <= 168)))`
- `support_access_grants_status_check: CHECK (((status)::text = ANY ((ARRAY['requested'::character varying, 'active'::character varying, 'declined'::character varying, 'revoked'::character varying, 'withdrawn'::character varying])::text[])))`
- `support_access_grants_decided_by_tenant_fk: FOREIGN KEY (tenant_id, decided_by) REFERENCES memberships(tenant_id, id) ON DELETE SET NULL (decided_by)`
- `support_access_grants_requested_by_foreign: FOREIGN KEY (requested_by) REFERENCES users(id) ON DELETE SET NULL`
- `support_access_grants_revoked_by_foreign: FOREIGN KEY (revoked_by) REFERENCES users(id) ON DELETE SET NULL`
- `support_access_grants_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `support_access_grants_ticket_id_tenant_fk: FOREIGN KEY (tenant_id, ticket_id) REFERENCES support_tickets(tenant_id, id) ON DELETE SET NULL (ticket_id)`
- `support_access_grants_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `support_ticket_messages`

| Column       | Type                        | Null | Default           |
| ------------ | --------------------------- | ---- | ----------------- |
| `id`         | uuid                        | no   |                   |
| `tenant_id`  | uuid                        | no   |                   |
| `ticket_id`  | uuid                        | no   |                   |
| `author_id`  | uuid                        | yes  |                   |
| `side`       | character varying(8)        | no   |                   |
| `body`       | text                        | no   |                   |
| `internal`   | boolean                     | no   | false             |
| `created_at` | timestamp without time zone | no   | CURRENT_TIMESTAMP |

Constraints:

- `support_ticket_messages_internal_check: CHECK (((NOT internal) OR ((side)::text = 'staff'::text)))`
- `support_ticket_messages_side_check: CHECK (((side)::text = ANY ((ARRAY['academy'::character varying, 'staff'::character varying])::text[])))`
- `support_ticket_messages_author_id_foreign: FOREIGN KEY (author_id) REFERENCES users(id) ON DELETE SET NULL`
- `support_ticket_messages_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `support_ticket_messages_ticket_id_tenant_fk: FOREIGN KEY (tenant_id, ticket_id) REFERENCES support_tickets(tenant_id, id) ON DELETE CASCADE`
- `support_ticket_messages_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `support_tickets`

| Column              | Type                        | Null | Default                     |
| ------------------- | --------------------------- | ---- | --------------------------- |
| `id`                | uuid                        | no   |                             |
| `tenant_id`         | uuid                        | no   |                             |
| `number`            | character varying(20)       | no   |                             |
| `opened_by`         | uuid                        | yes  |                             |
| `subject`           | character varying(200)      | no   |                             |
| `category`          | character varying(16)       | no   | 'other'::character varying  |
| `priority`          | character varying(8)        | no   | 'normal'::character varying |
| `status`            | character varying(12)       | no   | 'open'::character varying   |
| `assigned_staff_id` | uuid                        | yes  |                             |
| `last_message_at`   | timestamp without time zone | no   |                             |
| `closed_at`         | timestamp without time zone | yes  |                             |
| `created_at`        | timestamp without time zone | yes  |                             |
| `updated_at`        | timestamp without time zone | yes  |                             |

Constraints:

- `support_tickets_category_check: CHECK (((category)::text = ANY ((ARRAY['billing'::character varying, 'technical'::character varying, 'domains'::character varying, 'payments'::character varying, 'account'::character varying, 'other'::character varying])::text[])))`
- `support_tickets_priority_check: CHECK (((priority)::text = ANY ((ARRAY['low'::character varying, 'normal'::character varying, 'high'::character varying, 'urgent'::character varying])::text[])))`
- `support_tickets_status_check: CHECK (((status)::text = ANY ((ARRAY['open'::character varying, 'answered'::character varying, 'closed'::character varying])::text[])))`
- `support_tickets_opened_by_foreign: FOREIGN KEY (opened_by) REFERENCES users(id) ON DELETE SET NULL`
- `support_tickets_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `support_tickets_number_unique: UNIQUE (number)`
- `support_tickets_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `teacher_profiles`

| Column          | Type                        | Null | Default |
| --------------- | --------------------------- | ---- | ------- |
| `id`            | uuid                        | no   |         |
| `tenant_id`     | uuid                        | no   |         |
| `membership_id` | uuid                        | no   |         |
| `headline`      | character varying(160)      | yes  |         |
| `bio`           | text                        | yes  |         |
| `specialties`   | character varying(300)      | yes  |         |
| `photo_file_id` | uuid                        | yes  |         |
| `is_public`     | boolean                     | no   | false   |
| `sort_order`    | integer                     | no   | 0       |
| `created_at`    | timestamp without time zone | yes  |         |
| `updated_at`    | timestamp without time zone | yes  |         |

Constraints:

- `teacher_profiles_membership_id_tenant_fk: FOREIGN KEY (tenant_id, membership_id) REFERENCES memberships(tenant_id, id) ON DELETE CASCADE`
- `teacher_profiles_photo_file_id_tenant_fk: FOREIGN KEY (tenant_id, photo_file_id) REFERENCES files(tenant_id, id) ON DELETE SET NULL (photo_file_id)`
- `teacher_profiles_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `teacher_profiles_tenant_id_id_unique: UNIQUE (tenant_id, id)`
- `teacher_profiles_tenant_id_membership_id_unique: UNIQUE (tenant_id, membership_id)`

### `tenant_domains`

| Column               | Type                        | Null | Default                      |
| -------------------- | --------------------------- | ---- | ---------------------------- |
| `id`                 | uuid                        | no   |                              |
| `tenant_id`          | uuid                        | no   |                              |
| `host`               | character varying(255)      | no   |                              |
| `kind`               | character varying(16)       | no   |                              |
| `dns_status`         | character varying(16)       | no   | 'pending'::character varying |
| `cert_status`        | character varying(16)       | no   | 'pending'::character varying |
| `is_primary`         | boolean                     | no   | false                        |
| `verified_at`        | timestamp without time zone | yes  |                              |
| `created_at`         | timestamp without time zone | yes  |                              |
| `updated_at`         | timestamp without time zone | yes  |                              |
| `verification_token` | character varying(64)       | yes  |                              |
| `provider_ref`       | character varying(64)       | yes  |                              |
| `dns_verified_at`    | timestamp without time zone | yes  |                              |
| `last_checked_at`    | timestamp without time zone | yes  |                              |
| `last_error`         | character varying(500)      | yes  |                              |

Constraints:

- `tenant_domains_cert_status_check: CHECK (((cert_status)::text = ANY ((ARRAY['pending'::character varying, 'active'::character varying, 'failed'::character varying])::text[])))`
- `tenant_domains_dns_status_check: CHECK (((dns_status)::text = ANY ((ARRAY['pending'::character varying, 'active'::character varying, 'failed'::character varying])::text[])))`
- `tenant_domains_host_lower: CHECK (((host)::text = lower((host)::text)))`
- `tenant_domains_kind_check: CHECK (((kind)::text = ANY ((ARRAY['subdomain'::character varying, 'custom'::character varying])::text[])))`
- `tenant_domains_primary_verified: CHECK (((NOT is_primary) OR (verified_at IS NOT NULL)))`
- `tenant_domains_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `tenant_domains_tenant_id_host_unique: UNIQUE (tenant_id, host)`
- `tenant_domains_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `tenant_entitlement_overrides`

| Column        | Type                        | Null | Default |
| ------------- | --------------------------- | ---- | ------- |
| `id`          | uuid                        | no   |         |
| `tenant_id`   | uuid                        | no   |         |
| `key`         | character varying(48)       | no   |         |
| `value`       | bigint                      | yes  |         |
| `reason`      | character varying(500)      | no   |         |
| `approved_by` | uuid                        | yes  |         |
| `expires_at`  | timestamp without time zone | yes  |         |
| `created_at`  | timestamp without time zone | yes  |         |
| `updated_at`  | timestamp without time zone | yes  |         |

Constraints:

- `tenant_entitlement_overrides_value_check: CHECK (((value IS NULL) OR (value >= 0)))`
- `tenant_entitlement_overrides_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `tenant_entitlement_overrides_tenant_id_id_unique: UNIQUE (tenant_id, id)`
- `tenant_entitlement_overrides_tenant_id_key_unique: UNIQUE (tenant_id, key)`

### `tenants`

| Column              | Type                        | Null | Default                           |
| ------------------- | --------------------------- | ---- | --------------------------------- |
| `id`                | uuid                        | no   |                                   |
| `type`              | character varying(16)       | no   |                                   |
| `slug`              | character varying(63)       | no   |                                   |
| `name`              | character varying(255)      | no   |                                   |
| `status`            | character varying(16)       | no   | 'trial'::character varying        |
| `default_locale`    | character varying(5)        | no   | 'ar'::character varying           |
| `timezone`          | character varying(64)       | no   | 'Africa/Cairo'::character varying |
| `db_connection_key` | character varying(64)       | yes  |                                   |
| `created_at`        | timestamp without time zone | yes  |                                   |
| `updated_at`        | timestamp without time zone | yes  |                                   |

Constraints:

- `tenants_slug_check: CHECK (((slug)::text ~ '^[a-z0-9](?:[a-z0-9-]{1,61}[a-z0-9])?$'::text))`
- `tenants_status_check: CHECK (((status)::text = ANY ((ARRAY['trial'::character varying, 'active'::character varying, 'past_due'::character varying, 'read_only'::character varying, 'suspended'::character varying, 'cancelled'::character varying])::text[])))`
- `tenants_type_check: CHECK (((type)::text = ANY ((ARRAY['individual'::character varying, 'institution'::character varying])::text[])))`
- `tenants_slug_unique: UNIQUE (slug)`

### `usage_counters`

| Column       | Type                        | Null | Default     |
| ------------ | --------------------------- | ---- | ----------- |
| `id`         | uuid                        | no   |             |
| `tenant_id`  | uuid                        | no   |             |
| `metric`     | character varying(32)       | no   |             |
| `period`     | date                        | no   |             |
| `value`      | bigint                      | no   | '0'::bigint |
| `created_at` | timestamp without time zone | yes  |             |
| `updated_at` | timestamp without time zone | yes  |             |

Constraints:

- `usage_counters_metric_check: CHECK (((metric)::text = ANY ((ARRAY['bandwidth_bytes'::character varying, 'video_storage_bytes'::character varying])::text[])))`
- `usage_counters_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `usage_counters_tenant_id_id_unique: UNIQUE (tenant_id, id)`
- `usage_counters_tenant_id_metric_period_unique: UNIQUE (tenant_id, metric, period)`

### `users`

| Column                      | Type                        | Null | Default                     |
| --------------------------- | --------------------------- | ---- | --------------------------- |
| `id`                        | uuid                        | no   |                             |
| `name`                      | character varying(255)      | no   |                             |
| `email`                     | citext                      | no   |                             |
| `phone`                     | character varying(32)       | yes  |                             |
| `locale`                    | character varying(5)        | yes  |                             |
| `status`                    | character varying(16)       | no   | 'active'::character varying |
| `email_verified_at`         | timestamp without time zone | yes  |                             |
| `password`                  | character varying(255)      | no   |                             |
| `remember_token`            | character varying(100)      | yes  |                             |
| `created_at`                | timestamp without time zone | yes  |                             |
| `updated_at`                | timestamp without time zone | yes  |                             |
| `two_factor_secret`         | text                        | yes  |                             |
| `two_factor_recovery_codes` | text                        | yes  |                             |
| `two_factor_confirmed_at`   | timestamp without time zone | yes  |                             |
| `google_sub`                | character varying(255)      | yes  |                             |

Constraints:

- `users_status_check: CHECK (((status)::text = ANY ((ARRAY['active'::character varying, 'suspended'::character varying])::text[])))`
- `users_email_unique: UNIQUE (email)`
- `users_google_sub_unique: UNIQUE (google_sub)`

### `webhook_deliveries`

| Column            | Type                        | Null | Default                      |
| ----------------- | --------------------------- | ---- | ---------------------------- |
| `id`              | uuid                        | no   |                              |
| `tenant_id`       | uuid                        | no   |                              |
| `endpoint_id`     | uuid                        | no   |                              |
| `event`           | character varying(40)       | no   |                              |
| `payload`         | jsonb                       | no   |                              |
| `status`          | character varying(10)       | no   | 'pending'::character varying |
| `attempts`        | smallint                    | no   | '0'::smallint                |
| `response_code`   | smallint                    | yes  |                              |
| `last_error`      | character varying(300)      | yes  |                              |
| `next_attempt_at` | timestamp without time zone | yes  |                              |
| `delivered_at`    | timestamp without time zone | yes  |                              |
| `created_at`      | timestamp without time zone | yes  |                              |
| `updated_at`      | timestamp without time zone | yes  |                              |

Constraints:

- `webhook_deliveries_status_check: CHECK (((status)::text = ANY ((ARRAY['pending'::character varying, 'delivered'::character varying, 'failed'::character varying])::text[])))`
- `webhook_deliveries_endpoint_id_tenant_fk: FOREIGN KEY (tenant_id, endpoint_id) REFERENCES webhook_endpoints(tenant_id, id) ON DELETE CASCADE`
- `webhook_deliveries_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `webhook_deliveries_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `webhook_endpoints`

| Column            | Type                        | Null | Default       |
| ----------------- | --------------------------- | ---- | ------------- |
| `id`              | uuid                        | no   |               |
| `tenant_id`       | uuid                        | no   |               |
| `url`             | character varying(500)      | no   |               |
| `description`     | character varying(200)      | yes  |               |
| `events`          | jsonb                       | no   |               |
| `secret_enc`      | text                        | no   |               |
| `is_active`       | boolean                     | no   | true          |
| `failures_in_row` | smallint                    | no   | '0'::smallint |
| `disabled_at`     | timestamp without time zone | yes  |               |
| `created_by`      | uuid                        | yes  |               |
| `created_at`      | timestamp without time zone | yes  |               |
| `updated_at`      | timestamp without time zone | yes  |               |

Constraints:

- `webhook_endpoints_url_check: CHECK (((url)::text ~ '^https://'::text))`
- `webhook_endpoints_created_by_tenant_fk: FOREIGN KEY (tenant_id, created_by) REFERENCES memberships(tenant_id, id) ON DELETE SET NULL (created_by)`
- `webhook_endpoints_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `webhook_endpoints_tenant_id_id_unique: UNIQUE (tenant_id, id)`

### `weekly_summaries`

| Column                  | Type                        | Null | Default |
| ----------------------- | --------------------------- | ---- | ------- |
| `id`                    | uuid                        | no   |         |
| `tenant_id`             | uuid                        | no   |         |
| `student_membership_id` | uuid                        | no   |         |
| `week_start`            | date                        | no   |         |
| `summary`               | text                        | no   |         |
| `created_at`            | timestamp without time zone | no   |         |

Constraints:

- `weekly_summaries_student_membership_id_tenant_fk: FOREIGN KEY (tenant_id, student_membership_id) REFERENCES memberships(tenant_id, id) ON DELETE CASCADE`
- `weekly_summaries_tenant_id_foreign: FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE`
- `weekly_summaries_tenant_id_id_unique: UNIQUE (tenant_id, id)`
- `weekly_summaries_tenant_id_student_membership_id_week_start_uni: UNIQUE (tenant_id, student_membership_id, week_start)`
