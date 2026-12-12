# Webshop: Apache + PHP, next to the game server (deploy/docker/docker-compose.yml, service "webshop", port 16210).
# Players log in with their game account, pick items (free) and get them by in-game mail; giftcodes.
# Items are sent through GameAdmin.Web's SendMailByAdmin (game container, port 16201 inside the compose network),
# so they are made exactly like the admin site makes them and online players get the mail at once.
FROM php:8.3-apache

RUN docker-php-ext-install pdo_mysql \
    && a2enmod headers \
    && { echo 'ServerTokens Prod'; echo 'ServerSignature Off'; echo 'Header always set X-Frame-Options SAMEORIGIN'; } \
       > /etc/apache2/conf-enabled/webshop.conf

COPY src/ /var/www/html/
RUN chown -R root:root /var/www/html && chmod -R a+rX /var/www/html
