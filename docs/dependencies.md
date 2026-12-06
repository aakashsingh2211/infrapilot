# Dependencies & licences

## Runtime
InfraPilot has **no third-party PHP or JavaScript runtime dependencies**. It uses PHP's bundled extensions
(PDO MySQL, OpenSSL, mbstring, cURL, zlib, optional SNMP) and the operating system's `ping` and (optionally) net-snmp tools.

All UI code (CSS, JavaScript chart renderer, SVG icons) is original and MIT licensed with the project.

## Development only (`require-dev`)
| Package | Licence |
|---|---|
| phpunit/phpunit | BSD-3-Clause |
| phpstan/phpstan | MIT |

## Container image
`php:8.3-apache` (PHP License / Apache-2.0 / Debian packages) and `mariadb:11` (GPL-2.0) are pulled from Docker Hub
at build/run time and are not redistributed in this repository.

## Documentation
`CODE_OF_CONDUCT.md` is adapted from the Contributor Covenant 2.1 (CC BY 4.0) — attribution included in the file.
