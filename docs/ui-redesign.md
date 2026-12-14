# UI redesign and academy website template

The premium redesign of M3een and the website every academy gets. Approved on 2026-12-14 ("Approve as proposed"):
new palette, section-based homepage, academy-entered testimonials, SSR on staging. Reference for the layout ideas was
the public bedayaonline.com site (read only, inspiration, nothing copied).

## Design system

| Token                | Value                                                    | Use                                                            |
| -------------------- | -------------------------------------------------------- | -------------------------------------------------------------- |
| Navy                 | `#14224A`                                                | M3een identity, primary on M3een screens                       |
| Blue                 | `#2563EB`                                                | M3een calls to action, focus ring                              |
| Teal                 | `#0F766E` (soft `#CCFBF1`)                               | Success, M3een accents                                         |
| Page / text / border | `#F7F8FB` / `#1F2937` / `#E5E7EB`                        | All screens                                                    |
| Radius               | 0.75rem base; cards `rounded-2xl`                        |                                                                |
| Shadows              | `shadow-xs` to `shadow-lg` (soft, navy tinted)           |                                                                |
| Academy brand        | `--brand-primary`, `--brand-secondary`, `--brand-accent` | Tailwind `bg-brand`, `text-brand-secondary`, `bg-brand-accent` |

Components: `Button` variants `brand`, `brand-accent`, `brand-outline` and size `xl`; `Badge` variants `success`,
`brand`, `accent`; `SectionHeading`, `EmptyState`, `PriceTag`. Reduced motion is respected, focus outlines are visible,
Arabic gets taller line height. Text on brand colours is chosen by WCAG contrast (`Theme::readableTextOn`).

## Academy website template

The homepage is a list of sections in `pages.blocks` (per language). New academies get the full template
(`AcademyDefaults::homeBlocks`); older academies are offered "Use the full template" in the editor.

| Section        | Kind    | Settings                                                           |
| -------------- | ------- | ------------------------------------------------------------------ |
| `hero`         | content | small label, heading, text, two buttons; cover image from branding |
| `categories`   | data    | how many                                                           |
| `courses`      | data    | newest, chosen courses, or one category; how many                  |
| `teachers`     | data    | chosen public teachers or all                                      |
| `features`     | content | heading, text, up to 12 items                                      |
| `steps`        | content | learning journey, up to 12 steps                                   |
| `stats`        | data    | live counts (courses, lessons, students, teachers); zero hidden    |
| `promo`        | content | bar at the top or banner; optional show-from / show-until dates    |
| `testimonials` | content | quotes typed by the academy, labelled as such                      |
| `faq`          | content | questions and answers                                              |
| `cta`, `text`  | content | heading, text, button                                              |
| `contact`      | data    | the academy's contact details                                      |

Rules (`PageBlocks`): at most 20 sections; unknown types refused; fields a type does not use are dropped; links are a
local path or `https://`; text is always rendered as text. Data sections store only settings (ids, limits); their
content is read when the page is shown (`SiteSections`), inside the academy's scope, so an id from another academy
shows nothing. Hidden sections and promos outside their dates are not sent to visitors.

Pages: home, catalogue (search, category, level, price, sort), course page (outcomes, curriculum with length,
requirements, audience, teachers, related courses, earlier price), teachers and teacher profile, about, contact, terms,
privacy. New course fields: `compare_price_minor` (must be above the price), `outcomes`, `requirements`, `audience`.
New branding fields: link colour (`secondary_color`), homepage cover image, footer text, showcase opt-in.

Editor: collapsible sections, show/hide, move, delete, add; live preview with desktop and mobile widths using the
academy's real courses, teachers and brand.

## Ready-made website templates

The owner picks one of five designs under **Branding → Website template**
(`PUT /manage/branding/template`, permission `settings.manage`). The choice is
stored in `academy_settings.site_template` (a CHECK constraint lists the five
keys) and reaches every page as `brand.template`. Templates are part of M3een,
free on all plans; no per-academy code.

| Key     | For                 | Look                                                                                           |
| ------- | ------------------- | ---------------------------------------------------------------------------------------------- |
| classic | everyone            | the original design: rounded cover box, white cards, dark footer                               |
| bold    | everyone            | full-width cover, big centred headline, tinted section bands, brand-coloured header and footer |
| minimal | everyone            | white page, thin lines, no shadows, text beside the cover image, light footer                  |
| school  | institutions        | top bar with phone and e-mail, full-width band with a figures strip, courses as list rows      |
| creator | individual teachers | lead teacher's photo and name in the hero, two big course cards per row                        |

- What changes: header, hero, course cards and catalogue, footer, sign-in and
  sign-up screens, corner rounding and shadows (CSS under
  `[data-site-template]` in `resources/css/app.css`; layout switches through
  `useSiteTemplate()`). The page editor's live preview follows the template.
- Content is never touched. Two optional checkboxes: take the template's
  colours and fonts (`style` in `config/m3een.php` → `site_templates`), and put
  the homepage sections in the template's suggested `order` in every language
  (`PageBlocks::arrange`: nothing added or removed; types not in the order keep
  their relative order at the end).
- Hero data (`SiteSections::hero`): Creator gets the first public teacher
  profile, School gets the live figures. School hides a separate stats section
  because the hero already shows the figures.
- Tests: `tests/Feature/Academy/SiteTemplatesTest.php`.
- Screenshots: `/mnt/project-files/m3een-redesign/templates/`.

## Dashboard

Each member sees their own learning (up to 4 courses with progress, upcoming live sessions, latest notifications,
certificates). Staff whose `settings.manage` or `reports.view` covers the whole academy also see an overview (published
and draft courses, students, enrollments in 30 days, upcoming live sessions); owners see a setup checklist (logo,
homepage, first course, payment gateway). Branch-limited staff get no academy-wide numbers.

## M3een website (app.m3een.io)

Hero, benefits, how it works, features, showcase, plans, FAQ, final call to action. Always in M3een's own colours so it
is never confused with an academy site. Plans and limits come from the staff-edited catalogue. Prices are shown only
when staff turn on **Show plan prices on the M3een website** (platform setting `public_pricing`, off by default) because
the seeded prices are still drafts. The showcase lists academies that opted in and are usable, through the
`m3een_public_showcase()` SECURITY DEFINER function, which returns only name, type, tagline, colour, address and public
course count.

## SEO and rendering

- `robots.txt` and `sitemap.xml` per host; an academy's sitemap lists only its own published pages, listed courses and
  public teachers. The admin host is `Disallow: /` and has no sitemap.
- Page meta: description, Open Graph, Twitter card; JSON-LD `EducationalOrganization` on the academy home and `Course`
  on course pages. Titles use the academy's name, never M3een's, on academy hosts.
- Server-side rendering: the `ssr` image (Dockerfile target) runs `bootstrap/ssr/app.js`; the app calls it at
  `INERTIA_SSR_URL` (`http://ssr:13714` in `deploy/docker-compose.yml`). If it is down, pages render in the browser.

## Tests

`tests/Feature/Academy/AcademyTemplateTest.php` and `tests/Feature/Platform/WelcomePageTest.php`: two academies with
different brands and sections, data sections never showing another academy's courses, teachers or categories, refused
section types, hidden sections and promo dates, earlier price and course lists, public-only teacher profiles, catalogue
filters, cover image upload, dashboard data for students, owners and teachers, per-academy sitemap, plans without draft
prices, showcase opt-in. Screenshots of two sample academies (Arabic and English, desktop and mobile) were taken with
Playwright on a local copy with SSR on.

## Not done yet

- Real ratings and reviews (testimonials are typed by the academy).
- Course cover images were not in the sample data; cards show a placeholder.
- Newsletter sign-up (no subscriber store).
- Arabic plural forms (":count courses" reads "1 دورات").
