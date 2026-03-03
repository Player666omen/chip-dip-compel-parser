<?php

// Minimal .env reader so parser can run without external dotenv dependency.
$dotEnv = [];
$envPath = __DIR__ . '/../.env';
if (is_file($envPath) && is_readable($envPath)) {
    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || strpos($line, '#') === 0) {
            continue;
        }

        $eqPos = strpos($line, '=');
        if ($eqPos === false) {
            continue;
        }

        $key = trim(substr($line, 0, $eqPos));
        $value = trim(substr($line, $eqPos + 1));

        if ($key === '') {
            continue;
        }

        $len = strlen($value);
        if ($len >= 2) {
            $first = $value[0];
            $last = $value[$len - 1];
            if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
                $value = substr($value, 1, -1);
            }
        }

        $dotEnv[$key] = $value;
    }
}

$env = static function (string $key, string $default = '') use ($dotEnv): string {
    $val = getenv($key);
    if ($val !== false && $val !== '') {
        return (string)$val;
    }
    if (array_key_exists($key, $dotEnv) && $dotEnv[$key] !== '') {
        return (string)$dotEnv[$key];
    }
    return $default;
};

return [
    'base-uri' => $env('COMPEL_BASE_URI', 'https://sds.compel.ru/'),
    'cookie-domain' => $env('COMPEL_COOKIE_DOMAIN', 'sds.compel.ru'),
    'api-version' => $env('COMPEL_API_VERSION'),

    // SSO entrypoint and login form settings.
    'sso' => [
        'enabled' => true,
        'entry-path' => $env('COMPEL_SSO_ENTRY_PATH', '/sso'),
        'username' => $env('COMPEL_USERNAME'),
        'password' => $env('COMPEL_PASSWORD'),
        'username-field' => $env('COMPEL_USERNAME_FIELD', 'username'),
        'password-field' => $env('COMPEL_PASSWORD_FIELD', 'password'),
        'submit-field' => $env('COMPEL_SUBMIT_FIELD'),
        'submit-value' => $env('COMPEL_SUBMIT_VALUE'),
        'success-url-pattern' => $env('COMPEL_LOGIN_SUCCESS_PATTERN', '/(catalog|product|search|components|lk)/i'),
        'max-auto-post-steps' => (int)$env('COMPEL_SSO_MAX_STEPS', '6'),
        'allow-legacy-form-fallback' => (bool)(int)$env('COMPEL_SSO_ALLOW_LEGACY_FALLBACK', '1'),
        'scope' => $env('COMPEL_SSO_SCOPE'),
        'settings-path-template' => $env('COMPEL_SSO_SETTINGS_PATH_TEMPLATE', '/api/%s/SSO/Settings'),
        'settings-path' => $env('COMPEL_SSO_SETTINGS_PATH'),
        'auth-check-path-template' => $env('COMPEL_SSO_AUTH_CHECK_PATH_TEMPLATE', '/api/%s/SearchQuick/Load'),
        'auth-check-path' => $env('COMPEL_SSO_AUTH_CHECK_PATH'),
    ],

    // Search URL can be explicit template or path + query parameter.
    // Template example: /search?q=%s
    'search-url-template' => $env('COMPEL_SEARCH_URL_TEMPLATE'),
    'search-path' => $env('COMPEL_SEARCH_PATH', '/search'),
    'search-param' => $env('COMPEL_SEARCH_PARAM', 'q'),

    'product-link-selectors' => [
        'a[href*="/product/"]',
        'a[href*="/products/"]',
        'a[href*="/item/"]',
        'a[href*="/part/"]',
        'a[href*="/components/"]',
    ],

    // Requests and anti-bot hardening.
    'ttl' => (int)$env('COMPEL_TTL_US', '250000'),
    'request-delay-us-min' => (int)$env('COMPEL_DELAY_MIN_US', '150000'),
    'request-delay-us-max' => (int)$env('COMPEL_DELAY_MAX_US', '500000'),
    'max-retries' => (int)$env('COMPEL_MAX_RETRIES', '3'),
    'retry-backoff-ms' => (int)$env('COMPEL_RETRY_BACKOFF_MS', '600'),

    // Proxy support.
    'disable-proxy' => (bool)(int)$env('COMPEL_DISABLE_PROXY', '0'),
    'proxy' => [
        'http' => $env('COMPEL_PROXY_HTTP'),
        'https' => $env('COMPEL_PROXY_HTTPS'),
        'no' => $env('COMPEL_PROXY_NO'),
    ],

    // User-Agent rotation helps with basic anti-bot checks.
    'user-agents' => [
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/134.0.0.0 Safari/537.36',
        'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/133.0.0.0 Safari/537.36',
        'Mozilla/5.0 (Macintosh; Intel Mac OS X 13_7_2) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.3 Safari/605.1.15',
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:135.0) Gecko/20100101 Firefox/135.0',
    ],
];
