# Contributing to Open Static Press

Thank you for your interest in contributing to Open Static Press! We welcome bug reports, pull requests, and feature suggestions.

## Development Setup

1. Clone the repository into your WordPress development environment (`wp-content/plugins/open-static-press/`).
2. Run `composer install` to install PHP dependencies.
3. Run `npm install` to install Node dependencies.
4. Run `npm run build` to compile admin React UI assets.

## Coding Standards

- **PHP**: PHP 8.1+ with `declare(strict_types=1);` and PSR-4 namespace (`OpenStaticPress\`).
- **JavaScript**: ES6+ modules compiled via `@wordpress/scripts`.
- **Security**: Always escape outputs (`esc_html`, `esc_url`) and sanitize inputs (`sanitize_text_field`).
- **Syntax Check**: Verify all PHP changes with `php -l <file>` before committing.
