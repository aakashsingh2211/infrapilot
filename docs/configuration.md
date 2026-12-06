# Configuration

InfraPilot has two layers of configuration.

## 1. Environment (`.env` or real environment variables)

Real environment variables win over `.env`. `.env` lives in the project root, **outside** the web root, and is
written with permissions `0600` by the installer. See [`.env.example`](../.env.example).

| Variable | Default | Purpose |
|---|---|---|
| `APP_URL` | — | Public URL; used in reset-password links and agent commands |
| `APP_KEY` | — | 64 hex chars; encrypts SMTP password and Telegram token (AES-256-GCM). **Back it up** — without it those secrets cannot be decrypted. |
| `APP_DEBUG` | `false` | Show exception messages in the browser. Never enable in production. |
| `APP_BASE_PATH` | empty | Serve from a sub-path such as `/infrapilot` |
| `TRUST_PROXY` | `false` | Trust `X-Forwarded-For` / `X-Forwarded-Proto` (only behind your own reverse proxy) |
| `DB_HOST` `DB_PORT` `DB_NAME` `DB_USER` `DB_PASS` | — | Database connection |
| `BACKUP_DIR` | `storage/backups` | Where `bin/backup.php` writes files |

## 2. Application settings (Settings page, administrators only)

| Tab | Settings |
|---|---|
| General | Organisation name, timezone (all data is stored in UTC and displayed in this zone) |
| Monitoring | Default check interval, consecutive failures before alerting (default 2), agent offline threshold, slow-HTTP threshold |
| Thresholds | CPU / memory / disk warning and critical percentages |
| Email & Telegram | SMTP host/port/encryption/credentials/from, Telegram bot token, subject/body templates, daily summary recipients, **Send test email** |
| Notification rules | Channel, recipients, minimum severity, notify on resolve, escalation delay and recipients; delivery log |
| API | Enable/disable the REST API, per-token rate limit |
| Data & backups | Retention for raw samples and resolved alerts, backups to keep, purge now, backup file list |

### Notification templates

Placeholders: `{event}` (ALERT / RESOLVED / ESCALATED), `{title}`, `{severity}`, `{device}`, `{message}`, `{time}`, `{org}`, `{type}`.

### Check types

| Type | Target | Options |
|---|---|---|
| Ping | hostname/IP | packets (3), loss warning % (20) |
| TCP | hostname/IP + port | — |
| HTTP | full `http(s)://` URL | expected status (`200-399`, `200`), keyword, skip TLS verification; warns on slow responses and certificates expiring within 14 days |
| DNS | hostname to resolve | record type A/AAAA, specific DNS server IP, expected IP(s) |
| SNMP (beta) | hostname/IP | v2c community, mode **get** (an OID, default sysUpTime) or **storage** (walks hrStorageTable to collect volume usage) |

### CSV import format

```csv
name,hostname,ip_address,device_type,location,department,os,device_group,tags,checks
FS-01,fs01.corp.example.com,192.0.2.20,server,HQ,IT,Windows Server 2022,Core,"production, smb",ping;tcp:445
Intranet,intranet.example.com,,website,HQ,HR,,Web,,http:https://intranet.example.com;dns:intranet.example.com
```

`device_type` values: `server virtual_machine workstation switch router firewall access_point nas printer ups camera website other`.
