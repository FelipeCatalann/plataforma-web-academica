<?php

namespace Tests\Fixtures\E2E\Academico;

final class AcademicoReferencia
{
    public static function catalogo(): array
    {
        return [
            'year' => 2026,
            'courses' => [
                '1MA' => ['level' => '1', 'letter' => 'A'],
                '1MB' => ['level' => '1', 'letter' => 'B'],
            ],
            'subjects' => ['MAT' => 'Matemática', 'LEN' => 'Lenguaje'],
            'students' => [
                'lucia' => 'Lucía',
                'mateo' => 'Mateo',
                'sofia' => 'Sofía',
                'retiro' => 'Alex',
                'emilia' => 'Emilia',
                'tomas' => 'Tomás',
            ],
            'guardians' => [
                'lucia' => ['name' => 'Apoderada ficticia de Lucía', 'email' => 'contacto-lucia@sape-e2e.test'],
                'mateo' => ['name' => 'Apoderado ficticio de Mateo', 'email' => null],
                'emilia' => ['name' => 'Apoderada ficticia de Emilia', 'email' => 'contacto-emilia@sape-e2e.test'],
            ],
            'enrollments' => [
                'lucia' => ['student' => 'lucia', 'course' => '1MA', 'guardian' => 'lucia', 'status' => 'ACTIVO', 'active' => true, 'attendance' => 92.5],
                'mateo' => ['student' => 'mateo', 'course' => '1MA', 'guardian' => 'mateo', 'status' => 'ACTIVO', 'active' => true, 'attendance' => 84.5],
                'sofia' => ['student' => 'sofia', 'course' => '1MA', 'guardian' => null, 'status' => 'ACTIVO', 'active' => true, 'attendance' => null],
                'retiro' => ['student' => 'retiro', 'course' => '1MA', 'guardian' => null, 'status' => 'RETIRADO', 'active' => false, 'attendance' => 70.0],
                'emilia' => ['student' => 'emilia', 'course' => '1MB', 'guardian' => 'emilia', 'status' => 'ACTIVO', 'active' => true, 'attendance' => 96.0],
                'tomas' => ['student' => 'tomas', 'course' => '1MB', 'guardian' => null, 'status' => 'ACTIVO', 'active' => true, 'attendance' => 88.0],
            ],
            'grades' => [
                ['enrollment' => 'lucia', 'subject' => 'MAT', 'semester' => 1, 'value' => 3.9, 'evaluation' => 'REGULAR'],
                ['enrollment' => 'lucia', 'subject' => 'MAT', 'semester' => 2, 'value' => 3.9, 'evaluation' => 'REGULAR'],
                ['enrollment' => 'lucia', 'subject' => 'LEN', 'semester' => 1, 'value' => 5.5, 'evaluation' => 'REGULAR'],
                ['enrollment' => 'mateo', 'subject' => 'MAT', 'semester' => 1, 'value' => 1.0, 'evaluation' => 'REGULAR'],
                ['enrollment' => 'mateo', 'subject' => 'MAT', 'semester' => 2, 'value' => 2.8, 'evaluation' => 'REGULAR'],
                ['enrollment' => 'mateo', 'subject' => 'LEN', 'semester' => 1, 'value' => 4.0, 'evaluation' => 'REGULAR'],
                ['enrollment' => 'sofia', 'subject' => 'MAT', 'semester' => 1, 'value' => 0.0, 'evaluation' => 'MB'],
                ['enrollment' => 'sofia', 'subject' => 'LEN', 'semester' => 1, 'value' => 0.0, 'evaluation' => 'EXIMIDO'],
                ['enrollment' => 'retiro', 'subject' => 'MAT', 'semester' => 1, 'value' => 7.0, 'evaluation' => 'REGULAR'],
                ['enrollment' => 'emilia', 'subject' => 'MAT', 'semester' => 1, 'value' => 7.0, 'evaluation' => 'REGULAR'],
                ['enrollment' => 'emilia', 'subject' => 'LEN', 'semester' => 1, 'value' => 5.0, 'evaluation' => 'REGULAR'],
                ['enrollment' => 'tomas', 'subject' => 'MAT', 'semester' => 1, 'value' => 4.0, 'evaluation' => 'REGULAR'],
                ['enrollment' => 'tomas', 'subject' => 'LEN', 'semester' => 1, 'value' => 6.0, 'evaluation' => 'REGULAR'],
            ],
        ];
    }

    public static function esperados(): array
    {
        // Valores calculados a mano a partir de las notas de referencia.
        return [
            'director' => [
                'courses' => [
                    '1MA' => ['enrollments' => 4, 'grade_count' => 9, 'average' => 4.0],
                    '1MB' => ['enrollments' => 2, 'grade_count' => 4, 'average' => 5.5],
                ],
                'totals' => [
                    'enrollments' => 6,
                    'grade_count' => 13,
                    'average' => 4.8,
                    'at_risk' => 1,
                    'risk_percent' => 16.7,
                ],
                'students_at_risk' => ['mateo'],
            ],
            'jefe' => [
                'active_students' => ['lucia', 'mateo', 'sofia'],
                'students_in_alert' => ['lucia', 'mateo'],
                'average' => 3.5,
                'students' => [
                    'lucia' => ['attendance' => 92.5],
                    'mateo' => ['math' => ['semester_1' => 1.0, 'semester_2' => 2.8]],
                    'sofia' => ['average' => null, 'attendance' => null],
                ],
            ],
            'asignatura' => ['math_course_averages' => ['1MA' => 2.9, '1MB' => 5.5]],
        ];
    }
}
