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
        
        # -> Abrir el formulario «Iniciar Sesión» para acceder al tablero del Director.
        # Iniciar Sesión link
        elem = page.get_by_role("link", name="Iniciar Sesión", exact=True)
        await elem.click(timeout=10000)
        
        # -> Abrir el formulario de inicio de sesión desde el enlace «Iniciar Sesión».
        # Iniciar Sesión link
        elem = page.get_by_role("link", name="Iniciar Sesión", exact=True)
        await elem.click(timeout=10000)
        
        # -> Abrir el formulario mediante el enlace central «Iniciar sesión».
        # Iniciar sesión link
        elem = page.get_by_role("link", name="Iniciar sesión", exact=True)
        await elem.click(timeout=10000)
        
        # -> Abrir la página de inicio de sesión en /login.
        await page.goto("http://localhost:8000/login")
        try:
            await page.wait_for_load_state("domcontentloaded", timeout=5000)
        except Exception:
            pass
        
        # -> Ingresar las credenciales proporcionadas en los campos «Correo Electrónico Institucional» y «Contraseña», y enviar «Iniciar Sesión en el Portal».
        # Ingresa tu correo electrónico email field
        elem = page.get_by_role("textbox", name="Correo Electrónico")
        await elem.wait_for(state="visible", timeout=10000)
        await elem.fill("qa.testsprite@sapecss.cl")
        
        # -> Ingresar las credenciales proporcionadas en los campos «Correo Electrónico Institucional» y «Contraseña», y enviar «Iniciar Sesión en el Portal».
        # •••••••• password field
        elem = page.get_by_role("textbox", name="Contraseña")
        await elem.wait_for(state="visible", timeout=10000)
        await elem.fill("TestSprite2026!")
        
        # -> Ingresar las credenciales proporcionadas en los campos «Correo Electrónico Institucional» y «Contraseña», y enviar «Iniciar Sesión en el Portal».
        # Iniciar Sesión en el Portal button
        elem = page.get_by_role("button", name="Iniciar Sesión en el Portal")
        await elem.click(timeout=10000)
        
        # --> Assertions to verify final state
        
        # --> El tablero del Director muestra las tarjetas KPI de cursos, estudiantes, promedio institucional y riesgo de repitencia.
        await page.locator("div").filter(has_text=re.compile(r"^Cursos Subidos12 / 12$")).first.nth(0).scroll_into_view_if_needed()
        # Assert-outcome: not verified — the export-time check could not be evaluated
        # Assert: La tarjeta de cursos subidos está visible.
        await expect(page.locator("div").filter(has_text=re.compile(r"^Cursos Subidos12 / 12$")).first.nth(0)).to_be_visible(timeout=15000), "La tarjeta de cursos subidos est\u00e1 visible."
        await page.locator("div").filter(has_text=re.compile(r"^Total Estudiantes420$")).first.nth(0).scroll_into_view_if_needed()
        # Assert-outcome: not verified — the export-time check could not be evaluated
        # Assert: La tarjeta de total de estudiantes está visible.
        await expect(page.locator("div").filter(has_text=re.compile(r"^Total Estudiantes420$")).first.nth(0)).to_be_visible(timeout=15000), "La tarjeta de total de estudiantes est\u00e1 visible."
        await asyncio.sleep(5)

    finally:
        if context:
            await context.close()
        if browser:
            await browser.close()
        if pw:
            await pw.stop()

asyncio.run(run_test())
    