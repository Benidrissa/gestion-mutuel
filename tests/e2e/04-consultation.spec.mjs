// Consultation (trésorier) : lit les opérations et les fiches, ne modifie rien.
import { test, expect } from '@playwright/test';
import { activerDoubleVerification, changerCodeProvisoire, codeDemo, nouvellePage, seConnecter } from './lib/outils.mjs';

test('consultation : lecture seule', async ({ browser }) => {
  const page = await nouvellePage(browser);
  await seConnecter(page, 'tresorier', codeDemo('tresorier'));
  await changerCodeProvisoire(page, '61839275');
  await activerDoubleVerification(page, 'Tableau de bord');
  await expect(page.locator('.shell-side')).not.toContainText('Nouvelle adhésion');
  await expect(page.locator('.shell-side')).not.toContainText('Paramètres');
  await page.goto('/gestion/adherents?q=MCSD-0005');
  await expect(page.getByRole('link', { name: 'Nouvelle adhésion' })).toHaveCount(0);
  await page.getByRole('link', { name: /Adhérent fictif 05/ }).click();
  await expect(page.getByRole('heading', { name: 'Personnes déclarées' })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Changer le statut' })).toHaveCount(0);
  await expect(page.getByRole('button', { name: 'Réinitialiser le code PIN' })).toHaveCount(0);
  expect((await page.goto('/gestion/adhesions/nouvelle')).status()).toBe(403);
  await page.goto('/gestion/paiements?q=MCSD-0005');
  await expect(page.getByRole('button', { name: 'Enregistrer le paiement' })).toHaveCount(0);
  await page.goto('/gestion/deces');
  await expect(page.getByRole('button', { name: /Accorder l.appui/ })).toHaveCount(0);
});
