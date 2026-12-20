# Promo video, announcement bar and share links

Phase 2, step 8 (roadmap #14).

## Course promo video

- In a course's settings, **Promo video (optional)** takes a YouTube or
  Vimeo address (watch, short `youtu.be`, Shorts, embed, Vimeo and unlisted
  Vimeo links).
- The course page plays it in the enrol card, in place of the cover image.
- Only addresses that turn into a known player are accepted. YouTube plays
  from `youtube-nocookie.com`, which sets no tracking cookies until the
  visitor presses play. The stored value is the address the academy typed;
  the player address is built on every page view (`App\Support\Video\VideoEmbed`).
- This is for public promotion. Lesson videos stay on Bunny Stream with
  signed links.

## Announcement bar

- **Marketing → Announcement bar** (`marketing.manage`): one line of text
  (200 characters), an optional link (a page of the site such as
  `/courses`, or an `https://` address) and an optional end time.
- It shows on every public page of the academy site, above the menu, in the
  academy's accent colour, until the end time. Visitors can close it; it
  stays closed in their browser until the text changes.
- Empty text removes it. It is included in every plan.
- This is separate from the home page's own "promo" section with a bar
  layout, which shows on that page only.

## Share links

- Course pages and library posts have share buttons: WhatsApp, Facebook, X,
  Telegram and copy link. They are plain links to each network's share
  page; nothing from those networks loads until a visitor clicks.

## Data

- `courses.promo_video_url`
- `academy_settings.announcement_text`, `announcement_url`,
  `announcement_until`

## Tests

`tests/Unit/VideoEmbedTest.php` (accepted and refused addresses, including
a look-alike host and `javascript:`) and
`tests/Feature/Marketing/PromoAndAnnouncementTest.php` (save, show, clear,
end time, permissions).
