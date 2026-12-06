# Contributing to InfraPilot

Thanks for helping! InfraPilot aims to stay **simple, dependency-free and secure**, so it is easy to install on any
IT team's server and easy to read for anyone who wants to audit it.

## Ways to help
- Try it and [report bugs](../../issues/new?template=bug_report.yml) — especially SNMP devices, Windows agents and Windows hosting, which need real-world testing.
- Pick an issue labelled **`good first issue`** or **`help wanted`**.
- Improve docs, translations, or add a check type.

## Development setup

```bash
git clone https://github.com/aakashsingh2211/infrapilot.git && cd infrapilot
docker run -d --name ipdb -p 3306:3306 -e MARIADB_ROOT_PASSWORD=root -e MARIADB_DATABASE=infrapilot \
  -e MARIADB_USER=infrapilot -e MARIADB_PASSWORD=devpass mariadb:11
docker exec ipdb mariadb -uroot -proot -e "CREATE DATABASE infrapilot_test; GRANT ALL ON infrapilot_test.* TO 'infrapilot'@'%';"
composer install
php -S 127.0.0.1:8080 -t public public/index.php     # open http://127.0.0.1:8080 and run the wizard
php bin/seed-demo.php                                # synthetic demo data
php bin/monitor.php                                  # run one monitoring cycle
```

## Before opening a pull request

```bash
composer lint                 # php -l on every file
vendor/bin/phpunit            # all tests must pass
vendor/bin/phpstan analyse    # level 5, no new errors
shellcheck agents/linux/infrapilot-agent.sh
```

## Guidelines
- **No new runtime dependencies** without discussion in an issue first.
- PHP 8.2+, `declare(strict_types=1)`, PSR-12 style, small focused classes.
- All SQL through `Database::run/one/all/insert/update` with bound parameters. Never interpolate user input into SQL or shell commands.
- Escape all output in views with `e()`. No inline `<script>` or `style=""` (the CSP blocks them) — put behaviour in `public/assets/app.js`.
- New routes declare a minimum role in `App::routes()`; state-changing routes are POST (CSRF-protected).
- Schema changes go in a **new** file `database/migrations/NNN_description.sql`; never edit released migrations.
- Add or update tests for behaviour changes, and docs for user-visible changes. Add a line to `CHANGELOG.md` under *Unreleased*.
- Use synthetic data only (RFC 5737 IPs, `example.com`) in tests, docs and screenshots.
- Commit messages: imperative mood, explain *why* (e.g. `Add SNMP v3 auth support for storage checks`).

By contributing you agree your contribution is licensed under the MIT License.
Please follow our [Code of Conduct](CODE_OF_CONDUCT.md).
