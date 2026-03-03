# Project Structure

## Parsers

- `src/ChipDipParser.php`
  - HTTP client + search/product orchestration for `chipdip.ru`.
- `src/ChipDipProductParser.php`
  - HTML parser for ChipDip product pages.

- `src/CompelParser.php`
  - SSO login, API calls, and result normalization for `sds.compel.ru`.
  - Primary data source: SDS API (`Search2/Load2`, `Infosheet/Data`).
- `src/CompelProductParser.php`
  - Legacy HTML fallback parser for Compel pages.
  - Used only when API-first parsing cannot provide data.

## HTTP Endpoints

- `public/index.php`
  - ChipDip endpoint (legacy project default).
- `public/compel.php`
  - Compel endpoint with explicit path.
- `public/search/index.php`
  - Compel endpoint compatible with n8n URL style (`/search`).

## Runtime Config

- `config/chipdip.php` — ChipDip settings
- `config/compel.php` — Compel settings + `.env` loading
- `.env` — private credentials (ignored by git)

## Removed Debug Artifacts

The following files were temporary JS dumps used for reverse engineering and are not required at runtime:

- `core.js`
- `sds-main.js`
- `www.js`
