// Converts the screenshots used by /kako-radi to WebP (1280 px and 640 px wide) into
// platform/public/brand/how-it-works/. Usage (from the repo root, needs `npm i sharp`):
//   node scripts/how-it-works-optimize.mjs
// Edit SOURCES to add or replace a screenshot (optional `crop`: keep only the top N px of a tall
// page; `bottom`: crop from this y instead); see docs/HOW-IT-WORKS.md.
import sharp from 'sharp';
import { mkdirSync } from 'node:fs';

const SRC = 'marketing/screenshots/';
const OUT = 'platform/public/brand/how-it-works/';
const SOURCES = {
    'client-public-page': { file: 'ekran-javna-stranica-1280-svijetlo.png', crop: 1000 },
    'client-booking': { file: 'ekran-widget-zakazivanje-1280-svijetlo.png', crop: 640 },
    'client-table': { file: 'ekran-rezervacija-stola-1280-svijetlo.png', crop: 1000 },
    'business-calendar': { file: 'ekran-panel-kalendar-1280-svijetlo.png' },
    'business-floor': { file: 'ekran-panel-sala-1280-svijetlo.png' },
    'business-settings': { file: 'ekran-panel-postavke-1280-svijetlo.png' },
};

mkdirSync(OUT, { recursive: true });
for (const [name, { file, crop }] of Object.entries(SOURCES)) {
    for (const width of [1280, 640]) {
        let img = sharp(SRC + file);
        if (crop) { img = img.extract({ left: 0, top: 0, width: 1280, height: crop }); }
        const info = await img.resize({ width, withoutEnlargement: true }).webp({ quality: 80 }).toFile(`${OUT}${name}-${width}.webp`);
        console.log(`${name}-${width}.webp ${info.width}x${info.height} ${info.size}B`);
    }
}
