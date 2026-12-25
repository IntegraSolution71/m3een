// Builds PDF copies of the user manuals (docs/manuals/{en,ar}/*.md) into docs/manuals/pdf/.
//
// Usage, from the repository root (marked and playwright are not app dependencies):
//   npm i --no-save marked@15 playwright && node docs/tools/manuals-pdf.mjs
// If Chromium is installed somewhere else, set CHROMIUM_PATH.
//
// Arabic files are rendered right to left with IBM Plex Sans Arabic from node_modules/@fontsource,
// the same font the app uses. Screenshots are read from docs/manuals/images.
import {
    readFileSync,
    writeFileSync,
    mkdirSync,
    readdirSync,
    rmSync,
} from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { marked } from 'marked';
import { chromium } from 'playwright';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
const manuals = join(root, 'docs/manuals');
const fonts = join(root, 'node_modules/@fontsource/ibm-plex-sans-arabic/files');

const face = (
    subset,
    weight,
) => `@font-face { font-family: 'Plex'; font-weight: ${weight};
  src: url('${pathToFileURL(join(fonts, `ibm-plex-sans-arabic-${subset}-${weight}-normal.woff2`)).href}') format('woff2'); }`;

const css = `
${['arabic', 'latin'].flatMap((s) => [400, 600, 700].map((w) => face(s, w))).join('\n')}
@page { size: A4; margin: 18mm 16mm 20mm; }
html { font-family: 'Plex', sans-serif; font-size: 10.5pt; line-height: 1.65; color: #0f172a; }
h1 { font-size: 22pt; color: #0b1f4b; margin: 0 0 4mm; }
h2 { font-size: 14pt; color: #0b1f4b; border-bottom: 2px solid #14b8a6; padding-bottom: 1mm; margin-top: 8mm;
     break-after: avoid; }
h3 { font-size: 11.5pt; color: #1e3a8a; break-after: avoid; }
img { max-width: 100%; max-height: 120mm; display: block; margin: 3mm auto; border: 1px solid #e2e8f0;
      border-radius: 4px; break-inside: avoid; }
table { border-collapse: collapse; width: 100%; font-size: 9pt; margin: 3mm 0; break-inside: auto; }
th, td { border: 1px solid #cbd5e1; padding: 1.5mm 2mm; text-align: start; vertical-align: top; }
th { background: #f1f5f9; }
code { font-family: 'Plex', monospace; background: #f1f5f9; padding: 0 1mm; border-radius: 2px; direction: ltr;
       unicode-bidi: embed; }
pre { background: #f1f5f9; padding: 3mm; direction: ltr; text-align: left; white-space: pre-wrap; }
pre code { padding: 0; }
blockquote { margin: 3mm 0; padding: 2mm 4mm; background: #fffbeb; border-inline-start: 3px solid #f59e0b; }
a { color: #1d4ed8; text-decoration: none; }
.cover { color: #475569; font-size: 9pt; margin-bottom: 6mm; }
`;

const browser = await chromium.launch(
    process.env.CHROMIUM_PATH
        ? { executablePath: process.env.CHROMIUM_PATH }
        : {},
);
const page = await browser.newPage();

for (const lang of ['en', 'ar']) {
    const out = join(manuals, 'pdf', lang);
    mkdirSync(out, { recursive: true });
    for (const file of readdirSync(join(manuals, lang))
        .filter((f) => f.endsWith('.md'))
        .sort()) {
        const md = readFileSync(join(manuals, lang, file), 'utf8').replace(
            /<\/?div[^>]*>/g,
            '',
        );
        const body = marked
            .parse(md)
            .replace(/href="([^"#:]+)\.md"/g, 'href="$1.pdf"');
        const rtl = lang === 'ar';
        const note = rtl
            ? 'نسخة PDF من الملف في المستودع docs/manuals. المرجع هو ملف Markdown.'
            : 'PDF copy of the file in docs/manuals. The Markdown file is the reference.';
        const html = `<!DOCTYPE html><html lang="${lang}" dir="${rtl ? 'rtl' : 'ltr'}"><head><meta charset="utf-8">
<base href="${pathToFileURL(join(manuals, lang)).href}/"><style>${css}</style></head>
<body><p class="cover">${note}</p>${body}</body></html>`;
        // A file:// page may load the file:// fonts and images; setContent (about:blank) may not.
        const tmp = join(tmpdir(), `m3een-manual-${lang}-${file}.html`);
        writeFileSync(tmp, html);
        await page.goto(pathToFileURL(tmp).href, { waitUntil: 'load' });
        rmSync(tmp);
        await page.evaluate(() => document.fonts.ready);
        const target = join(out, file.replace(/\.md$/, '.pdf'));
        await page.pdf({
            path: target,
            format: 'A4',
            printBackground: true,
            displayHeaderFooter: true,
            headerTemplate: '<span></span>',
            footerTemplate: `<div style="font-size:8px;width:100%;text-align:center;color:#64748b">M3een · مَعين — <span class="pageNumber"></span> / <span class="totalPages"></span></div>`,
            margin: {
                top: '18mm',
                bottom: '20mm',
                left: '16mm',
                right: '16mm',
            },
        });
        console.log(target.replace(root + '/', ''));
    }
}
await browser.close();
