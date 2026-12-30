# onion-backend-v2 — AI Agent Guide

Laravel 13 REST API powering the Onion digital menu platform (`api.onion.ar`).

## Stack & Requirements

- **PHP**: `^8.3` (Docker Sail runtime `8.3`; ensure production VPS runs PHP 8.3+ before deploying)
- **Framework**: Laravel `^13.0`, Laravel Sanctum `^4.0` (Bearer token auth), Laravel Breeze `^2.0`, Laravel Telescope `^5.0`
- **Database**: MySQL 8.0 (`mysql/mysql-server:8.0` via Docker Compose / Sail)
- **Code Style**: Laravel Pint (`./vendor/bin/pint`)

## Local Development Commands

Prefer running commands through Laravel Sail (requires Docker Desktop):

```bash
# Start containers (app on :80, Vite on :5173, MySQL on :3306)
./vendor/bin/sail up -d

# Stop containers
./vendor/bin/sail down

# Run migrations / seeders
./vendor/bin/sail artisan migrate
./vendor/bin/sail artisan migrate --seed

# Run test suite (uses .env.testing and the `testing` MySQL database)
./vendor/bin/sail test

# Format code with Pint
./vendor/bin/sail bin pint
```

## Architecture

- **`routes/api.php`**: All API routes (prefixed with `/api`).
  - **Public (`guest`)**: `POST /api/token`, `POST /api/register`, `GET /api/commerces`, `GET /api/commerces/{commerce}`, `GET /api/{commerceName}` (supports `?simplified=true`), `GET /api/{commerceName}/all`, `GET /api/commerces/{commerce}/products`, `GET /api/products/{product}`, `POST /api/checkout/preferences`.
  - **Authenticated (`/api/auth/*`)**: Protected by `auth:sanctum` and `authorized` (`App\Http\Middleware\EnsureAuthorization`). Includes `/me`, `/logout`, `commerces`, `commerces.products` (shallow), `rubros`, image uploads (`/commerces/{commerce}/upload`, `/products/{product}/upload`), and `/combos`.
- **`routes/web.php` & `routes/auth.php`**: Breeze web dashboard/profile routes (`/` redirects to `/dashboard`).
- **`app/Http/Controllers/`**: Thin HTTP handlers delegating queries/mutations to repositories and services.
- **`app/Http/Requests/`**: Validation (`CommerceRequest`, `ProductRequest`, `ProfileUpdateRequest`).
- **`app/Http/Middleware/EnsureAuthorization.php`**: Allows users with `$user->admin == true`, otherwise verifies the authenticated user owns the target `commerce` (or the `product`'s commerce) and aborts `401` if not.
- **`app/Repositories/`**: Data access layer (`CommerceRepository`, `CommerceBranchRepository`, `ProductRepository`, `UserRepository`).
- **`app/Services/MercadoPagoService.php`**: Generates MercadoPago checkout preferences (`CheckoutController`).
- **`app/Models/`**: Core domain entities — `User`, `Commerce`, `CommerceBranch`, `CommerceBranchOrderTimeOption`, `Currency`, `Rubro` (category), `Subrubro` (subcategory), `Product`, `ProductPrice`, `ProductHashtag`, `ProductOptionsGroupe`, `ProductOption`.

## Important Conventions & Gotchas

- **Naming**: Keep existing table/model names intact — notably `Rubro`, `Subrubro`, and `ProductOptionsGroupe` (French/typo spelling `Groupe` is used across models, migrations, and seeders).
- **CORS**: `config/cors.php` allows `*` on `api/*` with `supports_credentials => false` (clients authenticate via `Authorization: Bearer <token>`, not cookies).
- **Testing**: `phpunit.xml` defines `Unit`, `Feature`, and `E2E` suites (API tests live in `tests/E2E/`). Tests run against the Sail MySQL `testing` database configured in `.env.testing` (SQLite lines in `phpunit.xml` are intentionally commented out).
- **Migrations**: Never edit existing migrations that have already run; create a new migration with `./vendor/bin/sail artisan make:migration`.
- **Route Ordering**: `routes/api.php` has a catch-all `/{commerceName}` guest route group — always declare static top-level guest routes above it so they aren't shadowed.
