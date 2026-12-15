// Administrateur : aucun accès aux opérations ; fiche adhérent et code provisoire comme le
// gestionnaire ; seul pour les paramètres, les comptes, le journal, l'export et les sauvegardes.
import { test, expect } from '@playwright/test';
import fs from 'node:fs';
import { activerDoubleVerification, changerCodeProvisoire, codeDemo, ecrireEtat, fichierEtat, flash, nouvellePage, seConnecter } from './lib/outils.mjs';

test.describe.configure({ mode: 'serial' });
let page;
test.beforeAll(async ({ browser }) => { page = await nouvellePage(browser); });

test('première connexion : arrivée sur la liste des adhérents', async () => {
  await seConnecter(page, 'admin', codeDemo('admin'));
  await changerCodeProvisoire(page, '73915846');
  await activerDoubleVerification(page, 'Adhérents');
  await expect(page).toHaveURL(/\/gestion\/adherents$/);
  await page.context().storageState({ path: fichierEtat('admin.json') });
});

test('aucun accès aux opérations : menu et pages', async () => {
  const menu = page.locator('.shell-side');
  for (const lien of ['Adhérents', 'Paramètres', 'Journal des saisies']) await expect(menu.getByRole('link', { name: lien })).toBeVisible();
  for (const absent of ['Tableau de bord', 'Demandes', 'Paiements', 'Nouvelle adhésion', 'Décès', 'Communications']) await expect(menu).not.toContainText(absent);
  await page.goto('/gestion');
  await expect(page).toHaveURL(/\/gestion\/adherents$/);
  for (const url of ['/gestion/demandes', '/gestion/paiements', '/gestion/deces', '/gestion/communications', '/gestion/adhesions/nouvelle']) {
    expect((await page.goto(url)).status(), url).toBe(403);
  }
  await expect(page.getByRole('heading', { name: 'Accès refusé' })).toBeVisible();
});

test('fiche adhérent : téléphone, personne, suspension, sans action d’opération', async () => {
  await page.goto('/gestion/adherents?q=MCSD-0007');
  await page.getByRole('link', { name: /Adhérent fictif 07/ }).click();
  await expect(page.getByRole('link', { name: 'Enregistrer un paiement' })).toHaveCount(0);
  await expect(page.getByRole('link', { name: 'Déclarer un décès' })).toHaveCount(0);
  const tel = page.locator('details', { has: page.locator('summary', { hasText: 'Mettre à jour un numéro' }) });
  await tel.locator('summary').click();
  await tel.locator('[name=number]').fill('07 99 88 77 66');
  await tel.getByRole('button', { name: 'Enregistrer le numéro' }).click();
  await flash(page, 'Numéro mis à jour');
  const ajout = page.locator('details', { has: page.locator('summary', { hasText: '+ Ajouter une personne' }) });
  await ajout.locator('summary').click();
  await ajout.locator('[name=name]').fill('Neveu E2E');
  await ajout.locator('[name=relation]').selectOption('autre');
  await ajout.locator('[name=relation_detail]').fill('Neveu');
  await ajout.getByRole('button', { name: 'Déclarer la personne' }).click();
  await flash(page, 'Neveu E2E est déclaré');
  const statut = page.locator('form', { has: page.getByRole('button', { name: 'Appliquer le statut' }) });
  await statut.locator('[name=status]').selectOption('suspendu');
  await statut.locator('[name=reason]').fill('Test de bout en bout (administrateur)');
  await statut.getByRole('button', { name: 'Appliquer le statut' }).click();
  await flash(page, 'Statut appliqué : Suspendu');
});

test('code provisoire pour MCSD-0002', async () => {
  await page.goto('/gestion/adherents?q=MCSD-0002');
  await page.getByRole('link', { name: /Adhérent fictif 02/ }).click();
  await page.check('[name=identite_verifiee]');
  await page.getByRole('button', { name: 'Réinitialiser le code PIN' }).click();
  const code = (await page.locator('.note--warn .cle').innerText()).trim();
  expect(code).toMatch(/^\d{6}$/);
  ecrireEtat({ codeMcsd0002: code });
});

test('paramètres : valeur future, texte de l’accueil, compte de gestion', async () => {
  await page.goto('/gestion/parametres');
  const ligne = page.locator('tr', { hasText: 'Montant par position (par appel)' });
  await ligne.locator('summary', { hasText: 'Modifier' }).click();
  await ligne.locator('[name=value]').fill('1 500');
  await ligne.locator('[name=effective_from]').fill('2030-01-01');
  await ligne.getByRole('button', { name: 'Enregistrer' }).click();
  await flash(page, 'Montant par position (par appel) : 1 500 F à partir du 01/01/2030');

  const accroche = page.locator('details', { has: page.locator('summary', { hasText: 'Accroche' }) });
  await accroche.locator('summary').click();
  await accroche.locator('[name=body]').fill('Accroche modifiée par le test de bout en bout : appui de {appui}.');
  await accroche.getByRole('button', { name: 'Enregistrer' }).click();
  await flash(page, '« Accroche » mis à jour');
  await page.goto('/');
  await expect(page.getByText('Accroche modifiée par le test de bout en bout : appui de 500 000 F.')).toBeVisible();

  await page.goto('/gestion/parametres');
  const compte = page.locator('details', { has: page.locator('summary', { hasText: '+ Ajouter un compte de gestion' }) });
  await compte.locator('summary').click();
  await compte.locator('#compte-nom').fill('Gestionnaire E2E');
  await compte.locator('#compte-login').fill('gestionnaire-e2e');
  await compte.locator('#compte-role').selectOption('gestionnaire');
  await compte.getByRole('button', { name: 'Créer le compte' }).click();
  await expect(page.locator('.note--warn .cle')).toHaveText(/^\d{6}$/);
});

test('export Excel, journal des saisies (auteurs), sauvegarde', async () => {
  await page.goto('/gestion/adherents');
  const [telechargement] = await Promise.all([page.waitForEvent('download'), page.getByRole('link', { name: 'Exporter (Excel)' }).click()]);
  expect(fs.readFileSync(await telechargement.path(), 'utf8')).toContain('MCSD-0001');

  for (const [action, libelle, auteur] of [['paiement.annule', 'Paiement annulé', 'Gestionnaire fictif'], ['adhesion.creee', 'Nouvelle adhésion', 'Gestionnaire fictif'],
    ['deces.decision', 'Décision sur un appui', 'Gestionnaire fictif'], ['parametre.modifie', 'Paramètre modifié', 'Administrateur fictif'],
    ['export.adherents', 'Export des adhérents', 'Administrateur fictif']]) {
    await page.goto('/gestion/journal?action=' + action);
    await expect(page.getByRole('cell', { name: new RegExp(libelle) }).first()).toBeVisible();
    await expect(page.locator('tbody tr').first()).toContainText(auteur);
  }

  await page.goto('/gestion/parametres');
  await page.getByRole('button', { name: 'Faire une sauvegarde maintenant' }).click();
  await flash(page, 'Sauvegarde créée');
});
