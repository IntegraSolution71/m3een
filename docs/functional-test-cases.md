# Functional test cases

Deliverable 12. Every scenario family that the project instructions (section 13) ask for, with the automated tests that
cover it and the checks that still need a person or a real outside account. The full list of automated tests is generated
from the code at the end of this file (`python3 docs/tools/test-catalogue.py . `).

How the suite runs: `php artisan test` on PostgreSQL 16 with the real roles (`m3een_app` without `BYPASSRLS`), in CI on
every pull request and on `main` (`.github/workflows/tests.yml`). The isolation and audit suites run first as their own
step. Outside services (gateways, Zoom, Twilio, Meta, Bunny, Cloudflare) are replaced by recorded fake HTTP answers.

Status values: **Automated** (passes in CI), **Manual** (a person must run it), **Sandbox** (needs a provider test
account, see `docs/sandbox-runs.md`), **Not started**.

## Scenarios

| #   | Scenario (project instructions §13)                | Covered by                                                                                                                                                                                                                                   | Status                                                                                                                |
| --- | -------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------- |
| 1   | Tenant registration                                | `Tenancy/AcademyProvisioningTest`, `Tenancy/AcademyHandoffTest`, `Auth/RegistrationTest`, `Identity/AcademyMembershipTest`, `Auth/GoogleSignInTest`                                                                                          | Automated                                                                                                             |
| 2   | Tenant isolation                                   | All 16 files in `tests/Feature/Isolation` (row-level security on every tenant table, composite keys, 404 for another academy's ids on every route, API tokens, jobs, webhooks)                                                               | Automated                                                                                                             |
| 3   | User permissions                                   | `Identity/RolesAndPermissionsTest`, `Identity/MfaRequirementTest`, `Organization/StaffAndRolesTest` (no-escalation rules)                                                                                                                    | Automated                                                                                                             |
| 4   | Institutional access                               | `Organization/InstitutionStructureTest`, `Organization/InstitutionReportsTest`, branch scopes in `People/StudentsAndParentsTest`                                                                                                             | Automated                                                                                                             |
| 5   | Custom domains                                     | `Academy/CustomDomainTest` (DNS checks, pending claims, squatting, SSL provider faked)                                                                                                                                                       | Automated; **Sandbox** for Cloudflare for SaaS                                                                        |
| 6   | Academy branding                                   | `Academy/BrandingTest`, `Academy/AcademySiteTest`, `Academy/SiteTemplatesTest`, `Academy/AcademyTemplateTest`                                                                                                                                | Automated; **Manual** visual review                                                                                   |
| 7   | Course creation                                    | `Courses/CourseManagementTest`, `Courses/BundleTest`, `Courses/VideoTest`, `Courses/CourseApiTest`, `Courses/EmbedLessonTest`, `Courses/VideoWatermarkTest`                                                                                  | Automated; **Sandbox** for Bunny Stream                                                                               |
| 8   | Student enrollment                                 | `Learning/EnrollmentTest`, `Learning/ProgressionTest`, `Learning/DeviceLimitTest`, `Courses/BundleTest`, `Payments/MembershipTest`, `People/GradeLevelsTest`, `Marketing/CouponTest` (100% coupons)                                          | Automated                                                                                                             |
| 9   | Payment processing                                 | `Payments/CheckoutTest`, `Payments/GatewayAccountTest`, `Payments/OtherGatewaysTest`, `Payments/ManualTransferTest` (receipt review), `People/ParentLinkingTest` (parent pays), `Payments/OrderReceiptTest`                                  | Automated with fakes; **Sandbox** per gateway                                                                         |
| 10  | Webhook security                                   | Signature, stale timestamp and unknown-id cases in `Payments/*`, `Billing/BillingPaymentsTest`, `Live/LiveSessionTest`, `Messaging/MessagingTest`, `Integrations/WebhookTest`, `Security/SafeUrlTest`                                        | Automated                                                                                                             |
| 11  | Duplicate payment prevention                       | Idempotent webhooks and `duplicate_payment` issues in `Payments/CheckoutTest`, `Payments/ReconcileAndReportTest`; double-pay flags in `Billing/BillingPaymentsTest`                                                                          | Automated                                                                                                             |
| 12  | Refunds                                            | `Payments/RefundTest`, refunds in `Billing/AdminBillingTest`                                                                                                                                                                                 | Automated; **Sandbox** per gateway                                                                                    |
| 13  | Subscription renewals                              | `Billing/SubscriptionLifecycleTest`, `Billing/PlanChangeTest`, `Billing/BillingPaymentsTest`                                                                                                                                                 | Automated; **Sandbox** for Bedaya's Paymob                                                                            |
| 14  | Subscription expiration                            | `Billing/SubscriptionLifecycleTest` (trial → read-only → suspended, data kept), `Billing/ReadOnlyStudentWorkTest`, `Billing/PlanLimitsTest`                                                                                                  | Automated                                                                                                             |
| 15  | Data recovery                                      | Restore drill in `docs/deployment.md`                                                                                                                                                                                                        | **Not started** (needs off-site backups first)                                                                        |
| 16  | Performance                                        | None                                                                                                                                                                                                                                         | **Not started** (load test on staging before launch)                                                                  |
| 17  | Mobile responsiveness                              | Phone-width review of the main screens (`docs/phone-rtl-review.md`, PR #26)                                                                                                                                                                  | **Manual**: done on 15 Dec 2026 for the screens of that time; repeat for later features                               |
| 18  | Arabic and RTL                                     | `LocalizationTest` (Arabic and right to left by default, language switch, Arabic validation messages), `TranslationCoverageTest` (every `t()` string in `resources/js` has an Arabic translation)                                            | Automated; **Manual** visual RTL review of features added after PR #26                                                |
| 19  | Security hardening                                 | `Security/HardeningTest`, `Security/AccountLinkHostTest`, `Operations/ProductionReadinessTest`, `Audit/AuditLogTest`                                                                                                                         | Automated; see `docs/security-test-report.md`                                                                         |
| 20  | Cross-tenant security before release               | Isolation suite above plus an external scan                                                                                                                                                                                                  | Automated; external scan **Not started**; review of PRs 19 to 50 **Not started** (see `docs/security-test-report.md`) |
| 21  | Learning and growth features (post-launch Phase 2) | `Assessments/PlacementTestTest`, `Learning/CourseReviewTest`, `Learning/LessonQuestionTest`, `Assessments/ExamReviewTest`, `HelpDesk/HelpDeskTest`, `Library/LibraryTest`, `Payments/TeacherEarningsTest`, `Messaging/LocalSmsProvidersTest` | Automated; **Sandbox** for CEQUENS, SMS Misr, Google                                                                  |
| 22  | Insights (students at risk, weak topics)           | `Insights/AtRiskStudentsTest`, `Insights/WeakTopicsTest`                                                                                                                                                                                     | Automated                                                                                                             |
| 23  | AI features                                        | All 8 files in `tests/Feature/Ai` (fake provider; recorded HTTP for the Anthropic adapter; opt-in, credits, daily cap, no names in prompts)                                                                                                  | Automated with fakes; **Sandbox** with M3een's API key; **Manual** Arabic review                                      |

## Manual test script for staging (v0.1, extended for v0.2)

Run with test data only. Use two academies (A and B) and separate browsers or private windows per person.

| #   | Steps                                                                                                             | Expected                                                                               |
| --- | ----------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------- |
| M1  | Sign up on app.m3een.io, verify e-mail, create academy A (individual) and B (institution)                         | Each opens on its own `name.m3een.io` with default branding                            |
| M2  | In A, change logo, colours and fonts; open the public home page                                                   | The home, catalogue, login and dashboard all show A's brand; B is unchanged            |
| M3  | Create a course in A with a free lesson, a text lesson and a quiz; publish                                        | Course appears in A's catalogue only                                                   |
| M4  | As a new person, sign up on A's site and enrol in the free course                                                 | Becomes a student of A only; "My courses" shows the course                             |
| M5  | Copy a course URL from A and open it on B's address                                                               | 404                                                                                    |
| M6  | Take the quiz with a timer; let the time run out                                                                  | Attempt is handed in by itself with the saved answers                                  |
| M7  | Link a parent by e-mail; sign in as the parent                                                                    | "My children" shows the child's progress and released results only                     |
| M8  | Connect a gateway in test mode (after sandbox accounts exist); buy a paid course                                  | Course opens only after the gateway confirms; refund ends access                       |
| M9  | Schedule a link live session for a class                                                                          | Student sees the join button from 15 minutes before                                    |
| M10 | On admin.m3een.io, request support access to A; approve as A's owner for 1 hour                                   | Staff see the read-only view; A's audit log lists each page; access stops after revoke |
| M11 | Suspend B from the console                                                                                        | B's visitors see a notice; B's owner can still open billing and support                |
| M12 | Switch language on each screen above, on a phone-width window                                                     | Arabic is right to left and nothing overlaps                                           |
| M13 | In A, add a transfer account; as a student, pay by transfer and upload a receipt; approve it as the owner         | Course opens after approval; rejecting shows the reason to the student                 |
| M14 | Set devices per student to 1; open a lesson in a second browser                                                   | "Device limit reached"; freeing the device lets the second browser in                  |
| M15 | As a student, make a code on Family; as a parent, enter it; buy a course for the child                            | Parent sees the child; the course is the child's; both get the payment notice          |
| M16 | Publish a placement test with two bands; take it as a visitor, then sign up                                       | Band and courses shown; the result is on the new account                               |
| M17 | Ask a question under a lesson; answer it as the teacher; send a contact form message and reply from the help desk | Notifications and e-mails arrive; the visitor's private link shows the reply           |
| M18 | With AI off (staging default), open the AI page and a lesson                                                      | AI page says AI is not set up; no assistant on the lesson                              |

618 test methods in 112 files.

### Academy

**`tests/Feature/Academy/AcademySiteTest.php`** (11)

- a new academy has a working home about contact and courses page
- the owner edits a page and unknown fields are dropped
- links that could run script or leave the site unsafely are refused
- a draft page is hidden but the home page cannot be a draft
- an english version is served to english visitors and arabic is the fallback
- page editing needs the settings permission
- sign up checks whether an address is free
- the hand off link can open a page inside the academy but never another site
- academy mail carries the academy name and reply to
- the sender name cannot inject mail headers
- the email settings are visible to admins and changeable only by the owner

**`tests/Feature/Academy/AcademyTemplateTest.php`** (14)

- a new academy gets the full homepage template
- two academies show their own brand sections and courses
- data sections never show another academys courses teachers or categories
- unknown sections and too many sections are refused
- hidden sections and promos outside their dates are not shown
- the course page shows outcomes and an earlier price above the price
- only public active teachers have a profile page
- the catalogue filters by price and sorts
- the homepage cover image is kept in the academys files
- the dashboard shows a students own learning and no staff overview
- the owner sees the academy overview and setup checklist
- a teacher without academy wide rights gets no overview
- the page title is the academys name not m3een
- each academy has its own sitemap and robots file

**`tests/Feature/Academy/BrandingTest.php`** (11)

- a new academy starts with default branding
- the owner updates the brand and every page on the academy host shows it
- the central site and other academies do not get the brand
- unsafe or invalid values are refused
- only people with the settings permission can change branding
- the logo is stored under the academys prefix and served only from its host
- replacing or removing the logo deletes the old file
- svg and oversized files are refused
- a file row cannot point outside its academys prefix
- text colour is chosen for contrast
- branding rows are isolated between academies

**`tests/Feature/Academy/CustomDomainTest.php`** (13)

- the owner adds a domain and sees the dns records to create
- bad hosts are refused
- arabic domain names are stored in their ascii form
- the domain connects only after ownership and routing are proven
- an apex domain may point a records at m3een
- an academy cannot squat a domain it does not control
- a connected domain can become the main address and be removed
- a pending domain cannot be the main address and the m3een address cannot be removed
- an academy cannot touch another academys domain
- staff without the domain permission cannot manage domains
- the scheduler checks pending domains inside each academys scope
- cloudflare for saas issues the certificate before the domain goes live
- a blocked cloudflare hostname is reported as failed

**`tests/Feature/Academy/SiteTemplatesTest.php`** (9)

- a new academy uses the classic template and pages receive it
- the owner switches template and every public page and sign in follow it
- templates not made for the academy type are refused
- switching keeps colours and fonts unless the owner takes the templates style
- arranging the homepage reorders every language without losing a section
- arrange keeps unknown types and repeats in their order at the end
- only settings managers of this academy can change the template
- the creator hero shows the lead teacher and the school hero shows figures
- the database refuses an unknown template

### Ai

**`tests/Feature/Ai/AiEssayFeedbackTest.php`** (3)

- a grader gets a clamped suggestion and nothing is saved
- only essay answers of graders with ai on
- an unreadable reply is an error

**`tests/Feature/Ai/AiFoundationTest.php`** (8)

- ai is off until the academy turns it on
- only settings managers see the page
- a call is logged with credits but never the text
- monthly credits and plan entitlement are enforced
- students have a daily cap and failures cost nothing
- no provider means not configured
- one academys usage does not count for another
- credit maths and scrubbing

**`tests/Feature/Ai/AiLessonTranscriptsTest.php`** (4)

- transcription charges credits and the webhook fills the transcript
- bunny is asked to transcribe and captions are read from the pull zone
- staff can type a transcript and publish an edited ai summary
- the question generator offers lessons that only have a transcript

**`tests/Feature/Ai/AiQuestionGenerationTest.php`** (4)

- the bank hides ai until the academy turns it on
- drafts come from the lesson and bad ones are dropped
- input is checked and other people are refused
- an empty or refused reply saves nothing

**`tests/Feature/Ai/AnthropicProviderTest.php`** (3)

- it sends a cached system prompt and reads the reply
- a schema asks for structured output
- refusals and errors

**`tests/Feature/Ai/CourseSuggestionsTest.php`** (2)

- no ai means no suggestions
- suggestions come from listed courses and are kept for a week

**`tests/Feature/Ai/ParentWeeklySummaryTest.php`** (3)

- nothing is written until the academy turns it on
- the summary is written once a week and shown to the parent
- owners turn it on from the ai page

**`tests/Feature/Ai/StudyAssistantTest.php`** (5)

- the lesson page hides the assistant until ai is on
- answers come from open lessons and no text is stored
- the daily cap stops questions
- people without access cannot ask
- a long course keeps the current lesson and the best matches

### Analytics

**`tests/Feature/Analytics/AnalyticsTest.php`** (3)

- totals days and courses for the whole academy
- branch managers see their branches without money and teachers see nothing
- sales include discounts and the export needs advanced reports

### Assessments

**`tests/Feature/Assessments/ExamFlowTest.php`** (10)

- a teacher builds and publishes an exam from a bank
- a student takes an exam and is graded automatically
- saving refuses options and questions from outside the attempt
- attempt limits windows and enrollment decide who may start
- the clock hands in an attempt with what was saved
- the closing time shortens the deadline
- essays and files are graded by hand and released to student and parent
- only graders grade and only after hand in
- passing the exam of a quiz lesson completes the lesson
- an exam with attempts keeps its questions

**`tests/Feature/Assessments/ExamReviewTest.php`** (5)

- staff give one student an extra attempt
- changing the key remarks every handed in attempt
- full marks for everyone and new accepted answers
- analysis and csv show how each question went
- another academy cannot reach the tools

**`tests/Feature/Assessments/PlacementTestTest.php`** (7)

- a teacher builds a placement test with bands
- a placement test cannot hold hand graded questions
- a visitor takes the test and gets suggested courses
- a low score gets the lower band
- a visitors result becomes theirs when they sign up
- someone else cannot open a result
- drafts other academies and the exam list do not show it

**`tests/Feature/Assessments/QuestionBankTest.php`** (5)

- a teacher builds a bank with every question type
- questions need valid right answers
- only staff who may build exams for the course reach its banks
- an answered question keeps its answer key and is hidden rather than deleted
- short answers ignore case spacing and arabic letter forms

### Audit

**`tests/Feature/Audit/AuditLogTest.php`** (7)

- creating an academy is recorded in that academys log
- signing in on an academy is recorded for that academy only
- secrets are never written to the log
- entries cannot be changed or deleted
- an academy cannot read platform events or other academies entries
- an academy cannot write an entry for another academy or the platform
- the owner sees the audit page and a student does not

### Auth

**`tests/Feature/Auth/AuthenticationTest.php`** (6)

- login screen can be rendered
- users can authenticate using the login screen
- users with two factor enabled are redirected to two factor challenge
- users can not authenticate with invalid password
- users can logout
- users are rate limited

**`tests/Feature/Auth/EmailVerificationTest.php`** (7)

- email verification screen can be rendered
- unverified users are redirected to the email verification prompt
- email can be verified
- email is not verified with invalid hash
- email is not verified with invalid user id
- verified user is redirected to dashboard from verification prompt
- already verified user visiting verification link is redirected without firing event again

**`tests/Feature/Auth/GoogleSignInTest.php`** (8)

- a new person signs up on app with google
- an academy sign in returns to the same academy once and only in the same browser
- a new person from an academy becomes its student
- a forged return note is refused
- an unverified google email is refused
- an unverified local account loses its password when google claims it
- two factor still applies
- the button shows only where google is set up

**`tests/Feature/Auth/PasswordConfirmationTest.php`** (2)

- confirm password screen can be rendered
- password confirmation requires authentication

**`tests/Feature/Auth/PasswordResetTest.php`** (5)

- reset password link screen can be rendered
- reset password link can be requested
- reset password screen can be rendered
- password can be reset with valid token
- password cannot be reset with invalid token

**`tests/Feature/Auth/RegistrationTest.php`** (2)

- registration screen can be rendered
- new users can register

**`tests/Feature/Auth/TwoFactorChallengeTest.php`** (2)

- two factor challenge redirects to login when not authenticated
- two factor challenge can be rendered

**`tests/Feature/Auth/VerificationNotificationTest.php`** (2)

- sends verification notification
- does not send verification notification if email is verified

### Billing

**`tests/Feature/Billing/AdminBillingTest.php`** (7)

- billing pages follow staff permissions
- the super admin edits prices and limits and the next invoice uses them
- billing rules are settings not code
- an enterprise contract with a negotiated price and limits
- finance issues a service invoice voids invoices and records refunds
- extending a trial and locking an academy
- an override can be removed and an unknown academy is a 404

**`tests/Feature/Billing/BillingPaymentsTest.php`** (11)

- paying online uses bedayas account not the academys
- a signed webhook pays the invoice once and writes bedayas ledger only
- a webhook with a bad signature or for another provider is refused
- the return page does not trust the address and asks the gateway
- the billing run picks up a payment whose webhook never came
- an underpayment is flagged for review and does not activate
- a failed payment keeps the invoice open and tells the owner
- bedayas ledger is append only and payments cannot be changed
- a refund is a negative ledger row and cannot exceed what was paid
- the same bank transfer recorded twice counts once
- without a configured gateway the owner is told to pay by transfer

**`tests/Feature/Billing/PlanChangeTest.php`** (8)

- an upgrade mid period is invoiced with a credit and starts when paid
- a downgrade waits for the end of the paid period
- choosing the current plan again withdraws a scheduled downgrade
- monthly to yearly is an upgrade and yearly to monthly waits
- adding add on units bills the rest of the period and raises the limit
- removing add on units takes effect at renewal
- an add on not offered on the plan or above its maximum is refused
- add ons need an active paid plan

**`tests/Feature/Billing/PlanLimitsTest.php`** (10)

- the trial allows three published courses
- the active student limit blocks manual enrollment but never a paid order
- buying a course is refused once the student limit is full
- custom domains need a plan that includes them
- hiding powered by m3een is a professional feature
- exports and api tokens are plan features
- live sessions per month and storage are limited
- an unlimited plan value is unlimited
- an override replaces the plan value until it expires
- reaching a limit by api answers with the limit

**`tests/Feature/Billing/ReadOnlyStudentWorkTest.php`** (1)

- students keep submitting while staff changes stay blocked

**`tests/Feature/Billing/SubscriptionLifecycleTest.php`** (10)

- a new academy starts a 14 day free trial
- choosing a plan issues an invoice and paying it activates the academy
- yearly billing costs ten months and runs a year
- a trial that ends unpaid becomes read only then suspended and nothing is deleted
- a suspended academy comes back when a plan is paid
- renewal is invoiced before the period ends and paying it extends the period
- an unpaid renewal gives a grace period then read only and paying late restores it
- cancelling keeps the paid period then closes without deleting
- only the owner changes the plan and accountants can only look
- a hidden or trial plan cannot be chosen

### Certificates

**`tests/Feature/Certificates/CertificateTest.php`** (5)

- completing a course with certificates on issues one that anyone can verify
- no certificate when the course does not offer one
- staff issue revoke and restore by hand and templates set the wording
- only staff issue certificates and only settings managers edit templates
- the course editor turns certificates on

### Classes

**`tests/Feature/Classes/AttendanceTest.php`** (4)

- a teacher runs a class takes attendance and everyone sees it
- attendance is only for students of the class
- a teacher cannot run another teachers class and students cannot run classes
- a session with attendance is cancelled not deleted

### Courses

**`tests/Feature/Courses/BundleTest.php`** (4)

- the owner builds and publishes a bundle
- enrolling in a bundle opens every course and ending it keeps courses taken separately
- a student takes a free bundle but not a priced one
- draft bundles are not shown and teachers cannot manage bundles

**`tests/Feature/Courses/CourseApiTest.php`** (2)

- the owner lists courses and enrolls a member over the api
- a student token cannot read courses or enroll

**`tests/Feature/Courses/CourseManagementTest.php`** (13)

- an owner creates a course with a first section and is its lead teacher
- the owner saves details price and prerequisites
- a course cannot require itself
- a teacher edits their own course but cannot set its price or publish it
- a teacher cannot open another teachers course
- a teacher made lead teacher by the owner may edit the course
- a student cannot manage courses
- a course is published only with a published lesson
- reordering moves lessons between sections and refuses foreign ids
- a lesson cannot be edited through another courses address
- cover upload is stored under the academy prefix
- a course with students is archived not deleted
- categories and subjects are managed by the owner

**`tests/Feature/Courses/EmbedLessonTest.php`** (1)

- a teacher adds an embed lesson and students see the frame

**`tests/Feature/Courses/VideoTest.php`** (6)

- starting an upload creates the video at bunny and signs a tus ticket
- a teacher without the course cannot start an upload
- playback links are signed per view with the token key
- only people who may open the lesson get a playback link
- the webhook with a valid signature marks the video ready in its own academy
- the webhook refuses a bad signature

**`tests/Feature/Courses/VideoWatermarkTest.php`** (1)

- the owner turns it on and students get their name and email staff do not

### General

**`tests/Feature/DashboardTest.php`** (2)

- guests are redirected to the login page
- authenticated users can visit the dashboard

**`tests/Feature/ExampleTest.php`** (1)

- returns a successful response

**`tests/Feature/LocalizationTest.php`** (6)

- arabic and right to left by default
- switching to english
- the choice is saved on the account
- an academy can default to english
- validation messages are in arabic
- unsupported languages are refused

**`tests/Feature/TranslationCoverageTest.php`** (2)

- every interface string has an arabic translation
- payment method names are translated

### HelpDesk

**`tests/Feature/HelpDesk/HelpDeskTest.php`** (4)

- a visitor writes and follows the conversation from the private link
- staff work the inbox and others cannot
- a member sees their own messages and gets replies in the app
- the form is validated and bots filling the hidden field are ignored

### Identity

**`tests/Feature/Identity/AcademyMembershipTest.php`** (7)

- signing up on an academy site makes you a student there only
- signing up on the central site joins no academy
- one account signs in on every academy it belongs to
- a signed in non member is offered to join and can join as a student
- a suspended member cannot use the academy
- a suspended academy shows a notice and keeps its data
- a read only academy refuses changes

**`tests/Feature/Identity/MfaRequirementTest.php`** (7)

- an owner without two factor is sent to set it up
- owner two factor can be made optional
- an owner with two factor gets in
- students and teachers are not forced to use two factor
- the admin site requires bedaya staff with two factor
- nobody can sign up on the admin site
- the application role cannot grant staff rights

**`tests/Feature/Identity/RolesAndPermissionsTest.php`** (7)

- default roles match the matrix configuration
- spot checks against the matrix
- own self and children scopes
- a branch manager works only inside their branch
- people without staff rights cannot manage members
- only an owner can make an owner and the last owner stays
- the api reports the callers roles and permissions

### Insights

**`tests/Feature/Insights/AtRiskStudentsTest.php`** (5)

- the owner sees every student at risk with reasons
- a teacher sees only their own courses and students see nothing
- the inactive days setting changes the list
- the weekly digest reaches owner teacher and opted in parents
- engagement score

**`tests/Feature/Insights/WeakTopicsTest.php`** (4)

- the course page shows class mastery and weak students
- only course staff see the topics page
- staff see every weak topic and parents only released ones
- the question bank saves a tidy topic

### Integrations

**`tests/Feature/Integrations/WebhookTest.php`** (8)

- the secret is shown once and enrollments are delivered signed
- events the endpoint did not choose are not sent
- webhooks need the api access feature
- private and plain http addresses are refused
- a failed delivery is retried later and the endpoint is switched off after many failures
- a test ping and a redelivery can be sent by hand
- changing the address needs a recently confirmed password
- teachers cannot manage webhooks

### Isolation

**`tests/Feature/Isolation/AssessmentIsolationTest.php`** (5)

- the new tables are tenant tables with forced row level security
- row level security hides every row of another academy
- composite keys refuse every cross academy and cross course reference
- every new address answers 404 for another academys ids
- a person in both academies sees only this academys results

**`tests/Feature/Isolation/BillingIsolationTest.php`** (9)

- the new tables are tenant tables with forced row level security
- row level security hides every row of another academy
- an academy cannot write rows for another academy
- composite keys refuse every cross academy reference
- every academy billing address answers 404 for another academys invoice
- two academies may record the same receipt number
- usage counts only the academys own records
- a payment for one academys invoice never touches another
- the billing command keeps each academy in its own scope

**`tests/Feature/Isolation/CompositeForeignKeyTest.php`** (4)

- a role assignment cannot point at another tenants role
- a role assignment cannot point at another tenants membership
- a department cannot belong to another tenants branch
- a branch manager cannot be another tenants member

**`tests/Feature/Isolation/CourseIsolationTest.php`** (9)

- the new tables are tenant tables with forced row level security
- row level security hides another academys courses even without the app filter
- composite keys refuse every cross academy reference
- a lesson cannot sit in a section of another course of the same academy
- every manage route with a course id answers 404 for another academys course
- the catalogue and player never show another academys course
- a lesson file of another academy is not found even for its enrolled student
- lesson files need access to the lesson
- my courses lists only this academys enrollments for a person in both

**`tests/Feature/Isolation/CrossTenantApiTest.php`** (3)

- every api route with a record id returns 404 for another tenants record
- lists never include another tenants rows
- ids in a request body that belong to another tenant are not found

**`tests/Feature/Isolation/CrossTenantWebSweepTest.php`** (1)

- every academy address refuses another academys records

**`tests/Feature/Isolation/GrowthIsolationTest.php`** (6)

- the new tables are tenant tables with forced row level security
- row level security hides every row of another academy
- every address answers 404 for another academys ids
- another academys coupon code and link slug mean nothing here
- composite keys refuse cross academy references
- one academys twilio token cannot sign for another academys account

**`tests/Feature/Isolation/HostResolutionTest.php`** (5)

- unknown hosts get a plain 404
- each academy host serves its own academy
- an unverified custom domain serves nothing
- a domain already used by one academy cannot be verified by another
- an academy cannot see another academys domains

**`tests/Feature/Isolation/LiveAndNotificationIsolationTest.php`** (6)

- the new tables are tenant tables with forced row level security
- row level security hides every row of another academy
- composite keys refuse every cross academy reference
- every new address answers 404 for another academys ids
- one academys zoom webhook cannot touch another academys sessions
- a person in both academies sees only this academys notifications

**`tests/Feature/Isolation/NoTenantScopeTest.php`** (6)

- every tenant table returns no rows without a tenant in scope
- inserts fail without a tenant in scope
- a row for another tenant cannot be inserted from inside a tenant scope
- another tenants rows cannot be updated or deleted from inside a tenant scope
- eloquent refuses tenant models without a tenant in scope
- eloquent refuses to write a model for another tenant

**`tests/Feature/Isolation/PaymentIsolationTest.php`** (6)

- the new tables are tenant tables with forced row level security
- row level security hides every row of another academy
- composite keys refuse every cross academy reference
- every new address answers 404 for another academys ids
- one academys gateway cannot confirm or refund another academys orders
- the reconcile command keeps each academy in its own scope

**`tests/Feature/Isolation/PeopleAndClassesIsolationTest.php`** (6)

- the new tables are tenant tables with forced row level security
- row level security hides every row of another academy
- composite keys refuse every cross academy reference
- every new manage address answers 404 for another academys ids
- public addresses never show another academys records
- a person in both academies sees only this academys classes and children

**`tests/Feature/Isolation/PlatformAdminIsolationTest.php`** (7)

- the new tables are tenant tables with forced row level security
- academy a sees none of academy b rows
- rows cannot point at another academy
- academy addresses answer 404 for another academys ids
- admin addresses pair the academy with its own records
- platform reading functions are definer functions returning metadata only
- the app role cannot delete platform settings

**`tests/Feature/Isolation/RowLevelSecurityCatalogTest.php`** (4)

- every tenant table has forced row level security and the isolation policy
- the tenants table itself is protected
- the application role cannot bypass row level security
- the application role has no rights on audit partitions

**`tests/Feature/Isolation/TenantJobTest.php`** (3)

- a job runs in the scope of the academy it was dispatched from
- a tenant job cannot be dispatched without an academy
- a tenant job without a tenant id fails when it runs

**`tests/Feature/Isolation/TokensAndSessionsTest.php`** (5)

- an api token works only on the academy it was issued for
- the api is not served outside an academy host
- a browser session is not accepted by the api
- a session created on one academy is signed out on another
- signing in binds the session to that academy

### Learning

**`tests/Feature/Learning/CourseReviewTest.php`** (5)

- an enrolled student rates a course once and can change it
- only students of the course can review it
- staff hide a review and it leaves the average
- the academy can turn reviews off
- another academys staff cannot see or hide reviews

**`tests/Feature/Learning/DeviceLimitTest.php`** (9)

- without a limit any number of devices work and none are recorded
- the limit admits the first devices and refuses the next
- a browser without the cookie gets one and counts as a device
- lesson files are refused on an extra device
- staff and visitors are never limited
- the owner sets the limit and others cannot
- staff free a device and the student can use a new one
- devices of another academy cannot be seen or removed
- device labels are short and readable

**`tests/Feature/Learning/EnrollmentTest.php`** (9)

- a signed in visitor enrolls in a free course and joins the academy as a student
- enrolling twice keeps one enrollment
- a priced course cannot be self enrolled until payments exist
- drafts and private courses are not open for self enrollment
- prerequisites must be completed first
- staff enroll a student in a priced course and can end and restore access
- staff cannot enroll an email without an account
- a teacher sees students of their own course but cannot enroll
- access ends when the enrollment expires

**`tests/Feature/Learning/LessonQuestionTest.php`** (5)

- a student asks staff answer and each side is notified
- people who cannot open the lesson cannot ask or reply
- sequential courses keep questions on locked lessons closed
- the asker deletes an unanswered question and staff hide one
- another academys staff cannot see or hide questions

**`tests/Feature/Learning/ProgressionTest.php`** (7)

- visitors open preview lessons only
- draft lessons are hidden from students and shown to staff
- a sequential course opens lessons in order
- drip lessons open days after enrollment
- completing every lesson completes the course
- watched seconds are recorded and capped
- people who are not enrolled cannot record progress

### Library

**`tests/Feature/Library/LibraryTest.php`** (3)

- an editor writes publishes and visitors read and download
- members only files need a member of the academy
- only editors change the library and files are removed with posts

### Live

**`tests/Feature/Live/LiveSessionTest.php`** (8)

- an owner connects zoom and the secrets never reach the browser
- a teacher schedules a zoom session and enrolled students are told and can join
- changing and cancelling updates zoom and tells the students
- when zoom refuses nothing is saved
- a teacher cannot schedule for someone elses course or class
- zoom webhooks are verified and fill in class attendance
- a link session for a class runs without zoom
- students are reminded once within the hour before

### Marketing

**`tests/Feature/Marketing/CouponTest.php`** (9)

- the marketing page creates coupons on a plan with marketing tools
- without marketing tools coupons cannot be made but can be paused
- only whole academy marketers manage marketing
- a coupon lowers the order and is counted when paid
- a coupon that covers the price enrolls without payment
- each student uses a coupon once and the limit holds
- an open checkout holds its use until it expires
- coupons are refused when wrong for the item expired or unknown
- a used coupon is paused not deleted and keeps its terms

**`tests/Feature/Marketing/PromoAndAnnouncementTest.php`** (2)

- a course shows its promo video as a player
- marketers run the announcement bar until it ends

**`tests/Feature/Marketing/TrackingTest.php`** (4)

- a tracking link counts the click and is kept on the order
- an unknown or paused link goes home and counts nothing
- page views are counted per day without robots or staff
- pixel ids reach public pages only and only on a plan with marketing tools

### Messaging

**`tests/Feature/Messaging/LocalSmsProvidersTest.php`** (6)

- cequens sends arabic as unicode with the bearer token
- a refused cequens token shows the providers reason
- sms misr checks the balance and sends
- a wrong sms misr password fails the check and a permanent send error is not retried
- only one sms provider at a time
- gsm detection

**`tests/Feature/Messaging/MessagingTest.php`** (12)

- phone numbers are normalized to e164
- an owner connects twilio and the token never reaches the browser
- a rejected twilio account is kept as failed
- opted in members get an sms and others do not
- types outside the list and a disabled account send nothing
- opting in needs a valid mobile number
- announcement sms waits for quiet hours and is released later
- quiet hours only apply to listed countries
- twilio status callbacks need a valid signature and only move forward
- whatsapp sends the approved template and handles meta callbacks
- a permanent provider error marks the message failed
- a member without a phone is skipped

### Notifications

**`tests/Feature/Notifications/NotificationTest.php`** (4)

- an owner announces to the whole academy and each audience
- a teacher announces only to their own course or class
- members read their notifications and choose what is emailed
- students hear when an exam is marked or results are released

### Operations

**`tests/Feature/Operations/ProductionReadinessTest.php`** (3)

- the s3 files disk can be built
- the schedule holds every m3een job
- the heartbeat is scheduled only when configured

### Organization

**`tests/Feature/Organization/InstitutionReportsTest.php`** (2)

- learning report by branch
- finance page and export follow role and plan

**`tests/Feature/Organization/InstitutionStructureTest.php`** (4)

- the owner builds branches and departments
- a branch manager edits only their branch
- individual academies have no organization page
- teachers and students cannot open it

**`tests/Feature/Organization/StaffAndRolesTest.php`** (6)

- an invitation is accepted by the invited address only
- invitations expire and can be revoked
- staff seats follow the plan
- a branch manager cannot hand out more than they hold
- owner rules
- custom roles

### Payments

**`tests/Feature/Payments/CheckoutTest.php`** (16)

- buying creates a pending order and sends the student to paymobs hosted page
- a signed webhook marks the order paid enrolls the student and writes the ledger
- the same webhook delivered again changes nothing
- the browser coming back with success in the address does not mark the order paid
- the return page asks paymob server side and records a confirmed payment
- a webhook with a bad signature is refused and not stored
- a declined card keeps the order open for another try
- a payment for a different amount does not enroll and is flagged
- a second payment for a paid order is booked and flagged but does not enroll twice
- clicking buy twice reuses the open checkout
- purchases that make no sense are refused
- a disabled or failing gateway is not offered
- when paymob refuses the order is kept as failed with the reason
- buying a bundle enrolls the student in every course of it
- the course page shows the buy buttons and a visitor is asked to sign up
- a student sees and cancels only their own orders

**`tests/Feature/Payments/GatewayAccountTest.php`** (6)

- the owner connects paymob and the secrets never reach the browser or the audit log
- credentials the gateway refuses are kept as failed with its reason
- paymob without its hmac secret is not activated
- stripe checks the key and its mode
- only gateways manage may change them and the accountant may look
- an account with orders is switched off not deleted

**`tests/Feature/Payments/ManualTransferTest.php`** (10)

- the owner sets up transfer details which need at least one way to pay
- buying by transfer keeps the student on the order page with the academys details
- a receipt waits for review and staff who manage orders are told
- approval records one payment enrolls the student and writes the ledger
- a rejected receipt tells the student why and they can send another
- students cannot review or see other students receipts and webhooks cannot pay
- the upload accepts only images and pdf for an open transfer order
- a refund of a transfer is recorded as returned by the academy
- receipts of one academy are invisible to another
- the queue lists waiting receipts with the order and student

**`tests/Feature/Payments/MembershipTest.php`** (4)

- each payment adds a period from where access ends
- a refund takes back only the period it paid for
- students are reminded once three days before the end
- a membership needs a period and a price

**`tests/Feature/Payments/OrderReceiptTest.php`** (1)

- the student and staff print a paid order and nobody else can

**`tests/Feature/Payments/OtherGatewaysTest.php`** (4)

- fawry checkout and its signed notification
- a fawry account without a secure key accepts no notification
- stripe checkout session and signed events
- paypal events are verified with paypal and the approved order is captured server side

**`tests/Feature/Payments/ReconcileAndReportTest.php`** (7)

- a missed webhook is caught by asking the gateway
- an unpaid order expires and a late payment is still honoured but flagged
- a webhook that failed is retried by the command
- verify paid flags a paid order the gateway no longer reports as paid
- the academy ledger cannot be changed or deleted
- the report shows totals and the export is safe and audited
- only finance roles see reports and export

**`tests/Feature/Payments/RefundTest.php`** (9)

- the owner issues a full refund which removes access and writes the ledger
- a partial refund can keep access and a second one cannot exceed what is left
- a student asks for a refund and the owner approves it
- a rejected request changes nothing and another request is allowed
- roles decide who may request and approve
- a refund the gateway confirms later completes on its signed webhook
- a refund the gateway refuses is kept as failed and the order stays paid
- a refund made in the gateway dashboard is flagged for staff
- an unpaid order cannot be refunded

**`tests/Feature/Payments/TeacherEarningsTest.php`** (2)

- shares and the earnings report
- shares on one course cannot pass 100 percent

### People

**`tests/Feature/People/GradeLevelsTest.php`** (5)

- the owner lists grades and others cannot
- sign up asks for the grade only when the academy has grades
- staff set a course grade from the academy list
- the catalogue opens on the students grade
- an academy without grades shows no grade filter

**`tests/Feature/People/ParentLinkingTest.php`** (7)

- a student makes a code that is shown once and stored as a hash
- a parent links with the code and becomes a parent of the child
- bad expired replaced and own codes are refused
- the student removes a parent who then loses access
- a code from one academy does not work in another
- a parent pays by transfer for a child who is then enrolled
- nobody buys for a student who is not their linked child

**`tests/Feature/People/StudentsAndParentsTest.php`** (6)

- the owner lists students and saves a profile
- a teacher sees only students of their own courses and never staff notes
- a student cannot open the directory
- staff link a parent who then follows the child
- linking needs an existing account and not the student themself
- a teacher cannot link parents

**`tests/Feature/People/TeacherProfilesTest.php`** (4)

- a teacher writes their profile and it shows on the site only when public
- photos are served for public profiles and to their owner
- only academy wide staff managers edit other teachers
- a student has no teacher profile

### Platform

**`tests/Feature/Platform/SuperAdminConsoleTest.php`** (8)

- each page follows the staff role
- the directory lists every academy with counts and owner
- the super admin creates an academy for an existing customer
- suspending locks the academy and reactivating unlocks it
- domains page lists custom domains and staff can check one again
- usage and payments pages read every academy
- settings close signups and show a banner
- the audit page shows platform events only

**`tests/Feature/Platform/SupportAccessTest.php`** (6)

- staff cannot read academy data without a grant
- request approve view and revoke
- access ends by itself
- hours are capped by the platform setting
- declined and withdrawn requests give no access
- the support access page needs the owner and a recent password

**`tests/Feature/Platform/SupportTicketTest.php`** (4)

- a ticket goes back and forth and internal notes stay private
- the academy cannot write internal notes
- staff with scope own see only their tickets
- support stays open while the academy is suspended

**`tests/Feature/Platform/WelcomePageTest.php`** (3)

- plans are listed without draft prices until staff publish them
- only academies that opted in and are usable are showcased
- an academy host still serves the academy homepage

### Security

**`tests/Feature/Security/AccountLinkHostTest.php`** (3)

- a reset link asked for on a custom domain points at the academys m3een address
- reset links on m3een hosts stay on that host
- the moved reset link still resets the password

**`tests/Feature/Security/HardeningTest.php`** (6)

- api 404s do not name the model or echo the id
- pages carry security headers
- hsts covers subdomains only on m3eens own domain
- forwarded addresses are believed only from the trusted proxy
- there is no generic storage route
- file keys cannot climb into another academys folder

**`tests/Feature/Security/SafeUrlTest.php`** (3)

- internal addresses are refused
- one internal answer among public ones is refused
- public addresses pass and are pinned

### Settings

**`tests/Feature/Settings/ProfileUpdateTest.php`** (7)

- profile page is displayed
- profile information can be updated
- email is stored in lowercase so the user can still log in
- email must be unique regardless of case
- email verification status is unchanged when the email address is unchanged
- user can delete their account
- correct password must be provided to delete account

**`tests/Feature/Settings/SecurityTest.php`** (5)

- security page is displayed
- security page requires password confirmation when enabled
- security page renders without two factor when feature is disabled
- password can be updated
- correct password must be provided to update password

### Tenancy

**`tests/Feature/Tenancy/AcademyHandoffTest.php`** (4)

- a member opens an academy from the central site and is signed in there
- a link for one academy does not work on another
- an expired or tampered link is refused
- a person cannot open an academy they do not belong to

**`tests/Feature/Tenancy/AcademyProvisioningTest.php`** (5)

- a signed in person can create an individual academy
- an institution gets all nine academy roles
- reserved badly formed and taken addresses are refused
- academies can only be created on the central site
- my academies lists only the persons own academies

### Unit

**`tests/Unit/ExampleTest.php`** (1)

- that true is true

**`tests/Unit/LessonEmbedTest.php`** (1)

- only allowed services become embeds

**`tests/Unit/VideoEmbedTest.php`** (1)

- it builds the player address
