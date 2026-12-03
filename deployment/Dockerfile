FROM php:8.3-apache-bookworm
RUN apt-get update && apt-get install -y --no-install-recommends ffmpeg python3 python3-opencv python3-numpy fonts-dejavu-core python3-pip python3-venv libpng-dev libjpeg62-turbo-dev libfreetype6-dev libwebp-dev libsodium-dev libonig-dev libcurl4-openssl-dev ca-certificates \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp && docker-php-ext-install pdo_mysql mbstring curl gd sodium \
    && a2enmod headers remoteip \
    && rm -rf /var/lib/apt/lists/*
WORKDIR /srv/watermark-remover
COPY --chown=www-data:www-data app app
COPY --chown=www-data:www-data bin bin
COPY --chown=www-data:www-data config/example.php config/hosting.example.php config/
COPY --chown=www-data:www-data database database
COPY --chown=www-data:www-data public public
COPY --chown=www-data:www-data worker worker
COPY --chown=www-data:www-data modules modules
COPY deployment/apache.conf /etc/apache2/sites-available/000-default.conf
COPY deployment/php.ini /usr/local/etc/php/conf.d/watermark.ini
RUN mkdir -p storage modules/brand/storage modules/brand/config modules/brand/tools && chown -R www-data:www-data storage config modules
EXPOSE 80
CMD ["apache2-foreground"]
