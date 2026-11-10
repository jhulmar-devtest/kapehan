$ErrorActionPreference = 'Stop'

$projectRoot = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$workerPath = Join-Path $PSScriptRoot 'process_expired_inventory.php'
$phpCommand = Get-Command php.exe -ErrorAction SilentlyContinue

if (-not $phpCommand) {
  throw 'PHP was not found in PATH. Start Laragon or add its PHP folder to PATH, then run this script again.'
}

$taskName = 'Kapehan POS Expired Inventory Cleanup'
$action = New-ScheduledTaskAction -Execute $phpCommand.Source -Argument ('"{0}"' -f $workerPath) -WorkingDirectory $projectRoot
$trigger = New-ScheduledTaskTrigger -Daily -At '12:05AM'
$settings = New-ScheduledTaskSettingsSet -StartWhenAvailable -ExecutionTimeLimit (New-TimeSpan -Minutes 10) -MultipleInstances IgnoreNew
$principal = New-ScheduledTaskPrincipal -UserId ([System.Security.Principal.WindowsIdentity]::GetCurrent().Name) -LogonType Interactive -RunLevel Limited

Register-ScheduledTask -TaskName $taskName -Action $action -Trigger $trigger -Settings $settings -Principal $principal -Description 'Records expired inventory batches as waste and deducts their remaining stock.' -Force | Out-Null
Write-Output "Installed '$taskName' to run daily at 12:05 AM and catch up after a missed run."
Write-Output "Worker: $workerPath"
