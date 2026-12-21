# AI foundation

Phase 3, step 3. The shared base every AI feature uses: the model provider, the academy's opt-in, credits per plan,
the students' daily cap and the usage log. Later steps (question generation, essay feedback, summaries, study
assistant, parent summaries, course suggestions) call AI only through `AiGateway`.

## Provider and models

- Anthropic Claude through the official PHP SDK (`anthropic-ai/sdk`), with **M3een's own API key**
  (`M3EEN_ANTHROPIC_API_KEY`). Academies never enter a key.
- `M3EEN_AI_PROVIDER`: `anthropic`, `fake` (offline answers for local work and tests) or `none` (AI off everywhere;
  the default, and the value in the staging templates until a key is added).
- Models: `claude-sonnet-5-5` by default (`M3EEN_AI_MODEL`), `claude-haiku-5-5` for short jobs (`M3EEN_AI_FAST_MODEL`).
- The system text of each request is marked for prompt caching. A request the model declines for policy reasons is
  retried on Anthropic's default fallback model (server-side fallback, beta header `server-side-fallback-2026-07-01`).
- Timeout 90 seconds (`M3EEN_AI_TIMEOUT`), 2 retries by the SDK.

## Credits

1 credit = US$0.01 of model cost. Each call's tokens are priced with `config('m3een.ai.prices')` (US$ per million
tokens, from Anthropic's list as of 2026-11; check before launch):

| Model             | Input | Output | Cache read | Cache write (5 min) |
| ----------------- | ----- | ------ | ---------- | ------------------- |
| claude-sonnet-5-5 | 2.00  | 10.00  | 0.10       | 2.50                |
| claude-haiku-5-5  | 0.10  | 0.50   | 0.01       | 0.125               |
| claude-opus-5-5   | 4.00  | 20.00  | 0.20       | 5.00                |

Example: Sonnet 5.5, 1,000 input and 500 output tokens = 1,000 × 2 / 1M + 500 × 10 / 1M = US$0.007 = 0.7 credits.

Plan entitlements (draft, editable in the admin console): `ai_features` on for every plan, and
`ai_credits_per_month` trial 50, basic 200, professional 1,000, business 3,000, enterprise 10,000. Add-on
`ai_credits_1000` adds 1,000 credits a month (draft price EGP 750 a month). Credits reset on the 1st of each month.

A call runs while the academy has any credit left this month, so the last call can go slightly past the limit (a
reply's size is known only after it is made). Failed calls cost nothing.

## Checks before every call

In this order, each with its reason code (`AiUnavailable::$reason`):

1. `not_configured`: no provider or no API key.
2. `not_in_plan`: the plan (or an override) has `ai_features` off.
3. `turned_off`: the academy has not turned AI on (**off by default**).
4. `no_credits`: this month's credits are used up.
5. `daily_cap`: a student reached the academy's daily study-assistant questions (default 30, 0 to 200).

## Privacy

- Only what the feature needs is sent. Features never put names in prompts; `PromptScrubber::clean()` replaces
  e-mail addresses, phone numbers (9+ digits, Arabic-Indic digits included) and links with query strings.
- `ai_requests` stores the feature, model, outcome, tokens, credits and duration per call, and who asked. Never the
  prompt or the answer. The app's database role cannot update or delete these rows. Row-level security keeps each
  academy's rows apart.
- No Batch API and no models that need 30-day data retention.

## Academy page

**AI features** in the settings menu (`/manage/ai`, `settings.manage`): on/off, the students' daily cap, this month's
credits by feature, and a **Test AI** button (a tiny call on the fast model, at most 5 per 10 minutes).

## Code

- Migration `2026_12_21_120000_create_ai_foundation`; config `m3een.ai`; entitlement keys in
  `config/m3een/entitlements.php`; `UsageMeter` counts `ai_credits_per_month`.
- `app/Modules/Ai`: `Providers/AiProvider` (`AnthropicProvider`, `FakeAiProvider`, `NoAiProvider`), `Data/AiPrompt`,
  `Data/AiReply`, `Services/AiGateway`, `Services/AiCredits`, `Services/PromptScrubber`, `Models/AiRequest`,
  `Http/Controllers/AiSettingsController`.
- Tests: `tests/Feature/Ai/AiFoundationTest.php`, `tests/Feature/Ai/AnthropicProviderTest.php` (recorded HTTP, no
  network). Not yet run against the real API: that needs M3een's Anthropic key.
