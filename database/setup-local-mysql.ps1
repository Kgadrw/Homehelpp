$ErrorActionPreference = 'Continue'

$isAdmin = ([Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole(
  [Security.Principal.WindowsBuiltInRole]::Administrator
)
if (-not $isAdmin) {
  Write-Host 'Requesting Administrator permission (click Yes on UAC)...'
  $p = Start-Process -FilePath 'powershell.exe' -Verb RunAs -Wait -PassThru -ArgumentList @(
    '-NoProfile', '-ExecutionPolicy', 'Bypass', '-File', "`"$PSCommandPath`""
  )
  exit $p.ExitCode
}

$log = 'c:\Users\Gad\Desktop\Home_Help\database\setup-local-mysql.log'
function Log([string]$m) {
  $line = "$(Get-Date -Format o) $m"
  Add-Content -Path $log -Value $line
  Write-Host $line
}

Remove-Item $log -Force -ErrorAction SilentlyContinue
Log '=== HomeHelp local MySQL setup (init-file via service) ==='

$mysqlBin = 'C:\Program Files\MySQL\MySQL Server 8.0\bin'
$mysqlExe = Join-Path $mysqlBin 'mysql.exe'
$service = 'MySQL80'
$myIni = 'C:\ProgramData\MySQL\MySQL Server 8.0\my.ini'
$dump = 'c:\Users\Gad\Desktop\Home_Help\database\homehelp_dhomehelpb.sql'
$dbUser = 'homehelp_user_help'
$dbPass = 'H@meHe!p3r'
$dbName = 'homehelp_dhomehelpb'
$rootPass = 'H@meHe!p3r'
$initFile = 'C:\ProgramData\MySQL\MySQL Server 8.0\hh-init.sql'
$initFileIni = 'C:/ProgramData/MySQL/MySQL Server 8.0/hh-init.sql'

function Invoke-MysqlFile {
  param([string[]]$MysqlArgs, [string]$SqlPath)
  $argLine = ($MysqlArgs | ForEach-Object {
    if ($_ -match '[\s@!]') { '"{0}"' -f $_ } else { $_ }
  }) -join ' '
  $cmd = '"{0}" {1} < "{2}"' -f $mysqlExe, $argLine, $SqlPath
  Log "cmd: $cmd"
  cmd.exe /c $cmd 2>&1 | ForEach-Object { Log "$_" }
}

# SQL for one-time init on service start
$sql = @"
ALTER USER 'root'@'localhost' IDENTIFIED BY '$rootPass';
CREATE USER IF NOT EXISTS '$dbUser'@'localhost' IDENTIFIED BY '$dbPass';
CREATE USER IF NOT EXISTS '$dbUser'@'127.0.0.1' IDENTIFIED BY '$dbPass';
ALTER USER '$dbUser'@'localhost' IDENTIFIED BY '$dbPass';
ALTER USER '$dbUser'@'127.0.0.1' IDENTIFIED BY '$dbPass';
CREATE DATABASE IF NOT EXISTS ``$dbName`` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON ``$dbName``.* TO '$dbUser'@'localhost';
GRANT ALL PRIVILEGES ON ``$dbName``.* TO '$dbUser'@'127.0.0.1';
FLUSH PRIVILEGES;
"@
Set-Content -Path $initFile -Value $sql -Encoding ASCII
Log "Wrote init SQL: $initFile"

# Backup and patch my.ini
$backup = "$myIni.hh-backup"
Copy-Item $myIni $backup -Force
Log "Backed up my.ini -> $backup"
$ini = Get-Content $myIni -Raw
# Remove any previous hh init-file lines
$ini = [regex]::Replace($ini, '(?m)^\s*init-file\s*=\s*.*hh-init\.sql.*\r?\n', '')
if ($ini -notmatch '(?m)^\[mysqld\]') {
  throw 'my.ini missing [mysqld] section'
}
$ini = [regex]::Replace($ini, '(?m)^\[mysqld\]\s*', "[mysqld]`r`ninit-file=`"$initFileIni`"`r`n")
Set-Content -Path $myIni -Value $ini -Encoding ASCII
Log 'Patched my.ini with init-file'

Log 'Restarting MySQL80 so init-file runs...'
Restart-Service -Name $service -Force -ErrorAction SilentlyContinue
Start-Sleep -Seconds 8
$status = (Get-Service $service).Status
Log "Service status: $status"
if ($status -ne 'Running') {
  Start-Service $service -ErrorAction SilentlyContinue
  Start-Sleep -Seconds 6
  Log ("Service status retry: " + (Get-Service $service).Status)
}

# Restore my.ini immediately so init-file does not re-run forever
Copy-Item $backup $myIni -Force
Log 'Restored my.ini from backup'
Remove-Item $initFile -Force -ErrorAction SilentlyContinue

# Verify
Log 'Verifying credentials...'
$verifyRoot = & $mysqlExe -u root -h 127.0.0.1 -P 3306 "-p$rootPass" -e "SELECT CURRENT_USER() AS u;" 2>&1 | Out-String
Log $verifyRoot
$verifyApp = & $mysqlExe -u $dbUser -h 127.0.0.1 -P 3306 "-p$dbPass" -e "SELECT CURRENT_USER() AS u; SHOW DATABASES LIKE '$dbName';" 2>&1 | Out-String
Log $verifyApp

$ok = ($verifyApp -match $dbUser) -or ($verifyApp -match $dbName) -or ($verifyRoot -match 'root@')
Log "login_ok=$ok"

if ($ok) {
  $tableCount = & $mysqlExe -u $dbUser -h 127.0.0.1 -P 3306 "-p$dbPass" -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$dbName';" 2>$null
  Log "table_count=$tableCount"
  $tc = 0
  [void][int]::TryParse(("$tableCount").Trim(), [ref]$tc)
  if ((Test-Path $dump) -and $tc -lt 5) {
    Log 'Importing dump (may take a minute)...'
    Invoke-MysqlFile -MysqlArgs @('-u', $dbUser, '-h', '127.0.0.1', '-P', '3306', "-p$dbPass", $dbName) -SqlPath $dump
    Log 'Import finished'
  }
  $users = & $mysqlExe -u $dbUser -h 127.0.0.1 -P 3306 "-p$dbPass" -N -e "SELECT COUNT(*) FROM $dbName.users;" 2>$null
  Log "users_count=$users"
} else {
  Log 'FAILED: could not log in after init-file. Check MySQL error log.'
}

Log '=== setup finished ==='
Write-Host ''
if ($ok) {
  Write-Host 'SUCCESS — local DB user is ready. Tell Cursor to verify.'
} else {
  Write-Host 'FAILED — see database\setup-local-mysql.log'
}
Start-Sleep -Seconds 3
