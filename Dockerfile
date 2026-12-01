FROM php:8.4-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev \
    && docker-php-ext-install pdo_pgsql \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html
ENV MARKETPLACE_SECURE_COOKIES=1
COPY index.php api.php verify-email.php ./
COPY assets/ ./assets/
COPY src/ /var/www/marketplace/src/
COPY data/schema.sql /var/www/marketplace/data/schema.sql
COPY scripts/setup-postgres.php /var/www/marketplace/scripts/setup-postgres.php
RUN ln -s /var/www/marketplace/src /var/www/html/src \
    && printf '%s\n' '<Directory "/var/www/html/src">' '    Require all denied' '</Directory>' \
        > /etc/apache2/conf-available/marketplace.conf \
    && a2enconf marketplace

CMD ["sh", "-c", "php /var/www/marketplace/scripts/setup-postgres.php && exec apache2-foreground"]
