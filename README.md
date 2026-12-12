<p align="center">
  <img src="Fase%202/Evidencias%20Proyecto/Evidencias%20de%20sistema%20Aplicaci%C3%B3n/sape-css/public/images/insigniaCSS.png" alt="Insignia del Colegio San Sebastián de Melipilla" width="80">
</p>

<h1 align="center">S.A.P.E CSS</h1>

<p align="center">
  <strong>Sistema de Alerta Pedagógica Escolar</strong><br>
  Colegio San Sebastián de Melipilla
</p>

<p align="center">
  <a href="https://github.com/FelipeCatalann/plataforma-web-academica/actions/workflows/ci.yml"><img src="https://github.com/FelipeCatalann/plataforma-web-academica/actions/workflows/ci.yml/badge.svg?branch=main" alt="Integración continua en main"></a>
  <img src="https://img.shields.io/badge/Laravel-12-6E1710?style=flat-square" alt="Laravel 12">
  <img src="https://img.shields.io/badge/React-18-E5E632?style=flat-square" alt="React 18">
  <img src="https://img.shields.io/badge/PostgreSQL-16-334155?style=flat-square" alt="PostgreSQL 16">
</p>

<p align="center">
  <a href="#funcionalidades">Funcionalidades</a> ·
  <a href="#inicio-rápido">Inicio rápido</a> ·
  <a href="#pruebas">Pruebas</a> ·
  <a href="#documentación">Documentación</a>
</p>

---

S.A.P.E CSS transforma planillas de notas y nóminas en alertas que ayudan a detectar a tiempo qué estudiantes necesitan apoyo. Está diseñado para el seguimiento pedagógico de **1.º a 4.º medio**, desde la revisión del rendimiento por curso hasta el contacto con apoderados.

## Funcionalidades

| Perfil | Qué puede hacer |
| --- | --- |
| **Dirección** | Importar planillas Excel de Syscol, revisar el rendimiento institucional, asignar docentes y gestionar los años escolares. |
| **Profesor jefe** | Identificar estudiantes en riesgo, registrar el seguimiento de su curso y preparar mensajes para apoderados. |
| **Profesor de asignatura** | Consultar el rendimiento de sus cursos e identificar alertas en las asignaturas que imparte. |

Las planillas se revisan antes de la importación y se detectan cargas duplicadas. La plataforma también permite preparar informes con asistencia de IA y revisar los mensajes antes de abrirlos en Gmail o WhatsApp.

## Inicio rápido

**Requisitos** · PHP 8.3.37 o posterior de la rama 8.x (con `pdo_pgsql`, `gd` y `zip` habilitadas), Composer, Node.js 22, npm y Docker con Compose. Puedes usar una instancia local de PostgreSQL 16 si ya la tienes.

Clona el repositorio y entra en la carpeta de la aplicación.

```sh
git clone https://github.com/FelipeCatalann/plataforma-web-academica.git
cd "plataforma-web-academica/Fase 2/Evidencias Proyecto/Evidencias de sistema Aplicación/sape-css"
php -r "is_file('.env') || copy('.env.example', '.env');"
```

Define `DB_PASSWORD` en `.env` y fija `APP_URL=http://127.0.0.1:8000`. Con los demás valores del archivo de ejemplo, Docker inicia PostgreSQL en el puerto `5432` con la base `sistema_escolar` y el usuario `admin_db`. Si usas PostgreSQL local, crea esa base o ajusta las variables `DB_*` a tu instancia y omite el comando de Docker.

```sh
docker compose up -d db
composer install
npm ci
npm run build
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

Abre [http://127.0.0.1:8000](http://127.0.0.1:8000). La carga inicial crea cuentas locales e importa planillas sintéticas. Para iniciar sesión, consulta el usuario de Dirección del [seeder de cuentas][cuentas].

> [!IMPORTANT]
> Usa únicamente datos sintéticos en desarrollo, pruebas y demostraciones.

## Pruebas

Desde la carpeta de la aplicación, prepara una base independiente de PostgreSQL llamada `sape_test` con los valores de [phpunit.xml][phpunit] y ejecuta las pruebas unitarias, de integración y de funcionalidad.

```sh
php artisan test
```

## Documentación

- [Código de la aplicación][aplicacion] · Laravel 12, Inertia.js 2, React 18, Tailwind CSS y PostgreSQL.
- [Datos sintéticos][sinteticos] · Cómo se generan las planillas de prueba.
- [Integración continua][ci] · Qué verifica el flujo de GitHub Actions.

---

<p align="center">Proyecto Capstone · Indie Company · Equipo 3 · Sección 001D</p>

[cuentas]: Fase%202/Evidencias%20Proyecto/Evidencias%20de%20sistema%20Aplicaci%C3%B3n/sape-css/database/seeders/RoleAndUserSeeder.php
[phpunit]: Fase%202/Evidencias%20Proyecto/Evidencias%20de%20sistema%20Aplicaci%C3%B3n/sape-css/phpunit.xml
[aplicacion]: Fase%202/Evidencias%20Proyecto/Evidencias%20de%20sistema%20Aplicaci%C3%B3n/sape-css
[sinteticos]: Fase%202/Evidencias%20Proyecto/Evidencias%20de%20sistema%20Aplicaci%C3%B3n/sape-css/docs/decisiones/INDG-16-generacion-datos-sinteticos.md
[ci]: Fase%202/Evidencias%20Proyecto/Evidencias%20de%20sistema%20Aplicaci%C3%B3n/sape-css/docs/decisiones/INDG-26-integracion-continua.md
