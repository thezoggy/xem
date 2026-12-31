# Local dev/CI image matching prod (Apache + mod_php 5.6). Not for production use.
FROM php:5.6-apache

# Debian stretch's package repos are archived, so avoid apt-get; mysqli builds from the bundled source.
RUN docker-php-ext-install mysqli \
 && a2enmod rewrite

# stretch's CA bundle is too old for some current TLS chains (e.g. reCAPTCHA siteverify).
COPY --from=alpine:3.23 /etc/ssl/certs/ca-certificates.crt /usr/local/share/ca-bundle.crt
COPY php.ini /usr/local/etc/php/conf.d/xem.ini
COPY entrypoint.sh /usr/local/bin/xem-entrypoint
RUN chmod 755 /usr/local/bin/xem-entrypoint

ENTRYPOINT ["xem-entrypoint"]
CMD ["apache2-foreground"]
