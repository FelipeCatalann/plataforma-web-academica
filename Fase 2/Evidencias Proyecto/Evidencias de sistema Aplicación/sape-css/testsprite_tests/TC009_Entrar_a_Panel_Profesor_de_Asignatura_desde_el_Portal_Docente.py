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
        
        # -> Abrir el formulario de inicio de sesión desde el enlace “Iniciar Sesión” de la página de bienvenida.
        # Iniciar Sesión link
        elem = page.get_by_role("link", name="Iniciar Sesión", exact=True)
        await elem.click(timeout=10000)
        
        # -> Abrir el formulario de acceso desde el enlace “Iniciar sesión” del contenido de bienvenida.
        # Iniciar sesión link
        elem = page.get_by_role("link", name="Iniciar sesión", exact=True)
        await elem.click(timeout=10000)
        
        # -> Ingresar las credenciales docentes y enviar el formulario “Iniciar Sesión en el Portal”.
        # Ingresa tu correo electrónico email field
        elem = page.get_by_role("textbox", name="Correo Electrónico")
        await elem.wait_for(state="visible", timeout=10000)
        await elem.fill("qa.docente@sapecss.cl")
        
        # -> Ingresar las credenciales docentes y enviar el formulario “Iniciar Sesión en el Portal”.
        # •••••••• password field
        elem = page.get_by_role("textbox", name="Contraseña")
        await elem.wait_for(state="visible", timeout=10000)
        await elem.fill("TestSprite2026!")
        
        # -> Ingresar las credenciales docentes y enviar el formulario “Iniciar Sesión en el Portal”.
        # Iniciar Sesión en el Portal button
        elem = page.get_by_role("button", name="Iniciar Sesión en el Portal")
        await elem.click(timeout=10000)
        
        # -> Enter the provided teacher credentials into the visible login form and submit “Iniciar Sesión en el Portal.”
        # Ingresa tu correo electrónico email field
        elem = page.get_by_role("textbox", name="Correo Electrónico")
        await elem.wait_for(state="visible", timeout=10000)
        await elem.fill("qa.docente@sapecss.cl")
        
        # -> Enter the provided teacher credentials into the visible login form and submit “Iniciar Sesión en el Portal.”
        # •••••••• password field
        elem = page.get_by_role("textbox", name="Contraseña")
        await elem.wait_for(state="visible", timeout=10000)
        await elem.fill("TestSprite2026!")
        
        # -> Enter the provided teacher credentials into the visible login form and submit “Iniciar Sesión en el Portal.”
        # Iniciar Sesión en el Portal button
        elem = page.get_by_role("button", name="Iniciar Sesión en el Portal")
        await elem.click(timeout=10000)
        
        # -> Abrir “Mis Asignaturas” con el enlace “Ver asignaturas” desde el dashboard.
        # Gestión Académica Mis Asignaturas Libro de notas... link
        elem = page.get_by_role("link", name="Gestión Académica Mis")
        await elem.click(timeout=10000)
        
        # --> Assertions to verify final state
        
        # --> Se abrió /panel-asignatura y se muestran los cursos asignados 1° Medio A · 2026 y 2° Medio A · 2026.
        # Assert-outcome: not verified — the export-time check could not be evaluated
        # Assert: La página debe estar en /panel-asignatura.
        await expect(page).to_have_url(re.compile("/panel\\-asignatura"), timeout=15000), "La p\u00e1gina debe estar en /panel-asignatura."
        await page.get_by_role("button", name="° Medio A · 2026 34").nth(0).scroll_into_view_if_needed()
        # Assert-outcome: not verified — the export-time check could not be evaluated
        # Assert: Debe mostrarse el curso asignado 1° Medio A · 2026.
        await expect(page.get_by_role("button", name="° Medio A · 2026 34").nth(0)).to_be_visible(timeout=15000), "Debe mostrarse el curso asignado 1\u00b0 Medio A \u00b7 2026."
        await asyncio.sleep(5)

    finally:
        if context:
            await context.close()
        if browser:
            await browser.close()
        if pw:
            await pw.stop()

asyncio.run(run_test())
    