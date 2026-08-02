# =====================================================================
#  Job Organizer — container image (PHP 8.2 + Apache)
#  Mirrors a typical Hostinger LAMP environment for local parity.
# =====================================================================
FROM php:8.2-apache

# PDO drivers (MySQL + SQLite) and cURL for the LLM API calls
RUN apt-get update && apt-get install -y --no-install-recommends \
        libcurl4-openssl-dev libsqlite3-dev \
    && docker-php-ext-install pdo pdo_mysql pdo_sqlite \
    && rm -rf /var/lib/apt/lists/*

# Enable .htaccess (mod_rewrite/headers)
RUN a2enmod rewrite headers expires deflate

WORKDIR /var/www/html
COPY . /var/www/html/

# writable runtime dirs
RUN mkdir -p data/cache data/vectordb data/embeddings data/uploads \
    && chown -R www-data:www-data data \
    && chmod -R 775 data

EXPOSE 80
