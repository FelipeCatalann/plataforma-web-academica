import { defineConfig } from 'cypress';
import { setupNodeEvents } from './cypress/tasks/setup.mjs';

const runDirectory = `cypress/results/${new Date().toISOString().replace(/[:.]/g, '-')}`;

export default defineConfig({
    projectId: '3wya1g',
    defaultBrowser: 'chrome',
    expose: {
        requiereVerificacionCorreo: process.env.E2E_EXPECT_EMAIL_VERIFICATION !== 'false',
    },
    viewportWidth: 1280,
    viewportHeight: 720,
    video: false,
    screenshotOnRunFailure: true,
    screenshotsFolder: `${runDirectory}/screenshots`,
    videosFolder: `${runDirectory}/videos`,
    downloadsFolder: `${runDirectory}/downloads`,
    reporter: 'junit',
    reporterOptions: {
        mochaFile: `${runDirectory}/junit-[hash].xml`,
    },
    e2e: {
        baseUrl: process.env.E2E_BASE_URL || 'http://127.0.0.1:8000',
        specPattern: 'cypress/e2e/*.cy.{js,jsx,ts,tsx}',
        setupNodeEvents,
        supportFile: false,
        defaultCommandTimeout: 7_000,
        pageLoadTimeout: 45_000,
    },
});
