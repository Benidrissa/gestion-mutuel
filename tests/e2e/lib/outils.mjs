// Outils communs : codes de démonstration, TOTP (RFC 6238), état partagé entre les fichiers.
import crypto from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import { expect } from '@playwright/test';

export const BASE = process.env.E2E_URL ?? 'https://mcsd.portfolio2.kimbetien.com';
const DOSSIER = path.join(path.dirname(new URL(import.meta.url).pathname), '..', '.etat');
fs.mkdirSync(DOSSIER, { recursive: true });
export const fichierEtat = (nom) => path.join(DOSSIER, nom);

/** Codes de démonstration : fichier produit par « php artisan mcsd:acces-demo » (login … code). */
export function codeDemo(login) {
  const fichier = process.env.E2E_ACCES;
  if (!fichier) throw new Error('Indiquez E2E_ACCES=chemin du fichier des codes de démonstration');
  const ligne = fs.readFileSync(fichier, 'utf8').split('\n').map((l) => l.trim().split(/\s+/)).find((c) => c[0] === login);
  if (!ligne) throw new Error(`Pas de code de démonstration pour ${login}`);
  return ligne[ligne.length - 1];
}

export function lireEtat() {
  const f = fichierEtat('etat.json');
  return fs.existsSync(f) ? JSON.parse(fs.readFileSync(f, 'utf8')) : {};
}
export function ecrireEtat(ajout) {
  fs.writeFileSync(fichierEtat('etat.json'), JSON.stringify({ ...lireEtat(), ...ajout }, null, 2));
}

function base32(texte) {
  const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
  let bits = '';
  for (const c of texte.replace(/[\s=]/g, '').toUpperCase()) bits += alphabet.indexOf(c).toString(2).padStart(5, '0');
  const octets = [];
  for (let i = 0; i + 8 <= bits.length; i += 8) octets.push(parseInt(bits.slice(i, i + 8), 2));
  return Buffer.from(octets);
}
const dernierPas = new Map();
/** Code TOTP ; attend le pas suivant si le code du pas courant a déjà servi (le site refuse le rejeu). */
export async function totp(secret) {
  let pas = Math.floor(Date.now() / 30000);
  if (dernierPas.get(secret) >= pas) {
    await new Promise((r) => setTimeout(r, (pas + 1) * 30000 - Date.now() + 1500));
    pas = Math.floor(Date.now() / 30000);
  }
  dernierPas.set(secret, pas);
  const compteur = Buffer.alloc(8);
  compteur.writeBigUInt64BE(BigInt(pas));
  const h = crypto.createHmac('sha1', base32(secret)).update(compteur).digest();
  const o = h[h.length - 1] & 0xf;
  return String((h.readUInt32BE(o) & 0x7fffffff) % 1_000_000).padStart(6, '0');
}

/** Contexte de navigation : confirmations acceptées (formulaires « Êtes-vous sûr ? »). */
export async function nouvellePage(browser, options = {}) {
  const contexte = await browser.newContext({ baseURL: BASE, locale: 'fr-FR', timezoneId: 'Africa/Abidjan', ...options });
  const page = await contexte.newPage();
  page.on('dialog', (d) => d.accept());
  return page;
}

export async function seConnecter(page, login, pin) {
  await page.goto('/connexion');
  await page.fill('[name=login]', login);
  await page.fill('[name=pin]', pin);
  await page.getByRole('button', { name: 'Se connecter' }).click();
}

/** Première connexion avec un code provisoire : nouveau code PIN choisi. */
export async function changerCodeProvisoire(page, nouveau) {
  await expect(page).toHaveURL(/\/code-pin\/changer$/);
  await page.fill('[name=pin]', nouveau);
  await page.fill('[name=pin_confirmation]', nouveau);
  await page.getByRole('button', { name: 'Enregistrer' }).click();
}

/**
 * Compte de gestion : active la double vérification en lisant la clé affichée. Retourne le secret.
 * Le gestionnaire arrive ensuite sur le tableau de bord, l'administrateur sur la liste des adhérents.
 */
export async function activerDoubleVerification(page, accueil = 'Tableau de bord') {
  await expect(page.getByRole('heading', { name: /activer la double vérification/ })).toBeVisible();
  await expect(page.locator('img.qr')).toBeVisible();
  const secret = (await page.locator('.cle').innerText()).replace(/\s/g, '');
  await page.fill('#code', await totp(secret));
  await page.getByRole('button', { name: 'Activer la double vérification' }).click();
  await expect(page.getByRole('heading', { name: 'Vos codes de secours' })).toBeVisible();
  await expect(page.locator('.codes-secours span')).toHaveCount(8);
  const codes = await page.locator('.codes-secours span').allInnerTexts();
  await page.getByRole('link', { name: /J.ai noté mes codes, continuer/ }).click();
  await expect(page.getByRole('heading', { level: 1, name: accueil })).toBeVisible();
  return { secret, codes };
}

export async function flash(page, texte) {
  await expect(page.locator('.flash').first()).toContainText(texte);
}

/** Aucun défilement horizontal. */
export async function sansDebordement(page) {
  const m = await page.evaluate(() => ({ scroll: document.documentElement.scrollWidth, client: document.documentElement.clientWidth }));
  expect(m.scroll, `défilement horizontal sur ${page.url()}`).toBeLessThanOrEqual(m.client);
}
