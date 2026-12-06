# Troubleshooting

| Symptom | Fix |
|---|---|
| Every page redirects to `/install` | `storage/installed.lock` is missing. Finish the wizard, or restore the lock if you already installed. |
| Wizard: “.env can be written” fails | The web-server user needs write access to the project root once (`chown www-data /var/www/infrapilot`), or create `.env` yourself from `.env.example`. |
| Wizard: database connection failed | Check host/port/user/password; for MySQL on the same host use `127.0.0.1`. The user needs `ALL` on the schema. |
| 404 on every page except `/` | URL rewriting is off. Apache: `a2enmod rewrite` and `AllowOverride All`. Nginx: `try_files $uri /index.php$is_args$args;`. |
| API/agent always returns 401 behind Apache | The `Authorization` header is stripped. Use the shipped `public/.htaccess` (it forwards it) or `CGIPassAuth On`. |
| Checks never run / “last checked never” | The scheduler isn't running. Run `php bin/monitor.php` by hand and look at the output; check cron (`/etc/cron.d/infrapilot`) or `systemctl status infrapilot-monitor`. In Docker: `docker compose logs scheduler`. |
| Ping checks say “ping binary not found” | Install `iputils-ping`. On hardened systems the scheduler user may need `CAP_NET_RAW` (the systemd unit grants it). |
| All pings fail in a container | The container needs `NET_RAW` (enabled by default in Docker; check your runtime's security profile). |
| HTTPS check fails with certificate errors on an internal site | Install your internal CA on the InfraPilot host, or tick “Skip TLS certificate verification” for that check. |
| SNMP check: “SNMP support not installed” | `apt install php8.3-snmp` or `apt install snmp`. The Docker image includes both. |
| No e-mails | Settings → Email → **Send test email** shows the SMTP error. Port 587 = STARTTLS, 465 = SSL. Check the delivery log under Notification rules. |
| “Agent disconnected” alerts | Run `infrapilot-agent.sh run` / `InfraPilot-Agent.ps1 -Run` manually to see the error. Firewalls must allow the agent to reach the server's HTTPS port. |
| Agent gets 429 | Too many reports or failed tokens from that IP; check for duplicate timers/tasks. |
| Times look wrong | Set Settings → General → Timezone. Data is stored in UTC. |
| “Your form expired” (419) | The CSRF token/session expired (2 h idle). Reload the page. |
| Locked out | `php bin/reset-password.php --email=you@example.com` (also clears the lockout). |
| Blank page / 500 | See `storage/logs/php-error.log` and your web server's error log. Temporarily set `APP_DEBUG=true` on a non-production system. |
