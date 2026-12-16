// Captures d'écran du manuel, sur le site local avec données fictives.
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

  // ---------- Gestionnaire ----------
  let { ctx, page } = await contexte(browser);
  const secretG = await premiereConnexion(page, 'gestionnaire', '84716392', 'c-');
  // Connexion suivante : écran du code à 6 chiffres
  await page.locator('form[action$="/deconnexion"] button').first().click().catch(async () => { await page.request.post('/deconnexion'); });
  await page.goto('/connexion');
  await page.fill('[name=login]', 'gestionnaire'); await page.fill('[name=pin]', '84716392');
  await page.getByRole('button', { name: 'Se connecter' }).click();
  await page.waitForURL(/double-verification/);
  await texte(page, 'c-double-verification'); await photo(page, 'c-double-verification');
  await page.fill('#code', await totp(secretG));
  await page.locator('main button[type=submit]').first().click();
  await page.waitForURL(/\/gestion/);
  await ctx.storageState({ path: path.join(SORTIE, 'etat-gestionnaire.json') });

  await page.goto('/gestion'); await texte(page, 'g-tableau-de-bord'); await photo(page, 'g-tableau-de-bord');
  await photo(page, 'g-a-traiter', section(page, 'À traiter'));

  await page.goto('/gestion/demandes'); await texte(page, 'g-demandes'); await photo(page, 'g-demandes');
  const lienDemande = page.locator('main a[href*="/gestion/demandes/"]').first();
  if (await lienDemande.count()) {
    await lienDemande.click(); await page.waitForLoadState('networkidle');
    await texte(page, 'g-demande'); await photo(page, 'g-demande', page.locator('main'), { });
    await photo(page, 'g-demande-verifications', section(page, 'Vérifications avant validation'));
  }

  await page.goto('/gestion/adhesions/nouvelle'); await texte(page, 'g-adhesion');
  await photo(page, 'g-adhesion-1', section(page, 'Adhérent principal'));
  await photo(page, 'g-adhesion-5', section(page, 'Frais initial et carence'));
  await photo(page, 'g-adhesion-6', section(page, "Accès à l'espace membre"));

  await page.goto('/gestion/paiements'); await texte(page, 'g-paiements');
  await page.goto('/gestion/paiements?q=MCSD-0002'); await texte(page, 'g-paiements-form');
  if (await page.locator('[name=amount]').count()) {
    await page.fill('[name=amount]', '3 000');
    await page.selectOption('[name=method]', 'mobile_money').catch(() => {});
  }
  await photo(page, 'g-paiement', page.locator('main'));
  const lienRecu = page.locator('main a[href*="/recu"]').first();
  if (await lienRecu.count()) { await lienRecu.click(); await page.waitForLoadState('networkidle'); await texte(page, 'g-recu'); await photo(page, 'g-recu', page.locator('main')); }

  await page.goto('/gestion/deces'); await texte(page, 'g-deces'); await photo(page, 'g-deces');
  await page.goto('/gestion/deces?q=MCSD-0003');
  const lienAdh = page.getByRole('link', { name: /MCSD-0003/ }).first();
  if (await lienAdh.count()) {
    await lienAdh.click(); await page.waitForLoadState('networkidle');
    const opt = page.locator('select[name=personne] option').nth(1);
    if (await opt.count()) {
      await page.selectOption('select[name=personne]', await opt.getAttribute('value'));
      await page.getByRole('button', { name: "Vérifier le droit à l'appui" }).click(); await page.waitForLoadState('networkidle');
    }
    await texte(page, 'g-deces-declarer'); await photo(page, 'g-deces-declarer', section(page, 'Déclarer un décès'));
    await photo(page, 'g-deces-appel', section(page, "Lancer l'appel de contribution"));
  }
  await page.goto('/gestion/deces');
  await photo(page, 'g-deces-attente', section(page, 'Appuis en attente de décision'));
  await photo(page, 'g-deces-historique', section(page, 'Historique des appels'));

  await page.goto('/gestion/communications'); await texte(page, 'g-communications');
  await photo(page, 'g-communications', section(page, 'Nouveau message'));
  await photo(page, 'g-file-envoi', section(page, "File d'envoi des e-mails"));
  await photo(page, 'g-messages-auto', section(page, 'Messages automatiques'));

  await page.goto('/gestion/reprise'); await texte(page, 'g-reprise'); await photo(page, 'g-reprise');

  await page.goto('/gestion/adherents'); await texte(page, 'g-adherents'); await photo(page, 'g-adherents');
  await page.goto('/gestion/adherents?q=MCSD-0004');
  await page.locator('main a[href*="/gestion/adherents/"]').first().click(); await page.waitForLoadState('networkidle');
  await texte(page, 'g-fiche'); await photo(page, 'g-fiche');
  await photo(page, 'g-fiche-statut', section(page, 'Changer le statut'));
  await photo(page, 'g-fiche-telephones', section(page, 'Téléphones'));
  await photo(page, 'g-fiche-acces', section(page, 'Accès en ligne'));
  await photo(page, 'g-fiche-personnes', section(page, 'Personnes déclarées'));
  await ctx.close();

  // Téléphone
  ({ ctx, page } = await contexte(browser, { width: 390, height: 844 }, path.join(SORTIE, 'etat-gestionnaire.json')));
  await page.goto('/gestion'); await photo(page, 'm-tableau-de-bord');
  const plus = page.locator('.tabbar').getByText('Plus');
  if (await plus.count()) { await plus.first().click(); await page.waitForTimeout(400); await photo(page, 'm-plus'); }
  await ctx.close();

  // ---------- Administrateur ----------
  ({ ctx, page } = await contexte(browser));
  await premiereConnexion(page, 'admin', '73915846', null);
  await texte(page, 'a-adherents'); await photo(page, 'a-adherents');
  await page.goto('/gestion/parametres'); await texte(page, 'a-parametres');
  await photo(page, 'a-parametres-haut');
  const groupes = page.locator('section.card').filter({ has: page.locator('summary', { hasText: 'Modifier' }) });
  for (let i = 0; i < Math.min(await groupes.count(), 4); i++) await photo(page, 'a-parametres-groupe-' + (i + 1), groupes.nth(i));
  await photo(page, 'a-comptes', section(page, 'Comptes de gestion et rôles'));
  await photo(page, 'a-textes', section(page, 'Contenu du site public'));
  // Chiffres clés : deux valeurs saisies pour la capture, puis retour au calcul automatique
  const chiffres = page.locator('details', { has: page.locator('summary', { hasText: 'Nos actions en chiffres' }) });
  if (await chiffres.count()) {
    await chiffres.locator('summary').click();
    await chiffres.locator('#mode-cas_assistes').selectOption('saisie'); await chiffres.locator('#valeur-cas_assistes').fill('12');
    await chiffres.locator('#mode-montant_decaisse').selectOption('saisie'); await chiffres.locator('#valeur-montant_decaisse').fill('6000000');
    await chiffres.getByRole('button', { name: 'Enregistrer les chiffres clés' }).click(); await page.waitForLoadState('networkidle');
    await chiffres.locator('summary').click();
    await photo(page, 'a-chiffres-cles', chiffres);
    await chiffres.locator('#mode-cas_assistes').selectOption('auto'); await chiffres.locator('#mode-montant_decaisse').selectOption('auto');
    await chiffres.getByRole('button', { name: 'Enregistrer les chiffres clés' }).click(); await page.waitForLoadState('networkidle');
  }
  const sauvegardes = page.locator('section.card', { has: page.getByRole('button', { name: 'Faire une sauvegarde maintenant' }) });
  await photo(page, 'a-sauvegardes', sauvegardes);
  // Création d'un compte : code provisoire affiché une seule fois
  const compte = page.locator('details', { has: page.locator('summary', { hasText: '+ Ajouter un compte de gestion' }) });
  await compte.locator('summary').click();
  await photo(page, 'a-compte-formulaire', compte);
  await compte.locator('#compte-nom').fill('Gestionnaire fictive Awa');
  await compte.locator('#compte-login').fill('awa');
  await compte.locator('#compte-role').selectOption('gestionnaire');
  await compte.getByRole('button', { name: 'Créer le compte' }).click(); await page.waitForLoadState('networkidle');
  await texte(page, 'a-compte-cree');
  await photo(page, 'a-compte-code', page.locator('.note--warn').first());
  // Texte du site : ouvert pour la capture
  const histoire = page.locator('details', { has: page.locator('summary', { hasText: 'Notre histoire' }) });
  if (await histoire.count()) { await histoire.locator('summary').click(); await photo(page, 'a-texte-histoire', histoire); }
  await page.goto('/gestion/journal'); await texte(page, 'a-journal'); await photo(page, 'a-journal');
  await page.goto('/gestion/adherents?q=MCSD-0006');
  await page.locator('main a[href*="/gestion/adherents/"]').first().click(); await page.waitForLoadState('networkidle');
  await texte(page, 'a-fiche'); await photo(page, 'a-fiche-acces', section(page, 'Accès en ligne'));
  await page.goto('/'); await texte(page, 'p-accueil'); await photo(page, 'p-accueil');
  await ctx.close();

  await browser.close();
  fs.writeFileSync(path.join(SORTIE, 'journal.txt'), journal.join('\n'));
  console.log(journal.join('\n'));
})().catch((e) => { console.error(e); fs.writeFileSync(path.join(SORTIE, 'journal.txt'), journal.join('\n') + '\nERREUR ' + e.stack); process.exit(1); });
