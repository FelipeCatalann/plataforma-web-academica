import { asignaturaLibro, button, jefeLibro, login, reset, row } from '../support/ensayo';

const roles = { director: '/dashboard', jefe: '/panel-jefe', asignatura: '/panel-asignatura' };

function setTheme(dark) {
    cy.visit('/configuracion');
    button(dark ? /Modo Oscuro/ : /CSS \(Claro\)/).first().click();
    if (dark) cy.get('html').should('have.attr', 'data-theme', 'dark');
    else cy.get('html').should('not.have.attr', 'data-theme', 'dark');
}

function constrainPage() {
    cy.document().then(({ documentElement: html }) => {
        expect(html.scrollWidth, 'ancho de la página').to.be.at.most(html.clientWidth + 1);
    });
}

function openPanel(role) {
    if (role === 'jefe') jefeLibro();
    else if (role === 'asignatura') asignaturaLibro();
    else cy.visit('/dashboard');
}

describe('E2E · Experiencia de uso en escritorio y móvil', () => {
    beforeEach(reset);

    it('E2E-011 aplica ambos temas y conserva la navegación', () => {
        login('director');
        setTheme(true);
        cy.visit('/dashboard');
        cy.get('main').should('be.visible');
        cy.get('html').should('have.attr', 'data-theme', 'dark');
        setTheme(false);
    });

    for (const [role, path] of Object.entries(roles)) {
        it('CYP-UX-001 navega en escritorio y móvil con el rol ' + role, () => {
            login(role);
            openPanel(role);
            constrainPage();
            cy.viewport(390, 844);
            cy.get('main').should('be.visible');
            constrainPage();
            if (role !== 'director') {
                cy.get('input[aria-label*="Buscar estudiante"]').filter(':visible').first().type('Lucía');
                row(/Lucía/i).should('be.visible');
                row(/Lucía/i).find('button[title],button[aria-label]').first().should('be.enabled');
            } else {
                button(/Importar Datos/i).should('be.visible').click();
                cy.get('main').should('be.visible');
            }
        });

        it('CYP-UX-002 conserva modo oscuro al entrar y recargar con el rol ' + role, () => {
            login(role);
            setTheme(true);
            cy.visit(path);
            cy.reload();
            cy.get('html').should('have.attr', 'data-theme', 'dark');
            cy.get('main').should('be.visible');
            setTheme(false);
        });

        it('CYP-UX-003 permite usar con teclado los controles del rol ' + role, () => {
            login(role);
            openPanel(role);
            if (role === 'director') {
                button(/Importar Datos/i).focus().should('be.focused');
                cy.press(Cypress.Keyboard.Keys.ENTER);
                cy.get('input[type=file]').should('exist');
            } else {
                const search = () => cy.get('input[aria-label*="Buscar estudiante"]').filter(':visible').first();
                search().focus().should('be.focused').type('Lucía');
                row(/Lucía/i).should('be.visible');
                cy.press(Cypress.Keyboard.Keys.TAB);
                cy.focused().should('be.visible');
            }
        });

        it('CYP-UX-004 conserva el panel al regresar de configuración con el rol ' + role, () => {
            login(role);
            openPanel(role);
            cy.visit('/configuracion');
            cy.go('back');
            cy.location('pathname').should('eq', path);
            cy.get('main').should('be.visible');
            constrainPage();
        });
    }
});
