import { defineConfig } from 'cypress';
import { setupNodeEvents } from './cypress/tasks/setup.mjs';

export default defineConfig({
    projectId: '3wya1g',
    e2e: {
        baseUrl: process.env.E2E_BASE_URL || 'http://127.0.0.1:8000',
        supportFile: false,
        setupNodeEvents,
    },
});
