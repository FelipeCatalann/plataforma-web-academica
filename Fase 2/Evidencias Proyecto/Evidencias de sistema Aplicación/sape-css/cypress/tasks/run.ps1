param(
    [string]$Spec = '',
    [ValidateSet('core','protected','live')][string]$Profile = 'core',
    [switch]$Record,
    [switch]$Build,
    [string]$Chrome = (Join-Path ${env:ProgramFiles} 'Google\Chrome\Application\chrome.exe'),
    [ValidateRange(8137, 8149)][int]$Port = 8137
)
$ErrorActionPreference = 'Stop'
if ($Record -and $Profile -ne 'core') { throw 'La grabación solo está habilitada en el perfil ordinario.' }
if ($Record -and -not $env:CYPRESS_RECORD_KEY) { throw 'CYPRESS_RECORD_KEY no está disponible para grabar la ejecución.' }
if ($Profile -eq 'live' -and ($env:E2E_RUN_LIVE -ne '1' -or -not $env:OPENROUTER_API_KEY)) {
    throw 'El ensayo manual requiere E2E_RUN_LIVE=1 y una clave de proveedor de ensayo.'
}
$e2eAppRoot = (Resolve-Path -LiteralPath (Join-Path $PSScriptRoot '../..')).Path
Set-Location -LiteralPath $e2eAppRoot
if (-not $env:DB_USERNAME -or -not $env:DB_PASSWORD) {
    throw 'Define DB_USERNAME y DB_PASSWORD de una cuenta local PostgreSQL de ensayo con permiso CREATEDB.'
}
$env:APP_ENV = 'testing'
$env:APP_DEBUG = 'false'
$env:E2E_ENABLED = 'true'
if (-not $env:E2E_EXPECT_EMAIL_VERIFICATION) { $env:E2E_EXPECT_EMAIL_VERIFICATION = 'false' }
$env:DB_CONNECTION = 'pgsql'
$env:DB_HOST = '127.0.0.1'
if (-not $env:DB_PORT) { $env:DB_PORT = '5432' }
$env:DB_URL = '(null)'
$env:QUEUE_CONNECTION = 'sync'
$env:MAIL_MAILER = 'array'
$env:BCRYPT_ROUNDS = '4'
$env:LOG_CHANNEL = 'stderr'
$e2eWorkerOptions = [System.Security.Cryptography.RandomNumberGenerator]::GetInt32(100000,999999)
$env:E2E_WORKER = [string]$e2eWorkerOptions
$env:E2E_CYPRESS_RUN = [guid]::NewGuid().ToString('N')
$env:DB_DATABASE = 'sape_e2e_worker_' + $env:E2E_WORKER
$e2eRunDir = Join-Path ([IO.Path]::GetTempPath()) ('sape-cypress-' + $env:E2E_WORKER)
New-Item -ItemType Directory -Path $e2eRunDir -ErrorAction Stop | Out-Null
$env:E2E_ACCOUNT_PASSWORD = [Convert]::ToHexString([System.Security.Cryptography.RandomNumberGenerator]::GetBytes(24))
$env:APP_KEY = 'base64:' + [Convert]::ToBase64String([System.Security.Cryptography.RandomNumberGenerator]::GetBytes(32))
$env:APP_URL = 'http://127.0.0.1:' + $Port
$env:E2E_BASE_URL = $env:APP_URL
$env:SESSION_DRIVER = 'database'
$env:SESSION_COOKIE = 'sape_cypress_session'
$env:SESSION_DOMAIN = '(null)'
$env:SESSION_SECURE_COOKIE = 'false'
$env:CACHE_STORE = 'database'
$env:CACHE_PREFIX = 'sape_cypress_'
$env:E2E_PROVIDER_MODE = if ($Profile -eq 'live') { 'live' } else { 'controlled' }
$env:E2E_CYPRESS_STATE = $e2eRunDir
$env:SAPE_WHATSAPP_HABILITADO = 'false'
if ($Profile -ne 'live') { $env:OPENROUTER_API_KEY = 'clave-ficticia-cypress' }
$env:APP_CONFIG_CACHE = [IO.Path]::GetRelativePath($e2eAppRoot, (Join-Path $e2eRunDir 'config.php'))
$env:APP_SERVICES_CACHE = [IO.Path]::GetRelativePath($e2eAppRoot, (Join-Path $e2eRunDir 'services.php'))
$env:APP_PACKAGES_CACHE = [IO.Path]::GetRelativePath($e2eAppRoot, (Join-Path $e2eRunDir 'packages.php'))
$env:E2E_FILES_DIR = Join-Path $e2eRunDir 'excel'
New-Item -ItemType Directory -Path $env:E2E_FILES_DIR | Out-Null
php cypress/tasks/database.php create
if ($LASTEXITCODE -ne 0) { throw 'No se creó la base desechable.' }
php artisan migrate --database=pgsql --force --no-interaction | Out-File -LiteralPath (Join-Path $e2eRunDir 'migrations.txt')
if ($LASTEXITCODE -ne 0) { throw 'No se pudo migrar la base desechable.' }
php cypress/tasks/database.php mark
if ($LASTEXITCODE -ne 0) { throw 'No se pudo marcar la base de esta corrida.' }
php cypress/tasks/fixtures.php reset | Out-File -LiteralPath (Join-Path $e2eRunDir 'fixture-inicial.json')
if ($LASTEXITCODE -ne 0) { throw 'Falló la preparación académica de Cypress.' }
php cypress/tasks/imports.php $env:E2E_FILES_DIR
if ($LASTEXITCODE -ne 0) { throw 'Falló la generación de planillas sintéticas.' }
if ($Build) {
    npm.cmd run build
    if ($LASTEXITCODE -ne 0) { throw 'Falló la compilación del frontend.' }
}
$e2eListen = Get-NetTCPConnection -LocalPort $Port -State Listen -ErrorAction SilentlyContinue
if ($e2eListen) { throw ('Ya está ocupado el puerto local de ensayo ' + $Port) }
$e2eServer = Start-Process -FilePath (Get-Command php.exe).Source -ArgumentList @('-d','upload_max_filesize=16M','-d','post_max_size=20M','-d','max_execution_time=90','-S',('127.0.0.1:' + $Port),'../cypress/tasks/server.php') -WorkingDirectory (Join-Path $e2eAppRoot 'public') -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $e2eRunDir 'server-out.log') -RedirectStandardError (Join-Path $e2eRunDir 'server-error.log')
try {
    $e2eReady = $false
    for ($e2eProbe = 0; $e2eProbe -lt 24; $e2eProbe++) {
        try { $e2eReady = (Invoke-WebRequest -Uri "$env:APP_URL/up" -TimeoutSec 2).StatusCode -eq 200 } catch {}
        if ($e2eReady) { break }
        Start-Sleep -Milliseconds 500
    }
    if (-not $e2eReady) { throw ('No arrancó Laravel. Evidencia en ' + $e2eRunDir) }
    $e2eArguments = @('cypress','run','--browser',$Chrome)
    if ($Spec) { $e2eArguments += @('--spec',$Spec) }
    if ($Profile -ne 'core') { $e2eArguments += @('--config-file',"cypress.$Profile.config.mjs") }
    if ($Record) { $e2eArguments += '--record' }
    npx.cmd @e2eArguments
    $e2eResult = $LASTEXITCODE
    Write-Output ('Base de ensayo: ' + $env:DB_DATABASE)
    Write-Output ('Evidencias de proceso: ' + $e2eRunDir)
    exit $e2eResult
} finally {
    if (-not $e2eServer.HasExited) { Stop-Process -Id $e2eServer.Id }
    Remove-Item -LiteralPath Env:E2E_ACCOUNT_PASSWORD -ErrorAction SilentlyContinue
}
