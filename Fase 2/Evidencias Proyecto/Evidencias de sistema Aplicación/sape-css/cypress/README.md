# Cypress en SAPE CSS

La suite cubre portada, acceso, sesión, roles, perfil, paneles docentes, importación de nóminas y los endpoints de chat e informes. Los escenarios usan cuentas, estudiantes y planillas sintéticas.

## Ejecución local

Desde la raíz de SAPE CSS, instala las dependencias PHP y Node con `composer install` y `npm ci`, y genera los recursos con `npm run build`. La suite completa requiere Chrome y un servicio PostgreSQL local dedicado a pruebas. Configura el mismo entorno en las terminales del servidor y de Cypress.

| Variable | Valor |
| --- | --- |
| `APP_ENV`, `E2E_ENABLED` | `testing`, `true` |
| `APP_KEY` | Clave Laravel temporal para el ensayo |
| `APP_URL`, `E2E_BASE_URL` | `http://127.0.0.1:8000` |
| `DB_CONNECTION`, `DB_HOST`, `DB_PORT` | `pgsql`, `127.0.0.1` y el puerto local del servicio |
| `DB_USERNAME`, `DB_PASSWORD` | Usuario de prueba con permiso para crear la base y su contraseña |
| `DB_URL` | Literal `(null)` |
| `E2E_WORKER`, `DB_DATABASE` | Entero positivo único y `sape_e2e_worker_<E2E_WORKER>` |
| `E2E_CYPRESS_RUN`, `E2E_ACCOUNT_PASSWORD` | Marca aleatoria de 32 caracteres hexadecimales en minúsculas y contraseña sintética |
| `SESSION_DRIVER`, `CACHE_STORE`, `MAIL_MAILER` | `database`, `database`, `array` |
| `GROQ_API_KEY` | Literal ficticio `sape-cypress-synthetic` |

Prepara una base nueva. El primer comando la crea, el segundo ejecuta las migraciones sobre ella y el tercero registra la marca que verifica el reinicio.

```powershell
php cypress/tasks/database.php create
php artisan migrate --no-interaction --force --database=pgsql
php cypress/tasks/database.php mark
node --test cypress/tasks/fixtures.test.mjs
```

Inicia el servidor de ensayo en una terminal.

```powershell
php -S 127.0.0.1:8000 -t public cypress/tasks/server.php
```

Ejecuta Cypress en otra terminal con las mismas variables.

```powershell
npm run test:cypress -- --browser chrome
```

El servidor de ensayo simula las respuestas de chat e informes y bloquea las solicitudes HTTP de Laravel que no coinciden con el simulador. La suite comprueba en `/up` que el servidor de ensayo está activo antes de enviar una consulta.

## GitHub Actions y Cypress Cloud

El workflow **Cypress E2E** valida los PR dirigidos a `main`. Ejecuta y graba la suite al integrar un cambio en `main` y permite lanzar otra corrida sobre la rama desde **Actions → Cypress E2E → Run workflow**.

El registro usa el secreto de GitHub Actions `CYPRESS_RECORD_KEY` del [proyecto SAPE CSS](https://cloud.cypress.io/projects/3wya1g/runs). El resumen de cada corrida registrada enlaza el resultado en Cloud.

### Casos de la suite original pendientes

- La gestión de temporadas, la asignación docente mediante IA y los flujos Gmail dependen de rutas y pantallas aún ausentes de `main`.
- Las pruebas de consumo institucional y de herramientas pedagógicas requieren las interfaces y el contrato de IA de la rama de origen. En `main` se ejercitan chat e informes con la respuesta JSON que reciben sus controladores actuales.
- Los perfiles de verificación con credenciales externas y de IA en vivo se mantienen fuera de esta suite.
