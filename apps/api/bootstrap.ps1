# Windows PowerShell equivalent of bootstrap.sh. Needs PHP 8.3+, Composer 2, network access to packagist.org.
# Run from anywhere:  powershell -ExecutionPolicy Bypass -File .\apps\api\bootstrap.ps1
$ErrorActionPreference = "Stop"
$Here = Split-Path -Parent $MyInvocation.MyCommand.Path
$Tmp = Join-Path ([System.IO.Path]::GetTempPath()) ("nexora-" + [guid]::NewGuid())
New-Item -ItemType Directory -Path $Tmp | Out-Null

composer create-project "laravel/laravel:^12.0" "$Tmp\app" --no-interaction
if ($LASTEXITCODE -ne 0) { throw "composer create-project failed" }
Push-Location "$Tmp\app"
composer require laravel/sanctum --no-interaction
if ($LASTEXITCODE -ne 0) { Pop-Location; throw "composer require sanctum failed" }
Pop-Location

# /XC /XN /XO = never overwrite files that already exist, so NEXORA's files win over the skeleton's.
robocopy "$Tmp\app" $Here /E /XC /XN /XO /NFL /NDL /NJH /NJS /NP | Out-Null
if ($LASTEXITCODE -ge 8) { throw "robocopy failed (exit $LASTEXITCODE)" }
Remove-Item -Recurse -Force $Tmp

# dotenv keeps the FIRST definition of a key, so replace existing (even commented-out) keys instead of appending.
$envFile = Join-Path $Here ".env"
$text = [System.IO.File]::ReadAllText($envFile)
foreach ($line in Get-Content (Join-Path $Here ".env.nexora.example")) {
  if ($line -match '^\s*$' -or $line -match '^\s*#') { continue }
  $key, $val = $line -split '=', 2
  $pattern = "(?m)^[#\s]*" + [regex]::Escape($key) + "=.*$"
  if ($text -match $pattern) { $text = [regex]::Replace($text, $pattern, { param($m) "$key=$val" }, 1) }
  else { $text = $text.TrimEnd() + "`n$key=$val`n" }
}
[System.IO.File]::WriteAllText($envFile, $text)

Write-Host ""
Write-Host "Done. Next: create the Postgres DB/user, set DB_PASSWORD and DISCORD_* in apps\api\.env, then:"
Write-Host "  cd apps\api; php artisan migrate; php artisan test; php artisan serve"
