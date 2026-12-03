FROM php:8.3-apache
RUN apt-get update && apt-get install -y --no-install-recommends apache2-utils imagemagick fonts-dejavu-core && rm -rf /var/lib/apt/lists/* && docker-php-ext-install pdo_mysql && a2enmod headers
WORKDIR /var/www/hotel
COPY . /var/www/hotel
RUN sh deploy/crop-experiences.sh
COPY deploy/staging.conf /etc/apache2/sites-available/000-default.conf
RUN sed -i 's/Listen 80/Listen 8080/' /etc/apache2/ports.conf && chmod +x /var/www/hotel/deploy/start.sh
EXPOSE 8080
CMD ["/var/www/hotel/deploy/start.sh"]
