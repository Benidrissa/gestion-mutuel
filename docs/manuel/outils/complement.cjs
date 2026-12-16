// Captures complémentaires du manuel (lancement d’un appel, fiche vue par l’administrateur, paramètre modifié, bureau).
//   node captures.cjs <fichier des codes de démonstration> <dossier de sortie>
const { chromium } = require('playwright');
const crypto = require('node:crypto');
const fs = require('node:fs');
const path = require('node:path');

const BASE = process.env.BASE || 'http://127.0.0.1:8123';
const [, , FICHIER_CODES, SORTIE] = process.argv;
const IMG = path.join(SORTIE, 'captures');
const TXT = path.join(SORTIE, 'textes');
fs.mkdirSync(IMG, { recursive: true });
fs.mkdirSync(TXT, { recursive: true });

const codes = Object.fromEntries(fs.readFileSync(FICHIER_CODES, 'utf8').split('\n')
  .map((l) => l.trim().split(/\s+/)).filter((c) => c.length >= 3 && /^\d+$/.test(c[c.length - 1])).map((c) => [c[0], c[c.length - 1]]));

function base32(t) {
  const a = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; let bits = '';
  for (const c of t.replace(/[\s=]/g, '').toUpperCase()) bits += a.indexOf(c).toString(2).padStart(5, '0');
  const o = []; for (let i = 0; i + 8 <= bits.length; i += 8) o.push(parseInt(bits.slice(i, i + 8), 2));
  return Buffer.from(o);
}
const dernier = new Map();
async function totp(secret) {
  let pas = Math.floor(Date.now() / 30000);
  if (dernier.get(secret) >= pas) { await new Promise((r) => setTimeout(r, (pas + 1) * 30000 - Date.now() + 1500)); pas = Math.floor(Date.now() / 30000); }
  dernier.set(secret, pas);
  const c = Buffer.alloc(8); c.writeBigUInt64BE(BigInt(pas));
  const h = crypto.createHmac('sha1', base32(secret)).update(c).digest();
  const o = h[h.length - 1] & 0xf;
  return String((h.readUInt32BE(o) & 0x7fffffff) % 1_000_000).padStart(6, '0');
}

const journal = [];
async function texte(page, nom) {
  const t = await page.locator('main').first().innerText().catch(() => page.innerText('body'));
  fs.writeFileSync(path.join(TXT, nom + '.txt'), page.url() + '\n\n' + t);
}
async function photo(page, nom, cible = null, opts = {}) {
  try {
    const fichier = path.join(IMG, nom + '.jpg');
    if (cible) await cible.first().screenshot({ path: fichier, type: 'jpeg', quality: 82, ...opts });
    else await page.screenshot({ path: fichier, type: 'jpeg', quality: 82, ...opts });
    journal.push('ok   ' + nom);
  } catch (e) { journal.push('ÉCHEC ' + nom + ' : ' + e.message.split('\n')[0]); }
}
const section = (page, titre) => page.locator('section.card', { has: page.locator('h2', { hasText: titre }) });

async function contexte(browser, taille = { width: 1280, height: 800 }, etat) {
  const ctx = await browser.newContext({ baseURL: BASE, locale: 'fr-FR', timezoneId: 'Africa/Abidjan', viewport: taille, deviceScaleFactor: 2, storageState: etat });
  const page = await ctx.newPage();
  page.on('dialog', (d) => d.accept());
  return { ctx, page };
}

async function premiereConnexion(page, login, nouveau, prefixe) {
  await page.goto('/connexion');
  if (prefixe) await photo(page, prefixe + 'connexion');
  await page.fill('[name=login]', login);
  await page.fill('[name=pin]', codes[login]);
  await page.getByRole('button', { name: 'Se connecter' }).click();
  await page.waitForURL(/code-pin\/changer/);
  if (prefixe) { await texte(page, prefixe + 'code-provisoire'); await photo(page, prefixe + 'code-provisoire'); }
  await page.fill('[name=pin]', nouveau);
  await page.fill('[name=pin_confirmation]', nouveau);
  await page.getByRole('button', { name: 'Enregistrer' }).click();
  await page.locator('.cle').waitFor();
  if (prefixe) { await texte(page, prefixe + 'activation'); await photo(page, prefixe + 'activation', page.locator('main')); }
  const secret = (await page.locator('.cle').innerText()).replace(/\s/g, '');
  await page.fill('#code', await totp(secret));
  await page.getByRole('button', { name: 'Activer la double vérification' }).click();
  await page.locator('.codes-secours').waitFor();
  if (prefixe) { await texte(page, prefixe + 'codes-secours'); await photo(page, prefixe + 'codes-secours', page.locator('main')); }
  await page.getByRole('link', { name: /J.ai noté mes codes, continuer/ }).click();
  await page.waitForLoadState('networkidle');
  return secret;
}

(async () => {
  const browser = await chromium.launch({ executablePath: chromium.executablePath(), args: ['--lang=fr-FR'] });
  let { ctx, page } = await contexte(browser);
  await premiereConnexion(page, 'gestionnaire', '84716392', null);
  await page.goto('/gestion/deces');
  const sansAppel = section(page, 'Décès sans appel lancé').locator('a').first();
  await sansAppel.click(); await page.waitForLoadState('networkidle');
  await texte(page, 'g-deces-appel'); await photo(page, 'g-deces-appel', section(page, "Lancer l'appel de contribution"));
  await page.goto('/gestion/adherents/6');
  await page.locator('details', { has: page.locator('summary', { hasText: 'Mettre à jour un numéro' }) }).locator('summary').click();
  await photo(page, 'g-fiche-telephones-ouvert', section(page, 'Téléphones'));
  await ctx.close();

  ({ ctx, page } = await contexte(browser, { width: 390, height: 844 }));
  await premiereConnexion(page, 'tresorier', '61839274', null).catch(() => {});
  await ctx.close();

  ({ ctx, page } = await contexte(browser));
  await premiereConnexion(page, 'admin', '73915846', null);
  await page.goto('/gestion/adherents/6'); await texte(page, 'a-fiche');
  await photo(page, 'a-fiche-acces', section(page, 'Accès en ligne'));
  await page.goto('/gestion/parametres');
  const ligne = page.locator('tr', { hasText: 'Montant par position (par appel)' });
  await ligne.locator('summary', { hasText: 'Modifier' }).click();
  await texte(page, 'a-parametre-modifier');
  await photo(page, 'a-parametre-modifier', ligne);
  await photo(page, 'a-parametre-modifier-groupe', page.locator('section.card').filter({ has: ligne }));
  const membres = page.locator('details', { has: page.locator('summary', { hasText: 'Membres du bureau' }) });
  if (await membres.count()) { await membres.locator('summary').click(); await texte(page, 'a-bureau'); await photo(page, 'a-bureau', membres); }
  await ctx.close();

  ({ ctx, page } = await contexte(browser, { width: 390, height: 844 }));
  await page.goto('/connexion'); await photo(page, 'm-connexion');
  await ctx.close();
  await browser.close();
  console.log(journal.join('\n'));
})().catch((e) => { console.error(e); console.log(journal.join('\n')); process.exit(1); });
