FROM php:8.2-cli

# Нужно для https запросов и composer
RUN apt-get update && apt-get install -y \
    git unzip ca-certificates \
  && rm -rf /var/lib/apt/lists/*

# Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

# Сначала composer файлы (кеш слоёв)
COPY composer.json composer.lock* /app/
RUN composer install --no-dev -o || true

# Потом весь проект
COPY . /app

# Если composer.lock появился после первого install — прогоняем ещё раз (на всякий случай)
RUN composer install --no-dev -o

# Не выводить warnings/deprecated в HTTP-ответ (иначе ломается JSON)
RUN { \
  echo "display_errors=0"; \
  echo "log_errors=1"; \
  echo "error_reporting=E_ALL & ~E_DEPRECATED & ~E_NOTICE & ~E_WARNING"; \
} > /usr/local/etc/php/conf.d/99-app.ini

EXPOSE 8080

CMD ["php", "-S", "0.0.0.0:8080", "-t", "public"]
