FROM php:8.3-apache

# PHP extensions + MariaDB server (used when no external DB_HOST is given, e.g. on Render).
RUN apt-get update \
    && apt-get install -y --no-install-recommends libonig-dev mariadb-server \
    && docker-php-ext-install pdo_mysql mysqli mbstring \
    && apt-get purge -y --auto-remove libonig-dev \
    && rm -rf /var/lib/apt/lists/* \
    && printf '%s\n' 'upload_max_filesize=10M' 'post_max_size=12M' 'max_file_uploads=20' \
       > /usr/local/etc/php/conf.d/uploads.ini \
    && printf '%s\n' '[mysqld]' 'bind-address=127.0.0.1' 'skip-name-resolve' \
       'performance_schema=OFF' 'innodb_buffer_pool_size=32M' 'key_buffer_size=8M' 'max_connections=30' \
       > /etc/mysql/mariadb.conf.d/99-small.cnf

WORKDIR /var/www/html
COPY --chown=www-data:www-data . /var/www/html

# Keep SQL, Docker and CI files out of the public web root.
RUN mkdir -p /usr/local/share/music-csr \
    && mv schema.sql seed.sql /usr/local/share/music-csr/ \
    && sed 's/\r$//' docker/start.sh > /usr/local/bin/start.sh \
    && chmod 0755 /usr/local/bin/start.sh \
    && rm -rf docker Dockerfile docker-compose.yml .github .gitattributes \
    && chown -R www-data:www-data /var/www/html/uploads \
    && find /var/www/html/uploads -type d -exec chmod 0755 {} \; \
    && find /var/www/html/uploads -type f -exec chmod 0644 {} \;

# Render (and similar hosts) tell the container which port to use via $PORT.
# Apache reads ${PORT} at startup; it defaults to 80 for local Docker Compose.
ENV PORT=80
RUN sed -ri 's/^Listen 80$/Listen ${PORT}/' /etc/apache2/ports.conf \
    && sed -ri 's/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/' /etc/apache2/sites-available/000-default.conf

EXPOSE 80
ENTRYPOINT ["/usr/local/bin/start.sh"]
CMD ["apache2-foreground"]
