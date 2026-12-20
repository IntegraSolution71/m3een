# Sandbox runs before launch

Every outside service M3een talks to has so far been tested only with simulated answers (`Http::fake`). Before real
money or real messages, each one must be run once against the provider's own test (sandbox) account. This page lists
what to create, where each key goes, and what to check. Nothing here touches production or bedayaonline.com.

Provider details below come from the code and from earlier phase notes. Field names on the providers' own dashboards
change often and were **not** checked against their sites for this page: follow the provider's current screens where
they differ.

## What the runs need first

1. **A reachable staging site.** Gateways, Twilio, Meta and Zoom must be able to call M3een back over HTTPS, so the runs
   happen on staging (see `docs/deployment.md`, e.g. `m3een-staging.com`), not in a laptop or CI. Staging must run the
   queue worker and the scheduler.
2. **One test academy** on staging (e.g. `sandbox.m3een-staging.com`) on the Business plan, with one paid course
   (e.g. 100 EGP, and one in USD for Stripe/PayPal), one teacher and two student accounts with real phone numbers you
   control.
3. Write the result of each run in the table at the end, with the provider's transaction or message id.

All webhook addresses below are on the **central** host: `https://app.<staging domain>`. M3een shows the exact address
for each connection on its settings screen; copy it from there.

## 1. Academy payments (each academy's own account)

Set up in the academy at **Manage → Payments → Gateways**, in **test mode**. Each gateway shows its webhook address
`/webhooks/payments/{provider}/{account id}` after the first save.

| Gateway | Create                                                            | Paste into M3een                                                                                                       | Set on the provider's side                                                                                                                                                                                            |
| ------- | ----------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Paymob  | A Paymob Accept account in test mode (Egypt)                      | Secret key, public key, API key, integration ids (card and wallet, comma-separated), HMAC secret as the webhook secret | Transaction processed callback = the M3een webhook address, on each test integration                                                                                                                                  |
| Fawry   | A FawryPay staging merchant (merchant code + secure key)          | Merchant code, secure key                                                                                              | Server notification URL = the M3een webhook address (ask Fawry support if the portal does not show the field)                                                                                                         |
| Stripe  | A Stripe account, test mode (`sk_test_…`)                         | Secret key (a restricted key with Checkout Sessions, Refunds and Balance is enough), the webhook signing secret        | A webhook endpoint with the M3een address and events `checkout.session.completed`, `checkout.session.async_payment_succeeded`, `checkout.session.async_payment_failed`, `checkout.session.expired`, `charge.refunded` |
| PayPal  | A PayPal Developer account, a sandbox REST app, two sandbox users | Client id, client secret, webhook id                                                                                   | A webhook on the sandbox app with the M3een address and events `PAYMENT.CAPTURE.COMPLETED`, `PAYMENT.CAPTURE.DENIED`, `PAYMENT.CAPTURE.PENDING`, `PAYMENT.CAPTURE.REFUNDED`                                           |

For each gateway, run:

1. **Verify account** on the M3een gateway screen: it must turn green.
2. **Pay** for the course as a student with the provider's test card or sandbox buyer. Expect: order `paid`, student
   enrolled, one sale in the academy ledger, the payment report shows it.
3. **Decline**: pay with the provider's declined test card. Expect: order `failed`, no enrollment.
4. **Abandon**: open checkout and close it. Expect: order `expired` after its expiry; the coupon place (if any) is freed.
5. **Duplicate**: resend the same webhook from the provider's dashboard. Expect: nothing changes (no second sale).
6. **Refund** half, then the rest, from M3een. Expect: refunds at the provider; ledger shows both; enrollment ends on
   the full refund.
7. **Reconcile**: `php artisan m3een:payments-reconcile --verify-paid` on staging. Expect: no differences.
8. **Bad signature**: `curl -X POST` any body to the webhook address. Expect: 401 and a log line, no change.

Known unverified parts (from phase 5): Paymob endpoints other than the HMAC and checkout URL, and all of Fawry.

## 2. M3een subscriptions (Bedaya's own account)

Bedaya's own merchant account bills academies. It is set in staging's `.env`, not in the app:

```
M3EEN_BILLING_PROVIDER=paymob
M3EEN_BILLING_MODE=test
M3EEN_BILLING_CREDENTIALS={"secret_key":"…","public_key":"…","api_key":"…","integration_ids":"…"}
M3EEN_BILLING_WEBHOOK_SECRET=<Paymob HMAC secret>
```

Create: **a second Paymob test account (or a separate integration) for Bedaya**, kept apart from any academy's
account. On Paymob, set the callback to `https://app.<staging domain>/webhooks/billing/paymob`.

Run: start a trial academy, upgrade to Basic and pay the invoice by card (expect: invoice paid, plan active, one entry in
the platform ledger, none in the academy ledger); let a renewal fail (expect: `past_due`, then read-only after the grace
days, data kept); pay it (expect: active again); upgrade mid-month (expect: credit for unused days).

## 3. SMS (Twilio)

Create: **a Twilio account** (a trial is enough), a **phone number or Messaging Service** that can send to Egypt, and
add your test phones as verified caller ids (a trial can only send to verified numbers).

Paste in the academy at **Manage → Messaging → SMS**: Account SID (`AC…`), Auth Token, and the sender (number or
Messaging Service SID). M3een sets the status callback on each message itself; nothing to set in Twilio.

Run: **Check** (expect: green); **Send test** to your phone; send an announcement to a student who opted into SMS
(expect: delivered, status moves sent → delivered); send during quiet hours (expect: held, then released by
`m3een:messages-release`); a student who did not opt in gets nothing.

### 3a. SMS in Egypt (CEQUENS, SMS Misr)

Create: a **CEQUENS** account with an API token and an approved sender name, and an **SMS Misr** account (username,
password, sender) with a little credit. Connect one at a time (disconnect the other first).

Run for each: **Save** (SMS Misr: expect green, it reads the balance; CEQUENS: saved only); **Send test** to your
phone in English and in Arabic (expect: both arrive and Arabic is readable); a wrong password or token (expect: a clear
error). Confirm the request fields listed in [sms-providers-egypt.md](sms-providers-egypt.md), which come from public
references and are not yet checked.

## 4. WhatsApp (Meta Cloud API)

Create: **a Meta developer account and a Meta Business portfolio**, a **Business app with the WhatsApp product**, a
test or real **WhatsApp business phone number**, a **System User access token** with WhatsApp messaging permission
(the temporary token from the app's test page expires within a day), and one **approved message template** (for
example `m3een_notice` with one text parameter, language `ar` or `en_US`). Add your test phones as recipients if you
use Meta's test number.

Paste in the academy at **Manage → Messaging → WhatsApp**: phone number id, access token, app secret, template name and
language. M3een then shows a webhook address and a verify token.

On Meta: in the app's WhatsApp configuration, set the callback URL and verify token from M3een (Meta calls it once to
check), then subscribe to the `messages` field.

Run: same as SMS, plus check that delivery and read receipts come back (status moves to `read`). Graph API version is
`v23.0` (`M3EEN_WHATSAPP_GRAPH_VERSION`); confirm it is still supported at run time.

## 5. Live classes (Zoom)

Create: **a Zoom account on a paid plan** (cloud recording needs one) and, in the Zoom App Marketplace, a
**Server-to-Server OAuth app** with scopes `meeting:write:meeting:admin`, `meeting:read:meeting:admin`,
`meeting:update:meeting:admin`, `meeting:delete:meeting:admin` (optional: user read for the account email). Under
**Feature → Event subscriptions** add the M3een address with events `meeting.started`, `meeting.ended`,
`meeting.participant_joined`, `meeting.participant_left`, `recording.completed`.

Paste in the academy at **Manage → Integrations → Zoom**: account id, client id, client secret, and the app's secret
token (webhook). Zoom validates the address when you save the event subscription.

Run: schedule a session (expect: meeting in Zoom), change and cancel it, start it as host, join as a student, end it
(expect: attendance from Zoom), wait for the recording (expect: recording link on the session).

## 6. Not covered here

Bunny Stream (video) and Cloudflare for SaaS (custom domains) are platform accounts, listed in `docs/deployment.md`.
They also need a staging check before launch.

## Runs without accounts (2026-12-20)

Before any test account exists, each provider's real test (or live) API was called once with made-up credentials,
from a browser, to check that the address M3een uses exists and how it answers. Staging's webhook addresses were
called without a signature. Nothing was paid or sent. Results:

| Service          | Address checked                                                       | Answer                                                          | Finding                                                                                                                                 |
| ---------------- | --------------------------------------------------------------------- | --------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------- |
| Paymob           | `/api/auth/tokens`, `/api/ecommerce/orders/transaction_inquiry`       | 403 / 401 `incorrect credentials`                               | Addresses exist.                                                                                                                        |
| Paymob           | `/api/acceptance/void_refund/refund`                                  | 401 `Invalid token.`                                            | Address exists and reads `Authorization: Token …`.                                                                                      |
| Paymob           | `/v1/intention/`                                                      | 401 `Authentication credentials were not provided.`             | Address exists. Paymob's docs use `Authorization: Token <secret key>`, as M3een does; a made-up key gets this answer. Needs a real key. |
| Paymob           | Checkout page                                                         | —                                                               | Paymob's docs give `https://eg.checkout.paymob.com/?publicKey=…&clientSecret=…`, as M3een builds it.                                    |
| Fawry (staging)  | `/fawrypay-api/api/payments/init`                                     | **406** with `Accept: application/json`; 500 with `*/*`         | **Bug fixed:** M3een sent `Accept: application/json`, so every Fawry checkout would fail. Now sends `Accept: */*`.                      |
| Fawry (staging)  | `/ECommerceWeb/Fawry/payments/status/v2`                              | 400 `{"code":"9901","description":"Invalid Merchant Code…"}`    | Address exists; M3een shows `description` as the error.                                                                                 |
| Fawry (staging)  | `/ECommerceWeb/Fawry/payments/refund`                                 | 400 `{"statusCode":9903,"statusDescription":…}`                 | Address exists; M3een shows `statusDescription`.                                                                                        |
| Stripe           | `POST /v1/checkout/sessions` in the person's Stripe sandbox           | Session created (`cs_test_a0Wfeyw9…`), status `open`            | M3een's exact fields are accepted. `expires_at` must be under 24 h (M3een caps at 23 h). The sandbox has adaptive pricing on.           |
| PayPal (sandbox) | `/v1/oauth2/token`, `/v2/checkout/orders`, `verify-webhook-signature` | 401 `invalid_client` / `invalid_token`                          | Addresses exist.                                                                                                                        |
| WhatsApp (Meta)  | `graph.facebook.com/v23.0/{phone id}` and `/messages`                 | 401 OAuth code 190                                              | Addresses exist; whether `v23.0` is still supported cannot be seen without a token.                                                     |
| Zoom             | `zoom.us/oauth/token` (account credentials)                           | 400 `invalid_client`                                            | Address and form exist.                                                                                                                 |
| CEQUENS          | `apis.cequens.com/sms/v1/messages`                                    | 401 `{"replyCode":-1,"replyMessage":"…Invalid User","error":…}` | **Fixed:** M3een read `message`, so the error was only "HTTP 401". It now shows `replyMessage`.                                         |
| SMS Misr         | `smsmisr.com/api/SMS/`, `/api/Balance/`                               | GET refused (POST only), as M3een uses                          | Answer to a POST not read (the browser tool hides answers to calls with a password in the address).                                     |
| Twilio           | —                                                                     | —                                                               | Not checked: the browser froze on Twilio's sign-in prompt.                                                                              |
| Staging webhooks | `/webhooks/billing/paymob`, `/webhooks/video`                         | 401, no change                                                  | Unsigned calls refused.                                                                                                                 |
| Staging webhooks | `/webhooks/payments/{provider}/{id}`, `/webhooks/zoom/…`, messaging   | 404 for an unknown account                                      | Run 8 (bad signature) needs a real connected account id.                                                                                |

Still open, from reading the code: Stripe refunds come back as `charge.refunded` and M3een finds the order from the
charge's `metadata.order`. Stripe copies `payment_intent_data.metadata` to the PaymentIntent; it was not confirmed
that the charge carries it too. Check it in the Stripe run (refund made in the Stripe dashboard).

## Results

| Service            | Run on | By  | Result | Provider ids / notes |
| ------------------ | ------ | --- | ------ | -------------------- |
| Paymob (academy)   |        |     |        |                      |
| Fawry              |        |     |        |                      |
| Stripe             |        |     |        |                      |
| PayPal             |        |     |        |                      |
| Paymob (Bedaya)    |        |     |        |                      |
| Twilio SMS         |        |     |        |                      |
| WhatsApp Cloud API |        |     |        |                      |
| Zoom               |        |     |        |                      |
