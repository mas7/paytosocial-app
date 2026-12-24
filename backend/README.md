# PayToSocial Laravel API

Laravel 13 backend for the PayToSocial modular monolith.

## Local PHP

Run the app through Docker (below). On the host you only need PHP 8.3+ for
tests and static analysis; they do not read any `.env` file. The test suite
needs PostgreSQL, for example the stack's `backend-db` on port `5433`:

```bash
DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=5433 DB_DATABASE=paytosocial_test \
DB_USERNAME=postgres DB_PASSWORD=postgres php artisan test
```

## Docker

The backend runs as part of the root development stack and reads the single
root `.env`:

```bash
touch .env   # from the repository root, once
docker compose up -d
```

`backend-web` bind-mounts this directory, installs Composer dependencies,
migrates, seeds the platform admin, and serves `http://localhost:8000`.
Horizon and the scheduler start after it is healthy. Laravel PostgreSQL listens
on host port `5433`; Redis is internal to the stack.

## Checks

```bash
vendor/bin/pint --test
vendor/bin/phpstan analyse
php artisan test
php artisan about
```
