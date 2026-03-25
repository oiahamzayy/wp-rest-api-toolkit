# WP REST API Toolkit

[![WordPress](https://img.shields.io/badge/WordPress-6.3%2B-21759B?style=flat-square&logo=wordpress)](https://wordpress.org)
[![PHP](https://img.shields.io/badge/PHP-8.1%2B-777BB4?style=flat-square&logo=php)](https://php.net)
[![License](https://img.shields.io/badge/License-GPL--2.0%2B-green?style=flat-square)](LICENSE)

Extensible WordPress REST API layer. Adds a versioned `/wprat/v2/` namespace with advanced product endpoints, JWT token authentication, per-route rate limiting, and automatic response envelope wrapping.

---

## Features

- **Namespaced Endpoints** — `/wprat/v2/products`, `/wprat/v2/auth/token`
- **JWT Authentication** — issue, validate, and refresh HMAC-SHA256 signed tokens
- **Rate Limiting** — configurable requests-per-window per IP per route (transient-backed)
- **Response Envelope** — consistent `{ success, data, meta }` wrapper on all responses
- **Field Projection** — `?fields=id,name,price` to trim response payloads
- **Cursor Pagination** — `?after=` datetime for efficient large dataset traversal
- **Advanced Product Filtering** — category, price range, search, per-page

---

## API Reference

### Authentication

**Issue Token**
```http
POST /wp-json/wprat/v2/auth/token
Content-Type: application/json

{ "username": "admin", "password": "secret" }
```

**Validate Token**
```http
GET /wp-json/wprat/v2/auth/validate
Authorization: Bearer <token>
```

---

### Products

**List Products**
```http
GET /wp-json/wprat/v2/products?category=shirts&min_price=10&max_price=100&fields=id,name,price&per_page=20
Authorization: Bearer <token>
```

**Get Product**
```http
GET /wp-json/wprat/v2/products/42
```

**Update Product**
```http
PATCH /wp-json/wprat/v2/products/42
Authorization: Bearer <token>
Content-Type: application/json

{ "regular_price": "29.99", "stock_quantity": 50 }
```

---

### Response Format

All endpoints return a consistent envelope:
```json
{
  "success": true,
  "data": { ... },
  "meta": {
    "version": "2.0.0",
    "timestamp": "2025-01-15T12:00:00+00:00"
  }
}
```

---

## Project Structure

```
wp-rest-api-toolkit/
├── src/
│   ├── Plugin.php                          # Bootstrap, rate limit filter, response transformer
│   ├── Endpoints/
│   │   ├── ProductsController.php          # WP_REST_Controller — products CRUD + filtering
│   │   ├── AuthController.php              # JWT token issuance and validation
│   │   └── MediaController.php
│   └── RateLimit/
│       └── Limiter.php                     # Transient-backed rate limiter
├── tests/
├── composer.json
└── wp-rest-api-toolkit.php
```

---

## Configuration

Add to `wp-config.php` to use a custom JWT secret:
```php
define( 'WPRAT_JWT_SECRET', 'your-strong-secret-here' );
```

Adjust rate limit defaults by filtering:
```php
add_filter( 'wprat_rate_limit_max', fn() => 120 );    // requests
add_filter( 'wprat_rate_limit_window', fn() => 60 );  // seconds
```

---

## Installation

```bash
composer install
```

Activate the plugin in WordPress admin > Plugins.

---

## License

GPL-2.0+ — see [LICENSE](LICENSE).
