// Render an SVG file to PNG with headless Chromium (Playwright). Usage: node svg2png.js in.svg out.png
const { chromium } = require('playwright');
const fs = require('fs');

(async () => {
  const [src, out] = process.argv.slice(2);
  const svg = fs.readFileSync(src, 'utf8');
  const w = +svg.match(/width="(\d+)"/)[1];
  const h = +svg.match(/height="(\d+)"/)[1];
  const browser = await chromium.launch();
  const page = await browser.newPage({ viewport: { width: w, height: h }, deviceScaleFactor: 2 });
  await page.setContent(`<html><body style="margin:0">${svg}</body></html>`);
  await page.screenshot({ path: out, clip: { x: 0, y: 0, width: w, height: h } });
  await browser.close();
})();
