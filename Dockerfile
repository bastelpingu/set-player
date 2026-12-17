# Set Player — PHP + Apache image with FFmpeg (embedded covers, lengths) and GD (share images).
FROM php:8.3-apache

# Helper that installs PHP extensions together with their runtime libraries.
COPY --from=mlocati/php-extension-installer:latest /usr/bin/install-php-extensions /usr/local/bin/

RUN install-php-extensions gd \
 && apt-get update \
 && apt-get install -y --no-install-recommends ffmpeg \
 && rm -rf /var/lib/apt/lists/*

COPY docker/apache.conf /etc/apache2/conf-enabled/set-player.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/set-player.ini
COPY docker/entrypoint.sh /usr/local/bin/set-player-entrypoint
RUN chmod +x /usr/local/bin/set-player-entrypoint

# Only ship the runtime. Never copy local configs, recordings or deployment files.
COPY index.php settings.php i18n.php set_helpers.php manifest.php player.css player.js sw.js \
     icon-192.png icon-512.png icon-maskable-512.png og-set.jpg LICENSE /var/www/html/
COPY fonts/ /var/www/html/fonts/
RUN mkdir -p /var/www/html/sets /var/www/html/covers /var/www/html/custom /var/www/html/cover-cache \
 && chown www-data:www-data /var/www/html/covers /var/www/html/cover-cache

VOLUME ["/var/www/html/cover-cache"]

EXPOSE 80
HEALTHCHECK --interval=60s --timeout=5s --start-period=10s \
  CMD php -r 'exit(@file_get_contents("http://127.0.0.1/manifest.php") === false ? 1 : 0);'

ENTRYPOINT ["set-player-entrypoint"]
CMD ["apache2-foreground"]
