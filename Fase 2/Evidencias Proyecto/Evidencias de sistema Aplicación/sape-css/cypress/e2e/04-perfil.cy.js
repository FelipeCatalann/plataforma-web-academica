import { credentials, login, reset, signOut, submitLogin } from '../support/ensayo.js';

function saveProfile() {
    cy.get('#name').closest('form').contains('button', 'Guardar').click();
}

function fillPasswordForm(currentPassword, nextPassword) {
    cy.get('#current_password').type(currentPassword, { log: false });
    cy.get('#password').type(nextPassword, { log: false });
    cy.get('#password_confirmation').type(nextPassword, { log: false });
    cy.get('#current_password').closest('form').contains('button', 'Guardar').click();
}

describe('Perfil', () => {
    beforeEach(() => {
        reset();
        login('asignatura');
        cy.visit('/profile');
    });

    it('CYP-PRF-001 el nombre actualizado se conserva al recargar', () => {
        cy.get('#name').clear().type('Docente de ensayo actualizado');
        saveProfile();
        cy.contains('Cambios guardados correctamente.').should('be.visible');
        cy.reload();
        cy.get('#name').should('have.value', 'Docente de ensayo actualizado');
    });

    it('CYP-PRF-002 un correo ya ocupado no sustituye el correo propio', () => {
        credentials('director').then(({ email }) => {
            cy.get('#email').clear().type(email, { log: false });
        });
        saveProfile();
        cy.get('#email').parent().find('p').should('be.visible').and('not.be.empty');

        cy.reload();
        credentials('asignatura').then(({ email }) => {
            cy.get('#email').should('have.value', email);
        });
    });

    it('E2E-012 rechaza cambiar la contraseña si la actual es incorrecta', () => {
        fillPasswordForm('ClaveSinteticaIncorrecta1!', 'ClaveSinteticaNueva1!');
        cy.get('#current_password').parent().find('p').should('be.visible').and('not.be.empty');
    });

    it('CYP-PRF-004 permite volver a entrar tras actualizar la contraseña', () => {
        const newPassword = 'ClaveSinteticaNueva1!';
        credentials('asignatura').then(({ email, password }) => {
            fillPasswordForm(password, newPassword);
            cy.contains('Guardado.').should('be.visible');
            signOut();
            submitLogin(email, newPassword);
        });
        cy.location('pathname').should('eq', '/dashboard');
    });
});
