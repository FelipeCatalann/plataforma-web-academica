import { asignaturaLibro, button, dialog, jefeLibro, login, provider, request, reset, row, state } from '../support/ensayo';

const openGmail = () => button(/Correo Gmail/i).click();
const gmail = (fixture, overrides = {}) => ({
    correo_destino: 'contacto-lucia@sape-e2e.test',
    cc: 'con-copia@sape-e2e.test',
    asunto: 'Seguimiento de ensayo',
    cuerpo: 'Texto de seguimiento académico de ensayo.',
    tipo_destinatario: 'apoderado',
    estudiante_id: fixture.academic.students.lucia,
    curso_id: fixture.academic.courses['1MA'],
    ...overrides,
});

describe('Comunicaciones académicas', () => {
    let fixture;
    beforeEach(() => {
        reset().then((result) => { fixture = result; });
        provider();
    });

    it('E2E-009 Dirección abre Gmail y carga su directorio docente', () => {
        login('director');
        openGmail();
        dialog().should('contain.text', 'Redactar correo con Gmail');
        request('GET', '/correos-gmail/directorio').then(({ status, body }) => {
            expect(status).to.eq(200);
            expect(JSON.stringify(body)).to.include('sape-e2e.test');
        });
    });

    it('E2E-019 la fila de Jefatura conserva el contexto al abrir Gmail', () => {
        login('jefe');
        jefeLibro();
        row(/Lucía/i).contains('button', /Gmail/i).click();
        dialog().should('contain.text', 'Lucía');
    });

    it('E2E-023 Asignatura abre Gmail para el estudiante de su curso', () => {
        login('asignatura');
        asignaturaLibro();
        row(/Lucía/i).contains('button', /Gmail/i).click();
        dialog().should('contain.text', 'Lucía');
    });

    it('CYP-COM-001 prepara Gmail con destino, copia, asunto y cuerpo codificados', () => {
        login('jefe');
        const form = gmail(fixture);
        request('POST', '/correos-gmail', form).then(({ status, body }) => {
            expect(status).to.eq(200);
            const url = new URL(body.gmail_url);
            expect(url.origin).to.eq('https://mail.google.com');
            for (const [param, campo] of [['to', 'correo_destino'], ['cc', 'cc'], ['su', 'asunto'], ['body', 'cuerpo']]) {
                expect(url.searchParams.get(param)).to.eq(form[campo]);
            }
        });
    });

    it('CYP-COM-002 correo faltante, destino inválido y CC inválido no crean registros', () => {
        login('jefe');
        for (const variant of [{ correo_destino: '' }, { correo_destino: 'sin-arroba' }, { cc: 'no-es-correo' }]) {
            request('POST', '/correos-gmail', gmail(fixture, variant)).its('status').should('eq', 422);
        }
        state('counts').its('comunicaciones_correo').should('eq', 0);
    });

    it('CYP-COM-003 abrir desde ficha conserva estudiante y permite revisar texto largo', () => {
        login('asignatura');
        asignaturaLibro();
        row(/Lucía/i).contains('button', /Ver Notas/i).click();
        button(/Enviar correo \(Gmail\)/i).click();
        dialog().should('contain.text', 'Lucía');
        dialog().find('textarea').first().clear().type('Contexto de seguimiento '.repeat(12), { delay: 0 });
        dialog().find('textarea').first().should('have.value', 'Contexto de seguimiento '.repeat(12));
    });

    it('CYP-COM-004 la preparación registra bitácora y la interfaz muestra un error controlado', () => {
        login('jefe');
        request('POST', '/correos-gmail', gmail(fixture)).its('status').should('eq', 200);
        state('counts').its('comunicaciones_correo').should('eq', 1);
        jefeLibro();
        row(/Lucía/i).contains('button', /Gmail/i).click();
        cy.intercept('POST', '/correos-gmail', { statusCode: 500, body: { message: 'Fallo controlado de ensayo' } }).as('errorGmail');
        dialog().contains('button', /Abrir en Gmail/i).click();
        cy.wait('@errorGmail');
        dialog().should('contain.text', 'Fallo controlado de ensayo');
        state('counts').its('comunicaciones_correo').should('eq', 1);
    });

    it('CYP-COM-005 el directorio se permite y el contacto escolar ajeno se rechaza', () => {
        login('jefe');
        request('GET', '/correos-gmail/directorio').its('status').should('eq', 200);
        request('POST', '/correos-gmail', gmail(fixture, {
            correo_destino: 'contacto-emilia@sape-e2e.test',
            curso_id: fixture.academic.courses['1MB'],
            estudiante_id: fixture.academic.students.emilia,
        })).its('status').should('eq', 403);
    });

    it('CYP-COM-006 el perfil deshabilitado rechaza preparar WhatsApp', () => {
        login('jefe');
        request('POST', '/enlaces-whatsapp', {
            estudiante_id: fixture.academic.students.lucia, curso_id: fixture.academic.courses['1MA'],
            telefono: '+56910000000', mensaje: 'Texto ficticio de ensayo.',
        }).its('status').should('eq', 410);
    });

    it('CYP-COM-007 el perfil habilitado valida el número y registra el enlace de ensayo', () => {
        login('jefe');
        provider('whatsapp-on');
        const fields = {
            estudiante_id: fixture.academic.students.lucia, curso_id: fixture.academic.courses['1MA'],
            mensaje: 'Seguimiento ficticio para comprobación de Cypress.',
        };
        request('POST', '/enlaces-whatsapp', { ...fields, telefono: 'telefono-invalido' }).its('status').should('eq', 422);
        state('whatsapp-count').should('eq', 0);
        request('POST', '/enlaces-whatsapp', { ...fields, telefono: '+56910000000' }).then(({ status, body }) => {
            expect(status).to.eq(200);
            const url = new URL(body.url);
            expect(url.hostname).to.eq('wa.me');
            expect(url.pathname).to.eq('/56910000000');
            expect(url.searchParams.get('text')).to.eq(fields.mensaje);
            expect(body.enlace.id).to.be.a('string');
        });
        state('whatsapp-count').should('eq', 1);
    });

    it('CYP-COM-008 guarda la cuenta Google de envío en el panel de Gmail y persiste al recargar', () => {
        login('jefe');
        jefeLibro();
        row(/Lucía/i).contains('button', /Gmail/i).click();

        dialog().should('contain.text', 'Elegir al abrir en Google');
        cy.intercept('POST', '/correos-gmail/remitente').as('guardarRemitente');
        dialog().contains('button', /Definir cuenta/i).click();
        dialog().find('[aria-label="Cuenta Google de envío"]').clear().type('profe.envio@gmail.com');
        dialog().contains('button', /^Guardar$/i).click();
        cy.wait('@guardarRemitente').its('response.statusCode').should('eq', 200);

        dialog().should('contain.text', 'profe.envio@gmail.com');
        dialog().should('contain.text', 'Guardada');
        dialog().should('contain.text', 'Desde: profe.envio@gmail.com');

        // Recarga completa para confirmar persistencia real en PostgreSQL.
        cy.reload();
        jefeLibro();
        row(/Lucía/i).contains('button', /Gmail/i).click();
        dialog().should('contain.text', 'profe.envio@gmail.com');
        dialog().should('contain.text', 'Guardada');

        cy.window().then((win) => cy.stub(win, 'open').as('external'));
        cy.intercept('POST', '/correos-gmail').as('prepararGmail');
        dialog().contains('button', /Abrir en Gmail/i).click();
        cy.wait('@prepararGmail').its('response.statusCode').should('eq', 200);

        dialog().contains('a', /Abrir Gmail ahora/i).should('be.visible').invoke('attr', 'href').then((href) => {
            const url = new URL(href);
            expect(url.hostname).to.eq('accounts.google.com');
            expect(url.pathname).to.eq('/AccountChooser');
            expect(url.searchParams.get('Email')).to.eq('profe.envio@gmail.com');
            expect(url.searchParams.get('service')).to.eq('mail');
            const destino = new URL(url.searchParams.get('continue'));
            expect(destino.hostname).to.eq('mail.google.com');
            expect(destino.searchParams.get('authuser')).to.eq('profe.envio@gmail.com');
        });

        // Limpiar cuenta fija devuelve al selector libre.
        dialog().contains('button', /^Cambiar$/i).click();
        dialog().contains('button', /Sin cuenta fija/i).click();
        cy.wait('@guardarRemitente').its('response.statusCode').should('eq', 200);
        dialog().should('contain.text', 'Elegir al abrir en Google');
    });
});
