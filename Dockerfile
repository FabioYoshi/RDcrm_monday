FROM php:8.2-apache

# Dependências do sistema + extensões PHP comuns
RUN apt-get update && apt-get install -y \
    git unzip libzip-dev \
  && docker-php-ext-install zip \
  && a2enmod rewrite \
  && rm -rf /var/lib/apt/lists/*

# Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Copia o projeto
COPY . .

# Instala dependências PHP
RUN composer install --no-dev --optimize-autoloader

# Permissões típicas do Laravel
RUN chown -R www-data:www-data storage bootstrap/cache

# Aponta o Apache para /public
RUN sed -i 's!/var/www/html!/var/www/html/public!g' /etc/apache2/sites-available/000-default.conf

# Render exige bind em 0.0.0.0 e na porta $PORT (vamos trocar a config do Apache)
RUN sed -i 's/Listen 80/Listen 10000/g' /etc/apache2/ports.conf

EXPOSE 10000
CMD ["apache2-foreground"]
