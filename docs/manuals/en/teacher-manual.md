# M3een Teacher and Academy Owner Manual

Version 0.1 (staging), December 2026. Arabic version: [../ar/teacher-manual.md](../ar/teacher-manual.md).

This manual is for the people who run an academy on M3een: the owner, and staff such as academy admins, branch
managers, teachers, teaching assistants, accountants and support staff. Each section says who can do it. If you do not
see a menu item, your role does not include it; ask your academy's owner.

## 1. Create your academy

1. Go to **app.m3een.io** and press **Sign up**. Enter your name, e-mail and a password, then open the link in the
   verification e-mail.
2. On **My academies**, fill in **Create an academy**:
    - **Academy name**;
    - **Address**: the part before `.m3een.io` (for example `nile` gives `nile.m3een.io`). The page tells you at once
      if the address is taken;
    - **Academy type**: **Individual teacher** or **Institution** (branches, departments, more staff roles);
    - **Default language**: Arabic or English.
3. Press **Create academy**. You are taken to your academy's own address, to the **Branding** page.

![My academies](../images/central-my-academies.png)

Your academy dashboard:

![Academy dashboard](../images/owner-dashboard.png)

Your academy starts on the **free trial** (14 days on staging; the length is a draft).

One M3een account works in every academy. If you teach in one academy and study in another, you use the same e-mail
and password; each academy only sees what happens inside it.

### Two-factor sign-in

On staging, two-factor sign-in is **optional** for owners. We recommend turning it on: **Settings → Security →
Enable 2FA**, scan the QR code with an authenticator app, enter the code, and keep the recovery codes. If your
academy's rules require it for your role, M3een sends you to the Security page with a message explaining why, and you
must turn it on before using the rest of the site.

## 2. Brand your academy (owner, academy admin)

![Branding page](../images/owner-branding.png)

**Branding** (الهوية):

- Logo (PNG, JPG or WebP, up to 2 MB) and browser icon (PNG or ICO, up to 512 KB). SVG files are refused for safety.
- Academy name, tagline and short description.
- Main colour and button colour. M3een picks black or white text on them automatically so buttons stay readable.
- Heading and text fonts: IBM Plex Sans Arabic, Cairo, Tajawal or Noto Kufi Arabic.
- Contact details and social links (shown in the footer and on the contact page).
- "Show Powered by M3een": you can hide it only if your plan includes it.

The preview on the right shows your changes before you save.

**Pages** (الصفحات): your academy has a home, about and contact page in each language. Each page is made of blocks:
hero, text, features and call to action. Button links must be a page of your site or an `https://` address. Images
inside pages are not supported yet.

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

1. **New course**: title, then fill in the details: subtitle, description, language, category, subject, cover image.
2. **Curriculum**: **Add section** (chapters), then **Add lesson** inside a section. Drag to reorder. Lesson types:
    - **Video**: upload the file; it goes straight to the video service and plays with a protected player;
    - **Text**: written content;
    - **File**: a downloadable file;
    - **Quiz**: linked to an exam (see section 7).
      Each lesson can have extra downloadable resources, a **free preview** switch (visitors can watch it), and a drip
      delay (opens N days after the student enrols). Lessons are drafts until you publish them.
3. **Settings**: price (or free), sequential order (each lesson opens after the previous one is completed), access
   period in days, prerequisites (other courses to finish first), certificate on or off.
4. **Teachers**: add a lead teacher or assistants.
5. **Publish** the course. Publishing counts against your plan's limit of published courses.

![Course editor](../images/owner-course-editor.png)

Categories and subjects are managed from the courses page (owner, admin).

**Bundles** (الباقات): group several courses under one price. Buying or enrolling in a bundle enrols the student in
each course.

> Staging note: video uploads use a test video service. Uploads look complete but no real video plays yet.

## 6. Students and parents

![Students](../images/owner-students.png)

- **Students** (الطلاب): the directory of your students, with profile (phone, birth date, grade, school), courses,
  progress, attendance and staff-only notes.
- **Enrol by hand**: open a course → **Students** → add a student by the e-mail of their M3een account, with an
  optional end date. You can end a student's access and restore it later. Nothing is deleted.
- **Parents**: on a student's page, link a parent by the e-mail of the parent's M3een account. The parent then sees
  that child's courses, progress, classes, attendance, certificates and released results.

Students who sign up on your academy's site join it as students automatically.

## 7. Exams, quizzes and assignments

Inside a course, open **Exams** (الاختبارات):

1. **Question banks**: write questions once and reuse them. Types: single choice, multiple choice, true/false, short
   answer (one or more accepted answers; Arabic spelling differences such as أ/ا and ة/ه are tolerated), essay, and
   file upload.
2. **Exam**: choose quiz, exam or assignment; time limit, number of attempts, open and close times, pass mark,
   shuffling of questions and options, and when results appear (immediately, or when you release them). Optionally
   show the correct answers with the results.
3. Add questions from the banks, then publish.
4. **Grading**: choice and short-answer questions are marked automatically. Essays and files wait for a grader
   (owner, admin, the course's teachers, and teaching assistants assigned to the course). You can override any automatic mark and leave
   feedback. Multiple choice gives full marks only for exactly the right set of options (no partial marks).
5. **Release results** when ready, if you chose manual release.

Once a student has started an exam, its question list is locked. You can still fix the wording of a question.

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

## 10. Announcements and notifications

**Announcements** (الإعلانات): send a message to the whole academy, all students, parents, staff, or one course or
class. Tick **Also send by email** to e-mail it too, and the SMS/WhatsApp option to send it there (see section 12).

Everyone has a **Notifications** page with the unread count in the menu, and can choose which notifications they want
by e-mail.

## 11. Getting paid by students

Students pay **your** merchant account. M3een takes no commission and never sees card numbers.

![Payment gateways](../images/owner-gateways.png)

1. **Payment gateways** (owner): connect Paymob, Fawry, Stripe or PayPal with your own credentials, in test or live
   mode. The page shows the webhook (callback) address to paste in your gateway's dashboard. Saving asks for your
   password again.
2. Students press buy on a course or bundle page and pay on the gateway's own page. The order is paid only when the
   gateway confirms it to M3een; then the student is enrolled automatically.
3. **Orders** (الطلبات): see every order; **check with gateway** if a payment seems stuck. Unpaid orders expire after
   48 hours.
4. **Refunds**: students can ask for a refund from their order. The owner or accountant approves or rejects, or
   refunds directly. A full refund ends the student's access from that order.
5. **Payment reports** and **Finance**: paid, refunded and net amounts, the ledger by month, CSV export (CSV needs the
   advanced reports feature of your plan).

> Staging note: none of the gateways has been tested with a real sandbox account yet. Use test mode only.

## 12. Marketing, analytics and messaging

- **Marketing** (التسويق), if your plan includes marketing tools: **coupons** (percent or fixed amount, for a course,
  a bundle or everything, with limits and dates; a 100% coupon enrols at once), **tracking links** (`/go/name`, they
  count clicks and orders), and your own Google Analytics and Meta Pixel ids (loaded on your public pages only).
- **Analytics** (التحليلات): visits, new students, enrolments, conversion, sales, top courses, coupon and link
  results, up to 365 days. CSV export needs the advanced reports feature.
- **SMS and WhatsApp** (owner, admin): connect your own Twilio account (SMS) and your own WhatsApp Cloud API number
  with an approved template. Members receive messages only if they turned them on in their notifications page. SMS
  announcements to Egyptian numbers are held outside 09:00 to 21:00 Cairo time and on Fridays and Saturdays.
- **Webhooks** (owner, admin), on plans with API access: send signed notices to your own systems when an order is paid
  or refunded, a student joins or enrols, or results are released.

> Staging note: Twilio and WhatsApp have only been tested with simulated answers.

## 13. Institutions: branches, staff and roles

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

## 14. Your M3een plan

**Plan and billing** (الباقة والفواتير), owner only for changes:

![Plan and billing](../images/owner-billing.png)

- See your plan, usage against each limit (with a warning near the limit), invoices and payments.
- **Upgrade**: you pay the difference now (unused time on the current plan is credited).
- **Downgrade** or switch from yearly to monthly: takes effect at the end of the paid period.
- **Add-ons**: buy extra units of a limit (for example more storage).
- **Cancel**: an active plan runs to the end of its period. You can resume before then.

If an invoice is not paid in time the academy goes to grace, then **read-only** (students keep learning; staff cannot
change things), then **suspended**. Your data is never deleted, and you can always sign in and pay to return to active.

> Staging note: prices are drafts, and online payment of M3een invoices is not set up on staging.

## 15. Help from M3een

- **M3een support** (دعم مَعين): open a ticket, follow replies, close it.
- **Support access** (owner): if M3een support asks to look inside your academy, you approve or decline here, and can
  revoke at any time. Support can only look, never change anything, and every page they open is listed here.
- **Audit log** (سجل التدقيق): who changed what in your academy.

## 16. Not available yet

Sending e-mail from your own domain; images inside pages; parents asking to be linked themselves; parents paying for a
child; bank-transfer payments from students; partial marks for multiple choice; device limits for students; inbound
SMS/WhatsApp replies; server-made PDF certificates (certificates are printed or saved as PDF from the browser).
