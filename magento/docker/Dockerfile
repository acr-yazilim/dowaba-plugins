# PHP + Apache with everything Magento 2.4 needs. Magento itself is mounted, see docker-compose.yml.
ARG PHP_VERSION=8.3
FROM php:${PHP_VERSION}-apache
ADD https://github.com/mlocati/docker-php-extension-installer/releases/latest/download/install-php-extensions /usr/local/bin/
RUN chmod +x /usr/local/bin/install-php-extensions \
 && install-php-extensions bcmath gd intl pdo_mysql soap xsl zip sockets ftp opcache
RUN a2enmod rewrite headers \
 && sed -ri 's!/var/www/html!/var/www/html/pub!g' /etc/apache2/sites-available/000-default.conf \
 && printf '<Directory /var/www/html/pub>\n AllowOverride All\n Require all granted\n</Directory>\n' > /etc/apache2/conf-available/magento.conf \
 && a2enconf magento \
 && printf 'memory_limit=768M\nmax_execution_time=300\nrealpath_cache_size=10M\n' > /usr/local/etc/php/conf.d/magento.ini
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
