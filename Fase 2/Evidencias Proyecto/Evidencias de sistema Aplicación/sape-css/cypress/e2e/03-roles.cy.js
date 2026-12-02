import { asignaturaLibro, inertia, link, login, request, reset, row, state } from '../support/ensayo';

describe('Roles y alcance académico', () => {
    beforeEach(reset);

    it('E2E-006 Dirección no entra a paneles docentes', () => {
        login('director');
        for (const route of ['/panel-jefe', '/panel-asignatura']) request('GET', route).its('status').should('eq', 403);
    });

    it('E2E-013 docente dual ve ambos portales', () => {
        login('dual');
        link(/Mi Jefatura/i).should('be.visible');
        link(/Mis Asignaturas/i).should('be.visible');
        request('GET', '/panel-jefe').its('status').should('eq', 200);
        request('GET', '/panel-asignatura').its('status').should('eq', 200);
    });

    it('E2E-014 docente no entra a Dirección e importación', () => {
        login('jefe');
        for (const route of ['/panel-director', '/admin/importar']) request('GET', route).its('status').should('eq', 403);
    });

    it('E2E-021 docente abre su carga desde el portal', () => {
        login('asignatura');
        link(/Mis Asignaturas/i).click();
        cy.location('pathname').should('eq', '/panel-asignatura');
        asignaturaLibro();
        row(/Lucía/i).should('be.visible');
    });

    it('CYP-ROL-001 jefatura simple accede solo a su panel', () => {
        login('jefe');
        link(/Mi Jefatura/i).should('be.visible');
        cy.contains('a', /Mis Asignaturas/i).should('not.exist');
        request('GET', '/panel-asignatura').its('status').should('eq', 403);
    });

    it('CYP-ROL-002 asignatura simple no accede a Jefatura', () => {
        login('asignatura');
        link(/Mis Asignaturas/i).should('be.visible');
        cy.contains('a', /Mi Jefatura/i).should('not.exist');
        request('GET', '/panel-jefe').its('status').should('eq', 403);
    });

    it('CYP-ROL-003 separa jefatura y carga del docente dual', () => {
        login('dual');
        inertia('/panel-jefe', ({ props }) => expect(props.curso.letra).to.eq('B'));
        inertia('/panel-asignatura', ({ props }) => {
            expect(props.cursos.map(({ letra }) => letra)).to.deep.eq(['A']);
            expect(props.cursos[0].asignaturas.map(({ codigo }) => codigo)).to.deep.eq(['LEN']);
        });
    });

    it('CYP-ROL-004 docente sin carga recibe una colección vacía', () => {
        login('sin_carga');
        inertia('/panel-asignatura', ({ props }) => expect(props.cursos).to.deep.eq([]));
    });

    it('CYP-ROL-005 el curso ajeno no aparece al solicitar su identificador', () => {
        state('reset').then(({ academic }) => {
            login('jefe');
            inertia(`/panel-jefe?curso_id=${academic.courses['1MB']}`, ({ props }) => {
                expect(props.curso.id).to.eq(academic.courses['1MA']);
                expect(props.curso.estudiantes.map(({ nombres }) => nombres)).not.to.include('Emilia');
            });
        });
    });

    it('CYP-ROL-006 los ramos se limitan a la carga en el año seleccionado', () => {
        login('asignatura');
        inertia('/panel-asignatura?anio=2025', ({ props }) => {
            expect(props.cursos).to.have.length(1);
            expect(props.cursos[0].anioEscolar).to.eq(2025);
            expect(props.cursos[0].asignaturas.map(({ codigo }) => codigo)).to.deep.eq(['MAT']);
        });
    });
});
