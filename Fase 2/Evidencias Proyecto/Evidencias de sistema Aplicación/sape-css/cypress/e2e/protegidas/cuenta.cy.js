import { button, credentials, login, request, reset, state } from '../../support/ensayo';

describe('Recuperación y verificación de cuenta', () => {
    beforeEach(reset);

    it('CYP-AUT-011 solicita recuperación solo para la cuenta conocida', () => {
        cy.visit('/forgot-password');
        credentials('no_verificado').then(({ email }) => {
            request('POST', '/forgot-password', { email }).its('status').should('eq', 302);
            state('counts').its('password_reset_tokens').should('eq', 1);
        });
        request('POST', '/forgot-password', { email: 'no-existe@sape-e2e.test' }).its('status').should('eq', 422);
        state('counts').its('password_reset_tokens').should('eq', 1);
    });

    for (const [label, status] of [['válido', 302], ['inválido', 422], ['vencido', 422]]) {
        it(`CYP-AUT-012 restablecimiento con token ${label}`, () => {
            cy.visit('/forgot-password');
            credentials('no_verificado').then(({ email }) => {
                state('reset-token', 'no_verificado', label === 'vencido' ? 'expired' : '').then((token) => {
                    const password = 'RecuperacionSintetica13!';
                    request('POST', '/reset-password', {
                        token: label === 'inválido' ? token + 'x' : token, email, password, password_confirmation: password,
                    }).its('status').should('eq', status);
                    if (status === 302) login('no_verificado', { password });
                    else login('no_verificado');
                });
            });
        });
    }

    for (const [label, status] of [['válida', 302], ['alterada', 403], ['vencida', 403]]) {
        it(`CYP-AUT-013 firma de verificación ${label}`, () => {
            login('no_verificado');
            state('verification-link', 'no_verificado', label === 'vencida' ? 'expired' : '').then((url) => {
                request('GET', label === 'alterada' ? url + 'x' : url).its('status').should('eq', status);
                state('account-status', 'no_verificado').then((account) => {
                    expect(account.verified).to.eq(status === 302);
                    expect(account.roles).to.deep.eq([]);
                });
            });
        });
    }
});
