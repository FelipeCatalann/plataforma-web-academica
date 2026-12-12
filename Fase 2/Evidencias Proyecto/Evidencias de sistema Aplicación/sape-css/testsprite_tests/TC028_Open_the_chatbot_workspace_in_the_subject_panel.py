import asyncio
import re
from playwright import async_api
from playwright.async_api import expect

async def run_test():
    pw = None
    browser = None
    context = None

    try:
        # Start a Playwright session in asynchronous mode
        pw = await async_api.async_playwright().start()

        # Launch a Chromium browser in headless mode with custom arguments
        browser = await pw.chromium.launch(
            headless=True,
            args=[
                "--window-size=1280,720",
                "--disable-dev-shm-usage",
                "--ipc=host",
                "--single-process"
            ],
        )

        # Create a new browser context (like an incognito window)
        context = await browser.new_context()
        # Wider default timeout to match the agent's DOM-stability budget;
        # auto-waiting Playwright APIs (expect, locator.wait_for) inherit this.
        context.set_default_timeout(15000)

        # Open a new page in the browser context
        page = await context.new_page()

        # Interact with the page elements to simulate user flow
        # -> navigate
        await page.goto("http://localhost:8000")
        try:
            await page.wait_for_load_state("domcontentloaded", timeout=5000)
        except Exception:
            pass
        
        # -> Open the sign-in page using the visible “Iniciar sesión” link.
        # Iniciar Sesión link
        elem = page.get_by_role("link", name="Iniciar Sesión", exact=True)
        await elem.click(timeout=10000)
        
        # -> Open the login form using the visible “Iniciar sesión” link.
        # Iniciar sesión link
        elem = page.get_by_role("link", name="Iniciar sesión", exact=True)
        await elem.click(timeout=10000)
        
        # -> Open the teacher sign-in page at /login.
        await page.goto("http://localhost:8000/login")
        try:
            await page.wait_for_load_state("domcontentloaded", timeout=5000)
        except Exception:
            pass
        
        # -> Enter the provided teacher credentials and submit the “Iniciar Sesión en el Portal” form.
        # Ingresa tu correo electrónico email field
        elem = page.get_by_role("textbox", name="Correo Electrónico")
        await elem.wait_for(state="visible", timeout=10000)
        await elem.fill("qa.docente@sapecss.cl")
        
        # -> Enter the provided teacher credentials and submit the “Iniciar Sesión en el Portal” form.
        # •••••••• password field
        elem = page.get_by_role("textbox", name="Contraseña")
        await elem.wait_for(state="visible", timeout=10000)
        await elem.fill("TestSprite2026!")
        
        # -> Enter the provided teacher credentials and submit the “Iniciar Sesión en el Portal” form.
        # Iniciar Sesión en el Portal button
        elem = page.get_by_role("button", name="Iniciar Sesión en el Portal")
        await elem.click(timeout=10000)
        
        # -> Open the “Mis Asignaturas” course area using “Ver asignaturas.”
        # Gestión Académica Mis Asignaturas Libro de notas... link
        elem = page.get_by_role("link", name="Gestión Académica Mis")
        await elem.click(timeout=10000)
        
        # -> Open “Asistente Inteligente” and verify the chatbot workspace, course context, and prompt input.
        # Asistente Inteligente button
        elem = page.get_by_role("button", name="Asistente Inteligente")
        await elem.click(timeout=10000)
        
        # --> Assertions to verify final state
        
        # --> The subject-teacher chatbot workspace is displayed.
        # Assert-outcome: not verified — the export-time check could not be evaluated
        # Assert: The chatbot workspace is displayed.
        await expect(page.locator("#app").nth(0)).to_contain_text("Copiloto Pedag\u00f3gico", timeout=15000), "The chatbot workspace is displayed."
        
        # --> The workspace shows the active course “1° Medio A · 2026” and provides its prompt input.
        # Assert-outcome: not verified — the export-time check could not be evaluated
        # Assert: The active course context is displayed.
        await expect(page.locator("#app").nth(0)).to_contain_text("Curso activo: 1 \u00b0 Medio A \u00b7 2026", timeout=15000), "The active course context is displayed."
        await page.get_by_role("textbox", name="Escribir consulta pedagógica").nth(0).scroll_into_view_if_needed()
        # Assert-outcome: not verified — the export-time check could not be evaluated
        # Assert: The course prompt input is available.
        await expect(page.get_by_role("textbox", name="Escribir consulta pedagógica").nth(0)).to_be_visible(timeout=15000), "The course prompt input is available."
        await asyncio.sleep(5)

    finally:
        if context:
            await context.close()
        if browser:
            await browser.close()
        if pw:
            await pw.stop()

asyncio.run(run_test())
    