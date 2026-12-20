# Contact form and help desk

Phase 2, step 6 (roadmap #12).

This is the academy's own help desk: people write to the academy and the
academy's staff answer. It is separate from M3een support
(`support_tickets`), where an academy writes to M3een.

## Contact form

- The academy's **Contact** page (`/contact`) now ends with a **Send us a
  message** form: name, e-mail, phone (optional), topic (courses and
  enrollment, payments, technical problem, something else), subject and
  message (10 to 5,000 characters).
- Anyone can write, signed in or not. A signed-in member of the academy is
  linked to the request; name and e-mail are filled in for them.
- Spam protection: 5 messages per 10 minutes per address, and a hidden
  field that people leave empty. When a bot fills it, the form answers
  "sent" and nothing is saved.

## The person who wrote

- They get an e-mail in the academy's name ("We received your message")
  with a reference such as `H-7KQ2ZD` and a **private link** to the
  conversation (`/help/<id>/<token>`). Only a hash of the token is stored.
  The link is the key: anyone who has it can read and reply, and the page
  says so.
- Each staff reply is e-mailed with a fresh link. The last five links keep
  working.
- Members also find their requests under **My messages** (`/help`) in the
  academy menu, and get an in-app notification when staff reply.
- Replying sets the request back to **waiting for the academy**. Internal
  notes are never shown to them.

## Staff: Help desk

**Help desk** (`/manage/help-desk`) is for people with `students.manage` on
the whole academy (by default the owner, academy admins and support staff).
Branch-only managers, teachers and assistants do not see it.

- Tabs: waiting for a reply (oldest first), assigned to me, answered,
  closed, all. The latest 200 per tab.
- A request page shows the conversation, the sender's details and:
    - **Send reply**: e-mailed to the sender; status becomes **answered**;
    - **Add internal note**: staff only, highlighted;
    - **Assigned to**: any help desk staff member (the first one to reply is
      assigned automatically);
    - **Close** / **Reopen**. A reply from the sender reopens a closed
      request.
- Notifications: a new request, and a sender's reply, notify the assigned
  staff member, or all help desk staff when nobody is assigned.
- Status, assignee and closing changes go to the audit log (the model is
  auditable).

## Data

| Table                   | Purpose                                                                                                                 |
| ----------------------- | ----------------------------------------------------------------------------------------------------------------------- |
| `help_requests`         | reference, membership (nullable), name, e-mail, phone, category, subject, status, assignee, token hashes, last activity |
| `help_request_messages` | request, author membership, `by_staff`, `internal`, body                                                                |

Both tables carry `tenant_id` with forced row-level security and
tenant-scoped foreign keys. A check constraint stops a note from the sender
being marked internal.

## Not included

- Attachments on messages.
- Replying by answering the e-mail (inbound mail). Replies go through the
  link.
- Canned answers and service-level timers.

## Tests

`tests/Feature/HelpDesk/HelpDeskTest.php` (visitor flow with private links,
staff inbox and permissions, member view and notifications, validation and
the hidden field). The cross-academy sweep covers every new address.
