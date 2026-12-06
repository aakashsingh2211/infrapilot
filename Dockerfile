# InfraPilot — PHP 8.3 + Apache image
FROM php:8.6-apache

RUN apt-get update \
 && apt-get install -y --no-install-recommends iputils-ping libsnmp-dev snmp libzip-dev zlib1g-dev ca-certificates \
 && docker-php-ext-install -j"$(nproc)" pdo_mysql snmp \
 && apt-get purge -y --auto-remove libsnmp-dev \
 && rm -rf /var/lib/apt/lists/* \
 && a2enmod rewrite headers \
 && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
 && { echo 'expose_php=Off'; echo 'session.cookie_httponly=1'; echo 'session.use_strict_mode=1'; echo 'upload_max_filesize=2M'; echo 'post_max_size=4M'; } > "$PHP_INI_DIR/conf.d/infrapilot.ini"

ENV APACHE_DOCUMENT_ROOT=/var/www/infrapilot/public
COPY docker/apache-vhost.conf /etc/apache2/sites-available/000-default.conf
RUN sed -ri 's/ServerTokens OS/ServerTokens Prod/; s/ServerSignature On/ServerSignature Off/' /etc/apache2/conf-available/security.conf

WORKDIR /var/www/infrapilot
COPY --chown=www-data:www-data . /var/www/infrapilot
RUN rm -rf .git .github tests vendor docs/site .env storage/installed.lock \
 && mkdir -p storage/logs storage/backups \
 && chown -R www-data:www-data storage \
 && chmod +x docker/entrypoint.sh

ENTRYPOINT ["/var/www/infrapilot/docker/entrypoint.sh"]
CMD ["apache2-foreground"]
EXPOSE 80
HEALTHCHECK --interval=30s --timeout=5s --start-period=20s CMD php -r 'exit(@file_get_contents("http://127.0.0.1/health") ? 0 : 1);'
