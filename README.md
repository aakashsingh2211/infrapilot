<p align="center">
  <img src="public/assets/favicon.svg" width="72" alt="InfraPilot logo">
</p>

<h1 align="center">InfraPilot</h1>
<p align="center"><strong>Your Infrastructure. One Dashboard. Complete Visibility.</strong></p>

<p align="center">
  <a href="https://github.com/aakashsingh2211/infrapilot/actions/workflows/ci.yml"><img src="https://github.com/aakashsingh2211/infrapilot/actions/workflows/ci.yml/badge.svg" alt="CI"></a>
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-MIT-green.svg" alt="MIT License"></a>
  <img src="https://img.shields.io/badge/PHP-8.2%2B-777bb4.svg" alt="PHP 8.2+">
  <img src="https://img.shields.io/badge/MySQL-8%20%7C%20MariaDB%2010.6%2B-00758f.svg" alt="MySQL 8 / MariaDB">
</p>

InfraPilot is an open-source, **self-hosted IT infrastructure monitoring platform** built with plain PHP and MySQL.
It gives IT administrators, small and medium businesses, MSPs and consultants one web dashboard to watch servers,
network gear, storage, websites and backups — and get alerted when something breaks.

No cloud account, no paid licence, no agent you can't read. It runs on any LAMP/LEMP server or with one `docker compose up`.

![InfraPilot dashboard](screenshots/dashboard.png)

> Screenshots use **synthetic demo data** (`php bin/seed-demo.php`). All names, IPs (RFC 5737 ranges) and domains (`example.com`) are fictional.

## Features

| Area | What you get |
|---|---|
| **Dashboard** | Fleet health, online/offline counts, critical alerts, 24 h availability & response-time charts, fleet CPU/RAM/disk, problem devices, recent incidents, fullest volumes. Auto-refreshes. |
| **Devices** | Add/edit/delete, type, hostname/IP, location, department, OS, group, tags, notes, search & filters, CSV bulk import/export, maintenance pause. CLI ping-sweep discovery. |
| **Network monitoring** | ICMP ping (packet loss + RTT), TCP ports, HTTP/HTTPS (status range, keyword, response time, TLS-certificate expiry), DNS (system resolver or a specific DNS server, expected answers), per-check intervals and timeouts. |
| **Server monitoring** | Lightweight **Linux (bash)** and **Windows (PowerShell)** agents: CPU, RAM, disks, uptime, hostname, OS/kernel, heartbeat — with history charts. |
| **Storage** | Disk capacity/free/utilisation from agents, **NAS volumes via SNMP** (HOST-RESOURCES-MIB, *beta*), warning/critical thresholds, **backup-job status** reporting. |
| **Alerts** | Device offline, high CPU/RAM, low disk, HTTP failure, port closed, DNS failure, agent disconnected, backup failed/overdue, TLS expiry/slow response. Severity, de-duplication, acknowledge/resolve, history. |
| **Notifications** | SMTP email (STARTTLS/SSL/plain, built-in client), optional Telegram, templates, per-rule severity, recovery notices, **escalation** after N minutes un-acknowledged. |
| **Users & security** | Administrator / IT Operator / Read-only roles, login history, audit log, lockout, password reset, personal API tokens. |
| **Reports** | Daily summary (also emailed), weekly availability, device uptime, critical incidents, disk utilisation — on screen, CSV or printable/PDF. |
| **API** | REST API v1 (token auth, rate limited) for status, devices, alerts and agent ingestion. |
| **Operations** | Setup wizard (self-locking), CLI installer, migrations, backup/restore, data retention, Docker Compose, Apache & Nginx configs, dark/light theme, responsive UI. |

## Quick start (Docker)

```bash
git clone https://github.com/aakashsingh2211/infrapilot.git
cd infrapilot
cp .env.example .env          # set DB_PASS and DB_ROOT_PASS to long random values
docker compose up -d
```

Open **http://localhost:8080** and complete the setup wizard (it creates your administrator and then locks itself).
The `scheduler` container runs the monitoring engine every 30 seconds. Want to explore first?

```bash
docker compose exec app php bin/seed-demo.php   # loads synthetic demo data
```

## Manual install (PHP + MySQL)

Requirements: PHP 8.2+ with `pdo_mysql openssl mbstring curl zlib` (optional `snmp`), MySQL 8 / MariaDB 10.6+, Apache or Nginx, and `ping`.

```bash
git clone https://github.com/aakashsingh2211/infrapilot.git /var/www/infrapilot
cd /var/www/infrapilot && chown -R www-data:www-data storage && chown www-data .
mysql -u root -p -e "CREATE DATABASE infrapilot CHARACTER SET utf8mb4; CREATE USER 'infrapilot'@'localhost' IDENTIFIED BY 'a-long-random-password'; GRANT ALL ON infrapilot.* TO 'infrapilot'@'localhost';"
```

Point your web server's document root at **`/var/www/infrapilot/public`** ([Apache](deploy/apache-vhost.conf) · [Nginx](deploy/nginx.conf)), open the site, run the wizard, then schedule the engine:

```bash
cp deploy/crontab.example /etc/cron.d/infrapilot      # or: deploy/infrapilot-monitor.service (systemd)
```

Full guides: **[Installation](docs/installation.md)** (Linux, Windows, Apache, Nginx, Docker) · [Configuration](docs/configuration.md) · [Agents](docs/agents.md) · [API](docs/api.md) · [Security](docs/security.md) · [Troubleshooting](docs/troubleshooting.md) · [Upgrade, backup & uninstall](docs/operations.md) · [Architecture](docs/architecture.md)

## Install an agent

Open a device → **Monitoring agent → Generate agent token**, then on the server:

```bash
# Linux (root)
curl -fsSL -o /usr/local/bin/infrapilot-agent.sh https://YOUR-SERVER/agents/linux   # sign in first, or copy agents/linux from this repo
chmod 700 /usr/local/bin/infrapilot-agent.sh
/usr/local/bin/infrapilot-agent.sh install --server https://YOUR-SERVER --token ipa_xxxxx
```

```powershell
# Windows (elevated PowerShell)
.\InfraPilot-Agent.ps1 -Install -Server "https://YOUR-SERVER" -Token "ipa_xxxxx"
```

Report backup results from any backup script: `infrapilot-agent.sh backup --job "Nightly" --status success`.

## Screenshots

| | |
|---|---|
| ![Devices](screenshots/devices.png) | ![Device detail](screenshots/device-detail.png) |
| ![Alerts](screenshots/alerts.png) | ![Availability report](screenshots/report-availability.png) |
| ![Light theme](screenshots/dashboard-light.png) | ![Mobile](screenshots/mobile-dashboard.png) |

## Project status — honest notes

InfraPilot **1.0.0** is a first public release. What has been tested and what has not is listed in
[docs/testing.md](docs/testing.md). In short:

- ✅ Web UI, installer, auth/RBAC, ping/TCP/HTTP/DNS checks, alerting, escalation, SMTP email, reports, API, Linux agent, backup/restore and the Docker stack are covered by automated tests and/or manual end-to-end runs.
- 🧪 **SNMP** checks are **beta** (parsing is unit-tested; not yet verified against physical NAS devices).
- 🧪 **Telegram** delivery is implemented but has not been verified against the live Telegram API.
- 🧪 The **Windows agent** payload, reporting and backup paths were tested in PowerShell 7 with simulated Windows data; the `-Install` scheduled-task step has not yet been run on a real Windows Server — reports welcome.
- 📋 Planned: web-based discovery, Slack/Teams webhooks, maintenance windows, SNMP interface traffic, multi-tenant MSP mode. See the [roadmap](docs/roadmap.md).

## Contributing

Contributions are very welcome — see [CONTRIBUTING.md](CONTRIBUTING.md) and issues labelled
[`good first issue`](https://github.com/aakashsingh2211/infrapilot/labels/good%20first%20issue). Please report security issues privately as described in [SECURITY.md](SECURITY.md).

## License

[MIT](LICENSE). InfraPilot has **no runtime third-party dependencies**; dev tools (PHPUnit, PHPStan) are BSD-3/MIT licensed. See [docs/dependencies.md](docs/dependencies.md).
