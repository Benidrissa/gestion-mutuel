// Gestionnaire : seul à faire les opérations (demandes, adhésions, paiements, décès et appels,
// messages) ; fiche adhérent et code provisoire comme l'administrateur ; pas de réglages.
import { test, expect } from '@playwright/test';
import { activerDoubleVerification, changerCodeProvisoire, codeDemo, ecrireEtat, fichierEtat, flash, lireEtat, nouvellePage, seConnecter } from './lib/outils.mjs';

test.describe.configure({ mode: 'serial' });
let page;
test.beforeAll(async ({ browser }) => { page = await nouvellePage(browser); });

test('première connexion : code provisoire changé, double vérification activée', async () => {
  await seConnecter(page, 'gestionnaire', codeDemo('gestionnaire'));
  await changerCodeProvisoire(page, '84716392');
  await activerDoubleVerification(page, 'Tableau de bord');
  await page.context().storageState({ path: fichierEtat('gestionnaire.json') });
});

test('menu et réglages : opérations présentes, paramètres et journal refusés', async () => {
  const menu = page.locator('.shell-side');
  for (const lien of ['Tableau de bord', 'Adhérents', 'Demandes en ligne', 'Paiements', 'Nouvelle adhésion', 'Décès et appels', 'Communications']) {
    await expect(menu.getByRole('link', { name: new RegExp(lien) })).toBeVisible();
  }
  await expect(menu).not.toContainText('Paramètres');
  await expect(menu).not.toContainText('Journal');
  for (const url of ['/gestion/parametres', '/gestion/journal', '/gestion/adherents/export']) {
    expect((await page.goto(url)).status(), url).toBe(403);
  }
  await expect(page.getByRole('heading', { name: 'Accès refusé' })).toBeVisible();
});

test('tableau de bord : indicateurs, appel en cours, à traiter, dernières opérations', async () => {
  await page.goto('/gestion');
  for (const lib of ['Adhérents principaux', 'Personnes déclarées', 'Cas de deuil assistés', 'Arriérés cumulés']) {
    await expect(page.locator('.stat', { hasText: lib })).toBeVisible();
  }
  await expect(page.getByRole('heading', { name: /Appel en cours : AC-\d{4}-\d{2}/ })).toBeVisible();
  await expect(page.locator('progress.barre-progres')).toBeVisible();
  await expect(page.getByText(/demandes? d'adhésion en ligne à examiner/)).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Dernières opérations' })).toBeVisible();
});

test('demande en ligne : examen, vérifications, validation, nouvelle adhésion', async () => {
  const { reference } = lireEtat();
  await page.goto('/gestion/demandes');
  await page.getByRole('link', { name: 'E2E Visiteur' }).first().click();
  await expect(page.getByRole('heading', { name: `Demande ${reference}` })).toBeVisible();
  await expect(page.getByText(/Contrôle des doublons|Doublon possible/)).toBeVisible();
  for (const c of ['numero_confirme', 'identite_verifiee', 'frais_recu']) await page.check(`[name=${c}]`);
  await page.getByRole('button', { name: 'Enregistrer les vérifications' }).click();
  await flash(page, 'Vérifications enregistrées');

  await page.getByRole('link', { name: /Valider et créer l.adhésion/ }).click();
  await expect(page.getByText(`Reprise de la demande ${reference}`)).toBeVisible();
  await expect(page.locator('[name="famille[2][name]"]')).toHaveValue('Enfant E2E 2');
  await expect(page.locator('[data-e-total]')).toHaveText('15 000 F');
  await page.fill('[name="paiement[amount]"]', '15 000');
  await page.getByRole('button', { name: /Enregistrer l.adhésion/ }).click();
  await flash(page, 'Adhésion enregistrée : matricule MCSD-');
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('E2E Visiteur');
  await expect(page.locator('.stat', { hasText: 'Statut' })).toContainText('En carence');
});

test('paiement : aperçu, enregistrement, reçu, annulation par le gestionnaire', async () => {
  await page.goto('/gestion/paiements?q=MCSD-0002');
  await page.fill('[name=amount]', '3 000');
  await expect(page.locator('[data-p-montant]')).toHaveText('3 000 F');
  await page.selectOption('[name=method]', 'mobile_money');
  await page.fill('[name=external_reference]', 'E2E-MM-001');
  await page.getByRole('button', { name: 'Enregistrer le paiement' }).click();
  await flash(page, 'Paiement de 3 000 F enregistré');
  await page.getByRole('link', { name: 'Imprimer le reçu' }).click();
  await expect(page.getByText(/Reçu n° R-\d{4}-\d{5}/)).toBeVisible();
  await page.fill('[name=cancel_reason]', 'Test de bout en bout : saisi par erreur');
  await page.getByRole('button', { name: 'Annuler le paiement' }).click();
  await flash(page, 'Paiement annulé');
  await expect(page.getByText('PAIEMENT ANNULÉ', { exact: true })).toBeVisible();
});

test('décès : droit à l’appui, justificatif, appel lancé avec un montant ajusté', async () => {
  await page.goto('/gestion/deces?q=MCSD-0003');
  await page.getByRole('link', { name: /MCSD-0003/ }).click();
  const option = page.locator('select[name=personne] option', { hasText: 'Personne fictive' }).first();
  await page.selectOption('select[name=personne]', await option.getAttribute('value'));
  await page.getByRole('button', { name: 'Vérifier le droit à l\'appui' }).click();
  const verification = page.getByRole('list', { name: 'Vérification automatique' });
  await expect(verification).toContainText('Carence terminée');
  await page.setInputFiles('input[name=document]', { name: 'acte.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4\n% acte fictif\n') });
  await page.getByRole('button', { name: 'Enregistrer le décès' }).click();
  await flash(page, 'Décès enregistré');
  await expect(page.locator('[name=amount_per_position]')).toHaveValue('1000');
  await page.fill('[name=amount_per_position]', '1 200');
  await expect(page.locator('[data-total]')).not.toHaveText('0 F');
  await page.getByRole('button', { name: /Lancer l.appel/ }).click();
  await flash(page, /Appel AC-\d{4}-\d{2} lancé/);
  await expect(page.locator('.t').first()).toContainText('1 200 F');
});

test('décès : appui hors règle accordé par le gestionnaire, puis versé', async () => {
  await page.goto('/gestion/deces');
  const bloc = page.locator('.bloc-personne', { has: page.getByRole('button', { name: /Accorder l.appui/ }) }).first();
  await bloc.locator('[name=reason]').fill('Arriérés réglés : décision du gestionnaire (test)');
  await bloc.getByRole('button', { name: /Accorder l.appui/ }).click();
  await flash(page, 'Décision enregistrée');
  await page.locator('form', { has: page.getByRole('button', { name: 'Enregistrer le versement' }) }).first()
    .getByRole('button', { name: 'Enregistrer le versement' }).click();
  await flash(page, 'Versement de l\'appui enregistré');
});

test('communications : aperçu puis envoi aux actifs', async () => {
  await page.goto('/gestion/communications');
  await page.selectOption('[name=audience]', 'actifs');
  await page.fill('[name=subject]', 'Message de test E2E');
  await page.fill('[name=body]', 'Bonjour {nom}, votre solde est de {solde}.');
  await page.getByRole('button', { name: 'Aperçu' }).click();
  await expect(page.locator('section.card--doux', { hasText: 'Aperçu pour' }).locator('p')).not.toContainText('{nom}');
  await page.getByRole('button', { name: 'Envoyer', exact: true }).click();
  await flash(page, /Message envoyé à \d+ adhérents?/);
});

test('fiche adhérent : téléphone, personne ajoutée, suspension ; code provisoire', async () => {
  await page.goto('/gestion/adherents?q=MCSD-0004');
  await page.getByRole('link', { name: /Adhérent fictif 04/ }).click();
  const tel = page.locator('details', { has: page.locator('summary', { hasText: 'Mettre à jour un numéro' }) });
  await tel.locator('summary').click();
  await tel.locator('[name=number]').fill('07 11 22 33 44');
  await tel.getByRole('button', { name: 'Enregistrer le numéro' }).click();
  await flash(page, 'Numéro mis à jour');
  const ajout = page.locator('details', { has: page.locator('summary', { hasText: '+ Ajouter une personne' }) });
  await ajout.locator('summary').click();
  await ajout.locator('[name=name]').fill('Tante E2E');
  await ajout.locator('[name=relation]').selectOption('autre');
  await ajout.locator('[name=relation_detail]').fill('Tante');
  await ajout.getByRole('button', { name: 'Déclarer la personne' }).click();
  await flash(page, 'Frais initial dû : 5 000 F');
  const statut = page.locator('form', { has: page.getByRole('button', { name: 'Appliquer le statut' }) });
  await statut.locator('[name=status]').selectOption('suspendu');
  await statut.locator('[name=reason]').fill('Test de bout en bout');
  await statut.getByRole('button', { name: 'Appliquer le statut' }).click();
  await flash(page, 'Statut appliqué : Suspendu');

  await page.goto('/gestion/adherents?q=MCSD-0006');
  await page.getByRole('link', { name: /Adhérent fictif 06/ }).click();
  await page.check('[name=identite_verifiee]');
  await page.getByRole('button', { name: 'Réinitialiser le code PIN' }).click();
  await expect(page.locator('.note--warn .cle')).toHaveText(/^\d{6}$/);
  ecrireEtat({ codeMcsd0006: (await page.locator('.note--warn .cle').innerText()).trim() });
});
