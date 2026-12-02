import { credentials, login, reset, signOut, submitLogin } from '../support/ensayo.js';

describe('Autenticación', () => {
    beforeEach(reset);

    it('E2E-004 inicia sesión con una cuenta de Dirección', () => {
        login('director');
        cy.title().should('include', 'Panel de Dirección');
    });

    it('E2E-005 cerrar sesión retira el acceso al perfil', () => {
        login('director');
        signOut();
        cy.visit('/profile');
        cy.location('pathname').should('eq', '/login');
    });

    it('CYP-AUT-003 rechaza una contraseña incorrecta', () => {
        credentials('director').then(({ email }) => {
            submitLogin(email, 'ClaveSinteticaIncorrecta1!');
        });

        cy.get('[role="alert"]').should('contain.text', 'La contraseña ingresada es incorrecta.');
        cy.location('pathname').should('eq', '/login');
    });

    it('CYP-AUT-005 recordar sesión conserva el acceso al perder la cookie de sesión', () => {
        credentials('director').then(({ email, password }) => {
            submitLogin(email, password, true);
        });
        cy.location('pathname').should('eq', '/dashboard');
        cy.getCookies({ log: false }).then((cookies) => {
            const persistentCookie = cookies.find(({ name }) => name.startsWith('remember_web_'));
            expect(persistentCookie, 'cookie de recordar sesión').to.exist;
            for (const { name } of cookies) {
                if (name !== persistentCookie.name) cy.clearCookie(name, { log: false });
            }
        });

        cy.visit('/profile');
        cy.location('pathname').should('eq', '/profile');
        cy.contains('h2', 'Información del Perfil').should('be.visible');
    });
});
