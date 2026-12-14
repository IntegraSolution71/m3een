# M3een manuals / أدلة مَعين

Deliverables 15 to 18 of the project plan, for version 0.1 (staging). They describe only what the code in `main` does;
anything not built yet is listed at the end of each manual.

| Document                                   | English                                              | العربية                                              |
| ------------------------------------------ | ---------------------------------------------------- | ---------------------------------------------------- |
| Administrator Manual (Super Admin console) | [en/admin-manual.md](en/admin-manual.md)             | [ar/admin-manual.md](ar/admin-manual.md)             |
| Teacher and Academy Owner Manual           | [en/teacher-manual.md](en/teacher-manual.md)         | [ar/teacher-manual.md](ar/teacher-manual.md)         |
| Student and Parent Manual                  | [en/student-manual.md](en/student-manual.md)         | [ar/student-manual.md](ar/student-manual.md)         |
| Release Notes v0.1 (staging)               | [en/release-notes-v0.1.md](en/release-notes-v0.1.md) | [ar/release-notes-v0.1.md](ar/release-notes-v0.1.md) |

## Keeping them in sync

When a pull request changes what a role can do or what a screen is called, update the matching manual in both
languages in the same pull request. Menu names come from `resources/js/hooks/use-main-nav.ts` and their Arabic text
from `lang/ar.json`; roles and permissions from `config/m3een/roles.php`.

## Screenshots

`images/` holds 20 screenshots in Arabic, taken on 14 December 2026 from a local copy of `main` with test data only
(academy "أكاديمية النيل" at `nile.m3een.test`, fictional people, `example.test` addresses). They were not taken on
staging, because staging holds the person's own test academy. The screens and menus are the same code.
