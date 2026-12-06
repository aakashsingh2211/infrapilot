# Installation

InfraPilot needs **PHP 8.2+**, **MySQL 8 or MariaDB 10.6+**, a web server and a scheduler that runs `bin/monitor.php`.
Pick one of the methods below.

- [Docker Compose (recommended)](#docker-compose)
- [Linux: Apache or Nginx](#linux-manual-install)
- [Windows](#windows)
- [The setup wizard](#the-setup-wizard)
- [Headless / scripted install](#headless-install)
- [Scheduling the monitoring engine](#scheduling)

---

## Docker Compose

```bash
git clone https://github.com/aakashsingh2211/infrapilot.git
cd infrapilot
cp .env.example .env
# edit .env: set DB_PASS and DB_ROOT_PASS (long random strings), APP_URL, HTTP_PORT
docker compose up -d
```

Services:

| Service | Purpose |
|---|---|
| `app` | PHP 8.3 + Apache serving the UI and API on `HTTP_PORT` (default 8080) |
| `scheduler` | Same image running `php bin/monitor.php --loop --interval=30` |
| `db` | MariaDB 11 with a persistent `dbdata` volume |

`APP_KEY` is generated automatically on first start and stored in the `storage` volume. Open `http://localhost:8080`
and finish the [setup wizard](#the-setup-wizard). For an unattended first install set `INFRAPILOT_ADMIN_EMAIL`
and `INFRAPILOT_ADMIN_PASSWORD` in `.env` before `docker compose up`.

Put InfraPilot behind a TLS reverse proxy (Caddy, Traefik, Nginx) for production and set `TRUST_PROXY=true`.

## Linux manual install

Tested on Ubuntu 24.04 / Debian 12. Package names differ slightly on RHEL-family systems.

### 1. Packages

```bash
sudo apt update
sudo apt install -y php8.3-fpm php8.3-mysql php8.3-curl php8.3-mbstring php8.3-snmp \
                    mariadb-server iputils-ping snmp git
# Apache users: sudo apt install -y apache2 libapache2-mod-php8.3
# Nginx users:  sudo apt install -y nginx
```

### 2. Code and permissions

```bash
sudo git clone https://github.com/aakashsingh2211/infrapilot.git /var/www/infrapilot
cd /var/www/infrapilot
sudo chown -R www-data:www-data storage
sudo chown www-data:www-data .        # lets the wizard create .env; change back to root afterwards if you like
```

### 3. Database

```bash
sudo mysql <<'SQL'
CREATE DATABASE infrapilot CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'infrapilot'@'localhost' IDENTIFIED BY 'replace-with-a-long-random-password';
GRANT ALL PRIVILEGES ON infrapilot.* TO 'infrapilot'@'localhost';
SQL
```

The wizard creates all tables from `database/migrations/*.sql`. You can also run them by hand:
`mysql infrapilot < database/migrations/001_initial_schema.sql`.

### 4a. Apache

```bash
sudo cp deploy/apache-vhost.conf /etc/apache2/sites-available/infrapilot.conf   # edit ServerName + certificates
sudo a2enmod rewrite headers ssl && sudo a2ensite infrapilot && sudo systemctl reload apache2
```

The document root **must** be `/var/www/infrapilot/public`. Everything else (`src/`, `.env`, `storage/`) stays outside the web root.
`public/.htaccess` routes requests to `index.php` and forwards the `Authorization` header for API/agent calls.

### 4b. Nginx

```bash
sudo cp deploy/nginx.conf /etc/nginx/sites-available/infrapilot     # edit server_name, certificates, PHP-FPM socket
sudo ln -s /etc/nginx/sites-available/infrapilot /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
```

### 5. TLS

Use Let's Encrypt (`sudo apt install certbot python3-certbot-nginx` / `-apache`). Agents send their token in an
HTTP header — **always use HTTPS** outside a lab.

### 6. Scheduler

See [Scheduling](#scheduling).

## Windows

**Recommended:** run the Docker Compose stack with Docker Desktop (WSL 2 backend). Everything above applies.

**Native (advanced, community-tested):**

1. Install PHP 8.2+ (x64 Non-Thread-Safe for IIS/FastCGI, Thread-Safe for Apache) and enable
   `extension=pdo_mysql`, `curl`, `mbstring`, `openssl`, `zlib` (and optionally `snmp`) in `php.ini`.
2. Install MySQL 8 or MariaDB and create the database/user as shown above.
3. Copy InfraPilot to e.g. `C:\inetpub\infrapilot` and point the IIS site (URL Rewrite module: rewrite all non-file requests to `index.php`) or Apache `DocumentRoot` at `C:\inetpub\infrapilot\public`.
4. Give the web server identity (e.g. `IIS_IUSRS`) modify rights on `storage\` and the project root (for `.env`).
5. Create a Task Scheduler job that runs every minute:
   `"C:\php\php.exe" C:\inetpub\infrapilot\bin\monitor.php`
   ICMP checks use the Windows `ping.exe` automatically.

> The native Windows server setup has not been verified by the maintainers yet. Please open an issue with your results.

## The setup wizard

On first visit every page redirects to `/install`. The wizard:

1. checks the PHP version, required extensions, `storage/` and `.env` writability;
2. tests the database connection (skipped when DB settings come from environment variables, e.g. Docker);
3. writes `.env` (mode `0600`) with a random `APP_KEY`;
4. runs the migrations and creates the administrator account;
5. writes `storage/installed.lock` — from then on `/install` returns **404**.

To reinstall, delete `storage/installed.lock` **and** drop the database tables.

## Headless install

```bash
INFRAPILOT_ADMIN_PASSWORD='S0me-long-password' php bin/install.php \
  --admin-email=admin@example.com --admin-name="IT Admin" --org="Example Ltd" --timezone=Europe/London \
  --app-url=https://infrapilot.example.com --db-host=127.0.0.1 --db-name=infrapilot --db-user=infrapilot --db-pass='...'
```

## Scheduling

The monitoring engine (`bin/monitor.php`) runs due checks, detects silent agents and overdue backups, sends
escalations and purges old data. Use **one** of:

```bash
# cron (every minute)
sudo cp deploy/crontab.example /etc/cron.d/infrapilot

# or systemd (continuous loop, every 30 s)
sudo cp deploy/infrapilot-monitor.service /etc/systemd/system/
sudo systemctl enable --now infrapilot-monitor
```

`deploy/crontab.example` also schedules the daily e-mail summary and the nightly database backup.

## Verify

```bash
curl -s https://infrapilot.example.com/health      # {"status":"ok","database":true,"installed":true}
php bin/monitor.php                                 # prints one cycle summary
```

Optional: load demo data on a **test** install with `php bin/seed-demo.php`.
