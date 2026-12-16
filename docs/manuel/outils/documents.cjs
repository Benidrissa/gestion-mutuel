// Captures du manuel pour les documents à télécharger (section 3.5) : l'administrateur dépose trois
// documents fictifs, puis on photographie son écran, le site public et le tableau de bord d'un adhérent.
//   node documents.cjs <fichier des codes de démonstration> <dossier de sortie>
// À lancer sur le site local avec données fictives, juste après « php artisan mcsd:acces-demo ».
const { chromium } = require('playwright');
const crypto = require('node:crypto');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');

const BASE = process.env.BASE || 'http://127.0.0.1:8123';
const [, , FICHIER_CODES, SORTIE] = process.argv;
const IMG = path.join(SORTIE, 'captures');
fs.mkdirSync(IMG, { recursive: true });

const codes = Object.fromEntries(fs.readFileSync(FICHIER_CODES, 'utf8').split('\n')
  .map((l) => l.trim().split(/\s+/)).filter((c) => c.length >= 3 && /^\d+$/.test(c[c.length - 1])).map((c) => [c[0], c[c.length - 1]]));

function base32(t) {
  const a = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; let bits = '';
  for (const c of t.replace(/[\s=]/g, '').toUpperCase()) bits += a.indexOf(c).toString(2).padStart(5, '0');
  const o = []; for (let i = 0; i + 8 <= bits.length; i += 8) o.push(parseInt(bits.slice(i, i + 8), 2));
  return Buffer.from(o);
}
function totp(secret) {
  const c = Buffer.alloc(8); c.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 30000)));
  const h = crypto.createHmac('sha1', base32(secret)).update(c).digest();
  const o = h[h.length - 1] & 0xf;
  return String((h.readUInt32BE(o) & 0x7fffffff) % 1_000_000).padStart(6, '0');
}

const journal = [];
async function photo(cible, nom) {
  try {
    await cible.first().screenshot({ path: path.join(IMG, nom + '.jpg'), type: 'jpeg', quality: 82 });
    journal.push('ok   ' + nom);
  } catch (e) { journal.push('ÉCHEC ' + nom + ' : ' + e.message.split('\n')[0]); }
}
const section = (page, titre) => page.locator('section.card', { has: page.locator('h2', { hasText: titre }) });

async function contexte(browser) {
  const ctx = await browser.newContext({ baseURL: BASE, locale: 'fr-FR', timezoneId: 'Africa/Abidjan', viewport: { width: 1280, height: 800 }, deviceScaleFactor: 2 });
  const page = await ctx.newPage();
  page.on('dialog', (d) => d.accept());
  return { ctx, page };
}

async function connexionAvecCodeProvisoire(page, login, nouveau) {
  await page.goto('/connexion');
  await page.fill('[name=login]', login);
  await page.fill('[name=pin]', codes[login]);
  await page.getByRole('button', { name: 'Se connecter' }).click();
  await page.waitForURL(/code-pin\/changer/);
  await page.fill('[name=pin]', nouveau);
  await page.fill('[name=pin_confirmation]', nouveau);
  await page.getByRole('button', { name: 'Enregistrer' }).click();
  await page.waitForLoadState('networkidle');
  if (await page.locator('.cle').count()) {
    const secret = (await page.locator('.cle').innerText()).replace(/\s/g, '');
    await page.fill('#code', totp(secret));
    await page.getByRole('button', { name: 'Activer la double vérification' }).click();
    await page.locator('.codes-secours').waitFor();
    await page.getByRole('link', { name: /J.ai noté mes codes, continuer/ }).click();
    await page.waitForLoadState('networkidle');
  }
}

// PDF fictifs, fabriqués par le navigateur.
async function pdfFictif(browser, titre, fichier) {
  const page = await browser.newPage();
  await page.setContent(`<h1 style="font-family:sans-serif">${titre}</h1><p style="font-family:sans-serif">Document fictif pour le manuel.</p>`);
  await page.pdf({ path: fichier, format: 'A4' });
  await page.close();
}

const DOCUMENTS = [
  { titre: 'Statuts de la mutuelle', description: 'Adoptés en assemblée générale constitutive (document fictif).', visibilite: 'public', fichier: 'statuts.pdf' },
  { titre: 'Règlement intérieur', description: 'Adhésion, cotisations, appui en cas de décès (document fictif).', visibilite: 'public', fichier: 'reglement-interieur.pdf' },
  { titre: 'Procès-verbal de l’assemblée générale 2026', description: 'Comptes et décisions de l’assemblée (document fictif).', visibilite: 'adherents', fichier: 'pv-ag-2026.pdf' },
];

(async () => {
  const browser = await chromium.launch({ executablePath: chromium.executablePath(), args: ['--lang=fr-FR'] });
  const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'manuel-documents-'));

  let { ctx, page } = await contexte(browser);
  await connexionAvecCodeProvisoire(page, 'admin', '73915846');
  await page.goto('/gestion/documents');
  for (const d of DOCUMENTS) {
    const fichier = path.join(tmp, d.fichier);
    await pdfFictif(browser, d.titre, fichier);
    await page.setInputFiles('[name=fichier]', fichier);
    await page.fill('[name=title]', d.titre);
    await page.selectOption('[name=visibility]', d.visibilite);
    await page.fill('[name=description]', d.description);
    await page.getByRole('button', { name: 'Mettre en ligne' }).click();
    await page.waitForLoadState('networkidle');
  }
  await photo(section(page, 'Documents déposés'), 'a-documents');
  await page.locator('.flash').evaluate((e) => e.remove()).catch(() => {});
  await photo(section(page, 'Ajouter un document'), 'a-document-ajouter');
  await page.locator('tr', { hasText: 'Règlement intérieur' }).getByRole('link', { name: 'Modifier' }).click();
  await page.waitForLoadState('networkidle');
  await photo(page.locator('main section.card'), 'a-document-modifier');
  await ctx.close();

  ({ ctx, page } = await contexte(browser));
  await page.goto('/');
  await photo(page.locator('#documents'), 'p-documents');
  await ctx.close();

  ({ ctx, page } = await contexte(browser));
  await connexionAvecCodeProvisoire(page, 'MCSD-0001', '846203');
  await page.goto('/espace');
  await photo(section(page, 'Documents de la mutuelle'), 'ad-documents');
  await ctx.close();

  await browser.close();
  fs.rmSync(tmp, { recursive: true, force: true });
  console.log(journal.join('\n'));
})().catch((e) => { console.error(e); console.log(journal.join('\n')); process.exit(1); });
