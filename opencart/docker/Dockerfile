# Dowaba × OpenCart lokal test ortamı: PHP + Apache.
#
# Temel imaj resmî WordPress imajıdır, çünkü OpenCart'ın istediği uzantılar (mysqli, gd, zip, curl) içinde
# derlenmiş hâlde gelir; `php:X-apache` ile aynı uzantıları derlemek 10 dakika sürüyordu. WordPress'in kendisi
# kullanılmaz: /var/www/html klasörüne docker-compose.yml OpenCart kaynağını bağlar.
ARG PHP_VERSION=8.3
FROM wordpress:php${PHP_VERSION}-apache

# WordPress dosyalarını kopyalayan başlangıç betiği devre dışı.
ENTRYPOINT ["docker-php-entrypoint"]
CMD ["apache2-foreground"]

# ---- PHP runtime config ----
RUN { \
    echo 'upload_max_filesize=64M'; \
    echo 'post_max_size=64M'; \
    echo 'memory_limit=256M'; \
    echo 'max_execution_time=180'; \
    echo 'date.timezone=Europe/Istanbul'; \
} > /usr/local/etc/php/conf.d/dowaba.ini

# ---- Apache config ----
# OpenCart .htaccess kullanır — AllowOverride All gerekli
RUN { \
    echo '<Directory /var/www/html>'; \
    echo '  Options Indexes FollowSymLinks'; \
    echo '  AllowOverride All'; \
    echo '  Require all granted'; \
    echo '</Directory>'; \
} > /etc/apache2/conf-available/dowaba-overrides.conf \
 && a2enconf dowaba-overrides

# Mağaza kendi adresini (http://localhost:8080) kapsayıcının içinden de açabilmeli: "Bağlantıyı denetle"
# düğmesi bunu yapar. Bu yüzden Apache aynı portları içeride de dinler.
RUN sed -i 's/<VirtualHost \*:80>/<VirtualHost *:*>/' /etc/apache2/sites-available/000-default.conf \
 && printf 'Listen 8080\nListen 8081\nListen 8082\nListen 8083\n' >> /etc/apache2/ports.conf

# Aynı mağaza alt klasörden de açılır (http://localhost:8080/shop/): alt klasöre kurulu mağazaları denemek için.
RUN echo 'Alias /shop /var/www/html' > /etc/apache2/conf-available/shop-alias.conf && a2enconf shop-alias

# OpenCart kaynağı docker-compose.yml'deki klasör bağlamasından gelir
WORKDIR /var/www/html

EXPOSE 80
