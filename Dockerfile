FROM php:8.3-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends libonig-dev \
    && docker-php-ext-install pdo_mysql mysqli mbstring \
    && apt-get purge -y --auto-remove libonig-dev \
    && rm -rf /var/lib/apt/lists/* \
    && printf '%s\n' 'upload_max_filesize=10M' 'post_max_size=12M' 'max_file_uploads=20' \
       > /usr/local/etc/php/conf.d/uploads.ini

WORKDIR /var/www/html
COPY --chown=www-data:www-data . /var/www/html
RUN chown -R www-data:www-data /var/www/html/uploads \
    && find /var/www/html/uploads -type d -exec chmod 0755 {} \; \
    && find /var/www/html/uploads -type f -exec chmod 0644 {} \;

EXPOSE 80
