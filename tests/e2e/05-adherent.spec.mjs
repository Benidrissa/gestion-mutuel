// Adhérent : espace en consultation seule, sur ordinateur puis sur téléphone.
import { test, expect } from '@playwright/test';
import { changerCodeProvisoire, codeDemo, fichierEtat, flash, lireEtat, nouvellePage, seConnecter } from './lib/outils.mjs';

test('ordinateur : MCSD-0001, toutes les pages, reçu, changement de code PIN', async ({ browser }) => {
  const page = await nouvellePage(browser);
  await seConnecter(page, 'MCSD-0001', codeDemo('MCSD-0001'));
  await changerCodeProvisoire(page, '8462');
  await expect(page.getByRole('heading', { name: /Bonjour, Adhérent fictif 01/ })).toBeVisible();
  await expect(page.locator('.stat', { hasText: 'Mon solde' })).toBeVisible();
  await expect(page.getByText('Vous consultez vos informations')).toBeVisible();

  await page.locator('.shell-side').getByRole('link', { name: 'Mes personnes déclarées' }).click();
  await expect(page.getByRole('heading', { name: 'Mon ayant droit' })).toBeVisible();
  await expect(page.locator('dl.infos')).toContainText('••');

  await page.locator('.shell-side').getByRole('link', { name: 'Mes cotisations' }).click();
  await expect(page.getByRole('heading', { name: 'Relevé de compte' })).toBeVisible();
  await page.getByRole('link', { name: /reçu R-/ }).first().click();
  await expect(page.getByText(/Reçu n° R-/)).toBeVisible();

  await page.locator('.shell-side').getByRole('link', { name: /Notifications/ }).click();
  await page.getByRole('button', { name: 'Tout marquer comme lu' }).click();
  await flash(page, 'Toutes les notifications sont marquées comme lues');
  await expect(page.locator('.notif--nonlu')).toHaveCount(0);

  await page.locator('.shell-side').getByRole('link', { name: 'Mon compte' }).click();
  await page.fill('[name=pin_actuel]', '8462');
  await page.fill('[name=pin]', '1234');
  await page.fill('[name=pin_confirmation]', '1234');
  await page.getByRole('button', { name: 'Enregistrer' }).click();
  await expect(page.locator('.erreurs')).toContainText('évitez les suites');
  await page.fill('[name=pin_actuel]', '8462');
  await page.fill('[name=pin]', '9573');
  await page.fill('[name=pin_confirmation]', '9573');
  await page.getByRole('button', { name: 'Enregistrer' }).click();
  await flash(page, 'Votre code PIN est modifié');
  await page.context().storageState({ path: fichierEtat('adherent.json') });

  expect((await page.goto('/gestion')).status()).toBe(403);
});

test('téléphone : MCSD-0002 avec le code donné par l’administrateur, barre d’onglets', async ({ browser }) => {
  const page = await nouvellePage(browser, { viewport: { width: 360, height: 740 }, isMobile: true, hasTouch: true });
  await seConnecter(page, 'MCSD-0002', lireEtat().codeMcsd0002);
  await changerCodeProvisoire(page, '3917');
  await expect(page.getByText('Contribution attendue')).toBeVisible();
  await expect(page.locator('.shell-side')).toBeHidden();
  const onglets = page.locator('nav.tabbar');
  await expect(onglets).toBeVisible();
  await onglets.getByRole('link', { name: 'Cotisations' }).tap();
  await expect(page.getByRole('heading', { name: 'Mes cotisations' })).toBeVisible();
  await expect(page.locator('tr.annule').first()).toBeVisible(); // le paiement annulé reste visible, barré
  await onglets.getByRole('link', { name: /Messages/ }).tap();
  await expect(page.getByRole('heading', { name: 'Notifications' })).toBeVisible();
  await onglets.getByRole('link', { name: 'Compte' }).tap();
  await expect(page.getByRole('heading', { name: 'Mon compte' })).toBeVisible();
});
