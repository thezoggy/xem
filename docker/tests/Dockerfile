# Test runner for the black-box HTTP tests in tests/. Independent of the app's PHP version.
FROM php:8.4-cli

RUN apt-get update \
 && apt-get install -y --no-install-recommends unzip \
 && rm -rf /var/lib/apt/lists/* \
 && docker-php-ext-install mysqli

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY entrypoint.sh /usr/local/bin/xem-tests
RUN chmod 755 /usr/local/bin/xem-tests

WORKDIR /tests
ENTRYPOINT ["xem-tests"]
