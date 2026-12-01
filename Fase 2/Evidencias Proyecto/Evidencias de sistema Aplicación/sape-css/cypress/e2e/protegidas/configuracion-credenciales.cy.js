import { button, inertia, login, provider, request, reset, state } from '../../support/ensayo';

describe('E2E · Credenciales de IA con evidencia local saneada', () => {
    beforeEach(() => {
        reset();
        provider();
    });

    it('CYP-CFG-005 permite mostrar una clave recién escrita y protege la representación guardada', () => {
        const marker = 'MUESTRA_FICTICIA_IA_921';
        login('asignatura');
        cy.visit('/configuracion');
        cy.get('nav[aria-label="Secciones de configuración"]').contains('button', /IA, Agentes y Correo/i).click();
        button(/Conexión y Plan/i).click();
        button(/Conectar clave personal/i).click();
        cy.get('input[type=password]').filter(':visible').last().type(marker, { log: false });
        button(/^Mostrar$/i).last().click();
        cy.get('input').filter((_, element) => element.value === marker).should('have.attr', 'type', 'text');
        request('POST', '/configuracion/probar-ia', { proveedor: 'groq', api_key: marker }).its('body.ok').should('eq', true);
        request('POST', '/configuracion/ia', {
            accion: 'agregar_modelo', proveedor: 'groq', model_id: 'llama-3.3-70b-versatile',
            nombre: 'Credencial sintética', api_key: marker,
        }).its('status').should('eq', 200);
        state('user-configuration-protected', 'asignatura').should('deep.equal', { stored: true, masked: true });
        inertia('/configuracion', ({ props }) => {
            const publicValue = props.configuracionIA.modelos_personalizados[0];
            expect(publicValue.api_key_masked).to.be.a('string').and.not.be.empty;
            expect(publicValue).not.to.have.property('api_key');
            expect(JSON.stringify(publicValue).includes(marker)).to.eq(false);
        });
    });
});
