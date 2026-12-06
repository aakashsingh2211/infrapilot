<#
.SYNOPSIS
    InfraPilot Windows agent — reports CPU, memory, disk, uptime and OS facts
    to an InfraPilot server using a per-device token.

.DESCRIPTION
    Requires Windows PowerShell 5.1 or PowerShell 7+. No modules needed.

    Install (elevated PowerShell):
        .\InfraPilot-Agent.ps1 -Install -Server "https://infrapilot.example.com" -Token "ipa_..."
    Send one report now:
        .\InfraPilot-Agent.ps1 -Run
    Show the payload without sending:
        .\InfraPilot-Agent.ps1 -Test
    Report a backup result (e.g. at the end of a backup script):
        .\InfraPilot-Agent.ps1 -Backup -Job "Nightly VM backup" -Status success -Message "14 VMs" -SizeMB 412000
    Remove:
        .\InfraPilot-Agent.ps1 -Uninstall

    The token is stored in C:\ProgramData\InfraPilot\agent.json, readable only
    by SYSTEM and Administrators. A scheduled task runs the agent every minute as SYSTEM.

.NOTES
    SPDX-License-Identifier: MIT
#>
[CmdletBinding(DefaultParameterSetName = 'Run')]
param(
    [Parameter(ParameterSetName = 'Install', Mandatory)][switch]$Install,
    [Parameter(ParameterSetName = 'Install', Mandatory)][string]$Server,
    [Parameter(ParameterSetName = 'Install', Mandatory)][string]$Token,
    [Parameter(ParameterSetName = 'Install')][ValidateRange(1, 60)][int]$IntervalMinutes = 1,
    [Parameter(ParameterSetName = 'Run')][switch]$Run,
    [Parameter(ParameterSetName = 'Test', Mandatory)][switch]$Test,
    [Parameter(ParameterSetName = 'Uninstall', Mandatory)][switch]$Uninstall,
    [Parameter(ParameterSetName = 'Backup', Mandatory)][switch]$Backup,
    [Parameter(ParameterSetName = 'Backup', Mandatory)][string]$Job,
    [Parameter(ParameterSetName = 'Backup', Mandatory)][ValidateSet('success', 'warning', 'failed')][string]$Status,
    [Parameter(ParameterSetName = 'Backup')][string]$Message = '',
    [Parameter(ParameterSetName = 'Backup')][double]$SizeMB = -1,
    [Parameter(ParameterSetName = 'Backup')][int]$EveryHours = 24
)

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'
$AgentVersion = '1.0.0'
$BaseDir = Join-Path $env:ProgramData 'InfraPilot'
$ConfigPath = Join-Path $BaseDir 'agent.json'
$InstalledScript = Join-Path $BaseDir 'InfraPilot-Agent.ps1'
$TaskName = 'InfraPilot Agent'

function Test-Admin {
    $id = [Security.Principal.WindowsIdentity]::GetCurrent()
    (New-Object Security.Principal.WindowsPrincipal($id)).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)
}

function Get-AgentConfig {
    if (-not (Test-Path $ConfigPath)) { throw "Config $ConfigPath not found. Run with -Install first." }
    Get-Content -Raw -Path $ConfigPath | ConvertFrom-Json
}

function Get-Payload {
    $os = Get-CimInstance -ClassName Win32_OperatingSystem
    $cs = Get-CimInstance -ClassName Win32_ComputerSystem
    $cpuSamples = @(Get-CimInstance -ClassName Win32_Processor | ForEach-Object { $_.LoadPercentage } | Where-Object { $null -ne $_ })
    $cpu = if ($cpuSamples.Count -gt 0) { [math]::Round(($cpuSamples | Measure-Object -Average).Average, 2) } else { 0 }
    $totalKB = [double]$os.TotalVisibleMemorySize
    $freeKB = [double]$os.FreePhysicalMemory
    $mem = if ($totalKB -gt 0) { [math]::Round((($totalKB - $freeKB) / $totalKB) * 100, 2) } else { 0 }
    $uptime = [int64]((Get-Date) - $os.LastBootUpTime).TotalSeconds
    $disks = @(Get-CimInstance -ClassName Win32_LogicalDisk -Filter 'DriveType=3' | Where-Object { $_.Size -gt 0 } | ForEach-Object {
        $label = if ($_.VolumeName) { "$($_.DeviceID) ($($_.VolumeName))" } else { $_.DeviceID }
        [ordered]@{
            mount    = $label
            total_gb = [math]::Round($_.Size / 1GB, 2)
            used_gb  = [math]::Round(($_.Size - $_.FreeSpace) / 1GB, 2)
        }
    })
    $fqdn = if ($cs.PartOfDomain) { "$($env:COMPUTERNAME).$($cs.Domain)".ToLower() } else { $env:COMPUTERNAME }
    [ordered]@{
        agent_version  = $AgentVersion
        platform       = 'windows'
        hostname       = $fqdn
        os_name        = $os.Caption.Trim()
        kernel         = $os.Version
        cpu_cores      = [int]$cs.NumberOfLogicalProcessors
        cpu_percent    = $cpu
        mem_percent    = $mem
        mem_total_mb   = [int]($totalKB / 1024)
        uptime_seconds = $uptime
        disks          = $disks
    }
}

function Send-Report([string]$Path, $Body) {
    $cfg = Get-AgentConfig
    [Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12 -bor [Net.ServicePointManager]::SecurityProtocol
    $json = $Body | ConvertTo-Json -Depth 5 -Compress
    $uri = $cfg.Server.TrimEnd('/') + $Path
    Invoke-RestMethod -Method Post -Uri $uri -Body ([Text.Encoding]::UTF8.GetBytes($json)) -ContentType 'application/json' `
        -Headers @{ Authorization = "Bearer $($cfg.Token)" } -TimeoutSec 20 -UseBasicParsing | Out-Null
}

switch ($PSCmdlet.ParameterSetName) {
    'Install' {
        if (-not (Test-Admin)) { throw 'Run -Install from an elevated (Administrator) PowerShell.' }
        if ($Server -notmatch '^https?://') { throw '-Server must be a URL such as https://infrapilot.example.com' }
        if ($Token -notmatch '^ipa_[A-Za-z0-9_-]{20,}$') { throw '-Token looks invalid (expected ipa_...)' }
        if ($Server -like 'http://*') { Write-Warning 'Using plain HTTP — the token is sent unencrypted. Use HTTPS in production.' }

        New-Item -ItemType Directory -Force -Path $BaseDir | Out-Null
        # Restrict the folder to SYSTEM and Administrators.
        $acl = New-Object Security.AccessControl.DirectorySecurity
        $acl.SetAccessRuleProtection($true, $false)
        foreach ($sid in 'S-1-5-18', 'S-1-5-32-544') {
            $acct = (New-Object Security.Principal.SecurityIdentifier($sid))
            $acl.AddAccessRule((New-Object Security.AccessControl.FileSystemAccessRule($acct, 'FullControl', 'ContainerInherit,ObjectInherit', 'None', 'Allow')))
        }
        Set-Acl -Path $BaseDir -AclObject $acl

        [ordered]@{ Server = $Server; Token = $Token } | ConvertTo-Json | Set-Content -Path $ConfigPath -Encoding UTF8
        Copy-Item -Path $PSCommandPath -Destination $InstalledScript -Force

        $action = New-ScheduledTaskAction -Execute 'powershell.exe' -Argument "-NoProfile -NonInteractive -ExecutionPolicy Bypass -File `"$InstalledScript`" -Run"
        $trigger = New-ScheduledTaskTrigger -Once -At (Get-Date).AddMinutes(1) -RepetitionInterval (New-TimeSpan -Minutes $IntervalMinutes)
        $principal = New-ScheduledTaskPrincipal -UserId 'SYSTEM' -LogonType ServiceAccount -RunLevel Highest
        $settings = New-ScheduledTaskSettingsSet -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -ExecutionTimeLimit (New-TimeSpan -Minutes 2) -MultipleInstances IgnoreNew
        Register-ScheduledTask -TaskName $TaskName -Action $action -Trigger $trigger -Principal $principal -Settings $settings -Force | Out-Null

        Send-Report '/api/v1/agent/report' (Get-Payload)
        Write-Host "InfraPilot agent installed. Scheduled task '$TaskName' runs every $IntervalMinutes minute(s). First report sent."
    }
    'Run' { Send-Report '/api/v1/agent/report' (Get-Payload) }
    'Test' { Get-Payload | ConvertTo-Json -Depth 5 }
    'Backup' {
        $body = [ordered]@{ job = $Job; status = $Status; message = $Message; expected_every_hours = $EveryHours }
        if ($SizeMB -ge 0) { $body.size_mb = $SizeMB }
        Send-Report '/api/v1/agent/backup' $body
        Write-Host 'Backup result reported.'
    }
    'Uninstall' {
        if (-not (Test-Admin)) { throw 'Run -Uninstall from an elevated (Administrator) PowerShell.' }
        Unregister-ScheduledTask -TaskName $TaskName -Confirm:$false -ErrorAction SilentlyContinue
        Remove-Item -Recurse -Force -Path $BaseDir -ErrorAction SilentlyContinue
        Write-Host 'InfraPilot agent removed. Revoke its token in the InfraPilot UI.'
    }
}
