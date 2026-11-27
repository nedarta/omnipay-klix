FROM php:8.0-cli

# git + unzip are enough for Composer; the official PHP image already ships
# openssl, json, curl, dom, mbstring, tokenizer and xml, which the suite needs.
RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/*

ENV COMPOSER_ALLOW_SUPERUSER=1

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

WORKDIR /app

CMD ["bash"]
