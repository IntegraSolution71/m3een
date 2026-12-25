# M3een release notes, version 0.2 (staging)

December 2026. Arabic version: [../ar/release-notes-v0.2.md](../ar/release-notes-v0.2.md). Previous version:
[v0.1](release-notes-v0.1.md).

Version 0.2 is everything merged into `main` after v0.1, up to `main` at commit `41fdfb9` (pull requests 19 to 50, 21
December 2026). The automated suite had 663 tests passing on that commit in CI. It is still a **staging** version:
test data only, no public launch.

## Staging status

- The last deploy to staging that M3een's team confirmed is `e4a531a` (20 December 2026: new design, website
  templates and the Egypt-market and Phase 2 features below). A deploy command for `41fdfb9` (the Fawry fix and the AI
  features, with AI off) was sent on 21 December; nobody has confirmed it was run.
- **AI is off** everywhere until M3een's Anthropic API key is added on the server. AI credit allowances and prices are
  drafts.
- Payment gateways (Paymob, Fawry, Stripe, PayPal), SMS (Twilio, CEQUENS, SMS Misr), WhatsApp, Zoom, Google sign-in and
  Bunny Stream video have only been tested with simulated answers. Real sandbox runs wait on test accounts.

## New design and academy websites (PRs 19 and 21)

- New look across M3een: navy, blue and teal, softer cards, clearer buttons and forms.
- Every academy gets a complete website built from sections (cover, categories, featured courses, teachers, benefits,
  learning journey, live figures, promotions, testimonials, FAQ), with a live preview on desktop and phone.
- **Five website templates**: Classic, Bold, Minimal, School and Creator, free on all plans.
- New pages: teacher profiles, terms, privacy; a catalogue with filters and sorting; a richer course page.
- Branding adds a link colour, homepage cover, footer text and the option to appear on m3een.io.
- Dashboard with courses in progress, upcoming live sessions, notifications, academy figures and a setup checklist.
- The M3een website on app.m3een.io (prices shown only when published by M3een).
- Each academy has its own sitemap and robots file; pages are rendered on the server.

## Egypt-market readiness (PRs 22 to 26)

- **Pay by transfer**: InstaPay, mobile wallets and bank transfer, with receipt upload and a staff review queue.
- **Device limit** per student (1 to 5 browsers), with staff able to free a device.
- **Parents**: link to a child with a one-time code, and pay for a child.
- **School grades**: grade at sign-up, grade on courses, catalogue shows the student's grade first.
- Phone-width and Arabic review of the main screens; every interface string has an Arabic translation (checked by an
  automated test).

## Phase 2 features (PRs 27 to 40)

- **Placement test** from a public link, with score bands and suggested courses.
- **Course reviews** and star ratings.
- **Questions about each lesson**, answered by the course's teachers.
- **Monthly memberships** (bundles sold per period, with renewal reminders).
- **Exam review**: extra attempts, question analysis, regrading, CSV.
- **Contact form and help desk** for each academy.
- **Library**: articles and downloadable resources.
- **Promo video** on courses, **announcement bar**, **share buttons**.
- **Teacher earnings share** report (M3een moves no money).
- **CEQUENS and SMS Misr** SMS, beside Twilio.
- **Printable receipt** for every paid order (not a tax invoice).
- **Continue with Google** (needs M3een's Google client before it appears).
- **Name on videos** watermark.
- **Embed lessons** from Google, Microsoft Forms, Canva, Genially, YouTube and Vimeo.

## Fix (PR 41)

- Fawry: checkout now sends the `Accept` header that Fawry's staging server accepts (it answered 406 before), and
  CEQUENS error messages are shown. Found by probing the providers' test APIs with made-up credentials.

## Phase 3: insights and AI (PRs 42 to 50)

Without AI (work now):

- **Students at risk** list with reasons and a weekly summary.
- **Weak topics** per course and per student, from question topics.

With AI (off until the API key is added; academies must also turn it on):

- Shared AI base: per-academy on/off, monthly credits per plan, students' daily cap, usage log without text.
- **Question drafts** from lesson text.
- **Suggested marks and feedback** for essay answers.
- **Video transcripts** (Bunny Stream) and **lesson summaries**.
- **Study assistant** on each lesson, answering from the course's open lessons only.
- **Weekly summary for parents** (optional).
- **Suggested next courses** for students.

Names, e-mail addresses and phone numbers are never sent to the model. M3een keeps the credits used, not the text.

## Known limits

- None of the outside services above has run against a real account yet.
- AI has not been tried against the real API or reviewed by an Arabic-speaking teacher.
- Transcription cost per minute and reading captions from a protected video library are not verified.
- No automatic card renewal for memberships; no Egyptian e-invoices; certificates and receipts are printed from the
  browser.
- Pull requests 19 to 50 have not had a separate security review like the one done for phases 2 to 8 (see
  `docs/security-test-report.md`); each was covered by its own tests and the cross-academy isolation suite.

## Before public launch

Unchanged from v0.1, plus: the AI key and approved AI credit prices, a Google sign-in client, and the Arabic review of
AI output. See `docs/roadmap.md`.
