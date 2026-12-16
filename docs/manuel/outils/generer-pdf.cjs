// Génère le manuel PDF à partir de docs/manuel/manuel-gestion.html (Chromium de Playwright + pypdf).
//   node generer-pdf.cjs <manuel-gestion.html> <sortie.pdf> <python avec pypdf et pdfplumber>
// Deux passes : la première repère la page de chaque titre (marques invisibles), la seconde écrit
// les numéros dans le sommaire. Couverture sans pied de page, puis corps numéroté, avec signets.
const { chromium } = require('playwright');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');

const [, , HTML, SORTIE, PYTHON = 'python3'] = process.argv;
const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'manuel-'));

const PIED = `<div style="width:100%;font-family:Helvetica,Arial,sans-serif;font-size:7.5pt;color:#5A625E;padding:0 17mm;display:flex;justify-content:space-between">
  <span>MCSD — Manuel de prise en main de l’espace de gestion</span><span><span class="pageNumber"></span> / <span class="totalPages"></span></span></div>`;

const PAGES_DES_MARQUES = `
import json, re, sys, pdfplumber
pages = {}
with pdfplumber.open(sys.argv[1]) as pdf:
    for i, page in enumerate(pdf.pages):
        minuscules = ''.join(c['text'] for c in page.chars if c['size'] < 3)
        for m in re.findall(r'QQ([a-z0-9-]+)QQ', minuscules):
            pages.setdefault(m, i + 1)
print(json.dumps(pages))
`;

const FUSION = `
import sys
from pypdf import PdfReader, PdfWriter
couverture, corps, sortie = sys.argv[1:4]
w = PdfWriter()
w.append(PdfReader(couverture), import_outline=False)
w.append(PdfReader(corps), import_outline=True)
w.add_metadata({'/Title': 'Manuel de prise en main — Espace de gestion MCSD', '/Author': 'MCSD', '/Subject': 'Administrateur principal et gestionnaire'})
w.page_mode = '/UseOutlines'
with open(sortie, 'wb') as f:
    w.write(f)
`;

(async () => {
  const browser = await chromium.launch({ executablePath: chromium.executablePath() });
  const page = await browser.newPage();
  await page.goto('file://' + path.resolve(HTML), { waitUntil: 'networkidle' });
  await page.evaluate(() => document.fonts.ready);

  // Sommaire construit à partir des titres, avec des marques invisibles pour repérer les pages.
  await page.evaluate(() => {
    const racine = document.getElementById('sommaire');
    let sous = null;
    document.querySelectorAll('.corps h1[id], .corps h2[id]').forEach((h) => {
      const li = document.createElement('li');
      li.innerHTML = `<div class="ligne"><a href="#${h.id}">${h.innerHTML}</a><span class="points"></span><span class="p" data-cible="${h.id}">00</span></div>`;
      if (h.tagName === 'H1') { sous = document.createElement('ol'); li.appendChild(sous); racine.appendChild(li); } else { sous.appendChild(li); }
      const marque = document.createElement('span');
      marque.className = 'marque-page';
      marque.textContent = `QQ${h.id}QQ`;
      marque.style.cssText = 'position:absolute;font-size:2px;color:transparent;left:0';
      h.style.position = 'relative';
      h.appendChild(marque);
    });
  });

  const options = { format: 'A4', preferCSSPageSize: true, printBackground: true, outline: true, tagged: true };
  const corps = path.join(tmp, 'corps.pdf');
  await page.evaluate(() => { document.body.className = 'mode-corps'; });
  await page.pdf({ ...options, path: corps, displayHeaderFooter: true, headerTemplate: '<div></div>', footerTemplate: PIED });
  const pages = JSON.parse(execFileSync(PYTHON, ['-I', '-c', PAGES_DES_MARQUES, corps], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'] }));

  await page.evaluate((pages) => {
    document.querySelectorAll('.marque-page').forEach((m) => m.remove());
    document.querySelectorAll('.sommaire .p').forEach((s) => { s.textContent = pages[s.dataset.cible] ?? '?'; });
  }, pages);
  await page.pdf({ ...options, path: corps, displayHeaderFooter: true, headerTemplate: '<div></div>', footerTemplate: PIED });

  const couverture = path.join(tmp, 'couverture.pdf');
  await page.evaluate(() => { document.body.className = 'mode-couverture'; });
  await page.pdf({ ...options, path: couverture, pageRanges: '1' });
  await browser.close();

  execFileSync(PYTHON, ['-I', '-c', FUSION, couverture, corps, path.resolve(SORTIE)]);
  fs.rmSync(tmp, { recursive: true, force: true });
  console.log('Manuel : ' + SORTIE + ' — titres repérés : ' + Object.keys(pages).length);
})().catch((e) => { console.error(e); process.exit(1); });
