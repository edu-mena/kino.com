<#
  Exporta os dados de produção da Fly durante a janela de reativação
  (docs/migracao-hostinger/08a-dados-fly.md, fase 1).

  Corre no PowerShell, a partir da raiz do repositório:
      powershell -ExecutionPolicy Bypass -File backend\deploy\fly-export.ps1

  Precisa do fly com login feito e do Docker Desktop ligado. Grava tudo em
  C:\luku-export\, fora do repositório:
      fly-env.txt     variáveis da app (tem SEGREDOS: guarda-o bem ou apaga-o no fim)
      luku-prod.dump  pg_dump -Fc da base de produção
      media\public    bucket público (AWS_BUCKET)
      media\private   bucket privado (R2_PRIVATE_BUCKET)

  Nunca mostra segredos no ecrã. Cada etapa diz OK ou ERRO e o script continua.
  Pode correr-se outra vez: reaproveita o fly-env.txt e a sincronização só
  descarrega o que falta.
#>
param(
    [string]$OutDir = 'C:\luku-export',
    [string]$Fly = 'fly',
    [string]$App = 'luku-api',
    [int]$LocalPort = 15432
)

$ErrorActionPreference = 'Continue'
$script:results = [ordered]@{}

function Write-Step([string]$name) {
    Write-Host ''
    Write-Host "== $name" -ForegroundColor Cyan
}

function Set-Result([string]$name, [bool]$ok, [string]$detail = '') {
    if ($ok) { $script:results[$name] = 'OK' } else { $script:results[$name] = 'ERRO' }
    $color = 'Green'; if (-not $ok) { $color = 'Red' }
    $line = "   $($script:results[$name]): $name"
    if ($detail) { $line = "$line ($detail)" }
    Write-Host $line -ForegroundColor $color
}

function Read-FlyEnv([string]$path) {
    $vars = @{}
    if (-not (Test-Path $path)) { return $vars }
    foreach ($line in [IO.File]::ReadAllLines($path)) {
        if ($line -match '^([A-Za-z_][A-Za-z0-9_]*)=(.*)$') { $vars[$Matches[1]] = $Matches[2].TrimEnd("`r") }
    }
    return $vars
}

function Test-LocalPort([int]$port) {
    $client = New-Object Net.Sockets.TcpClient
    try {
        $pending = $client.BeginConnect('127.0.0.1', $port, $null, $null)
        if (-not $pending.AsyncWaitHandle.WaitOne(1500)) { return $false }
        $client.EndConnect($pending)
        return $true
    } catch {
        return $false
    } finally {
        $client.Close()
    }
}

function Show-LogTail([string]$path) {
    if (Test-Path $path) { Get-Content $path -Tail 5 | ForEach-Object { Write-Host "      $_" -ForegroundColor DarkGray } }
}

# ---------------------------------------------------------------- 0. Preparar
Write-Step '0. Preparar'
New-Item -ItemType Directory -Force -Path $OutDir, "$OutDir\media\public", "$OutDir\media\private" | Out-Null
$flyExe = (Get-Command $Fly -ErrorAction SilentlyContinue | Select-Object -First 1).Source
Set-Result '0. fly instalado' ([bool]$flyExe)
docker info --format '{{.ServerVersion}}' *> $null
$dockerOk = $LASTEXITCODE -eq 0
Set-Result '0. Docker ligado' $dockerOk 'abre o Docker Desktop se der ERRO'
if ($dockerOk) {
    foreach ($image in 'postgres:16-alpine', 'amazon/aws-cli') {
        docker pull -q $image *> $null
        Set-Result "0. Imagem $image" ($LASTEXITCODE -eq 0)
    }
}

# ---------------------------------------------------------------- 1. Variáveis
Write-Step '1. Variáveis da app (printenv)'
$envFile = Join-Path $OutDir 'fly-env.txt'
$flyEnv = Read-FlyEnv $envFile
if ($flyEnv.ContainsKey('DB_URL')) {
    Set-Result '1. fly-env.txt' $true 'já existia: reaproveitado; apaga-o para o ler de novo'
} elseif ($flyExe) {
    $sshLog = Join-Path $OutDir 'fly-ssh.log'
    Start-Process -FilePath $flyExe -ArgumentList 'ssh', 'console', '-a', $App, '-C', 'printenv' `
        -NoNewWindow -Wait -RedirectStandardOutput $envFile -RedirectStandardError $sshLog
    $flyEnv = Read-FlyEnv $envFile
    $ok = $flyEnv.ContainsKey('DB_URL')
    Set-Result '1. fly-env.txt' $ok "$($flyEnv.Count) variáveis"
    if (-not $ok) {
        Show-LogTail $sshLog
        Write-Host "      Sem máquinas ligadas? fly machine list -a $App ; fly machine start <id> -a $App" -ForegroundColor Yellow
    }
} else {
    Set-Result '1. fly-env.txt' $false 'sem fly'
}

# ---------------------------------------------------------------- 2. Proxy
Write-Step "2. Proxy da base (porta $LocalPort)"
$db = $null
$dbUrl = $flyEnv['DB_URL']
if (-not $dbUrl) { $dbUrl = $flyEnv['DATABASE_URL'] }
if ($dbUrl) {
    try {
        $uri = [Uri]$dbUrl
        $userInfo = $uri.UserInfo.Split(':', 2)
        $dbApp = 'luku-api-db'
        if ($uri.Host -match '^([a-z0-9-]+)\.(flycast|internal)$') { $dbApp = $Matches[1] }
        $dbPort = 5432
        if ($uri.Port -gt 0) { $dbPort = $uri.Port }
        $db = @{
            User = [Uri]::UnescapeDataString($userInfo[0])
            Pass = [Uri]::UnescapeDataString($userInfo[1])
            Name = $uri.AbsolutePath.TrimStart('/')
            Port = $dbPort
            App  = $dbApp
        }
    } catch {
        $db = $null
    }
}
$proxy = $null
if (-not $db) {
    Set-Result '2. Proxy' $false 'DB_URL em falta ou ilegível no fly-env.txt'
} elseif (Test-LocalPort $LocalPort) {
    Set-Result '2. Proxy' $true "a porta $LocalPort já estava aberta: uso-a"
} elseif ($flyExe) {
    $proxy = Start-Process -FilePath $flyExe -ArgumentList 'proxy', "$($LocalPort):$($db.Port)", '-a', $db.App `
        -NoNewWindow -PassThru -RedirectStandardOutput "$OutDir\fly-proxy.log" -RedirectStandardError "$OutDir\fly-proxy-erros.log"
    $open = $false
    for ($i = 0; $i -lt 40 -and -not $open; $i++) {
        Start-Sleep -Seconds 1
        $open = Test-LocalPort $LocalPort
    }
    Set-Result '2. Proxy' $open "app $($db.App)"
    if (-not $open) { Show-LogTail "$OutDir\fly-proxy-erros.log" }
} else {
    Set-Result '2. Proxy' $false 'sem fly'
}

# ---------------------------------------------------------------- 3. pg_dump
Write-Step '3. pg_dump da base'
$dump = Join-Path $OutDir 'luku-prod.dump'
if ($db -and $dockerOk) {
    $env:PGPASSWORD = $db.Pass
    try {
        $conn = @('-h', 'host.docker.internal', '-p', "$LocalPort", '-U', $db.User, '-d', $db.Name)
        # O pg_dump tem de ser da versão do servidor ou mais recente.
        $version = docker run --rm -e PGPASSWORD postgres:16-alpine psql @conn -Atc 'show server_version_num' 2>$null | Select-Object -Last 1
        $major = 16
        if ("$version" -match '^\d+$') { $major = [Math]::Max(16, [int][Math]::Floor([int]$version / 10000)) }
        # A fase 2 (importar) restaura com o pg_restore desta mesma versão.
        Set-Content -Path (Join-Path $OutDir 'postgres-version.txt') -Value $major -Encoding ascii
        Write-Host "   Postgres $major no servidor; a exportar (pode demorar uns minutos)..."
        docker run --rm -e PGPASSWORD -v "$($OutDir):/out" "postgres:$major-alpine" pg_dump -Fc @conn -f /out/luku-prod.dump
        $ok = ($LASTEXITCODE -eq 0) -and (Test-Path $dump) -and ((Get-Item $dump).Length -gt 0)
        Set-Result '3. luku-prod.dump' $ok
    } finally {
        Remove-Item Env:PGPASSWORD -ErrorAction SilentlyContinue
    }
} else {
    Set-Result '3. luku-prod.dump' $false 'sem ligação à base ou sem Docker'
}

# ---------------------------------------------------------------- 4. Media
Write-Step '4. Media (buckets)'
$endpoint = $flyEnv['AWS_ENDPOINT']
$region = $flyEnv['AWS_DEFAULT_REGION']
if (-not $region) { $region = 'auto' }
$env:AWS_ACCESS_KEY_ID = $flyEnv['AWS_ACCESS_KEY_ID']
$env:AWS_SECRET_ACCESS_KEY = $flyEnv['AWS_SECRET_ACCESS_KEY']
$env:AWS_DEFAULT_REGION = $region
# Os serviços compatíveis com S3 nem sempre aceitam as somas de verificação novas da CLI.
$env:AWS_REQUEST_CHECKSUM_CALCULATION = 'when_required'
$env:AWS_RESPONSE_CHECKSUM_VALIDATION = 'when_required'
try {
    foreach ($set in @(@('AWS_BUCKET', 'public'), @('R2_PRIVATE_BUCKET', 'private'))) {
        $bucket = $flyEnv[$set[0]]
        $name = "4. media\$($set[1])"
        if (-not $dockerOk) { Set-Result $name $false 'sem Docker'; continue }
        if (-not $endpoint -or -not $env:AWS_ACCESS_KEY_ID) { Set-Result $name $false 'AWS_ENDPOINT ou credenciais em falta no fly-env.txt'; continue }
        if (-not $bucket) { Set-Result $name $false "$($set[0]) em falta no fly-env.txt"; continue }
        Write-Host "   A sincronizar $($set[0]) (pode demorar)..."
        docker run --rm -e AWS_ACCESS_KEY_ID -e AWS_SECRET_ACCESS_KEY -e AWS_DEFAULT_REGION `
            -e AWS_REQUEST_CHECKSUM_CALCULATION -e AWS_RESPONSE_CHECKSUM_VALIDATION `
            -v "$($OutDir)\media:/media" amazon/aws-cli `
            s3 sync "s3://$bucket" "/media/$($set[1])" --endpoint-url $endpoint --only-show-errors --no-progress
        Set-Result $name ($LASTEXITCODE -eq 0)
    }
} finally {
    'AWS_ACCESS_KEY_ID', 'AWS_SECRET_ACCESS_KEY', 'AWS_DEFAULT_REGION', 'AWS_REQUEST_CHECKSUM_CALCULATION', 'AWS_RESPONSE_CHECKSUM_VALIDATION' |
        ForEach-Object { Remove-Item "Env:$_" -ErrorAction SilentlyContinue }
}

# ---------------------------------------------------------------- 5. Resumo
Write-Step '5. Tamanhos'
if (Test-Path $dump) {
    Write-Host ('   luku-prod.dump: {0:N1} MB' -f ((Get-Item $dump).Length / 1MB))
} else {
    Write-Host '   luku-prod.dump: não existe' -ForegroundColor Red
}
foreach ($sub in 'public', 'private') {
    $files = @(Get-ChildItem "$OutDir\media\$sub" -Recurse -File -ErrorAction SilentlyContinue)
    $bytes = ($files | Measure-Object -Property Length -Sum).Sum
    Write-Host ('   media\{0}: {1} ficheiros, {2:N1} MB' -f $sub, $files.Count, ($bytes / 1MB))
}

# ---------------------------------------------------------------- 6. Desligar
Write-Step '6. Desligar a app na Fly'
if ($proxy -and -not $proxy.HasExited) { Stop-Process -Id $proxy.Id -Force -ErrorAction SilentlyContinue }
if ($results['1. fly-env.txt'] -ne 'OK') {
    Set-Result '6. fly scale count 0' $false 'não corri: sem o fly-env.txt ainda é preciso uma máquina ligada'
} elseif ($flyExe) {
    & $flyExe scale count app=0 worker=0 reverb=0 scheduler=0 -a $App --yes
    Set-Result '6. fly scale count 0' ($LASTEXITCODE -eq 0) 'a base (luku-api-db) continua ligada'
} else {
    Set-Result '6. fly scale count 0' $false 'sem fly'
}

# ---------------------------------------------------------------- Fim
Write-Host ''
Write-Host '== Resultado' -ForegroundColor Cyan
foreach ($key in $results.Keys) {
    $color = 'Green'; if ($results[$key] -ne 'OK') { $color = 'Red' }
    Write-Host ('   {0,-4} {1}' -f $results[$key], $key) -ForegroundColor $color
}
Write-Host ''
Write-Host "O $envFile tem segredos: guarda-o num sítio seguro ou apaga-o no fim da migração." -ForegroundColor Yellow
if ($results.Values -contains 'ERRO') { exit 1 }
exit 0
