# M3een manuals / أدلة مَعين

Deliverables 15 to 18 of the project plan, for version 0.2 (staging, `main` at `41fdfb9`). They describe only what the
code in `main` does; anything not built yet is listed at the end of each manual.

| Document                                   | English                                              | العربية                                              | PDF                                                                      |
| ------------------------------------------ | ---------------------------------------------------- | ---------------------------------------------------- | ------------------------------------------------------------------------ |
| Administrator Manual (Super Admin console) | [en/admin-manual.md](en/admin-manual.md)             | [ar/admin-manual.md](ar/admin-manual.md)             | [EN](pdf/en/admin-manual.pdf), [AR](pdf/ar/admin-manual.pdf)             |
| Teacher and Academy Owner Manual           | [en/teacher-manual.md](en/teacher-manual.md)         | [ar/teacher-manual.md](ar/teacher-manual.md)         | [EN](pdf/en/teacher-manual.pdf), [AR](pdf/ar/teacher-manual.pdf)         |
| Student and Parent Manual                  | [en/student-manual.md](en/student-manual.md)         | [ar/student-manual.md](ar/student-manual.md)         | [EN](pdf/en/student-manual.pdf), [AR](pdf/ar/student-manual.pdf)         |
| Release Notes v0.2 (staging)               | [en/release-notes-v0.2.md](en/release-notes-v0.2.md) | [ar/release-notes-v0.2.md](ar/release-notes-v0.2.md) | [EN](pdf/en/release-notes-v0.2.pdf), [AR](pdf/ar/release-notes-v0.2.pdf) |
| Release Notes v0.1 (staging, history)      | [en/release-notes-v0.1.md](en/release-notes-v0.1.md) | [ar/release-notes-v0.1.md](ar/release-notes-v0.1.md) | [EN](pdf/en/release-notes-v0.1.pdf), [AR](pdf/ar/release-notes-v0.1.pdf) |

## Keeping them in sync

When a pull request changes what a role can do or what a screen is called, update the matching manual in both
languages in the same pull request, then rebuild the PDFs:

```
npm i --no-save marked@15 playwright && node docs/tools/manuals-pdf.mjs
```

The Markdown files are the reference; the PDFs are copies. Menu names come from `resources/js/hooks/use-main-nav.ts`
and their Arabic text from `lang/ar.json`; roles and permissions from `config/m3een/roles.php`.

## Screenshots

`images/` holds 34 screenshots in Arabic, retaken on 25 December 2026 from a local copy of `main` at `41fdfb9` with test
data only (academy "أكاديمية النيل" at `nile.m3een.test`, fictional people, `example.test` addresses). AI screens were
taken with the simulated AI provider, because AI is off on staging until M3een's API key is added. They were not taken
on staging, because staging holds the person's own test academy and cannot be reached from the build machine. The
screens and menus are the same code.
