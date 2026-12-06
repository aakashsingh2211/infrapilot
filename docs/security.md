# Security

This page documents how InfraPilot protects itself and your data, and what you must do as an operator.
To report a vulnerability see [SECURITY.md](../SECURITY.md).

## Built-in controls

| Area | Control |
|---|---|
| Passwords | `password_hash()` (bcrypt, auto-rehash), policy: ≥10 chars with a letter and a digit, constant-time checks for unknown users |
| Brute force | Per-IP and per-account rate limits (DB-backed), account lockout for 15 min after 5 failures, all attempts recorded in login history |
| Sessions | Strict mode, HttpOnly, SameSite=Lax, Secure on HTTPS, ID regenerated on login, 2 h idle timeout |
| CSRF | Synchronizer token on every state-changing form, verified with `hash_equals` |
| SQL injection | PDO prepared statements everywhere, native (non-emulated) prepares; dynamic identifiers are whitelisted |
| XSS | Every value rendered through `e()` (`htmlspecialchars`, ENT_QUOTES); strict **Content-Security-Policy** (`script-src 'self'`, no inline scripts or styles) |
| Clickjacking & headers | `frame-ancestors 'none'`, `X-Frame-Options: DENY`, `nosniff`, `Referrer-Policy`, `Permissions-Policy`, HSTS on HTTPS |
| Authorization | Role checks in the router for every route (viewer < operator < admin); API tokens act with the owner's role; cannot delete/demote the last admin or yourself |
| API & agents | Random 256-bit tokens, stored only as SHA-256 hashes, shown once, revocable; separate prefixes for user (`ipk_`) and agent (`ipa_`) tokens; rate limits; 64 KB body limit; strict payload validation and clamping |
| Secrets | `.env` outside the web root (mode 0600); SMTP password and Telegram token encrypted at rest with AES-256-GCM keyed from `APP_KEY`; secrets never echoed back to the browser; secrets redacted from audit details |
| Command execution | Only `ping`/`snmpget`/`snmpwalk` are executed; hosts are validated against a strict hostname/IP pattern, may not start with `-`, and are passed through `escapeshellarg` |
| SSRF scope | HTTP checks only allow `http`/`https` (also on redirects, max 3). Checks are created only by operators/admins — treat that role as trusted, since monitoring by design reaches internal hosts. |
| CSV | Imports are size/row limited and validated; exports neutralise spreadsheet formula injection |
| Installer | Self-locks via `storage/installed.lock`; `/install` returns 404 afterwards |
| Errors | Generic error pages in production; details go to `storage/logs/php-error.log` |
| Audit | Logins, user/device/check/agent/settings/notification changes, exports and API device creation are written to the audit log |

## Operator checklist

- [ ] Serve only over **HTTPS**; agents send tokens in headers.
- [ ] Document root = `public/`. Verify `https://host/.env` and `https://host/../src/` are not reachable.
- [ ] Use a dedicated database user with rights only on the InfraPilot schema.
- [ ] Back up `.env` (especially `APP_KEY`) together with database backups, and store them off-server.
- [ ] Keep `APP_DEBUG=false`.
- [ ] Set `TRUST_PROXY=true` only behind your own reverse proxy.
- [ ] Use SNMP communities that are read-only and restricted to the InfraPilot server's IP.
- [ ] Give the Operator role only to people you trust to make the server probe your network.
- [ ] Review **Audit log** and **Login history** regularly.
- [ ] Apply updates (`git pull && php bin/migrate.php`).

## Known limitations

- No built-in multi-factor authentication yet (planned). Put InfraPilot behind your SSO/VPN if you need MFA today.
- SNMP v3 is not supported yet (v2c only).
- The PHP built-in server (`php -S`) is for development only.
