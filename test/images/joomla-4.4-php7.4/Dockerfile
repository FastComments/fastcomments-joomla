# Joomla 4.4 on PHP 7.4, the lowest PHP the package supports. The official
# Joomla 4.4 images start at PHP 8.1, so this one takes Joomla and the image's
# unattended-install entrypoint from the official image and runs them on PHP 7.4.
#
#   docker build -t fastcomments-joomla-test:4.4-php7.4 test/images/joomla-4.4-php7.4
#
# Only extensions that build without system packages are added: PHP 7.4's Debian
# release is past its end of life and its mirrors no longer serve all of them.
# Joomla installs and runs without gd, intl and zip.

FROM joomla:4.4-php8.1-apache AS joomla

FROM php:7.4-apache

RUN docker-php-ext-install -j "$(nproc)" bcmath mysqli opcache pdo_mysql \
    && a2enmod rewrite

COPY --from=joomla /usr/local/etc/php/conf.d/error-logging.ini /usr/local/etc/php/conf.d/
COPY --from=joomla /usr/src/joomla /usr/src/joomla
COPY --from=joomla /entrypoint.sh /makedb.php /

ENTRYPOINT ["/entrypoint.sh"]
CMD ["apache2-foreground"]
