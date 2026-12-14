# Testversionen på Render: samma PHP-kod som på webbhotellet, i Apache med PHP 8.3 och GD.
# Webbhotellet (websupport.se) använder inte den här filen.
FROM php:8.3-apache

RUN apt-get update \
 && apt-get install -y --no-install-recommends libjpeg62-turbo-dev libpng-dev libwebp-dev libfreetype6-dev \
 && docker-php-ext-configure gd --with-jpeg --with-webp --with-freetype \
 && docker-php-ext-install -j"$(nproc)" gd \
 && apt-get purge -y --auto-remove \
 && rm -rf /var/lib/apt/lists/*

# .htaccess ska gälla (omskrivning till index.php och spärrade mappar).
RUN a2enmod rewrite headers expires \
 && sed -ri 's#AllowOverride None#AllowOverride All#g' /etc/apache2/apache2.conf \
 && printf 'upload_max_filesize=100M\npost_max_size=110M\nmemory_limit=512M\nexpose_php=Off\n' > /usr/local/etc/php/conf.d/site.ini

COPY . /var/www/html/
RUN mkdir -p /var/www/html/data /var/www/html/uploads \
 && rm -f /var/www/html/config.php \
 && chown -R www-data:www-data /var/www/html/data /var/www/html/uploads

# Render bestämmer porten med variabeln PORT (standard 10000).
COPY docker-start.sh /usr/local/bin/docker-start.sh
RUN sed -i 's/\r$//' /usr/local/bin/docker-start.sh \
 && chmod +x /usr/local/bin/docker-start.sh \
 && rm -f /var/www/html/docker-start.sh /var/www/html/Dockerfile
CMD ["/usr/local/bin/docker-start.sh"]
