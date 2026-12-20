# Egyptian SMS providers (CEQUENS, SMS Misr)

Phase 2, step 10. An academy can now send its SMS through its own **CEQUENS** or **SMS Misr** account, as well as
Twilio. The person chose both providers on 2026-12-20.

## What the academy sees

**Manage → Messaging → SMS** asks the owner to pick one provider: Twilio, CEQUENS or SMS Misr. Only one SMS provider
can be connected at a time, so a student never gets the same text twice. To switch, disconnect the current provider
first. Students still opt in to SMS in their notification settings exactly as before. The provider makes no
difference to them.

| Provider | Asked for                                                     | Check on save                            |
| -------- | ------------------------------------------------------------- | ---------------------------------------- |
| CEQUENS  | API token (write-only), sender name (up to 11 characters)     | Values only; use **Send me a test**      |
| SMS Misr | Username, password (write-only), sender or sender token, mode | Reads the balance (fails on a bad login) |

Secrets are encrypted in `integration_accounts.credentials_enc` and are never sent to the browser.

## How it works

- `CequensSms` sends `POST {M3EEN_CEQUENS_URL}/sms/v1/messages` (default `https://apis.cequens.com`). It sends a
  Bearer token and a JSON body with `senderName`, `messageText`, `messageType` and `recipients`. `messageType` is
  `text` for plain GSM text and `unicode` otherwise, for example Arabic. Numbers are sent without the `+`, for
  example `201001234567`. The reply's `messageId` is stored.
- `SmsMisrSms` sends `POST {M3EEN_SMSMISR_URL}/SMS/` (default `https://smsmisr.com/api`) with the values in the
  query string: `environment` (1 live, 2 test), `username`, `password`, `sender`, `mobile`, `language` and
  `message`. `language` is 1 for English (GSM) and 2 for Arabic. On save, `POST /Balance/` checks the login.
    - Code 1901 means sent and code 6000 means the balance was read. Codes 1902 to 1910 are treated as permanent
      (no retry). 1902 is a wrong login and 1903 is no credit.
    - Other errors and HTTP 5xx or 429 are retried like any other message.
- Neither provider sends delivery receipts back to M3een yet, so their messages stay at **sent**. CEQUENS offers
  receipts (`dlrUrl`), but how they are signed is not documented publicly, so they are not turned on.
- Quiet hours for marketing SMS, opt-in, the delivery log and the "Send me a test" button work the same for all
  three providers.

## Not verified

These details come from public references, not from a real account. Confirm them in the
[sandbox runs](sandbox-runs.md):

- **CEQUENS:** the request fields and the Bearer token come from CEQUENS' public API reference. The `messageId`
  reply field comes from a third-party integration note.
- **SMS Misr:** the request format, the reply codes and `SMSID` come from the open-source `laravel-smsmisr` client
  library, not from SMS Misr's own documents. The meaning of `language` 1 and 2 is from memory.

## Tests

`tests/Feature/Messaging/LocalSmsProvidersTest.php` uses simulated replies only. It covers:

- connecting CEQUENS and keeping the token out of the page;
- sending Arabic as Unicode;
- the SMS Misr balance check and send;
- a wrong login, and running out of credit (permanent failure);
- one SMS provider at a time;
- GSM text detection.
