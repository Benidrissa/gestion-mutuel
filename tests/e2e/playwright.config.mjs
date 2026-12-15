// Tests de bout en bout : parcours réels dans un navigateur, sur une démonstration NEUVE
// (données fictives). Ils modifient les données : remettre la démonstration à zéro ensuite.
import { defineConfig } from '@playwright/test';

export default defineConfig({
  testDir: '.',
  testMatch: /\d\d-.*\.spec\.mjs$/,
  fullyParallel: false,
  workers: 1,
  retries: 0,
  timeout: 120_000,
  expect: { timeout: 15_000 },
  reporter: [['list'], ['html', { outputFolder: 'rapport', open: 'never' }]],
  use: {
    baseURL: process.env.E2E_URL ?? 'https://mcsd.portfolio2.kimbetien.com',
    locale: 'fr-FR',
    timezoneId: 'Africa/Abidjan',
    screenshot: 'only-on-failure',
    trace: 'retain-on-failure',
    launchOptions: process.env.PW_CHROMIUM ? { executablePath: process.env.PW_CHROMIUM } : {},
  },
  projects: [
    { name: 'parcours', testMatch: /0[1-4]-.*\.spec\.mjs$/, use: { viewport: { width: 1280, height: 900 } } },
    { name: 'ecrans', testMatch: /05-.*\.spec\.mjs$/, dependencies: ['parcours'] },
  ],
});
