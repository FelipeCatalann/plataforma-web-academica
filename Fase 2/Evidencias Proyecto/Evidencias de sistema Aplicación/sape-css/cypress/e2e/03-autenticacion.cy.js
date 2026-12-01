import { button, credentials, login, request, reset, signOut, state, submitLogin } from '../support/ensayo';

describe('Autenticación y sesión', () => {
    beforeEach(reset);

    it('E2E-004 Dirección inicia sesión en su panel', () => {
        login('director');
        button(/Estadísticas Globales/i).should('be.visible');
    });

    it('E2E-005 cerrar sesión retira el acceso', () => {
        login('director');
        signOut();
        cy.visit('/dashboard');
        cy.location('pathname').should('eq', '/login');
    });

    it('CYP-AUT-003 rechaza contraseña errónea y correo inexistente', () => {
        credentials('director').then(({ email }) => submitLogin(email, 'ClaveSinteticaIncorrecta9!'));
        cy.get('[role=alert]').should('be.visible');
        cy.location('pathname').should('eq', '/login');
        submitLogin('inexistente@sape-e2e.test', 'ClaveSinteticaIncorrecta9!');
        cy.get('[role=alert]').should('be.visible');
        request('GET', '/dashboard').its('status').should('eq', 401);
    });

    it('CYP-AUT-004 limita los intentos y permite recuperar el acceso', () => {
        cy.visit('/login');
        credentials('director').then(({ email, password }) => {
            for (let attempt = 0; attempt < 5; attempt++) {
                request('POST', '/login', { email, password: 'ClaveSinteticaIncorrecta9!' }).its('status').should('eq', 422);
            }
            request('POST', '/login', { email, password }).then(({ status, body }) => {
                expect(status).to.eq(422);
                expect(JSON.stringify(body)).to.match(/segundos|seconds|intentos/i);
            });
            state('clear-login-limit', 'director');
            login('director');
        });
    });

    it('CYP-AUT-005 recordar sesión sobrevive al cierre de la sesión del navegador', () => {
        login('director', { remember: true });
        cy.getCookies({ log: false }).then((cookies) => {
            expect(cookies.some(({ name, expiry }) => name.startsWith('remember_web_') && expiry > 0)).to.eq(true);
            cookies.filter(({ name }) => name.endsWith('_session')).forEach(({ name }) => cy.clearCookie(name, { log: false }));
        });
        cy.reload();
        button(/Estadísticas Globales/i).should('be.visible');
        signOut();
        request('GET', '/dashboard').its('status').should('eq', 401);
    });

    it('CYP-AUT-006 respeta la política de verificación y conserva el acceso al perfil', () => {
        const requiereVerificacion = Cypress.expose('requiereVerificacionCorreo');

        state('account-status', 'no_verificado').should('deep.eq', { verified: false, roles: [] });
        credentials('no_verificado').then(({ email, password }) => submitLogin(email, password));
        cy.location('pathname').should('eq', requiereVerificacion ? '/verify-email' : '/dashboard');
        if (!requiereVerificacion) {
            cy.contains(/Cuenta pendiente de asignación escolar/i).should('be.visible');
        }
        cy.visit('/profile');
        cy.get('#name').should('be.visible');
        request('GET', '/panel-director').its('status').should('eq', 403);
    });

    it('CYP-AUT-007 cuenta verificada sin rol ve el estado pendiente', () => {
        login('sin_rol');
        cy.contains(/Cuenta pendiente de asignación escolar/i).should('be.visible');
        for (const panel of ['/panel-director', '/panel-jefe', '/panel-asignatura']) {
            request('GET', panel).its('status').should('eq', 403);
        }
    });

    it('CYP-AUT-008 revocar el rol retira el acceso de la sesión abierta', () => {
        state('grant-jefe', 'revocado');
        login('revocado');
        request('GET', '/panel-jefe').its('status').should('eq', 200);
        state('revoke-roles', 'revocado');
        request('GET', '/panel-jefe').its('status').should('eq', 403);
    });

    it('CYP-AUT-009 registra una cuenta sintética sin rol escolar', () => {
        cy.visit('/register');
        cy.get('#name').type('Cuenta Cypress de registro');
        cy.get('#email').type('registro@sape-e2e.test');
        cy.get('#password').type('ClaveTemporalCypress94!', { log: false });
        cy.get('#password_confirmation').type('ClaveTemporalCypress94!', { log: false });
        button(/Register|Registrar/i).click();
        cy.contains(/Cuenta pendiente de asignación escolar|Verific/i).should('be.visible');
        request('GET', '/panel-director').its('status').should('eq', 403);
        state('counts').its('users').should('eq', 9);
    });

    it('CYP-AUT-010 rechaza registrar un correo ocupado', () => {
        cy.visit('/register');
        credentials('director').then(({ email }) => {
            request('POST', '/register', {
                name: 'Otra cuenta Cypress', email, password: 'ClaveTemporalCypress94!', password_confirmation: 'ClaveTemporalCypress94!',
            }).then(({ status, body }) => {
                expect(status).to.eq(422);
                expect(body.errors).to.have.property('email');
            });
        });
        cy.location('pathname').should('eq', '/register');
        state('counts').its('users').should('eq', 8);
    });

    it('CYP-AUT-014 una sesión vencida en el servidor vuelve a login', () => {
        login('director');
        state('expire-session', 'director').should('be.greaterThan', 0);
        cy.visit('/dashboard');
        cy.location('pathname').should('eq', '/login');
    });

    [
        ['solo correo', '#email', 'director@sape-e2e.test', '#password'],
        ['solo contraseña', '#password', 'MarcadorSintetico99!', '#email'],
    ].forEach(([label, from, value, missing]) => {
        it(`CYP-AUT-015 ${label} muestra el campo requerido`, () => {
            cy.visit('/login');
            cy.get(from).type(value, { log: false });
            button(/Iniciar Sesión en el Portal/i).click();
            cy.get(missing).should('have.attr', 'aria-invalid', 'true');
            cy.location('pathname').should('eq', '/login');
        });
    });
});
