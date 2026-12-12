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
        
        # -> Abrir el formulario de inicio de sesión desde la página de bienvenida.
        # Iniciar Sesión link
        elem = page.get_by_role("link", name="Iniciar Sesión", exact=True)
        await elem.click(timeout=10000)
        
        # -> Abrir el formulario de inicio de sesión desde la página de bienvenida.
        # Iniciar Sesión link
        elem = page.get_by_role("link", name="Iniciar Sesión", exact=True)
        await elem.click(timeout=10000)
        
        # -> Abrir el formulario de acceso mediante el botón central “Iniciar sesión”.
        # Iniciar sesión link
        elem = page.get_by_role("link", name="Iniciar sesión", exact=True)
        await elem.click(timeout=10000)
        
        # -> Abrir el formulario de inicio de sesión mediante el enlace superior “Iniciar Sesión”.
        # Iniciar Sesión link
        elem = page.get_by_role("link", name="Iniciar Sesión", exact=True)
        await elem.click(timeout=10000)
        
        # -> Abrir la página de inicio de sesión en /login para continuar con el acceso del Director.
        await page.goto("http://localhost:8000/login")
        try:
            await page.wait_for_load_state("domcontentloaded", timeout=5000)
        except Exception:
            pass
        
        # -> Completar el correo y la contraseña del Director y enviar el formulario de inicio de sesión.
        # Ingresa tu correo electrónico email field
        elem = page.get_by_role("textbox", name="Correo Electrónico")
        await elem.wait_for(state="visible", timeout=10000)
        await elem.fill("qa.testsprite@sapecss.cl")
        
        # -> Completar el correo y la contraseña del Director y enviar el formulario de inicio de sesión.
        # •••••••• password field
        elem = page.get_by_role("textbox", name="Contraseña")
        await elem.wait_for(state="visible", timeout=10000)
        await elem.fill("TestSprite2026!")
        
        # -> Completar el correo y la contraseña del Director y enviar el formulario de inicio de sesión.
        # Iniciar Sesión en el Portal button
        elem = page.get_by_role("button", name="Iniciar Sesión en el Portal")
        await elem.click(timeout=10000)
        
        # -> Abrir la sección «Asignar Profesores» desde el menú de Administración.
        # Asignar Profesores button
        elem = page.get_by_role("button", name="Asignar Profesores")
        await elem.click(timeout=10000)
        
        # -> Seleccionar «Instrucciones IA» en la sección «Agente IA de Asignación Docente» y verificar la interfaz guiada.
        # Instrucciones IA button
        elem = page.get_by_role("button", name="Instrucciones IA")
        await elem.click(timeout=10000)
        
        # --> Assertions to verify final state
        
        # --> La interfaz guiada de «Instrucciones IA» muestra la opción «Un docente en varios cursos».
        await page.get_by_role("button", name="Un docente en varios cursos").nth(0).scroll_into_view_if_needed()
        # Assert-outcome: not verified — the export-time check could not be evaluated
        # Assert: La opción guiada «Un docente en varios cursos» está visible.
        await expect(page.get_by_role("button", name="Un docente en varios cursos").nth(0)).to_be_visible(timeout=15000), "La opci\u00f3n guiada \u00abUn docente en varios cursos\u00bb est\u00e1 visible."
        await asyncio.sleep(5)

    finally:
        if context:
            await context.close()
        if browser:
            await browser.close()
        if pw:
            await pw.stop()

asyncio.run(run_test())
    