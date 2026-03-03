# ChipDipParser

Парсер компонентов с поиском и сбором технических характеристик в JSON.

Краткая карта файлов и зон ответственности: `ARCHITECTURE.md`.

Сейчас в репозитории есть 2 источника:
- `ChipDipParser` для `chipdip.ru`
- `CompelParser` для `sds.compel.ru` (с SSO, прокси и базовым anti-bot hardening)

## Установка

```bash
composer install
```

## Парсинг Compel (SSO)

Перед запуском задайте переменные окружения:

```bash
export COMPEL_USERNAME="your_login"
export COMPEL_PASSWORD="your_password"
export COMPEL_PROXY_HTTP="http://user:pass@proxy-host:3128"
export COMPEL_PROXY_HTTPS="http://user:pass@proxy-host:3128"
```

Необязательные параметры:
- `COMPEL_BASE_URI` (default: `https://sds.compel.ru/`)
- `COMPEL_SSO_ENTRY_PATH` (default: `/sso`)
- `COMPEL_API_VERSION` (если пусто, версия API пробуется автоматически из `data-ver` на `sds.compel.ru`)
- `COMPEL_SEARCH_URL_TEMPLATE` (например `/search?q=%s`)
- `COMPEL_SEARCH_PATH` (default: `/search`)
- `COMPEL_SEARCH_PARAM` (default: `q`)
- `COMPEL_DISABLE_PROXY=1` (полностью игнорировать proxy-переменные)

Параметры SSO/OIDC (обычно менять не нужно):
- `COMPEL_SSO_SETTINGS_PATH_TEMPLATE` (default: `/api/%s/SSO/Settings`)
- `COMPEL_SSO_SETTINGS_PATH` (фиксированный путь вместо шаблона)
- `COMPEL_SSO_AUTH_CHECK_PATH_TEMPLATE` (default: `/api/%s/SearchQuick/Load`)
- `COMPEL_SSO_AUTH_CHECK_PATH` (фиксированный путь проверки авторизации)
- `COMPEL_SSO_SCOPE` (добавляется в OIDC authorize request, если задан)
- `COMPEL_SSO_ALLOW_LEGACY_FALLBACK=1` (разрешить fallback на старый form-flow, default: `1`)

### CLI

```bash
php cli_compel_search.php
```

### HTTP JSON endpoint

```bash
php -S 0.0.0.0:8080 -t public
```

Пример запроса:

```bash
curl "http://127.0.0.1:8080/compel.php?q=STM32&limit=5"
```

Совместимый endpoint для n8n (аналогично `chipdip-parser`):

```bash
curl "http://127.0.0.1:8080/search?q=STM32&limit=5"
```

Ответ:
- `data[]` содержит найденные товары
- у каждого товара поле `characteristics` включает все распарсенные тех. параметры со страницы
