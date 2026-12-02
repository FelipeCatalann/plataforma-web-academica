describe('Portada pública', () => {
    it('E2E-001 muestra SAPE CSS y permite navegar al inicio de sesión', () => {
        cy.visit('/');

        cy.get('#app').should('contain.text', 'S.A.P.E CSS');
        cy.contains('a', /Iniciar Sesión/i).first().click();

        cy.location('pathname').should('eq', '/login');
        cy.contains('button', 'Iniciar Sesión en el Portal').should('be.visible');
    });
});
