FROM php:8.3-apache

# mod_rewrite permite que o .htaccess encaminhe todas as rotas para public/index.php.
RUN a2enmod rewrite \
    && mkdir -p /var/lib/crud-pessoas \
    && chown -R www-data:www-data /var/lib/crud-pessoas

COPY docker/apache-vhost.conf /etc/apache2/sites-available/000-default.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/app.ini
COPY docker/entrypoint.sh /usr/local/bin/app-entrypoint.sh
RUN chmod +x /usr/local/bin/app-entrypoint.sh

WORKDIR /var/www/html
COPY . /var/www/html

# O entrypoint inicializa o banco e depois entrega o processo ao Apache.
ENTRYPOINT ["/usr/local/bin/app-entrypoint.sh"]
CMD ["apache2-foreground"]
