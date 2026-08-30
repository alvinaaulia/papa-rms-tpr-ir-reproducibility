$ErrorActionPreference = 'Stop'

$projectRoot = Resolve-Path (Join-Path $PSScriptRoot '..')
$mysqlRoot = 'C:\laragon\bin\mysql\mysql-8.0.30-winx64'
$myIni = Join-Path $mysqlRoot 'my.ini'
$mysqld = Join-Path $mysqlRoot 'bin\mysqld.exe'
$dataDir = 'C:/laragon/data/mysql-papa-dev'
$dataDirWindows = 'C:\laragon\data\mysql-papa-dev'

function Test-LocalPort {
    param([int] $Port)

    $client = New-Object System.Net.Sockets.TcpClient
    try {
        $async = $client.BeginConnect('127.0.0.1', $Port, $null, $null)
        if (-not $async.AsyncWaitHandle.WaitOne(500)) {
            return $false
        }

        $client.EndConnect($async)
        return $true
    } catch {
        return $false
    } finally {
        $client.Close()
    }
}

if (-not (Test-Path -LiteralPath $myIni)) {
    throw "MySQL config tidak ditemukan: $myIni"
}

if (-not (Test-Path -LiteralPath $mysqld)) {
    throw "mysqld.exe tidak ditemukan: $mysqld"
}

if (-not (Test-Path -LiteralPath $dataDirWindows)) {
    throw "Datadir MySQL PAPA tidak ditemukan: $dataDirWindows"
}

$myIniContent = Get-Content -LiteralPath $myIni -Raw
if ($myIniContent -notmatch 'datadir\s*=\s*"?C:/laragon/data/mysql-papa-dev"?') {
    $backup = $myIni + '.bak-papa-' + (Get-Date -Format 'yyyyMMddHHmmss')
    Copy-Item -LiteralPath $myIni -Destination $backup

    if ($myIniContent -match 'datadir\s*=') {
        $myIniContent = $myIniContent -replace 'datadir\s*=\s*"?[^"\r\n]+"?', "datadir=`"$dataDir`""
    } else {
        $myIniContent = $myIniContent.TrimEnd() + "`r`ndatadir=`"$dataDir`"`r`n"
    }

    Set-Content -LiteralPath $myIni -Value $myIniContent -Encoding ASCII
    Write-Host "my.ini diperbaiki. Backup: $backup"
}

if (-not (Test-LocalPort 3306)) {
    Write-Host 'MySQL belum aktif. Menjalankan mysqld Laragon...'
    Start-Process -FilePath $mysqld -ArgumentList @("--defaults-file=$myIni") -WindowStyle Hidden

    for ($i = 0; $i -lt 60; $i++) {
        Start-Sleep -Milliseconds 500
        if (Test-LocalPort 3306) {
            break
        }
    }
}

if (-not (Test-LocalPort 3306)) {
    $errorLog = Join-Path $dataDirWindows "$env:COMPUTERNAME.err"
    if (Test-Path -LiteralPath $errorLog) {
        Get-Content -LiteralPath $errorLog -Tail 80
    }

    throw 'MySQL gagal aktif di 127.0.0.1:3306.'
}

Set-Location $projectRoot

if (Test-Path -LiteralPath (Join-Path $projectRoot 'bootstrap\cache\config.php')) {
    php artisan config:clear
}

Write-Host 'MySQL aktif. Menjalankan Laravel di http://127.0.0.1:8000 ...'
php artisan serve --host=127.0.0.1 --port=8000
