[CmdletBinding()]
param(
    [switch]$CheckOnly,
    [switch]$RunTests,
    [ValidateRange(1, 65535)]
    [int]$Port = 8010
)

$ErrorActionPreference = 'Stop'

function Invoke-Php {
    & $Php @args
    if ($LASTEXITCODE -ne 0) {
        throw "PHP command failed with exit code $LASTEXITCODE."
    }
}

function Test-LocalPort([int]$Number) {
    $client = [System.Net.Sockets.TcpClient]::new()
    try {
        $connection = $client.ConnectAsync('127.0.0.1', $Number)
        return $connection.Wait(250) -and $client.Connected
    } catch {
        return $false
    } finally {
        $client.Dispose()
    }
}

$previousPhpConfig = $env:PHPRC
$previousPath = $env:Path
Push-Location -LiteralPath $PSScriptRoot
try {
    . .\.local-tools\runtime.ps1
    if (!(Test-Path -LiteralPath $Php -PathType Leaf)) {
        throw 'The configured PHP executable is missing. Check .local-tools/runtime.ps1.'
    }
    if (!(Test-Path -LiteralPath .env -PathType Leaf)) {
        throw 'The project .env is missing. Restore it with the local MySQL credentials before starting.'
    }
    if (!(Test-Path -LiteralPath vendor/autoload.php -PathType Leaf)) {
        Write-Host 'Installing Composer dependencies from composer.lock.'
        Invoke-Php .\.local-tools\composer.phar install --no-interaction --prefer-dist
    }

    Invoke-Php .\.local-tools\composer.phar check-platform-reqs
    $phpModules = Invoke-Php -m
    if ($phpModules -notcontains 'pdo_mysql') {
        throw 'The pdo_mysql extension is required.'
    }
    if (!(Select-String -LiteralPath .env -Pattern '^\s*APP_KEY\s*=\s*\S+' -Quiet)) {
        Invoke-Php artisan key:generate --no-interaction
    }

    if (!(Test-LocalPort 3307)) {
        $mysql = (Get-Command mysqld -CommandType Application).Source
        $ini = (Resolve-Path -LiteralPath .local-tools/mysql.ini).Path
        $server = Start-Process -FilePath $mysql -ArgumentList ('--defaults-file="' + $ini + '" --console') -WindowStyle Hidden -PassThru
        for ($attempt = 0; $attempt -lt 40; $attempt++) {
            if ((Test-LocalPort 3307) -or $server.HasExited) { break }
            Start-Sleep -Milliseconds 500
        }
        if (!(Test-LocalPort 3307)) {
            throw 'The project MySQL instance did not start on 127.0.0.1:3307.'
        }
    }

    Invoke-Php artisan migrate --no-interaction
    if ($RunTests) {
        Invoke-Php artisan test --compact
    }
    if ($CheckOnly) {
        Write-Host 'Project checks completed.'
        return
    }

    $url = "http://127.0.0.1:$Port"
    if (Test-LocalPort $Port) {
        $existingSite = $null
        try {
            $existingSite = Invoke-WebRequest -Uri "$url/" -UseBasicParsing -TimeoutSec 5 -MaximumRedirection 0
        } catch {
            Write-Verbose "Could not verify the site at $url."
        }
        if ($existingSite.StatusCode -eq 200 -and
            $existingSite.Content.Contains('<title>moneyauraa.com EBOOKS</title>') -and
            $existingSite.Content.Contains('src="/assets/storefront.js"')) {
            Write-Host "moneyauraa is already running."
            Write-Host "Website  $url/"
            Write-Host "Admin    $url/admin/login"
            return
        }
        throw "Port $Port is in use and the moneyauraa storefront could not be verified there. Pass -Port with an available port, such as -Port 8011."
    }
    Write-Host "Website  $url/"
    Write-Host "Admin    $url/admin/login"
    Invoke-Php artisan serve --host=127.0.0.1 --port=$Port --no-reload
} finally {
    Pop-Location
    $env:PHPRC = $previousPhpConfig
    $env:Path = $previousPath
}


