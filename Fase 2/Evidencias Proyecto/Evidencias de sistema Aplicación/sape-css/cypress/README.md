# E2E de SAPE CSS con Cypress

La suite usa Chrome, una base PostgreSQL desechable por ejecución, cuentas sintéticas y respuestas controladas para la IA. Los ID de prueba corresponden a la matriz E2E del proyecto.

## Ejecutar en Windows

Desde la carpeta de SAPE CSS, instala las dependencias con `composer install` y `npm ci`. Define `DB_USERNAME` y `DB_PASSWORD` con una cuenta local de ensayo que pueda crear bases. El puerto PostgreSQL predeterminado es 5432.

```powershell
pwsh -File cypress/tasks/run.ps1 -Build
pwsh -File cypress/tasks/run.ps1 -Profile protected
```

El perfil ordinario guarda los reportes JUnit y capturas de fallas bajo `cypress/results/` (con video desactivado por defecto para acelerar GitHub Actions; se puede habilitar puntualmente con `CYPRESS_VIDEO=true`). El perfil protegido guarda reportes JUnit saneados y desactiva las capturas, el video y la grabación en Cloud. Para limitar una corrida, pasa `-Spec` con el archivo de Cypress. Los archivos y la base de cada corrida quedan disponibles para revisión y limpieza posterior.

## Cypress Cloud

GitHub Actions registra el perfil ordinario en SAPE CSS, proyecto `3wya1g`, usando el secreto `CYPRESS_RECORD_KEY`. Si la variable de ambiente ya está disponible localmente, agrega `-Record` al perfil ordinario. El workflow crea una base nueva por instancia.

## Comprobación manual con IA real

Para la comprobación previa al cierre, define `E2E_RUN_LIVE=1` y una clave de OpenRouter de ensayo en `OPENROUTER_API_KEY` y ejecuta `pwsh -File cypress/tasks/run.ps1 -Profile live`. Se ejecutan dos flujos con datos sintéticos. Revisa el borrador y registra el resultado humano junto con el modelo, el proveedor y la fecha que guarda la corrida local.
