[CmdletBinding(PositionalBinding = $false)]
param(
    [switch]$CheckOnly,
    [switch]$RunTests,
    [ValidateRange(1, 65535)][int]$Port = 8010,
    [Parameter(Position = 0, ValueFromRemainingArguments)][string[]]$Setup
)

$ErrorActionPreference = 'Stop'
$php = Get-Command php -CommandType Application -ErrorAction SilentlyContinue
if (!$php) {
    $env:Path += ';' + [Environment]::GetEnvironmentVariable('Path', 'User')
    $php = Get-Command php -CommandType Application
}
$extensionDirectory = Join-Path (Split-Path $php.Source) 'ext'
$flags = @('-d', 'upload_max_filesize=25M', '-d', 'post_max_size=32M')
$modules = & $php.Source -m
foreach ($extension in @('pdo_mysql', 'mbstring', 'fileinfo', 'curl')) {
    if ($modules -notcontains $extension) {
        $flags += @('-d', ('extension=' + (Join-Path $extensionDirectory "php_$extension.dll")))
    }
}

function Invoke-Php {
    & $php.Source @flags @args
    if ($LASTEXITCODE -ne 0) { throw 'PHP command failed.' }
}

Push-Location -LiteralPath $PSScriptRoot
try {
    Invoke-Php database/check-local.php
    if ($Setup) {
        Invoke-Php database/setup.php @Setup
        return
    }
    if ($CheckOnly) {
        Invoke-Php database/check-local.php database
        return
    }
    if ($RunTests) {
        python tests/smoke.py "http://127.0.0.1:$Port"
        if ($LASTEXITCODE -ne 0) { throw 'Smoke tests failed.' }
        return
    }
    Write-Host "Storefront  http://127.0.0.1:$Port/"
    Write-Host "Admin       http://127.0.0.1:$Port/admin/login"
    Invoke-Php -S "127.0.0.1:$Port" -t public public/index.php
} finally {
    Pop-Location
}
