FROM php:8.2-apache

RUN a2enmod rewrite headers && apt-get update && apt-get install -y --no-install-recommends \
    libjpeg62-turbo-dev libpng-dev libwebp-dev && \
    docker-php-ext-configure gd --with-jpeg --with-webp && \
    docker-php-ext-install pdo pdo_mysql mysqli gd && \
    rm -rf /var/lib/apt/lists/* && \
    printf '%s\n' 'display_errors=Off' 'log_errors=On' 'session.use_strict_mode=1' \
    'session.use_only_cookies=1' 'session.cookie_httponly=1' 'session.cookie_samesite=Lax' \
    'upload_max_filesize=5M' 'post_max_size=24M' > /usr/local/etc/php/conf.d/store-security.ini

COPY .htaccess /etc/apache2/store-access.conf
COPY vhost.conf /etc/apache2/sites-available/000-default.conf
RUN sed -i 's/^Listen 80$/Listen ${PORT}/' /etc/apache2/ports.conf
ENV PORT=80
WORKDIR /var/www/html
COPY app app
COPY core core
COPY css css
COPY fonts fonts
COPY images images
COPY Js Js
COPY scripts scripts
COPY webfonts webfonts
COPY chatbot_data.json config.php e-website.sql index.php services.html style.css ./
RUN chown -R root:root /var/www/html && \
    chmod -R a=rX /var/www/html && \
    install -d -m 0755 -o www-data -g www-data /var/www/html/uploads && \
    install -d -m 0700 -o www-data -g www-data /var/backups/store

EXPOSE 80
CMD ["sh", "-ec", "export PORT=\"${PORT:-80}\"; exec apache2-foreground"]
