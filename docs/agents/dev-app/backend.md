# Backend (`dev/api/`)

A self-contained PHP API server that mirrors the same class-loading pattern as Tent (manual `require_once` in `loader.php`, no Composer autoload for runtime classes).

## Entry point

`dev/api/source/index.php` — configures the MySQL connection from environment variables, then registers routes:

| Method | Path                       | Endpoint class                |
|--------|----------------------------|-------------------------------|
| GET    | `/health`                  | `HealthCheckEndpoint`         |
| GET    | `/persons`                 | `ListPersonsEndpoint`         |
| POST   | `/persons`                 | `CreatePersonEndpoint`        |
| POST   | `/persons/:id/photo.json`  | `UploadPersonPhotoEndpoint`   |

Routes are registered with `Configuration::add('METHOD', '/path', EndpointClass::class)`.

## Request lifecycle

1. `Request` is instantiated from the current HTTP request.
2. `RequestHandler` matches the request against registered routes and calls the matched `Endpoint::handle()`.
3. Each endpoint returns a `Response` (body, HTTP status, headers).
4. Unmatched routes return a `MissingResponse` (404).

## Database

MySQL, accessed through `ApiDev\Mysql\Connection`. The `persons` table schema:

```sql
CREATE TABLE persons (
    id INT AUTO_INCREMENT PRIMARY KEY,
    first_name VARCHAR(100) NOT NULL,
    last_name  VARCHAR(100) NOT NULL,
    birthdate  DATE,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);
```

Migrations live in `dev/api/migrations/` as numbered `.sql` files (e.g. `0001_create_persons.sql`). They are **idempotent** and re-run every time via:

```bash
docker compose run --rm api_dev php bin/migrate_databases.php
```

## Adding an endpoint

1. Create the class in `dev/api/source/lib/api_dev/endpoints/`, extending `Endpoint` and implementing `handle(): Response`.
2. Add `require_once` in `dev/api/source/loader.php`.
3. Register the route in `dev/api/source/index.php`.
