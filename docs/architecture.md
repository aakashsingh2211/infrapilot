# Architecture

```
                ┌───────────── Browser (UI, dark/light, CSP-strict JS) ─────────────┐
                │                                                                    │
 Agents ──HTTPS─►  public/index.php ─► App::handle ─► Router ─► Controllers ─► Views  │
 (bash / PS1)   │                        │ auth, RBAC, CSRF, rate limits            │
 API clients ───┘                        ▼                                           │
                               Services / Monitoring / Alerts ──► MySQL / MariaDB ◄──┘
                                          ▲
 cron / systemd / Docker ─► bin/monitor.php (CheckRunner → AlertEngine → Notifier → SMTP / Telegram)
```

## Layout

| Path | Contents |
|---|---|
| `public/` | Web root: front controller, `.htaccess`, CSS/JS/SVG assets |
| `src/Core/` | Config, Database (PDO), Router, Request/Response, Session, CSRF, Auth, RateLimiter, Audit, Crypto, Settings, Validator, View |
| `src/Controllers/` | Web and API controllers |
| `src/Monitoring/` | `CheckRunner`, check implementations (`Checks/Ping|Tcp|Http|Dns|Snmp`), `DeviceStatus`, `Thresholds` |
| `src/Alerts/AlertEngine.php` | Raise, de-duplicate (by key), resolve, acknowledge, escalate |
| `src/Notify/` | `Notifier` (rules), `Mailer` (SMTP client), `Telegram` |
| `src/Services/` | Agent ingestion, reports, maintenance/retention, backup, installer |
| `views/` | Plain-PHP templates |
| `bin/` | CLI: monitor, install, migrate, backup/restore, report, seed-demo, discover, user tools |
| `database/migrations/` | Ordered SQL migrations (tracked in `schema_migrations`) |
| `agents/` | Linux and Windows agents |
| `deploy/`, `docker/` | Web server, systemd, cron and container configuration |
| `tests/` | PHPUnit unit and integration tests |

## Design decisions

- **Zero runtime dependencies.** Easy to audit, easy to install on locked-down servers, no supply-chain surprises. Charts are a small SVG renderer in `app.js`.
- **Pull checks + push agents.** The server probes reachability (ping/TCP/HTTP/DNS/SNMP); agents push host metrics so no inbound ports are needed on monitored servers.
- **De-duplicated alerts.** Each condition has a stable key (`check:12`, `cpu:4`, `disk:4:<hash>`, `agent:4`, `backup:7`). A persisting problem is one alert; it is resolved automatically when the condition clears.
- **Failure threshold.** A check must fail N consecutive times (default 2) before alerting, to avoid noise from a single lost packet.
- **UTC everywhere** in storage; converted to the organisation timezone only for display.
- **Device status** = paused if monitoring is off; down if ping fails or every signal fails; warning if anything is failing/degraded or an alert is open; up otherwise.

## Data model (main tables)

`devices` → `checks` → `check_results`; `devices` → `agents`, `metrics`, `device_disks`, `device_facts`, `backup_jobs`;
`alerts` (with `dedupe_key`); `notification_rules`, `notification_log`; `users`, `api_tokens`, `password_resets`,
`login_history`, `audit_logs`; `settings`; `rate_limits`; `schema_migrations`.
