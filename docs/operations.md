# Upgrade, backup & restore, uninstall

## Upgrade

```bash
cd /var/www/infrapilot
php bin/backup.php                 # always back up first
git fetch --tags && git checkout v1.x.y    # or: git pull
php bin/migrate.php                # applies new database migrations
sudo systemctl reload php8.3-fpm   # or apache2
```

Docker: `git pull && docker compose build && docker compose up -d && docker compose exec app php bin/migrate.php`.

Read [CHANGELOG.md](../CHANGELOG.md) before upgrading across minor versions.

## Backup

`php bin/backup.php` writes a gzip-compressed SQL dump to `storage/backups/infrapilot-YYYYmmdd-HHMMSS.sql.gz`
(mode 0600) and keeps the newest *N* files (Settings → Data & backups). Schedule it daily (see `deploy/crontab.example`).

Also back up **`.env`** (or, in Docker, `storage/.app_key`) — `APP_KEY` is required to decrypt stored SMTP/Telegram secrets.
Copy backups off the server.

Alternative: `mysqldump --single-transaction infrapilot | gzip > infrapilot.sql.gz`.

Docker: `docker compose exec app php bin/backup.php` — files land in the `storage` volume.

## Restore

```bash
php bin/restore.php storage/backups/infrapilot-20261206-013000.sql.gz --yes
php bin/migrate.php
```

The restore **replaces** all InfraPilot tables. Restore `.env`/`APP_KEY` from the same point in time.

## Data retention

Raw check results and metrics older than *retention days* (default 30) and resolved alerts / login history older
than *alert retention days* (default 180) are purged hourly by the scheduler.

## Uninstall

1. Remove agents: `infrapilot-agent.sh uninstall` / `InfraPilot-Agent.ps1 -Uninstall` on each host.
2. Remove the scheduler: `rm /etc/cron.d/infrapilot` or `systemctl disable --now infrapilot-monitor`.
3. Remove the web server site configuration and reload it.
4. Drop the database and user: `DROP DATABASE infrapilot; DROP USER 'infrapilot'@'localhost';`
5. Delete `/var/www/infrapilot` (keep your backups if you may return).

Docker: `docker compose down -v` removes containers **and volumes (all data)**.
