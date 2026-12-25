# M3een documentation

The documentation set required by the project instructions (section 14), kept with the code so it changes in the same
pull request as the behaviour it describes. Status as of 25 December 2026 (v0.2 staging, `main` at `41fdfb9`, PRs up to #50; 663 tests passing in CI on that commit).

Status values: **Current** (matches `main`), **Generated** (produced from the code by a script in `docs/tools`),
**Partial** (written, with known gaps listed inside), **Not started**.

| #   | Deliverable                               | File                                                                                                                                                   | Language        | Status                                                                |
| --- | ----------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------ | --------------- | --------------------------------------------------------------------- |
| 1   | Product Requirements Document             | [product-requirements.md](product-requirements.md)                                                                                                     | English         | Current                                                               |
| 2   | Existing Marketplace Technical Audit      | [marketplace-audit.md](marketplace-audit.md)                                                                                                           | English         | Partial: public evidence only, no code or database access was given   |
| 3   | SaaS Technical Architecture               | [architecture.md](architecture.md)                                                                                                                     | English         | Current                                                               |
| 4   | Database Schema                           | [database-schema.md](database-schema.md)                                                                                                               | English         | Generated (`tools/schema-doc.sh`)                                     |
| 5   | Tenant Isolation Design                   | [tenant-isolation.md](tenant-isolation.md)                                                                                                             | English         | Current                                                               |
| 6   | User Roles and Permissions Matrix         | [roles-and-permissions.md](roles-and-permissions.md)                                                                                                   | English         | Generated (`tools/roles-matrix.php`)                                  |
| 7   | Payment Gateway Integration Specification | [payment-gateway-spec.md](payment-gateway-spec.md)                                                                                                     | English         | Current; gateways not yet sandbox-tested                              |
| 8   | Subscription Management Specification     | [subscription-spec.md](subscription-spec.md)                                                                                                           | English         | Current; prices and AI credits are drafts                             |
| 9   | White-Label Architecture                  | [white-label.md](white-label.md)                                                                                                                       | English         | Current                                                               |
| 10  | API Documentation                         | [api.md](api.md)                                                                                                                                       | English         | Current                                                               |
| 11  | Implementation Roadmap                    | [roadmap.md](roadmap.md)                                                                                                                               | English         | Current                                                               |
| 12  | Functional Test Cases                     | [functional-test-cases.md](functional-test-cases.md)                                                                                                   | English         | Current; catalogue generated (`tools/test-catalogue.py`)              |
| 13  | Security Test Report                      | [security-test-report.md](security-test-report.md)                                                                                                     | English         | Partial: phases 2 to 8 reviewed; PRs 19 to 50 and external scan to do |
| 14  | Deployment Documentation                  | [deployment.md](deployment.md), [sandbox-runs.md](sandbox-runs.md)                                                                                     | English         | Current for staging; production not set up                            |
| 15  | Administrator Manual                      | [manuals/en/admin-manual.md](manuals/en/admin-manual.md), [manuals/ar/admin-manual.md](manuals/ar/admin-manual.md)                                     | English, Arabic | Current                                                               |
| 16  | Teacher Manual                            | [manuals/en/teacher-manual.md](manuals/en/teacher-manual.md), [manuals/ar/teacher-manual.md](manuals/ar/teacher-manual.md)                             | English, Arabic | Current                                                               |
| 17  | Student Manual                            | [manuals/en/student-manual.md](manuals/en/student-manual.md), [manuals/ar/student-manual.md](manuals/ar/student-manual.md)                             | English, Arabic | Current                                                               |
| 18  | Release Notes                             | [manuals/en/release-notes-v0.2.md](manuals/en/release-notes-v0.2.md), [manuals/ar/release-notes-v0.2.md](manuals/ar/release-notes-v0.2.md) (v0.1 kept) | English, Arabic | Current (v0.2)                                                        |

User-facing documents (15 to 18) are in Arabic and English, with PDF copies in [manuals/pdf](manuals/pdf) built by
`docs/tools/manuals-pdf.mjs`. Technical documents (1 to 14) are in English, the language of
the code.

## Phase notes

Detailed design notes, decisions and deviations, written as each phase was built:
[phase 2](phase-2-foundation.md), [phase 3](phase-3-academy.md), phase 4 ([courses](phase-4-courses.md),
[people and classes](phase-4-people-classes.md), [exams](phase-4-exams.md),
[live and notifications](phase-4-live-notifications.md)), [phase 5](phase-5-payments.md), [phase 6](phase-6-billing.md),
[phase 7](phase-7-admin-institutions.md), [phase 8](phase-8-growth.md). Post-launch: [manual transfers](manual-transfers.md), [device limit](device-limit.md), [parents](parents.md), [grades](grades.md), [phone and Arabic review](phone-rtl-review.md), [placement test](placement-test.md), [course reviews](course-reviews.md), [lesson questions](lesson-questions.md), [memberships](memberships.md), [exam review](exam-review.md), [help desk](help-desk.md), [library](library.md), [promo video, announcement bar and share links](promo-and-sharing.md), [teacher earnings](teacher-earnings.md), [Egyptian SMS providers](sms-providers-egypt.md), [printable receipt](printable-receipt.md), [Google sign-in](google-sign-in.md), [video watermark](video-watermark.md), [embed lessons](embed-lessons.md). Phase 3: [students at risk](at-risk-students.md), [weak topics](weak-topics.md), [AI foundation](ai-foundation.md), [AI question generation](ai-question-generation.md), [AI essay feedback](ai-essay-feedback.md), [transcripts and summaries](ai-transcripts-summaries.md), [study assistant](ai-study-assistant.md), [parent summaries](ai-parent-summaries.md), [course suggestions](ai-course-suggestions.md).

## Keeping documents current

- A pull request that changes behaviour updates the matching document, and the manuals in both languages.
- After changing roles or permissions: `php docs/tools/roles-matrix.php . > docs/roles-and-permissions.md`.
- After a migration: `PGPASSWORD=… docs/tools/schema-doc.sh "host=… dbname=m3een user=m3een_migrator" > docs/database-schema.md`.
- After changing a manual: rebuild the PDFs with `npm i --no-save marked@15 playwright && node docs/tools/manuals-pdf.mjs`.
- After adding tests: regenerate the catalogue at the end of `functional-test-cases.md` with
  `python3 docs/tools/test-catalogue.py .`.
