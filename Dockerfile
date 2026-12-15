FROM php:8.2-apache

# PostgreSQL PDO and Apache rewrite support.
RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev \
    && docker-php-ext-install pdo_pgsql \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

# The application intentionally keeps PHP in Apache's document root.
# Deny direct HTTP access to configuration, hidden files and backup files.
RUN printf '%s\n' \
    'ServerName localhost' \
    '<Directory /var/www/html>' \
    '  Options -Indexes' \
    '</Directory>' \
    '<FilesMatch "^(db\.php|\..*|.*\.(sql|bak|ini|log|md|sh))$">' \
    '  Require all denied' \
    '</FilesMatch>' \
    '<DirectoryMatch "^/var/www/html/(lib|tests|migrations|database|[.]github)(/|$)">' \
    '  Require all denied' \
    '</DirectoryMatch>' \
    > /etc/apache2/conf-available/bdf-hardening.conf \
    && a2enconf bdf-hardening \
    && printf '%s\n' 'display_errors=Off' 'display_startup_errors=Off' 'log_errors=On' 'expose_php=Off' > /usr/local/etc/php/conf.d/bdf-production.ini

COPY . /var/www/html/
RUN chown -R www-data:www-data /var/www/html

# Listen on Render's assigned port (10000 by default).
CMD ["bash", "-c", "sed -i \"s/Listen 80/Listen ${PORT:-10000}/\" /etc/apache2/ports.conf && sed -i \"s/\\*:80/\\*:${PORT:-10000}/\" /etc/apache2/sites-available/000-default.conf && exec apache2-foreground"]
