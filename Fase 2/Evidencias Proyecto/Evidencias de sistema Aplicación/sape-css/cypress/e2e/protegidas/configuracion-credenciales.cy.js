import { button, inertia, login, provider, reset, state } from '../../support/ensayo';

describe('E2E · Credenciales de IA con evidencia local saneada', () => {
    beforeEach(() => {
        reset();
        provider('no-key');
    });

    it('CYP-CFG-005 protege la clave institucional al ingresar y guardar', () => {
        const marker = 'MUESTRA_FICTICIA_IA_921';
        login('director');
        cy.visit('/configuracion');
        cy.get('nav[aria-label="Secciones de configuración"]').contains('button', /IA, Agentes y Correo/i).click();
        button(/Conexión y Plan/i).click();
        cy.get('#clave-ia-institucional').should('have.attr', 'type', 'password').type(marker, { log: false });
        cy.intercept('POST', '/configuracion/ia', (req) => req.continue()).as('guardarClave');
        button(/^Guardar clave$/i).click();
        cy.wait('@guardarClave', { log: false }).its('response.statusCode').should('eq', 200);
        state('institutional-key-protected').should('deep.equal', { stored: true, masked: true });
        inertia('/configuracion', ({ props }) => {
            const publicValue = props.configuracionInstitucional;
            expect(publicValue.api_key_masked).to.be.a('string').and.not.be.empty;
            expect(publicValue).not.to.have.property('api_key');
            expect(JSON.stringify(publicValue).includes(marker)).to.eq(false);
        });
    });
});
