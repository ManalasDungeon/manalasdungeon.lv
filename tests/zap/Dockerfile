# Apache + PHP 8.4 OWASP ZAP -skannausta varten (.github/workflows/testit.yml, työ "zap").
# Toisin kuin php -S, Apache lukee .htaccess-tiedostot, joten ZAP näkee samat otsakkeet,
# ohjaukset ja estot kuin tuotannossa. Asetukset kuten tuotantopalvelimella: virheet lokiin, ei sivulle.
FROM php:8.4-apache
RUN docker-php-ext-install pdo_mysql \
 && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
 && sed -i 's/^expose_php = On/expose_php = Off/' "$PHP_INI_DIR/php.ini" \
 && a2enmod rewrite headers expires deflate \
 && sed -i 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf \
 && sed -i 's/^ServerTokens .*/ServerTokens Prod/; s/^ServerSignature .*/ServerSignature Off/' /etc/apache2/conf-available/security.conf \
 && sed -i 's/^Listen 80$/Listen 8080/' /etc/apache2/ports.conf \
 && sed -i 's/<VirtualHost \*:80>/<VirtualHost *:8080>/' /etc/apache2/sites-available/000-default.conf
