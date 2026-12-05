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
        
        # -> Open the sign-in page using the visible “Iniciar Sesión” link.
        # Iniciar Sesión link
        elem = page.get_by_role("link", name="Iniciar Sesión", exact=True)
        await elem.click(timeout=10000)
        
        # -> Sign in using the supplied administrator account and verify the page reached after submission.
        # Ingresa tu correo electrónico email field
        elem = page.get_by_role("textbox", name="Correo Electrónico")
        await elem.wait_for(state="visible", timeout=10000)
        await elem.fill("qa.testsprite@sapecss.cl")
        
        # -> Sign in using the supplied administrator account and verify the page reached after submission.
        # •••••••• password field
        elem = page.get_by_role("textbox", name="Contraseña")
        await elem.wait_for(state="visible", timeout=10000)
        await elem.fill("TestSprite2026!")
        
        # -> Sign in using the supplied administrator account and verify the page reached after submission.
        # Iniciar Sesión en el Portal button
        elem = page.get_by_role("button", name="Iniciar Sesión en el Portal")
        await elem.click(timeout=10000)
        
        # -> Open the “Asignar Profesores” section and inspect its teacher-allocation options.
        # Asignar Profesores button
        elem = page.get_by_role("button", name="Asignar Profesores")
        await elem.click(timeout=10000)
        
        # -> Select “Instrucciones IA” and verify that the assistant displays teacher-allocation guidance.
        # Instrucciones IA button
        elem = page.get_by_role("button", name="Instrucciones IA")
        await elem.click(timeout=10000)
        
        # -> Select “Un docente en varios cursos” and verify that the assistant presents teacher-allocation guidance.
        # Un docente en varios cursos button
        elem = page.get_by_role("button", name="Un docente en varios cursos")
        await elem.click(timeout=10000)
        
        # --> Assertions to verify final state
        
        # --> The AI assignment assistant displayed its guided example for assigning a teacher to Matemática across multiple courses.
        # Assert-outcome: not verified — the export-time check could not be evaluated
        # Assert: The assistant shows the selected multi-course teacher-allocation example.
        await expect(page.get_by_role("textbox", name="Instrucción o lista de").nth(0)).to_have_value("Asigna a [Nombre del docente] como profesor de Matem\u00e1tica en 1\u00b0 Medio A, 1\u00b0 Medio B y 2\u00b0 Medio A.", timeout=15000), "The assistant shows the selected multi-course teacher-allocation example."
        await asyncio.sleep(5)

    finally:
        if context:
            await context.close()
        if browser:
            await browser.close()
        if pw:
            await pw.stop()

asyncio.run(run_test())
    