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
        
        # -> Enter the provided teacher credentials and submit the visible “Iniciar Sesión en el Portal” form.
        # Ingresa tu correo electrónico email field
        elem = page.get_by_role("textbox", name="Correo Electrónico")
        await elem.wait_for(state="visible", timeout=10000)
        await elem.fill("qa.docente@sapecss.cl")
        
        # -> Enter the provided teacher credentials and submit the visible “Iniciar Sesión en el Portal” form.
        # •••••••• password field
        elem = page.get_by_role("textbox", name="Contraseña")
        await elem.wait_for(state="visible", timeout=10000)
        await elem.fill("TestSprite2026!")
        
        # -> Enter the provided teacher credentials and submit the visible “Iniciar Sesión en el Portal” form.
        # Iniciar Sesión en el Portal button
        elem = page.get_by_role("button", name="Iniciar Sesión en el Portal")
        await elem.click(timeout=10000)
        
        # -> Open Mi Jefatura using the visible “Entrar a mi curso” link.
        # Módulo Principal Mi Jefatura Radiografía de tu... link
        elem = page.get_by_role("link", name="Módulo Principal Mi Jefatura")
        await elem.click(timeout=10000)
        
        # -> Open “Libro de Clases” and locate a student's “Informe IA” action.
        # Libro de Clases 34 button
        elem = page.get_by_role("button", name="Libro de Clases 34")
        await elem.click(timeout=10000)
        
        # -> Abrir “Informe IA” para la primera estudiante y revisar el formulario que aparece.
        # Informe IA button
        elem = page.get_by_role("row", name="JH Javiera Trinidad Henríquez").get_by_role("button").nth(1)
        await elem.click(timeout=10000)
        
        # -> Escribir la observación docente indicada en el campo “Observaciones del Docente”.
        # Ej: Asistencia irregular en el último mes... text area
        elem = page.get_by_role("textbox", name="2. Observaciones del Docente")
        await elem.wait_for(state="visible", timeout=10000)
        await elem.fill("Participa activamente en clases y requiere reforzar evaluaciones escritas.")
        
        # -> Pulsa “Generar Informe Pedagógico” para solicitar el borrador de informe.
        # Generar Informe Pedagógico button
        elem = page.get_by_role("button", name="Generar Informe Pedagógico")
        await elem.click(timeout=10000)
        
        # --> Assertions to verify final state
        
        # --> Se generó y se muestra el borrador editable del Informe Pedagógico.
        # Assert-outcome: not verified — the export-time check could not be evaluated
        # Assert: El borrador de Informe Pedagógico debe aparecer.
        await expect(page.get_by_role("main").nth(0)).to_contain_text("Borrador de Informe Pedag\u00f3gico (Editable)", timeout=15000), "El borrador de Informe Pedag\u00f3gico debe aparecer."
        await page.get_by_role("textbox", name="Texto editable del informe").nth(0).scroll_into_view_if_needed()
        # Assert-outcome: not verified — the export-time check could not be evaluated
        # Assert: El texto del informe debe mostrarse en un campo editable.
        await expect(page.get_by_role("textbox", name="Texto editable del informe").nth(0)).to_be_visible(timeout=15000), "El texto del informe debe mostrarse en un campo editable."
        await asyncio.sleep(5)

    finally:
        if context:
            await context.close()
        if browser:
            await browser.close()
        if pw:
            await pw.stop()

asyncio.run(run_test())
    