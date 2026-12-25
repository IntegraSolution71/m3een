# M3een Teacher and Academy Owner Manual

Version 0.2 (staging), December 2026. Arabic version: [../ar/teacher-manual.md](../ar/teacher-manual.md).

This manual is for the people who run an academy on M3een: the owner, and staff such as academy admins, branch
managers, teachers, teaching assistants, accountants and support staff. Each section says who can do it. If you do not
see a menu item, your role does not include it; ask your academy's owner.

Screenshots come from a local copy of M3een with test data (the fictional "أكاديمية النيل"), in Arabic.

## 1. Create your academy

1. Go to **app.m3een.io** and press **Sign up**. Enter your name, e-mail and a password, then open the link in the
   verification e-mail. You can also use **Continue with Google** once M3een has set it up (see section 19).
2. On **My academies**, fill in **Create an academy**:
    - **Academy name**;
    - **Address**: the part before `.m3een.io` (for example `nile` gives `nile.m3een.io`). The page tells you at once
      if the address is taken;
    - **Academy type**: **Individual teacher** or **Institution** (branches, departments, more staff roles);
    - **Default language**: Arabic or English.
3. Press **Create academy**. You are taken to your academy's own address.

![My academies](../images/central-my-academies.png)

Your academy dashboard shows your academy figures (students, published courses, new enrolments), a setup checklist, your courses in progress,
upcoming live sessions and notifications:

![Academy dashboard](../images/owner-dashboard.png)

Your academy starts on the **free trial** (14 days on staging; the length is a draft).

One M3een account works in every academy. If you teach in one academy and study in another, you use the same e-mail
and password; each academy only sees what happens inside it.

### Two-factor sign-in

On staging, two-factor sign-in is **optional** for owners. We recommend turning it on: **Settings → Security →
Enable 2FA**, scan the QR code with an authenticator app, enter the code, and keep the recovery codes. If your
academy's rules require it for your role, M3een sends you to the Security page with a message explaining why, and you
must turn it on before using the rest of the site.

## 2. Your academy's website (owner, academy admin)

![Branding page](../images/owner-branding.png)

**Branding** (الهوية):

- **Website template** (قالب الموقع): pick one of five designs: **Classic**, **Bold**, **Minimal**, **School** (for
  institutions) or **Creator** (for individual teachers). The template changes the header, cover, course cards,
  catalogue, footer and sign-in screens on every public page. Your content is never changed. Two optional ticks apply
  the template's own colours and fonts, and its suggested order of homepage sections. Templates are free on all plans.
- Logo (PNG, JPG or WebP, up to 2 MB) and browser icon (PNG or ICO, up to 512 KB). SVG files are refused for safety.
- Academy name, tagline and short description.
- Main colour, button colour and link colour. M3een picks black or white text on them so buttons stay readable.
- Homepage cover image (PNG, JPG or WebP, at least 800×300, up to 2 MB) and footer text.
- Heading and text fonts: IBM Plex Sans Arabic, Cairo, Tajawal or Noto Kufi Arabic.
- Contact details and social links (shown in the footer and on the contact page).
- Whether your academy appears in the academies showcase on m3een.io.
- "Show Powered by M3een": you can hide it only if your plan includes it.

**Pages** (الصفحات): home, about, contact, terms and privacy pages in each language. The home page is built from
sections you can add, remove and drag into order: header cover, categories, featured courses, teachers, benefits,
learning journey, live figures, promotions, testimonials, FAQ, text and call to action. Sections such as courses,
teachers and figures fill themselves from your academy's own records. A live preview shows the page on desktop and
phone. Button links must be a page of your site or an `https://` address.

![Pages](../images/owner-pages.png)

The public site also has teacher profiles, a catalogue with filters (category, subject, grade, price, level) and sorting, and
a course page with what students will learn, requirements, who the course is for, an earlier price and related
courses. Each academy has its own sitemap and robots file for search engines.

![An academy home page](../images/site-home.png)

## 3. Your own domain (owner)

Your academy always works at `name.m3een.io`. You can also use your own domain, for example `academy.example.com`.

![Domains page](../images/owner-domains.png)

1. **Domains** (النطاقات) → add your domain.
2. At your domain's DNS provider, add the two records the page shows:
    - `TXT` record `_m3een-verify.academy.example.com` with the token shown;
    - `CNAME` record `academy.example.com` pointing to `customers.m3een.io`.
3. Press **Check now**, or wait: M3een checks every five minutes. When the records are right and the certificate is
   ready, the domain becomes verified.
4. You can make the verified domain your main address, or remove it later. The `m3een.io` address cannot be removed.

Number of domains depends on your plan. On staging, a domain can reach "verified", but visitors cannot open it yet: the
certificate service for customer domains is not connected.

## 4. E-mail identity (owner, academy admin)

**Email** (البريد الإلكتروني): M3een sends your academy's e-mails (verification, notifications, invitations) from
M3een's own address, but with **your academy's name** as the sender, and replies go to **your reply-to address**. You
can send yourself a test e-mail. Sending from your own domain is not available yet.

## 5. Courses

![Courses list](../images/owner-courses.png)

**Courses** (الدورات). Owners and admins manage all courses; branch managers manage their branch; teachers manage
courses where they are the lead teacher; teaching assistants edit courses they are assigned to.

1. **New course**: title, then fill in the details: subtitle, description, language, category, subject, **grade**
   (if your academy uses school grades, see section 6), cover image, and an optional **promo video** (a YouTube or
   Vimeo link shown on the course page instead of the cover).
2. **Curriculum**: **Add section** (chapters), then **Add lesson** inside a section. Drag to reorder. Lesson types:
    - **Video**: upload the file; it goes straight to the video service and plays with a protected player;
    - **Text**: written content;
    - **File**: a downloadable file;
    - **Quiz**: linked to an exam (see section 7);
    - **Embed**: paste the share link of a Google Doc, Slides, Sheet, Form or Drive file, a Microsoft Form, a Canva or
      Genially design, or a YouTube or Vimeo video. Other sites are refused. The student marks an embed lesson done.

    Each lesson can have extra downloadable resources, a **free preview** switch (visitors can watch it), and a drip
    delay (opens N days after the student enrols). Lessons are drafts until you publish them.

3. **Transcript and summary** (on a lesson's page, needs AI, see section 17): the transcript is the text of what is
   said in the video. Type or paste it, or press **Transcribe the video**. Students never see the transcript. **Write
   a summary with AI** drafts key points; edit them and tick **Show the summary to students** to show them under the
   lesson.
4. **Settings**: price (or free), sequential order (each lesson opens after the previous one is completed), access
   period in days, prerequisites (other courses to finish first), certificate on or off.
5. **Teachers**: add a lead teacher or assistants, and their earnings share (section 12).
6. **Publish** the course. Publishing counts against your plan's limit of published courses.

![Course editor](../images/owner-course-editor.png)

Categories and subjects are managed from the courses page (owner, admin).

**Bundles** (الباقات): group several courses under one price. Buying or enrolling in a bundle enrols the student in
each course. Tick **Sell as a monthly membership** to sell the bundle as a membership: each payment adds one period
(30 days for a monthly membership). Students can renew in the last week; the new period starts when the current one
ends. Three days before the end they get a reminder with a **Renew now** button. Nothing is charged automatically:
each period is a normal order. Refunding a membership order takes back only that period.

> Staging note: video uploads use a test video service. Uploads look complete but no real video plays yet.

## 6. Students and parents

![Students](../images/owner-students.png)

- **Students** (الطلاب): the directory of your students, with profile (phone, birth date, grade, school), courses,
  progress, attendance, devices, weak topics and staff-only notes.
- **Enrol by hand**: open a course → **Students** → add a student by the e-mail of their M3een account, with an
  optional end date. You can end a student's access and restore it later. Nothing is deleted.
- **Parents**: link a parent by e-mail on the student's page, or let families do it themselves: the student makes a
  one-time code on their **Family** page and the parent enters it on theirs. The student is told when a parent links.
  A linked parent sees the child's courses, progress, classes, attendance, certificates and released results, and can
  pay for the child.

The **Students** page also has these academy settings (owner, academy admin):

- **School grades** (الصفوف الدراسية): one grade per line. Sign-up then asks for the grade, courses get a grade, and
  the catalogue shows a student's own grade first.
- **Devices per student** (عدد الأجهزة لكل طالب): no limit, or 1 to 5 browsers per student for lessons. When the limit
  is reached the student sees a "Device limit reached" page; you free a device from the student's page. Clearing
  browser data counts as a new device.
- **Name on videos** (الاسم على الفيديوهات): shows each student's name and e-mail moving over lesson videos. It
  discourages screen recording and makes a leaked recording traceable, but it does not stop recording.

**Students at risk** (الطلاب المعرّضون للتعثّر): students who have been inactive, are far behind the class, failed a
recent exam or missed classes, with the reasons and an engagement score. Owners and admins see everyone; teachers see
their courses' students. You set the inactive days (default 7) and whether parents are told. A summary is sent every
Sunday morning. This uses rules over your own data, not AI.

![Students at risk](../images/owner-at-risk.png)

Students who sign up on your academy's site join it as students automatically.

## 7. Exams, quizzes, assignments and placement tests

Inside a course, open **Exams** (الاختبارات):

1. **Question banks**: write questions once and reuse them. Types: single choice, multiple choice, true/false, short
   answer (one or more accepted answers; Arabic spelling differences such as أ/ا and ة/ه are tolerated), essay, and
   file upload. Give each question an optional **topic** (for example "Fractions") for the weak topics report. **Write
   questions with AI** drafts questions from a lesson's text (section 17); you check each draft before adding it.
2. **Exam**: choose quiz, exam, assignment or **placement test**; time limit, number of attempts, open and close times,
   pass mark, shuffling of questions and options, and when results appear (immediately, or when you release them).
   Optionally show the correct answers with the results.
3. Add questions from the banks, then publish.
4. **Grading**: choice and short-answer questions are marked automatically. Essays and files wait for a grader
   (owner, admin, the course's teachers, and teaching assistants assigned to the course). You can override any
   automatic mark and leave feedback. **Suggest with AI** fills in a suggested score and feedback for an essay; you
   change it or not, then save. Students never see a suggestion you did not save. Multiple choice gives full marks only
   for exactly the right set of options (no partial marks).
5. **Release results** when ready, if you chose manual release.

Once a student has started an exam, its question list is locked. You can still fix the wording of a question.

**Exam review** (on an exam's attempts page):

- **Extra attempt**: give one student one more attempt, for example after a power cut.
- **Question analysis**: per question, the share who got it right, average score, blanks, and discrimination (flagged
  **Check this question** when it is low), with the answers students chose.
- **Change the right answer** or **Give everyone full marks** for a question: handed-in attempts are marked again.
- **Download CSV**: one row per attempt.

**Weak topics** (المواضيع الضعيفة): per course, each topic's mastery from graded answers, weakest first, and the
students with weak topics. A topic is weak below 60% once it has at least 3 answers.

**Placement test** (اختبار تحديد المستوى): choose the type **Placement test**, use only automatically marked
questions, and add **score bands**, each with a message and up to 12 suggested courses. Share its link
(`/placement/<code>`). Visitors take it without an account and see their band and courses; when they sign up, the
result joins their account. The test page lists the latest results.

## 8. Classes, schedule and attendance

**Classes** (الفصول): a class is a group of students with a teacher, optional course, branch and room.

- Add students to the class.
- Add sessions: a single meeting or a weekly series (up to 26).
- Open a session to take attendance: present, late, absent or excused.
- **My schedule** shows the next four weeks for you.

## 9. Live sessions (Zoom or any link)

1. **Integrations** (owner, admin): connect **your academy's own Zoom account** through a Server-to-Server OAuth app
   (account id, client id, client secret) made in your Zoom App Marketplace account. The meetings then use your Zoom
   licence and recording settings.
2. **Live sessions** (الحصص المباشرة): schedule a session for a course or a class. With Zoom, M3een creates the
   meeting; without Zoom, paste any `https://` meeting link (Google Meet, Teams).
3. Students get a notification, and a reminder about an hour before. They can join from 15 minutes before the start.
4. **Start as host** opens Zoom as host. When a Zoom meeting tied to a class ends, attendance is filled in
   automatically (marks you made by hand are kept). The recording link is shared when Zoom finishes it.

> Staging note: Zoom has only been tested with simulated answers. Try it with a real Zoom account before relying on it.

## 10. Talking with students

- **Announcements** (الإعلانات): send a message to the whole academy, all students, parents, staff, or one course or
  class. Tick **Also send by email** to e-mail it too, and the SMS/WhatsApp option to send it there (section 13).
- **Notifications**: everyone has a page with the unread count in the menu, and chooses which notifications they get by
  e-mail.
- **Student questions** (أسئلة الطلاب): students ask questions under each lesson, and everyone who can open the lesson
  reads the answers. The course's teachers answer; the first answer marks a question answered. This page lists
  questions waiting for an answer, answered, and all. You can hide an abusive question.
- **Reviews** (التقييمات): enrolled students rate a course from 1 to 5 stars with a comment. Course pages and cards show
  the average. You can hide a review (with a reason only staff see). Owners and admins can turn reviews off.
- **Help desk** (مكتب المساعدة): messages from the **Send us a message** form on your contact page, from visitors and
  members. Each request has a reference (for example `H-7KQ2ZD`); you reply (sent by e-mail with a private link), add
  internal notes, assign it and close it. Owners, academy admins and support staff see it.

![Student questions](../images/owner-student-questions.png)

![Reviews](../images/owner-reviews.png)

![Help desk](../images/owner-help-desk.png)

## 11. Library (owner, academy admin)

**Library** (المكتبة): articles and downloadable resources on your site at `/library`. Write a post with a title, type,
category, summary, text and cover image, attach files, and choose whether downloads are for everyone or signed-in
members only. The library appears in your site's menu once a post is published.

![Library](../images/owner-library.png)

## 12. Getting paid by students

Students pay **your** accounts. M3een takes no commission and never sees card numbers.

![Payment gateways](../images/owner-gateways.png)

1. **Payment gateways** (owner): connect Paymob, Fawry, Stripe or PayPal with your own credentials, in test or live
   mode. The page shows the webhook (callback) address to paste in your gateway's dashboard. Saving asks for your
   password again.
2. **Transfer (InstaPay, wallet, bank)**: on the same page, enter your InstaPay address, wallet number or bank details,
   instructions and usual review time. Students then see **Pay by transfer**, send the money themselves and upload a
   picture or PDF of the receipt.
3. Students press buy on a course or bundle page. With a gateway, the order is paid only when the gateway confirms it
   to M3een; then the student is enrolled automatically. A parent can buy for a linked child (**Who is this for?**).
4. **Transfer receipts** (إيصالات التحويل), under Orders: check each receipt against your account, then **Approve**
   (the student is enrolled) or **Reject** with a reason (the student can upload again). Owners and accountants
   decide; admins and branch managers can only view.

![Transfer receipts](../images/owner-receipts.png)

5. **Orders** (الطلبات): see every order; **check with gateway** if a payment seems stuck. Unpaid gateway orders
   expire after 48 hours; a transfer order with a receipt waits for review. Each paid order has a **Receipt** you can
   print or save as PDF (a payment receipt, not a tax invoice).
6. **Refunds**: students can ask for a refund from their order. The owner or accountant approves or rejects, or
   refunds directly. A full refund ends the student's access from that order. For a transfer order you return the
   money yourself.
7. **Payment reports** and **Finance**: paid, refunded and net amounts, the ledger by month, CSV export (CSV needs the
   advanced reports feature of your plan).
8. **Teacher earnings** (أرباح المعلمين): set each teacher's percentage per course; the report shows net sales and
   earnings per teacher and course for a period, with CSV. It is a report only: you pay your teachers yourself.
   Bundles and memberships are not split. A teacher with a share sees **My earnings**.

![Teacher earnings](../images/owner-teacher-earnings.png)

> Staging note: none of the gateways has been tested with a real sandbox account yet. Use test mode only.

## 13. Marketing, analytics and messaging

- **Marketing** (التسويق), if your plan includes marketing tools: **coupons** (percent or fixed amount, for a course,
  a bundle or everything, with limits and dates; a 100% coupon enrols at once), **tracking links** (`/go/name`, they
  count clicks and orders), and your own Google Analytics and Meta Pixel ids (loaded on your public pages only).
- **Announcement bar** (شريط الإعلانات), under Marketing: one line with an optional link and end time, shown above the
  menu on every public page. Included in every plan.
- Course pages and library posts have share buttons (WhatsApp, Facebook, X, Telegram, copy link).
- **Analytics** (التحليلات): visits, new students, enrolments, conversion, sales, top courses, coupon and link
  results, up to 365 days. CSV export needs the advanced reports feature.
- **SMS and WhatsApp** (owner, admin): connect one SMS provider, **Twilio**, **CEQUENS** or **SMS Misr**, with your own
  account, and your own WhatsApp Cloud API number with an approved template. Members receive messages only if they
  turned them on in their notifications page. SMS announcements to Egyptian numbers are held outside 09:00 to 21:00
  Cairo time and on Fridays and Saturdays.
- **Webhooks** (owner, admin), on plans with API access: send signed notices to your own systems when an order is paid
  or refunded, a student joins or enrols, or results are released.

> Staging note: Twilio, CEQUENS, SMS Misr and WhatsApp have only been tested with simulated answers.

## 14. Institutions: branches, staff and roles

For academies of type **Institution**:

- **Branches and departments**: create branches and their departments and pick a manager for each branch.

![Staff page](../images/owner-staff.png)

- **Staff** (الموظفون): invite people by e-mail with a role, and optionally a branch and department. The invitation
  link works once, for 7 days, and only for an account with the same verified e-mail. You can change roles and suspend
  members.
- **Roles and permissions** (owner only): built-in roles are owner, academy admin, branch manager, teacher, teaching
  assistant, accountant, support staff, student and parent. You can create custom roles, starting from a built-in role
  or empty, and choose the scope of each permission (whole academy, branch, own, assigned).
- **Reports**: staff, courses, students, enrolments, completion, attendance and average exam score per branch.

An individual teacher academy can also invite teaching assistants from **Staff**.

Rules that protect you: only an owner can make someone an owner, the last owner cannot be removed, and nobody can give
a role with more permissions than they have.

## 15. Your M3een plan

**Plan and billing** (الباقة والفواتير), owner only for changes:

![Plan and billing](../images/owner-billing.png)

- See your plan, usage against each limit (with a warning near the limit), invoices and payments.
- **Upgrade**: you pay the difference now (unused time on the current plan is credited).
- **Downgrade** or switch from yearly to monthly: takes effect at the end of the paid period.
- **Add-ons**: buy extra units of a limit (for example more storage or 1,000 AI credits a month).
- **Cancel**: an active plan runs to the end of its period. You can resume before then.

If an invoice is not paid in time the academy goes to grace, then **read-only** (students keep learning and handing in
work; staff cannot change things), then **suspended**. Your data is never deleted, and you can always sign in and pay
to return to active.

> Staging note: prices and AI credit allowances are drafts, and online payment of M3een invoices is not set up on
> staging.

## 16. Help from M3een

- **M3een support** (دعم مَعين): open a ticket, follow replies, close it.
- **Support access** (owner): if M3een support asks to look inside your academy, you approve or decline here, and can
  revoke at any time. Support can only look, never change anything, and every page they open is listed here.
- **Audit log** (سجل التدقيق): who changed what in your academy.

## 17. AI features (owner, academy admin)

![AI features](../images/owner-ai.png)

M3een's AI features use Anthropic's Claude through M3een's own account. **They are off until two things happen:**
M3een turns AI on for the platform (on staging it is not on yet), and you tick **Turn on AI features for this
academy** on the **AI features** page (ميزات الذكاء الاصطناعي).

- **Credits**: each plan includes AI credits per month (one credit is US$0.01 of model cost); an add-on adds more. The
  page shows this month's use by feature and has a **Test AI** button. Credits renew on the 1st of each month. The
  allowances are drafts.
- **What you get**: question drafts from lesson text (section 7), suggested essay marks (section 7), video transcripts
  and lesson summaries (section 5), a **study assistant** on each lesson that answers students from the course's open
  lessons only, **suggested next courses** on a student's My courses page, and an optional **weekly summary for
  parents** every Thursday evening (tick it on this page).
- **Students' daily limit** for study assistant questions (default 30).
- **Privacy**: names, e-mail addresses and phone numbers are never sent to the model; M3een keeps only the credits
  used, not the text. AI can make mistakes: check drafts and suggestions before you use them.

> Staging note: the AI features have only been tested with simulated answers. Prices per credit and the transcription
> cost are drafts.

## 18. Not available yet

Sending e-mail from your own domain; images inside text sections; partial marks for multiple choice; automatic card
renewal of memberships; parents paying for several children in one order; attachments in help desk messages and
lesson questions; replying to help desk requests by e-mail; students removing their own devices; inbound SMS/WhatsApp
replies and delivery receipts from CEQUENS and SMS Misr; AI reading uploaded files; server-made PDF certificates and
receipts (they are printed or saved as PDF from the browser); Egyptian e-invoices.

## 19. What M3een sets up for you

Some features need a setting on M3een's side first. On staging these are not set yet: **Continue with Google** (needs
M3een's Google sign-in client), **AI** (needs M3een's AI key), real **video** hosting, and certificates for **custom
domains**.
