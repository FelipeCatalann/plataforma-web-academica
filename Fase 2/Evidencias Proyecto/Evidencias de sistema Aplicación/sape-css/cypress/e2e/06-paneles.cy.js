import { asignaturaLibro, button, inertia, jefeLibro, login, reset, row } from '../support/ensayo';

function search() {
    return cy.get('input[aria-label*="Buscar estudiante"]').filter(':visible').first();
}

describe('Paneles académicos', () => {
    beforeEach(reset);

    it('E2E-007 cifras de Dirección coinciden con el conjunto académico', () => {
        login('director');
        cy.contains(/Promedio Institucional/i).parent().should('contain.text', '4.8');
        inertia('/dashboard', ({ props }) => {
            expect(props.cursos.map(({ estudiantes_count }) => estudiantes_count)).to.deep.eq([4, 2]);
            expect(props.cursos.map(({ promedio_curso }) => Number(promedio_curso))).to.deep.eq([4, 5.5]);
            expect(props.comparativaAnual.find(({ anio }) => anio === 2026).alumnos_riesgo).to.eq(1);
        });
    });

    it('E2E-008 las pestañas de Dirección conservan la temporada', () => {
        login('director');
        for (const tab of [/Asignar Profesores/i, /Datos de Curso/i, /Importar Datos/i, /Estadísticas Globales/i]) {
            button(tab).click();
            cy.get('main').should('be.visible');
        }
        inertia('/dashboard', ({ props }) => expect(props.temporadaActual.anio).to.eq(2026));
    });

    it('E2E-016 Jefatura recibe los tres estudiantes vigentes del curso', () => {
        login('jefe');
        cy.visit('/panel-jefe');
        cy.contains('1° Medio A').should('be.visible');
        inertia('/panel-jefe', ({ props }) => {
            expect(props.curso.estudiantes.map(({ nombres }) => nombres)).to.have.members(['Lucía', 'Mateo', 'Sofía']);
            expect(props.temporadaActual.anio).to.eq(2026);
        });
    });

    it('E2E-017 buscar Lucía abre su ficha con las notas y el historial esperados', () => {
        login('jefe');
        jefeLibro();
        search().type('Lucía');
        row(/Lucía/i).contains('button', /Ver Notas/i).click();
        cy.contains('h1', /Lucía Ensayo SAPE/i).should('be.visible');
        row(/^Matemática/).should('contain.text', '3.9');
        cy.contains(/Asistencia 90\.0%/i).should('be.visible');
    });

    it('E2E-018 cambia el semestre del mapa térmico de Jefatura', () => {
        login('jefe');
        cy.visit('/panel-jefe');
        button(/Mapa térmico/i).click();
        cy.contains(/Período de notas/i).should('be.visible');
        cy.contains('option', /1\.er semestre/i).parent('select').select('1.er semestre');
        row(/Mateo/i).should('contain.text', '1,0');
        cy.contains('option', /2\.º semestre/i).parent('select').select('2.º semestre');
        row(/Mateo/i).should('contain.text', '2,8');
    });

    it('E2E-022 asignatura presenta comparativa y ficha desde su carga', () => {
        login('asignatura');
        cy.visit('/panel-asignatura');
        cy.contains(/Comparativa de Promedios por Curso/i).should('be.visible');
        asignaturaLibro();
        row(/Lucía/i).contains('button', /Ver Notas/i).click();
        cy.contains(/Notas 1° Semestre/i).should('be.visible');
    });

    it('CYP-PAN-001 seleccionar año cambia el subconjunto del panel', () => {
        login('director');
        inertia('/dashboard?anio=2025', ({ props }) => {
            expect(props.temporadaActual.anio).to.eq(2025);
            expect(props.cursos).to.have.length(1);
            expect(Number(props.cursos[0].promedio_curso)).to.eq(6);
        });
        inertia('/dashboard?anio=2026', ({ props }) => {
            expect(props.temporadaActual.anio).to.eq(2026);
            expect(props.cursos).to.have.length(2);
        });
    });

    it('CYP-PAN-002 buscar sin coincidencias y limpiar recupera la lista', () => {
        login('jefe');
        jefeLibro();
        search().type('SIN-COINCIDENCIA');
        cy.contains(/No se encontraron estudiantes/i).should('be.visible');
        search().clear();
        row(/Lucía/i).should('be.visible');
        row(/Mateo/i).should('be.visible');
    });

    it('CYP-PAN-003 falta de nota numérica y asistencia se conserva como ausencia', () => {
        login('jefe');
        inertia('/panel-jefe', ({ props }) => {
            const sofia = props.curso.estudiantes.find(({ nombres }) => nombres === 'Sofía');
            expect(sofia.asistencia_anual).to.be.null;
            expect(sofia.calificaciones.every(({ valor }) => Number(valor) === 0)).to.eq(true);
        });
        jefeLibro();
        row(/Sofía/i).should('be.visible');
    });

    it('CYP-PAN-004 la lista vigente excluye retirados y mantiene las evaluaciones no numéricas', () => {
        login('jefe');
        jefeLibro();
        cy.contains('tr', /Alex Ensayo/i).should('not.exist');
        inertia('/panel-jefe', ({ props }) => {
            const sofia = props.curso.estudiantes.find(({ nombres }) => nombres === 'Sofía');
            expect(sofia.calificaciones.map(({ evaluacion }) => evaluacion)).to.have.members(['MB', 'EXIMIDO']);
        });
    });

    it('CYP-PAN-005 conserva notas en los límites y el riesgo de Dirección', () => {
        login('director');
        inertia('/dashboard', ({ props }) => expect(props.comparativaAnual.find(({ anio }) => anio === 2026).alumnos_riesgo).to.eq(1));
        cy.clearAllCookies({ log: false });
        login('jefe');
        inertia('/panel-jefe', ({ props }) => {
            const values = props.curso.estudiantes.flatMap(({ calificaciones }) => calificaciones.map(({ valor }) => Number(valor)));
            expect(values).to.include.members([1, 3.9, 4]);
        });
        cy.clearAllCookies({ log: false });
        login('asignatura');
        inertia('/panel-asignatura', ({ props }) => {
            const values = props.cursos.flatMap(({ estudiantes }) => estudiantes.flatMap(({ calificaciones }) => calificaciones.map(({ valor }) => Number(valor))));
            expect(values).to.include(7);
        });
    });

    it('CYP-PAN-006 compara los dos años con sus promedios propios', () => {
        login('director');
        inertia('/dashboard', ({ props }) => {
            expect(props.comparativaAnual.filter(({ anio }) => [2025, 2026].includes(anio)).map(({ anio }) => anio)).to.deep.eq([2025, 2026]);
            expect(props.comparativaAnual.find(({ anio }) => anio === 2025).alumnos_riesgo).to.eq(0);
        });
    });

    it('CYP-PAN-007 el comparativo docente solo usa las notas de su ramo', () => {
        login('asignatura');
        inertia('/panel-asignatura', ({ props }) => {
            for (const [course, expected] of [['A', 2.9], ['B', 5.5]]) {
                const selected = props.cursos.find(({ letra }) => letra === course);
                expect(selected.asignaturas.map(({ codigo }) => codigo)).to.deep.eq(['MAT']);
                const notes = selected.estudiantes.flatMap(({ calificaciones }) => calificaciones.map(({ valor }) => Number(valor))).filter((nota) => nota > 0);
                expect(notes.reduce((sum, n) => sum + n, 0) / notes.length).to.be.closeTo(expected, 0.01);
            }
        });
    });
});
