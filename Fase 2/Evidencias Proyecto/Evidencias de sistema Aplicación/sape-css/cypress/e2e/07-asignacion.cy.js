import { button, inertia, login, provider, request, reset, state, upload } from '../support/ensayo';

const nuevo = {
    nombre: 'Julia', primer_apellido: 'Prueba', segundo_apellido: 'Sape',
    email: 'julia.prueba@sape-e2e.test', password: 'DocenteTemporalCypress22!',
    rol_inicial: 'Profesor de Asignatura',
};
const post = (body) => request('POST', '/admin/asignar-curso', body);
const analyze = () => request('POST', '/admin/asignacion-ia/analizar', {
    instrucciones: 'Asigna Lenguaje de 1°B al docente sin carga de ensayo.', anio_escolar: 2026,
});

describe('Creación y asignación docente', () => {
    let fixture;
    beforeEach(() => {
        reset().then((result) => { fixture = result; });
        provider();
        login('director');
    });

    it('E2E-010 abre el asistente de asignación docente', () => {
        button(/Asignar Profesores/i).click();
        button(/Instrucciones IA/i).click();
        button(/Un docente en varios cursos/i).should('be.visible');
    });

    it('CYP-ASG-001 crea docente verificado sin asignar carga inicial', () => {
        request('POST', '/admin/profesores', nuevo).its('status').should('eq', 302);
        state('counts').its('users').should('eq', 9);
        inertia('/dashboard', ({ props }) => {
            const teacher = props.profesores.find(({ email }) => email === nuevo.email);
            expect(teacher).not.to.be.undefined;
            state('assignments').then((rows) => expect(rows.some(({ teacher: id }) => id === teacher.id)).to.eq(false));
        });
    });
    it('CYP-ASG-002 rechaza correo duplicado y datos obligatorios inválidos', () => {
        const director = fixture.accounts.director;
        request('POST', '/admin/profesores', { ...nuevo, email: director.email }).then(({ status, body }) => {
            expect(status).to.eq(422); expect(body.errors).to.have.property('email');
        });
        request('POST', '/admin/profesores', { ...nuevo, nombre: '', password: 'breve' }).then(({ status, body }) => {
            expect(status).to.eq(422); expect(body.errors).to.have.property('nombre');
            expect(body.errors).to.have.property('password');
        });
        state('counts').its('users').should('eq', 8);
    });
    it('CYP-ASG-003 aplica varias cargas válidas y repetirlas no duplica relaciones', () => {
        const cursos = Object.values(fixture.academic.courses);
        const teacher = fixture.accounts.sin_carga.id;
        const body = { profesor_id: teacher, curso_ids: cursos, tipo_rol: 'asignatura', asignatura_ids: [fixture.math] };
        post(body).its('status').should('eq', 302);
        post(body).its('status').should('eq', 302);
        state('assignments').then((rows) => expect(rows.filter((r) => cursos.includes(r.course_id) && r.teacher === teacher).map(({ code }) => code)).to.deep.eq(['MAT', 'MAT']));
        cy.clearAllCookies({ log: false });
        login('sin_carga');
        inertia('/panel-asignatura', ({ props }) => expect(props.cursos).to.have.length(2));
    });
    it('CYP-ASG-004 aplica combinación válida y rechaza un lote sin coincidencias', () => {
        const base = { profesor_id: fixture.accounts.sin_carga.id, curso_ids: Object.values(fixture.academic.courses), tipo_rol: 'asignatura' };
        post({ ...base, asignatura_nombres: ['Matemática', 'Ramo inexistente'] }).its('status').should('eq', 302);
        post({ ...base, asignatura_nombres: ['Ramo inexistente'] }).its('status').should('eq', 422);
        state('assignments').then((rows) => expect(rows.filter((r) => r.year === 2026 && r.teacher === base.profesor_id)).to.have.length(2));
    });
    it('CYP-ASG-005 rechaza jefatura simultánea de varios cursos', () => {
        state('assignments').then((antes) => {
            post({ profesor_id: fixture.accounts.jefe.id, curso_ids: Object.values(fixture.academic.courses), tipo_rol: 'jefe' })
                .its('status').should('eq', 422);
            state('assignments').should('deep.eq', antes);
        });
    });
    it('CYP-ASG-006 traslada jefatura del mismo año y conserva la histórica', () => {
        const id = fixture.accounts.jefe.id;
        const { '1MA': first, '1MB': second } = fixture.academic.courses;
        post({ profesor_id: id, curso_id: second, tipo_rol: 'jefe' }).its('status').should('eq', 302);
        state('assignments').then((rows) => {
            expect(rows.find((r) => r.course_id === first).jefe).to.be.null;
            expect(rows.find((r) => r.course_id === second).jefe).to.eq(id);
            expect(rows.find((r) => r.course_id === fixture.historical).jefe).to.eq(id);
        });
    });
    it('CYP-ASG-007 propone desde texto y Excel sin aplicar cargas', () => {
        provider('assignment');
        state('assignments').then((antes) => {
            analyze().then(({ status, body }) => { expect(status).to.eq(200); expect(body.asignaciones).not.to.be.empty; });
            upload('/admin/asignacion-ia/analizar-excel', 'docentes.xlsx').then(({ status, body }) => {
                expect(status).to.eq(200);
                expect(body.asignaciones).not.to.be.empty;
            });
            state('assignments').should('deep.eq', antes);
        });
    });
    it('CYP-ASG-008 descartar no escribe y un archivo ajeno no genera propuesta', () => {
        provider('assignment');
        state('assignments').then((antes) => {
            analyze().its('status').should('eq', 200);
            upload('/admin/asignacion-ia/analizar-excel', 'invalida.csv').its('status').should('eq', 422);
            state('assignments').should('deep.eq', antes);
        });
    });
    it('CYP-ASG-009 confirma un lote revisado y publica la carga en el portal', () => {
        provider('assignment');
        analyze().then(({ status, body }) => {
            expect(status).to.eq(200);
            expect(body.asignaciones).to.have.length(1);
            request('POST', '/admin/asignacion-ia/confirmar', { asignaciones: body.asignaciones }).its('body.ok').should('eq', true);
        });
        cy.clearAllCookies({ log: false });
        login('sin_carga');
        inertia('/panel-asignatura', ({ props }) => {
            expect(props.cursos.map(({ letra }) => letra)).to.deep.eq(['B']);
            expect(props.cursos[0].asignaturas[0].codigo).to.eq('LEN');
        });
    });
});
