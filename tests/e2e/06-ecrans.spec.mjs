// Tous les écrans à 360, 768 et 1280 px : pas de défilement horizontal, captures d'écran.
import { test, expect } from '@playwright/test';
import { fichierEtat, sansDebordement } from './lib/outils.mjs';

const ECRANS = {
  public: ['/', '/adhesion', '/connexion', '/code-pin-oublie', '/donnees-personnelles'],
  gestionnaire: ['/gestion', '/gestion/adherents', '/gestion/adherents/1', '/gestion/demandes', '/gestion/adhesions/nouvelle',
    '/gestion/paiements?adherent=2', '/gestion/deces', '/gestion/communications', '/gestion/reprise'],
  administrateur: ['/gestion/adherents', '/gestion/adherents/1', '/gestion/parametres', '/gestion/journal'],
  adherent: ['/espace', '/espace/personnes', '/espace/cotisations', '/espace/notifications', '/espace/compte'],
};
const SESSIONS = { public: undefined, gestionnaire: 'gestionnaire.json', administrateur: 'admin.json', adherent: 'adherent.json' };

for (const largeur of [360, 768, 1280]) {
  for (const [espace, urls] of Object.entries(ECRANS)) {
    test(`${espace} à ${largeur} px`, async ({ browser }) => {
      const contexte = await browser.newContext({
        viewport: { width: largeur, height: 900 }, locale: 'fr-FR',
        storageState: SESSIONS[espace] ? fichierEtat(SESSIONS[espace]) : undefined,
      });
      const page = await contexte.newPage();
      for (const url of urls) {
        const reponse = await page.goto(url);
        expect(reponse.status(), url).toBe(200);
        await sansDebordement(page);
        await page.screenshot({ path: test.info().outputPath(`${espace}${url.replace(/[/?=]/g, '_')}-${largeur}.png`), fullPage: largeur === 360 });
      }
      await contexte.close();
    });
  }
}
