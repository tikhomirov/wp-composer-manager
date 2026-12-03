FROM composer:2 AS composer-cli

FROM wordpress:7.1.5-php8.3-apache AS wordpress
COPY --from=composer-cli /usr/bin/composer /usr/local/bin/composer

FROM wordpress:cli-php8.3 AS wpcli
COPY --from=composer-cli /usr/bin/composer /usr/local/bin/composer
