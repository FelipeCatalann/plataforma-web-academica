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
        
        # -> Abrir la página de inicio de sesión del portal.
        # Iniciar Sesión link
        elem = page.get_by_role("link", name="Iniciar Sesión", exact=True)
        await elem.click(timeout=10000)
        
        # -> Enter the provided institutional email and password, then submit the portal sign-in form.
        # Ingresa tu correo electrónico email field
        elem = page.get_by_role("textbox", name="Correo Electrónico")
        await elem.wait_for(state="visible", timeout=10000)
        await elem.fill("qa.docente@sapecss.cl")
        
        # -> Enter the provided institutional email and password, then submit the portal sign-in form.
        # •••••••• password field
        elem = page.get_by_role("textbox", name="Contraseña")
        await elem.wait_for(state="visible", timeout=10000)
        await elem.fill("TestSprite2026!")
        
        # -> Enter the provided institutional email and password, then submit the portal sign-in form.
        # Iniciar Sesión en el Portal button
        elem = page.get_by_role("button", name="Iniciar Sesión en el Portal")
        await elem.click(timeout=10000)
        
        # -> Open “Mis Asignaturas” from the dashboard and locate the Asistente Inteligente view.
        # Gestión Académica Mis Asignaturas Libro de notas... link
        elem = page.get_by_role("link", name="Gestión Académica Mis")
        await elem.click(timeout=10000)
        
        # -> Open the “Asistente Inteligente” view from the Mis Asignaturas dashboard.
        # Asistente Inteligente button
        elem = page.get_by_role("button", name="Asistente Inteligente")
        await elem.click(timeout=10000)
        
        # -> Escribir la pregunta pedagógica indicada en el campo de consulta de Asistente Inteligente.
        # Escribir consulta pedagógica sobre 1° Medio A text field
        elem = page.get_by_role("textbox", name="Escribir consulta pedagógica")
        await elem.wait_for(state="visible", timeout=10000)
        await elem.fill("\u00bfCu\u00e1l es el promedio general del curso y cu\u00e1ntos estudiantes requieren apoyo?")
        
        # -> Submit the question using the assistant’s “Enviar consulta al Copiloto Pedagógico” control and verify the resulting conversation.
        # Enviar consulta al Copiloto Pedagógico button
        elem = page.get_by_role("button", name="Enviar consulta al Copiloto")
        await elem.click(timeout=10000)
        
        # --> Assertions to verify final state
        
        # --> El asistente mostró una respuesta pedagógica a la consulta del docente.
        # Assert-outcome: not verified — the export-time check could not be evaluated
        # Assert: La conversación muestra una respuesta del asistente sobre el promedio general del curso.
        await expect(page.locator("#app").nth(0)).to_contain_text("Promedio general del curso", timeout=15000), "La conversaci\u00f3n muestra una respuesta del asistente sobre el promedio general del curso."
        await asyncio.sleep(5)

    finally:
        if context:
            await context.close()
        if browser:
            await browser.close()
        if pw:
            await pw.stop()

asyncio.run(run_test())
    