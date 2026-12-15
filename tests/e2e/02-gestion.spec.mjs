// Administrateur : première connexion et double vérification, puis tous les écrans de gestion.
import { test, expect } from '@playwright/test';
import fs from 'node:fs';
import { activerDoubleVerification, changerCodeProvisoire, codeDemo, ecrireEtat, fichierEtat, flash, lireEtat, nouvellePage, seConnecter } from './lib/outils.mjs';

test.describe.configure({ mode: 'serial' });
let page;
test.beforeAll(async ({ browser }) => { page = await nouvellePage(browser); });

test('première connexion : code provisoire changé, double vérification activée', async () => {
  await seConnecter(page, 'admin', codeDemo('admin'));
  await changerCodeProvisoire(page, '73915846');
  const { secret, codes } = await activerDoubleVerification(page);
  ecrireEtat({ adminPin: '73915846', adminSecret: secret, adminSecours: codes });
  await page.context().storageState({ path: fichierEtat('admin.json') });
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
  await expect(page.locator('[name=frais_recu]')).toBeChecked();

  await page.getByRole('link', { name: /Valider et créer l.adhésion/ }).click();
  await expect(page.getByText(`Reprise de la demande ${reference}`)).toBeVisible();
  await expect(page.locator('[name="adherent[last_name]"]')).toHaveValue('E2E');
  await expect(page.locator('[name="famille[2][name]"]')).toHaveValue('Enfant E2E 2');
  await expect(page.locator('[data-e-total]')).toHaveText('15 000 F');
  await page.fill('[name="paiement[amount]"]', '15 000');
  await page.getByRole('button', { name: /Enregistrer l.adhésion/ }).click();

  await flash(page, 'Adhésion enregistrée : matricule MCSD-');
  const matricule = (await page.locator('.flash').first().innerText()).match(/MCSD-\d{4}/)[0];
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('E2E Visiteur');
  await expect(page.locator('.stat', { hasText: 'Statut' })).toContainText('En carence');
  ecrireEtat({ matriculeE2E: matricule });

  await page.goto('/gestion/demandes?filtre=validee');
  await expect(page.getByRole('link', { name: 'E2E Visiteur' })).toBeVisible();
});

test('paiement : aperçu, enregistrement, reçu, annulation par l’administrateur', async () => {
  await page.goto('/gestion/paiements?q=MCSD-0002');
  await expect(page.getByRole('heading', { name: 'Effet sur le compte' })).toBeVisible();
  await page.fill('[name=amount]', '3 000');
  await expect(page.locator('[data-p-montant]')).toHaveText('3 000 F');
  await page.selectOption('[name=method]', 'mobile_money');
  await page.fill('[name=external_reference]', 'E2E-MM-001');
  await page.getByRole('button', { name: 'Enregistrer le paiement' }).click();
  await flash(page, 'Paiement de 3 000 F enregistré');

  await page.getByRole('link', { name: 'Imprimer le reçu' }).click();
  await expect(page.getByText(/Reçu n° R-\d{4}-\d{5}/)).toBeVisible();
  await expect(page.getByText('E2E-MM-001')).toBeVisible();
  await expect(page.getByRole('button', { name: 'Imprimer' })).toBeVisible();

  await page.fill('[name=cancel_reason]', 'Test de bout en bout : saisi par erreur');
  await page.getByRole('button', { name: 'Annuler le paiement' }).click();
  await flash(page, 'Paiement annulé');
  await expect(page.getByText('PAIEMENT ANNULÉ', { exact: true })).toBeVisible();
  await page.goto('/gestion/paiements');
  await expect(page.locator('tr.annule').first()).toContainText('Annulé');
});

test('décès : vérification du droit à l’appui, justificatif, lancement de l’appel', async () => {
  await page.goto('/gestion/deces?q=MCSD-0003');
  await page.getByRole('link', { name: /MCSD-0003/ }).click();
  const option = page.locator('select[name=personne] option', { hasText: 'Personne fictive' }).first();
  await page.selectOption('select[name=personne]', await option.getAttribute('value'));
  await page.getByRole('button', { name: 'Vérifier le droit à l\'appui' }).click();
  const verification = page.getByRole('list', { name: 'Vérification automatique' });
  await expect(verification).toContainText('Carence terminée');
  await expect(verification).toContainText('Aucun arriéré au moment du décès');
  await page.setInputFiles('input[name=document]', { name: 'acte.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4\n% acte fictif\n') });
  await page.getByRole('button', { name: 'Enregistrer le décès' }).click();
  await flash(page, 'Décès enregistré');

  await expect(page.getByRole('heading', { name: 'Lancer l\'appel de contribution' })).toBeVisible();
  await expect(page.locator('[name=amount_per_position]')).toHaveValue('1000');
  await page.getByRole('button', { name: /Lancer l.appel/ }).click();
  await flash(page, /Appel AC-\d{4}-\d{2} lancé/);
  await expect(page.locator('.t').first()).toContainText('En cours');
});

test('décès : appui hors règle accordé par l’administrateur, puis versé', async () => {
  await page.goto('/gestion/deces');
  const bloc = page.locator('.bloc-personne', { has: page.getByRole('button', { name: /Accorder l.appui/ }) }).first();
  await bloc.locator('[name=reason]').fill('Arriérés réglés : décision du bureau (test)');
  await bloc.getByRole('button', { name: /Accorder l.appui/ }).click();
  await flash(page, 'Décision enregistrée');
  await page.locator('form', { has: page.getByRole('button', { name: 'Enregistrer le versement' }) }).first()
    .getByRole('button', { name: 'Enregistrer le versement' }).click();
  await flash(page, 'Versement de l\'appui enregistré');
});

test('communications : aperçu puis envoi aux actifs', async () => {
  await page.goto('/gestion/communications');
  await page.selectOption('[name=audience]', 'actifs');
  await page.selectOption('[name=channel]', 'espace_email');
  await page.fill('[name=subject]', 'Message de test E2E');
  await page.fill('[name=body]', 'Bonjour {nom}, votre solde est de {solde}.');
  await page.getByRole('button', { name: 'Aperçu' }).click();
  await expect(page.getByText(/Aperçu pour .+ destinataires?/)).toBeVisible();
  await expect(page.locator('section.card--doux', { hasText: 'Aperçu pour' }).locator('p')).not.toContainText('{nom}');
  await page.getByRole('button', { name: 'Envoyer', exact: true }).click();
  await flash(page, /Message envoyé à \d+ adhérents?/);
  await expect(page.locator('.t').first()).toContainText('Message de test E2E');
});

test('fiche adhérent : téléphone (historique et recherche), personne ajoutée, statut', async () => {
  await page.goto('/gestion/adherents?q=MCSD-0004');
  await page.getByRole('link', { name: /Adhérent fictif 04/ }).click();
  await expect(page.getByRole('heading', { level: 1 })).toHaveText(/Adhérent fictif 04/);
  const ancien = (await page.locator('dl.infos dd').first().innerText()).split('\n')[0].trim();

  const tel = page.locator('details', { has: page.locator('summary', { hasText: 'Mettre à jour un numéro' }) });
  await tel.locator('summary').click();
  await tel.locator('[name=number]').fill('07 11 22 33 44');
  await tel.getByRole('button', { name: 'Enregistrer le numéro' }).click();
  await flash(page, 'Numéro mis à jour');
  await expect(page.getByText('+225 07 11 22 33 44').first()).toBeVisible();
  await page.goto('/gestion/adherents?q=' + encodeURIComponent(ancien));
  await expect(page.getByRole('link', { name: /Adhérent fictif 04/ })).toBeVisible();

  await page.getByRole('link', { name: /Adhérent fictif 04/ }).click();
  const ajout = page.locator('details', { has: page.locator('summary', { hasText: '+ Ajouter une personne' }) });
  await ajout.locator('summary').click();
  await ajout.locator('[name=name]').fill('Tante E2E');
  await ajout.locator('[name=relation]').selectOption('autre');
  await ajout.locator('[name=relation_detail]').fill('Tante');
  await ajout.getByRole('button', { name: 'Déclarer la personne' }).click();
  await flash(page, 'Frais initial dû : 5 000 F');
  await expect(page.getByRole('cell', { name: 'Tante E2E', exact: true })).toBeVisible();

  const statut = page.locator('form', { has: page.getByRole('button', { name: 'Appliquer le statut' }) });
  await statut.locator('[name=status]').selectOption('suspendu');
  await statut.locator('[name=reason]').fill('Test de bout en bout');
  await statut.getByRole('button', { name: 'Appliquer le statut' }).click();
  await flash(page, 'Statut appliqué : Suspendu');
  await expect(page.locator('.stat', { hasText: 'Statut' })).toContainText('Suspendu');
});

test('accès en ligne : code provisoire généré pour MCSD-0002', async () => {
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
  await expect(page.locator('tr', { hasText: 'Montant par position (par appel)' })).toContainText('1 000 F');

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
  await expect(page.locator('.note--warn')).toContainText('Gestionnaire E2E');
  await expect(page.locator('.note--warn .cle')).toHaveText(/^\d{6}$/);
});

test('export Excel, journal des saisies, sauvegarde', async () => {
  await page.goto('/gestion/adherents');
  const [telechargement] = await Promise.all([page.waitForEvent('download'), page.getByRole('link', { name: 'Exporter (Excel)' }).click()]);
  const csv = fs.readFileSync(await telechargement.path(), 'utf8');
  expect(csv).toContain('MCSD-0001');
  expect(csv.split('\n')[0]).toContain('Matricule;Nom');

  // Journal paginé (le plus récent d'abord) : chaque action est retrouvée par le filtre.
  for (const [action, libelle] of [['paiement.annule', 'Paiement annulé'], ['adhesion.creee', 'Nouvelle adhésion'],
    ['deces.declare', 'Décès déclaré'], ['export.adherents', 'Export des adhérents'], ['parametre.modifie', 'Paramètre modifié']]) {
    await page.goto('/gestion/journal?action=' + action);
    await expect(page.getByRole('cell', { name: new RegExp(libelle) }).first()).toBeVisible();
    await expect(page.locator('tbody tr').first()).toContainText('Administrateur fictif');
  }

  await page.goto('/gestion/parametres');
  await page.getByRole('button', { name: 'Faire une sauvegarde maintenant' }).click();
  await flash(page, 'Sauvegarde créée');
  const [sauvegarde] = await Promise.all([page.waitForEvent('download'), page.getByRole('link', { name: 'Télécharger' }).first().click()]);
  expect(sauvegarde.suggestedFilename()).toMatch(/^mcsd-.*\.json\.gz$/);
});
