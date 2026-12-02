import { expect } from '@playwright/test';

export const DIRECTOR_EMAIL = process.env.E2E_DIRECTOR_EMAIL || 'qa.testsprite@sapecss.cl';
export const DOCENTE_EMAIL = process.env.E2E_DOCENTE_EMAIL || 'qa.docente@sapecss.cl';
export const QA_PASSWORD = process.env.E2E_PASSWORD || 'TestSprite2026!';

/**
 * Inicia sesión en /login y espera a que Inertia navegue al panel autenticado.
 */
export async function iniciarSesion(page, email, password = QA_PASSWORD) {
    await page.goto('/login');
    await page.getByLabel(/Correo Electrónico/i).fill(email);
    await page.getByLabel(/^Contraseña$/i).fill(password);
    await page.getByRole('button', { name: /Iniciar Sesión en el Portal/i }).click();
    await page.waitForURL((url) => !url.pathname.startsWith('/login'), { timeout: 20_000 });
    await expect(page.locator('nav').first()).toBeVisible();
}
