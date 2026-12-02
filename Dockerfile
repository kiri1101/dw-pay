FROM node:26.13.1-trixie@sha256:f8e5d4bb28fa55c74f1345166a082a10b7c68f22304350c1ce0d18358ae94996 AS assets
WORKDIR /app
COPY package.json package-lock.json .npmrc ./
RUN npm ci --no-audit --no-fund --fetch-retries=6 --fetch-timeout=120000 --maxsockets=4
COPY tsconfig.json vite.config.ts ./
COPY resources ./resources
RUN npm run build

FROM php:8.5.13-fpm-trixie@sha256:d553ecd923f2c205b416b0823015d9dc1553ac6f45cc9eda534eccb5fa7fd1d9 AS base
RUN apt-get update \
  && apt-get install -y --no-install-recommends libpq-dev unzip \
  && rm -rf /var/lib/apt/lists/* \
  && docker-php-ext-install -j"$(nproc)" pdo_pgsql bcmath
RUN curl -fsSL -o /usr/local/bin/composer https://getcomposer.org/download/2.11.3/composer.phar \
  && echo "04f8b003da4e3a2459056591fbfebd02b4dc3e5adeb158616b90cf55a65113ec  /usr/local/bin/composer" | sha256sum -c - \
  && chmod 0755 /usr/local/bin/composer
RUN useradd -m -u 1000 app && mkdir -p /app /keys && chown app:app /app /keys
ENV COMPOSER_MAX_PARALLEL_HTTP=4
USER app
WORKDIR /app
COPY --chown=app:app composer.json composer.lock ./

FROM base AS app
RUN n=0; until composer install --no-dev --no-scripts --no-autoloader --no-interaction; do n=$((n+1)); [ "$n" -lt 5 ] || exit 1; sleep 3; done
COPY --chown=app:app . .
COPY docker/app.ini /usr/local/etc/php/conf.d/app.ini
COPY --chown=app:app --from=assets /app/public/build ./public/build
RUN composer dump-autoload --no-dev --optimize
ENTRYPOINT ["sh", "/app/docker/entrypoint.sh"]
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000", "--no-reload"]

FROM base AS test
RUN n=0; until composer install --no-scripts --no-autoloader --no-interaction; do n=$((n+1)); [ "$n" -lt 5 ] || exit 1; sleep 3; done
COPY --chown=app:app . .
COPY docker/app.ini /usr/local/etc/php/conf.d/app.ini
COPY --chown=app:app --from=assets /app/public/build ./public/build
RUN composer dump-autoload --optimize && touch .env
CMD ["php", "artisan", "test"]
