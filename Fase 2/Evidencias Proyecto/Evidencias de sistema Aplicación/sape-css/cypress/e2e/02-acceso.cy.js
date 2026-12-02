describe('Formulario de acceso', () => {
    it('E2E-002 permite mostrar y ocultar la contraseña', () => {
        cy.visit('/login');
        cy.get('#password').type('ClaveSintetica123!', { log: false });
        cy.get('#password').should('have.attr', 'type', 'password');

        cy.get('button[aria-label="Mostrar contraseña"]').click();
        cy.get('#password').should('have.attr', 'type', 'text');

        cy.get('button[aria-label="Ocultar contraseña"]').click();
        cy.get('#password').should('have.attr', 'type', 'password');
    });

    it('E2E-003 muestra errores cuando ambos campos están vacíos', () => {
        cy.visit('/login');
        cy.contains('button', 'Iniciar Sesión en el Portal').click();

        cy.get('[role="alert"]').should('contain.text', 'Debes ingresar tu correo electrónico.');
        cy.get('#email').should('have.attr', 'aria-invalid', 'true');
        cy.get('#password').should('have.attr', 'aria-invalid', 'true');
        cy.location('pathname').should('eq', '/login');
    });

    it('CYP-AUT-001 rechaza un correo con formato inválido', () => {
        cy.visit('/login');
        cy.get('#email').type('correo-invalido');
        cy.get('#password').type('ClaveSintetica123!', { log: false });
        cy.contains('button', 'Iniciar Sesión en el Portal').click();

        cy.get('[role="alert"]').should('contain.text', 'El formato del correo electrónico ingresado no es válido.');
        cy.get('#email').should('have.attr', 'aria-invalid', 'true');
        cy.location('pathname').should('eq', '/login');
    });

    it('CYP-AUT-002 redirige al login cuando un visitante intenta abrir el dashboard', () => {
        cy.visit('/dashboard');

        cy.location('pathname').should('eq', '/login');
        cy.contains('button', 'Iniciar Sesión en el Portal').should('be.visible');
    });
});
