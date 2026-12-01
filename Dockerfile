FROM php:8.2-apache

# Install system dependencies for GD, ZIP, and SSL certificates (for Aiven MySQL)
RUN apt-get update && apt-get install -y --no-install-recommends \
    libpng-dev \
    libjpeg62-turbo-dev \
    libfreetype6-dev \
    libzip-dev \
    unzip \
    ca-certificates \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) mysqli pdo_mysql gd zip \
    && rm -rf /var/lib/apt/lists/*

# Enable required Apache modules
RUN a2enmod rewrite headers

# Configure Apache global settings (AllowOverride All + Reverse Proxy port fixes)
RUN sed -i 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf \
    && printf "\nServerName localhost\nUseCanonicalName Off\nUseCanonicalPhysicalPort Off\n" >> /etc/apache2/apache2.conf

# Set working directory and copy application files
WORKDIR /var/www/html
COPY mobile_store/mobile_store/ /var/www/html/

# Ensure upload directories and editable HTML files are writable by Apache
RUN mkdir -p /var/www/html/uploads/banner \
    && touch /var/www/html/about.html /var/www/html/privacy_policy.html \
    && chown -R www-data:www-data /var/www/html/uploads /var/www/html/about.html /var/www/html/privacy_policy.html \
    && chmod -R 775 /var/www/html/uploads

# Copy and prepare startup script (strip CRLF in case edited on Windows)
COPY start.sh /usr/local/bin/start.sh
RUN sed -i 's/\r$//' /usr/local/bin/start.sh && chmod +x /usr/local/bin/start.sh

EXPOSE 10000

CMD ["/usr/local/bin/start.sh"]
