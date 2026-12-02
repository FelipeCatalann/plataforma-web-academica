export function reset() {
    return cy.task('sape:fixture', 'reset', { log: false });
}

export function credentials(profile) {
    return cy.task('sape:credentials', profile, { log: false });
}

export function submitLogin(email, password, remember = false) {
    cy.visit('/login');
    cy.get('#email').type(email, { log: false });
    cy.get('#password').type(password, { log: false });
    if (remember) cy.get('[name="remember"]').check();
    cy.contains('button', 'Iniciar Sesión en el Portal').click();
}

export function login(profile) {
    return credentials(profile).then(({ email, password }) => {
        submitLogin(email, password);
        cy.location('pathname').should('eq', '/dashboard');
        cy.get('nav').first().should('be.visible');
    });
}

export function signOut() {
    return cy.getCookie('XSRF-TOKEN', { log: false }).then((cookie) => cy.request({
        method: 'POST',
        url: '/logout',
        headers: { 'X-XSRF-TOKEN': decodeURIComponent(cookie.value) },
        followRedirect: false,
        log: false,
    })).its('status').should('eq', 302);
}
