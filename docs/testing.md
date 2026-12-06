# Testing & verification status

## Automated

```bash
composer install
vendor/bin/phpunit                 # unit + integration (integration needs a test database)
vendor/bin/phpstan analyse         # level 5
shellcheck agents/linux/infrapilot-agent.sh
```

Integration tests use the database configured by `TEST_DB_*` in `phpunit.xml.dist` (default `infrapilot_test` on
127.0.0.1) and are skipped if it is unreachable. CI runs them against a MariaDB service container.

| Suite | Covers |
|---|---|
| Unit | `.env` parsing/writing, validation (incl. shell-injection hostnames), ping output parsing (Linux & Windows), HTTP status ranges & scheme restrictions, TLS-expiry parsing, DNS packet build/parse, SNMP storage parsing, live TCP open/closed, encryption & tamper detection, password policy, HTML escaping, CSV formula neutralisation, SMTP header-injection & dot-stuffing, device-status rules, agent payload validation |
| Integration | Migrations, DB connectivity check, login/lockout/disabled users, roles, rate limiting, encrypted settings, failure threshold → alert → de-dup → recovery, scheduling, agent ingestion & thresholds, token revocation, stale agents, backup failed/overdue, escalation & acknowledgement, retention purge, REST API auth/roles/validation, agent endpoint, CSV import, availability reports, backup/restore round-trip |

## Manual end-to-end verification performed for v1.0.0

- Web installer (validation errors, `.env` 0600, lock, 404 afterwards) against MariaDB 11.
- Every page as admin, operator and viewer; 403 for forbidden routes; 419 without CSRF token; XSS payload rendered escaped; lockout after repeated failures.
- Real ping, TCP and HTTP checks via `bin/monitor.php`; alert raised on a closed port and auto-resolved (with e-mail) when it opened.
- SMTP: test e-mail, alert, escalation, recovery and daily summary delivered to a local Mailpit server.
- Linux agent (`install` config, `test`, `run`, `backup`) against the API; ShellCheck clean.
- Windows agent `-Test`, `-Run`, `-Backup` in PowerShell 7 with simulated CIM data; parsed with the PowerShell parser.
- `docker compose up` from a clean checkout: unattended install, health check, login, device creation and scheduler-executed ICMP check.
- Full test suite and a complete install + page crawl on **MySQL 8.0** as well as MariaDB 11.
- Headless Chromium: no console errors under the strict CSP; dark, light and mobile layouts.

## Not yet verified (help wanted)

- SNMP against physical NAS/switch hardware.
- Telegram delivery against the live Bot API.
- Windows agent `-Install` (scheduled task + ACL) on a real Windows Server.
- Native Windows/IIS hosting of the server.
