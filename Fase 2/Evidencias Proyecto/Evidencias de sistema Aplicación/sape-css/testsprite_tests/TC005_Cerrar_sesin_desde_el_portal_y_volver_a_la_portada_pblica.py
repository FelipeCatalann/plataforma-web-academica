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
        
        # -> Abrir el formulario mediante «Iniciar Sesión».
        # Iniciar Sesión link
        elem = page.get_by_role("link", name="Iniciar Sesión", exact=True)
        await elem.click(timeout=10000)
        
        # -> Iniciar sesión con el correo y la contraseña proporcionados usando el formulario visible.
        # Ingresa tu correo electrónico email field
        elem = page.get_by_role("textbox", name="Correo Electrónico")
        await elem.wait_for(state="visible", timeout=10000)
        await elem.fill("qa.testsprite@sapecss.cl")
        
        # -> Iniciar sesión con el correo y la contraseña proporcionados usando el formulario visible.
        # •••••••• password field
        elem = page.get_by_role("textbox", name="Contraseña")
        await elem.wait_for(state="visible", timeout=10000)
        await elem.fill("TestSprite2026!")
        
        # -> Iniciar sesión con el correo y la contraseña proporcionados usando el formulario visible.
        # Iniciar Sesión en el Portal button
        elem = page.get_by_role("button", name="Iniciar Sesión en el Portal")
        await elem.click(timeout=10000)
        
        # -> Abrir el menú «QA Director TestSprite» y seleccionar «Cerrar Sesión».
        # QA Director TestSprite button
        elem = page.get_by_role("button", name="QA Director TestSprite")
        await elem.click(timeout=10000)
        
        # -> Seleccionar «Cerrar Sesión» en el menú de usuario y comprobar si el navegador vuelve a la portada pública de S.A.P.E CSS.
        # Cerrar Sesión button
        elem = page.get_by_role("button", name="Cerrar Sesión")
        await elem.click(timeout=10000)
        
        # --> Assertions to verify final state
        
        # --> Tras cerrar sesión, el usuario regresó a la portada pública de S.A.P.E CSS en /.
        # Assert-outcome: not verified — the export-time check could not be evaluated
        # Assert: La URL debe ser la portada pública /.
        await expect(page).to_have_url(re.compile("^http://localhost:8000/$"), timeout=15000), "La URL debe ser la portada p\u00fablica /."
        await asyncio.sleep(5)

    finally:
        if context:
            await context.close()
        if browser:
            await browser.close()
        if pw:
            await pw.stop()

asyncio.run(run_test())
    