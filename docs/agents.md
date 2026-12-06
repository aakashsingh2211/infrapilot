# Monitoring agents

Agents are small, readable scripts that report system metrics to InfraPilot every minute over HTTPS.
Each device gets its **own token** (`ipa_…`). Only a SHA-256 hash of the token is stored on the server; the
plain token is shown once. Regenerating a token revokes the old one.

## What is collected

CPU %, memory % and total RAM, uptime, hostname, OS name, kernel/build, CPU cores, and every local fixed disk
(mount/drive, size, used). Nothing else — no process lists, no user data.

## Linux (`agents/linux/infrapilot-agent.sh`)

Needs `bash`, `curl`, `df` and `/proc` (any modern distribution).

```bash
sudo install -m 0700 infrapilot-agent.sh /usr/local/bin/infrapilot-agent.sh
sudo /usr/local/bin/infrapilot-agent.sh install --server https://infrapilot.example.com --token ipa_xxxxxxxx [--interval 60]
```

`install` writes `/etc/infrapilot-agent.conf` (mode 600) and a hardened systemd timer (or a cron job on systems
without systemd), then sends a first report.

| Command | Purpose |
|---|---|
| `infrapilot-agent.sh run` | Send one report |
| `infrapilot-agent.sh test` | Print the JSON payload without sending |
| `infrapilot-agent.sh backup --job NAME --status success\|warning\|failed [--message TXT] [--size-mb N] [--every-hours 24]` | Report a backup result |
| `infrapilot-agent.sh uninstall` | Remove timer, config and script |

## Windows (`agents/windows/InfraPilot-Agent.ps1`)

Windows PowerShell 5.1 or PowerShell 7. Run from an **elevated** prompt:

```powershell
Set-ExecutionPolicy -Scope Process Bypass
.\InfraPilot-Agent.ps1 -Install -Server "https://infrapilot.example.com" -Token "ipa_xxxxxxxx"
```

This copies the script to `C:\ProgramData\InfraPilot\` (ACL: SYSTEM + Administrators only), saves the config there
and registers the scheduled task **InfraPilot Agent** (every minute, as SYSTEM).

| Command | Purpose |
|---|---|
| `-Run` | Send one report |
| `-Test` | Print the payload |
| `-Backup -Job NAME -Status success\|warning\|failed [-Message TXT] [-SizeMB N] [-EveryHours 24]` | Report a backup result, e.g. at the end of a Windows Server Backup or Veeam post-job script |
| `-Uninstall` | Remove task and files |

## Backup monitoring

Any backup tool that can run a script afterwards can report to InfraPilot. A failed result raises a critical
alert; `warning` raises a warning; success resolves it. If no result arrives within `every-hours + 1` hours an
"overdue" warning is raised.

## Writing your own agent

POST JSON to `/api/v1/agent/report` with `Authorization: Bearer ipa_…` — see [api.md](api.md#agent-endpoints).
