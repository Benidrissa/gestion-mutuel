// Visiteur : accueil, puis demande d'adhésion en ligne (lignes de personnes et estimation en JavaScript).
import { test, expect } from '@playwright/test';
import { ecrireEtat, nouvellePage } from './lib/outils.mjs';

test.describe.configure({ mode: 'serial' });
let page;
test.beforeAll(async ({ browser }) => { page = await nouvellePage(browser); });

test('accueil : fonctionnement, chiffres clés, sections, liens', async () => {
  await page.goto('/');
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Mutuelle Chrétienne de Solidarité et de Développement');
  await expect(page.getByText('Frais initial : 5 000 F par personne')).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Nos actions en chiffres' })).toBeVisible();
  await expect(page.locator('.stat .val').first()).toHaveText(/^\d/);
  for (const titre of ['Notre histoire', 'Nos objectifs', 'Nous contacter', 'Vous souhaitez adhérer ?']) {
    await expect(page.getByRole('heading', { name: titre })).toBeVisible();
  }
  await page.getByRole('link', { name: 'Données personnelles' }).click();
  await expect(page.getByRole('heading', { name: 'Données personnelles' })).toBeVisible();
  await page.goto('/');
  await page.getByRole('link', { name: 'Demander mon adhésion' }).first().click();
  await expect(page.getByRole('heading', { name: 'Demande d’adhésion' })).toBeVisible();
});

test('accueil : le projecteur tourne tant que les textes du haut sont à l’écran, et s’arrête quand ils en sortent', async () => {
  await page.goto('/');
  const hero = page.locator('[data-projecteur]');
  await expect(hero).toHaveClass(/projecteur-continu/);
  await expect(hero).toHaveClass(/projecteur-allume/);
  await page.locator('.footer').scrollIntoViewIfNeeded();
  await expect(hero).not.toHaveClass(/projecteur-allume/);
  await page.getByRole('heading', { level: 1 }).scrollIntoViewIfNeeded();
  await expect(hero).toHaveClass(/projecteur-allume/);
});

test('accueil : « Notre histoire » défile une étape à la fois (boutons, flèches, points de la ligne)', async () => {
  await page.goto('/');
  const frise = page.locator('[data-frise]');
  const etapes = frise.locator('[data-frise-etapes] > li');
  const total = await etapes.count();
  test.skip(total < 2, 'moins de deux étapes : la liste reste telle quelle');
  const compteur = frise.locator('[data-frise-compteur]');
  await frise.scrollIntoViewIfNeeded();
  await expect(compteur).toHaveText(`Étape 1 sur ${total}`);
  await expect(etapes.nth(0)).toBeVisible();
  await expect(etapes.nth(1)).toBeHidden();

  // Dès que le visiteur prend la main, la lecture automatique s'arrête.
  await frise.getByRole('button', { name: 'Étape suivante' }).click();
  await expect(compteur).toHaveText(`Étape 2 sur ${total}`);
  await expect(etapes.nth(1)).toBeVisible();
  await expect(etapes.nth(0)).toBeHidden();
  await expect(frise.getByRole('button', { name: /Lancer la lecture|Rejouer depuis le début/ })).toBeVisible();

  await page.keyboard.press('ArrowLeft');
  await expect(compteur).toHaveText(`Étape 1 sur ${total}`);
  await page.keyboard.press('ArrowRight');
  await expect(compteur).toHaveText(`Étape 2 sur ${total}`);
  await frise.locator('[data-frise-arret]').first().click();
  await expect(compteur).toHaveText(`Étape 1 sur ${total}`);
  await expect(frise.locator('[data-frise-arret]').first()).toHaveAttribute('aria-current', 'step');
});

test('demande en ligne : personnes ajoutées, estimation, anti-robot, référence', async () => {
  const tel = '07' + String(Date.now()).slice(-8);
  await page.fill('[name="adherent[last_name]"]', 'E2E');
  await page.fill('[name="adherent[first_names]"]', 'Visiteur');
  await page.fill('[name="adherent[birth_date]"]', '1984-06-21');
  await page.selectOption('[name="adherent[sex]"]', 'F');
  await page.fill('[name="adherent[phone]"]', tel);
  await page.fill('[name="adherent[email]"]', 'e2e.visiteur@mcsd.example');
  await page.fill('[name="adherent[neighbourhood]"]', '[Quartier E2E]');

  await page.check('[name=famille_cochee]');
  await page.fill('[name="famille[0][name]"]', 'Conjoint E2E');
  await page.fill('[name="famille[1][name]"]', 'Enfant E2E 1');
  await expect(page.locator('[name="famille[2][name]"]')).toBeHidden();
  await page.getByRole('button', { name: '+ Ajouter un enfant' }).click();
  await page.fill('[name="famille[2][name]"]', 'Enfant E2E 2');
  await page.getByRole('button', { name: '+ Ajouter une autre personne' }).click();
  await page.fill('[name="autres[0][name]"]', 'Mère E2E');
  await page.fill('[name="autres[0][relation_detail]"]', 'Mère');
  await expect(page.locator('[data-e-total]')).toHaveText('15 000 F');
  await expect(page.locator('[data-e-positions]')).toHaveText('5');

  await page.fill('[name="beneficiary[name]"]', 'Ayant droit E2E');
  await page.fill('[name="beneficiary[relation]"]', 'sœur');
  const question = await page.locator('label[for="f-robot"]').innerText();
  const [, a, b] = question.match(/(\d+) \+ (\d+)/);
  await page.fill('[name=robot]', String(Number(a) + Number(b)));
  await page.getByRole('button', { name: 'Envoyer ma demande' }).click();

  await expect(page.getByText('Demande envoyée')).toBeVisible();
  const titre = await page.getByRole('heading', { name: /Votre référence/ }).innerText();
  const reference = titre.match(/DA-\d{4}-\d{4}/)[0];
  ecrireEtat({ reference, telVisiteur: tel });
});

test('demande en ligne : mauvaise réponse anti-robot refusée, saisie conservée', async () => {
  await page.goto('/adhesion');
  await page.fill('[name="adherent[last_name]"]', 'Robot');
  await page.fill('[name=robot]', '999');
  await page.getByRole('button', { name: 'Envoyer ma demande' }).click();
  await expect(page.locator('.erreurs')).toContainText('Réponse incorrecte à la question anti-robot');
  await expect(page.locator('[name="adherent[last_name]"]')).toHaveValue('Robot');
});
