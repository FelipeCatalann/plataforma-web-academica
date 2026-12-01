import { credentials, inertia, login, request, reset, signOut } from '../support/ensayo';

const passwordForm = () => cy.get('#current_password').closest('form');
const profileForm = () => cy.get('#name').closest('form');
const next = 'ClaveSinteticaNueva99!';

function changePassword(current, confirmation = next) {
    cy.get('#current_password').type(current, { log: false });
    passwordForm().find('#password').type(next, { log: false });
    if (confirmation) passwordForm().find('#password_confirmation').type(confirmation, { log: false });
    passwordForm().contains('button', /^Guardar$/i).click();
}

describe('Perfil y contraseña', () => {
    beforeEach(() => {
        reset();
        login('director');
        cy.visit('/profile');
    });

    it('E2E-012 rechaza cambiar la contraseña actual incorrecta', () => {
        request('PUT', '/password', {
            current_password: 'MarcadorIncorrectoCypress98!', password: next, password_confirmation: next,
        }).then(({ status, body }) => {
            expect(status).to.eq(422);
            expect(body.errors).to.have.property('current_password');
        });
        signOut();
        login('director');
    });

    it('CYP-PRF-001 cambiar nombre persiste tras recargar', () => {
        cy.get('#name').clear().type('Dirección Editada Cypress');
        profileForm().contains('button', /^Guardar$/i).click();
        profileForm().contains(/Guardado/i).should('be.visible');
        cy.reload();
        cy.get('#name').should('have.value', 'Dirección Editada Cypress');
    });

    it('CYP-PRF-002 rechaza valores vacíos, inválidos o duplicados', () => {
        credentials('jefe').then(({ email }) => {
            for (const [name, candidate, field] of [['', 'perfil@sape-e2e.test', 'name'], ['Ensayo', 'inválido', 'email'], ['Ensayo', email, 'email']]) {
                request('PATCH', '/profile', { name, email: candidate }).then(({ status, body }) => {
                    expect(status).to.eq(422);
                    expect(body.errors).to.have.property(field);
                });
            }
        });
        cy.reload();
        cy.get('#name').should('have.value', 'Dirección de ensayo');
    });

    it('CYP-PRF-003 cambiar correo elimina la verificación previa', () => {
        cy.get('#email').clear().type('director.actualizado@sape-e2e.test');
        profileForm().contains('button', /^Guardar$/i).click();
        profileForm().contains(/Guardado/i).should('be.visible');
        cy.reload();
        cy.get('#email').should('have.value', 'director.actualizado@sape-e2e.test');
        inertia('/profile', ({ props }) => expect(props.auth.user.email_verified_at).to.be.null);
    });

    it('CYP-PRF-004 guardar contraseña permite volver a entrar con la nueva', () => {
        credentials('director').then(({ password }) => changePassword(password));
        passwordForm().contains(/Guardado/i).should('be.visible');
        signOut();
        login('director', { password: next });
    });

    it('CYP-PRF-005 rechaza confirmación distinta o incompleta', () => {
        credentials('director').then(({ password }) => {
            for (const password_confirmation of ['', 'ClaveDiferente99!']) {
                request('PUT', '/password', { current_password: password, password: next, password_confirmation }).then(({ status, body }) => {
                    expect(status).to.eq(422);
                    expect(body.errors).to.have.property('password');
                });
            }
        });
    });
});
