# ==============================================================================
# Imagem base: PHP 8.4 com FPM (FastCGI Process Manager) sobre Debian
# Compatível com Laravel 13 (que exige PHP ^8.3)
# ==============================================================================
FROM php:8.4-fpm

# Argumentos de build para alinhar o usuário do container com o usuário Linux do host
# No Linux padrão (Ubuntu/Debian), o primeiro usuário costuma ser UID=1000 e GID=1000
ARG UID=1000
ARG GID=1000

# 1. Instala dependências de sistema operacional necessárias para compilar extensões PHP
# - git, unzip, curl: usados pelo Composer para baixar pacotes
# - libpq-dev: biblioteca cliente do PostgreSQL (obrigatória para pdo_pgsql!)
# - libzip-dev: necessária para a extensão zip do PHP
# - libicu-dev: biblioteca ICU necessária para a extensão intl (Number::format / i18n do Laravel)
# - Ao final, limpamos o cache do apt para deixar a imagem mais leve
RUN apt-get update && apt-get install -y --no-install-recommends \
    git \
    curl \
    unzip \
    libpq-dev \
    libzip-dev \
    libicu-dev \
    && docker-php-ext-install -j$(nproc) \
    pdo \
    pdo_pgsql \
    pgsql \
    zip \
    bcmath \
    pcntl \
    intl \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# 2. Copia o binário oficial do Composer 2 diretamente da imagem oficial (multi-stage copy)
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# 3. Alinha o UID/GID do usuário www-data com o usuário do host (evita Permission Denied no storage/)
# -o permite reutilizar caso o ID já exista; alteramos grupo primeiro, depois usuário
RUN groupmod -o -g ${GID} www-data \
    && usermod -o -u ${UID} -g www-data www-data

# 4. Define o diretório de trabalho padrão dentro do container
WORKDIR /var/www/html

# 5. Garante que o Composer use /tmp/composer para cache (sempre gravável pelo usuário www-data)
ENV COMPOSER_HOME=/tmp/composer

# 6. Garante permissão de dono para www-data no diretório da aplicação
RUN chown -R www-data:www-data /var/www/html

# 7. Troca para usuário não-root (melhor prática de segurança em containers + evita arquivos root no host)
USER www-data

# 8. Documenta que o PHP-FPM escuta na porta 9000 (comunicação interna com o Nginx)
EXPOSE 9000

# 9. Comando padrão do container: inicia o processo PHP-FPM em primeiro plano
CMD ["php-fpm"]
