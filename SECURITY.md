# Security Policy

## Supported versions

| Version | Supported |
|---|---|
| 1.0.x | ✅ |

## Reporting a vulnerability

**Please do not open a public issue for security problems.**

Use GitHub's private reporting: **Security → Report a vulnerability** on this repository
(https://github.com/aakashsingh2211/infrapilot/security/advisories/new).

Include affected version, steps to reproduce, impact, and any suggested fix. You can expect an acknowledgement
within 7 days and a status update within 14 days. Fixes are released as patch versions and credited in the
changelog unless you prefer to stay anonymous.

## Scope

In scope: the InfraPilot web application, API, CLI scripts, agents, Docker image and default configuration.
Out of scope: vulnerabilities in PHP, MySQL/MariaDB, web servers or the OS themselves; issues that require an
already-compromised administrator account; findings on deployments that ignore the [operator checklist](docs/security.md#operator-checklist).

See [docs/security.md](docs/security.md) for the security architecture.
