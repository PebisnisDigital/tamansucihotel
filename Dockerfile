FROM php:8.3-apache
RUN apt-get update && apt-get install -y --no-install-recommends apache2-utils imagemagick fonts-dejavu-core && rm -rf /var/lib/apt/lists/* && docker-php-ext-install pdo_mysql && a2enmod headers
WORKDIR /var/www/hotel
COPY . /var/www/hotel
RUN sh deploy/crop-experiences.sh
# Generate a small, broadly compatible social preview from the approved artwork.
RUN convert public/og-thumbnail.png -auto-orient -background '#0b263c' -alpha remove -alpha off -resize 1200x630 -gravity center -extent 1200x630 -strip -sampling-factor 4:2:0 -quality 78 -define jpeg:extent=250KB public/og-thumbnail-v2.jpg && test -s public/og-thumbnail-v2.jpg
RUN convert public/og-thumbnail-v2.jpg -strip -sampling-factor 4:2:0 -quality 82 -define jpeg:extent=180KB public/og-thumbnail-v3.jpg && test -s public/og-thumbnail-v3.jpg && test "$(wc -c < public/og-thumbnail-v3.jpg)" -lt 250000
COPY deploy/staging.conf /etc/apache2/sites-available/000-default.conf
RUN sed -i 's/Listen 80/Listen 8080/' /etc/apache2/ports.conf && chmod +x /var/www/hotel/deploy/start.sh
EXPOSE 8080
CMD ["/var/www/hotel/deploy/start.sh"]
