# Changelog

All notable changes are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/)
and the project uses [Semantic Versioning](https://semver.org/).

## [Unreleased]

## [1.0.0] - 2026-12-06

First public release.

### Added
- Dashboard with fleet health, availability and response-time charts, CPU/RAM/disk summary, problems, incidents and fullest volumes.
- Device management with groups, tags, locations, departments, maintenance pause, CSV import/export and CLI ping-sweep discovery.
- Checks: ICMP ping, TCP port, HTTP/HTTPS (status, keyword, latency, TLS expiry), DNS (system or specific server, expected answers), SNMP v2c get/storage (beta).
- Linux (bash) and Windows (PowerShell) agents with per-device tokens; backup-job reporting.
- Alert engine with severities, de-duplication, failure threshold, acknowledge/resolve, automatic recovery and escalation.
- Notifications via built-in SMTP client and Telegram (untested against live API), with templates and rules.
- Roles (administrator, operator, read-only), login history, audit log, account lockout, password reset, personal API tokens.
- Reports: daily summary (on screen and e-mail), weekly availability, device uptime, critical incidents, disk utilisation; CSV and print views.
- REST API v1.
- Setup wizard and CLI installer, migrations, backup/restore, data retention.
- Docker Compose deployment, Apache/Nginx/systemd/cron examples.
- Dark/light responsive UI with strict Content-Security-Policy.
- PHPUnit unit and integration tests, PHPStan level 5, GitHub Actions CI.

[Unreleased]: https://github.com/aakashsingh2211/infrapilot/compare/v1.0.0...HEAD
[1.0.0]: https://github.com/aakashsingh2211/infrapilot/releases/tag/v1.0.0
