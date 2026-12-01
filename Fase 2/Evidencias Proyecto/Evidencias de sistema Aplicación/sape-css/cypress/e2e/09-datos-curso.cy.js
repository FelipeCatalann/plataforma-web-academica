import { button, importFile, inertia, login, request, reset, state } from '../support/ensayo';

describe('Borrado y recuperación de datos de curso', () => {
    let fixture;
    beforeEach(() => {
        reset().then((result) => { fixture = result; });
        login('director');
    });

    it('CYP-DAT-001 cancelar el borrado conserva cursos y relaciones', () => {
        importFile('nomina.xlsx');
        cy.visit('/dashboard');
        state('counts').then((antes) => {
            button(/Datos de Curso/i).click();
            button(/Borrar Excel del Curso/i).click();
            button(/Cancelar/i).click();
            state('counts').should('deep.eq', antes);
        });
    });

    it('CYP-DAT-002 borrar el curso limpia sus relaciones y conserva el curso de control', () => {
        const courses = fixture.academic.courses;
        request('DELETE', `/admin/cursos/${courses['1MA']}/excel`).its('status').should('eq', 302);
        inertia('/dashboard', ({ props }) => {
            expect(props.cursos.map(({ id }) => id)).to.deep.eq([courses['1MB']]);
            expect(props.cursos[0]).to.include({ estudiantes_count: 2, calificaciones_count: 4 });
        });
        state('counts').then((counts) => {
            expect(counts.cursos).to.eq(2);
            expect(counts.matriculas).to.eq(3);
            expect(counts.calificaciones).to.eq(5);
        });
    });

    it('CYP-DAT-003 reimporta un curso borrado y permite reasignar su jefatura', () => {
        request('DELETE', `/admin/cursos/${fixture.academic.courses['1MA']}/excel`).its('status').should('eq', 302);
        importFile('reimportar.xlsx');
        inertia('/dashboard', ({ props }) => {
            const rows = props.cursos.filter(({ nivel, letra }) => String(nivel) === '1' && letra === 'A');
            expect(rows).to.have.length(1);
            expect(rows[0].estudiantes_count).to.eq(4);
            request('POST', '/admin/asignar-curso', {
                profesor_id: fixture.accounts.jefe.id, curso_id: rows[0].id, tipo_rol: 'jefe',
            }).its('status').should('eq', 302);
            inertia('/dashboard', ({ props: current }) =>
                expect(current.cursos.find(({ id }) => id === rows[0].id).profesor_jefe_id).to.eq(fixture.accounts.jefe.id));
        });
    });

    it('CYP-DAT-004 el año cerrado conserva intacto su curso', () => {
        state('counts').then((antes) => {
            request('DELETE', `/admin/cursos/${fixture.historical}/excel`).its('status').should('eq', 302);
            state('counts').should('deep.eq', antes);
            inertia('/dashboard?anio=2025', ({ props }) => expect(props.cursos[0].id).to.eq(fixture.historical));
        });
    });
});
