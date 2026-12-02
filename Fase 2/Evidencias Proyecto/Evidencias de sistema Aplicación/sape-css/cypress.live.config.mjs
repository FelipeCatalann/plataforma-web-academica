import { defineConfig } from 'cypress';
import core from './cypress.config.mjs';
import { setupNodeEvents } from './cypress/tasks/setup.mjs';

const { projectId, ...options } = core;
export default defineConfig({
    ...options,
    video: false,
    screenshotOnRunFailure: false,
    e2e: {
        ...options.e2e,
        specPattern: 'cypress/e2e/en-vivo/*.cy.js',
        setupNodeEvents: (on, config) => setupNodeEvents(on, config, 'live'),
    },
});
