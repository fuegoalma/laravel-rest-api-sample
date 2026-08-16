# Laravel REST API

[![CI](https://github.com/fuegoalma/laravel-rest-api-sample/actions/workflows/ci.yml/badge.svg)](https://github.com/fuegoalma/laravel-rest-api-sample/actions/workflows/ci.yml) [![CD](https://github.com/fuegoalma/laravel-rest-api-sample/actions/workflows/cd.yml/badge.svg)](https://github.com/fuegoalma/laravel-rest-api-sample/actions/workflows/cd.yml)

A REST API for **users, albums and photos** built with Laravel 13 (PHP 8.5) following SOLID, DRY, and KISS principles. It implements a service/repository architecture with a unified `{success, data, code}` response envelope, JWT authentication, and a flat, role-based access control (**RBAC**) layer.

> Migrated from a Yii2 implementation — the original lives at [fuegoalma/yii2-rest-api-sample](https://github.com/fuegoalma/yii2-rest-api-sample) (kept as a separate historical repo, not part of this codebase). The API surface, response envelope and RBAC model are identical — only the framework underneath changed (Eloquent instead of ActiveRecord, FormRequests instead of Yii form models, Laravel's native queue instead of a hand-rolled seam). The routes deliberately keep the original shape with **no `/api` prefix** (`bootstrap/app.php` passes `apiPrefix: ''`), so paths are `/health`, `/auth/login`, `/users`, …

The project ships a full **CI/CD** pipeline on [GitHub Actions](.github/workflows/):

- **CI** ([`ci.yml`](.github/workflows/ci.yml)) — runs on every push and pull request: code style (PHP CS Fixer), static analysis (PHPStan / Larastan), the full PHPUnit suite against MySQL, and a **100% code-coverage gate**.
- **CD** ([`cd.yml`](.github/workflows/cd.yml)) — chains off a green CI on `master`: builds a self-contained production Docker image from the [`Dockerfile`](Dockerfile) (proving the app containerises and is deployable) and runs a `production` GitHub Environment deployment. The release step is simulated — this sample intentionally provisions no real server — but the whole CI → build → deploy chain runs on every green build.

---

## Requirements

- **Docker** (Engine 20.10+)
- **Docker Compose v2** — the `docker compose` plugin (with a space), *not* the legacy `docker-compose` v1
- **Buildx** — the BuildKit builder plugin, used to build the image

On Ubuntu these two plugins come from the `docker-compose-v2` and `docker-buildx` packages:

```bash
sudo apt-get install -y docker-compose-v2 docker-buildx
```

Verify with `docker compose version` and `docker buildx version`.

---

## Getting Started

### 1. Initialize the project

Run this once to create your `.env` file from `.env.example`:

```bash
make init      # or: ./init.sh
```

### 2. Configure your environment

Edit `.env` with your local settings. The keys that matter for the API:

```env
DB_HOST=db
DB_DATABASE=test
DB_USERNAME=root
DB_PASSWORD=root
TEST_DB_DATABASE=test_test

BASE_URL=http://localhost:8090
DEFAULT_PASSWORD=123456

JWT_SECRET=your-random-secret-at-least-32-chars
JWT_TTL=3600
JWT_REFRESH_TTL=2592000

LOGIN_RATE_LIMIT_ATTEMPTS=5
LOGIN_RATE_LIMIT_WINDOW=60
```

`JWT_SECRET` signs the API access tokens (HS256) and must be at least 32 characters long — generate one with `openssl rand -hex 32`. `JWT_TTL` is the access-token lifetime in seconds; `JWT_REFRESH_TTL` is the refresh-token lifetime (default 30 days). Laravel's own `APP_KEY` is generated automatically by `make setup`.

`BASE_URL` prefixes **every** photo's `url` field (`app/Services/PhotoUrlBuilder.php`) — get it wrong and every photo response carries a broken link. `DEFAULT_PASSWORD` is the plaintext password given to every user created by `make seed` (and by `UserFactory`); it's also how tests/scripts log in as seeded users. `LOGIN_RATE_LIMIT_ATTEMPTS`/`LOGIN_RATE_LIMIT_WINDOW` configure the brute-force protection on `/auth/*` (see [Authentication](#authentication)).

### 3. Run setup

Run this after configuring `.env`. It starts Docker, installs Composer dependencies, generates `APP_KEY`, creates both databases (main and test), applies all migrations to each, and prepares the upload directories:

```bash
make setup     # or: ./setup.sh
```

> The **first** `make setup` builds the Docker image (Imagick + PHP extensions are baked in via Buildx), so it takes a minute. Every subsequent `make up` starts instantly — the image is already built. If you later change the [`Dockerfile`](Dockerfile), rebuild the image with `make rebuild`.

Once it finishes, the stack is live:

| Service | URL |
|---------|-----|
| REST API | http://localhost:8090 |
| **Interactive API docs (Swagger UI)** | **http://localhost:8090/docs** |
| phpMyAdmin | http://localhost:8091 |
| MySQL | host port `3310` |

> Ports are shifted off the Yii2 defaults (8084/8085/3307) so both stacks can run side by side.

### 4. Appoint the first super admin

Register an account, then grant it the `super_admin` role from the console (see [Authorization](#authorization-rbac)):

```bash
curl -X POST http://localhost:8090/auth/register \
  -H 'Content-Type: application/json' \
  -d '{"first_name":"Admin","last_name":"User","email":"admin@example.com","password":"secret123"}'

make rbac-assign role=super_admin email=admin@example.com
```

---

## Docker Environment

The whole environment is defined by a single **multi-stage** [`Dockerfile`](Dockerfile) — one source of truth, no runtime installs:

| Stage | Used by | What it contains |
|-------|---------|------------------|
| `base` | — | Shared runtime: PHP 8.5 + Apache, Imagick, `pdo_mysql`/`mysqli`, `pcntl` (worker signals), Composer |
| `dev`  | `docker-compose.yml` (`target: dev`) | Your code and `vendor/` are bind-mounted from the host, so edits are live and `make` commands run against your local files |
| `prod` | CD pipeline (`target: prod`) | Self-contained image: production dependencies (`--no-dev`) and app code baked in, no volumes |

> Runs on PHP **8.5**. PHP 8.5's `ext-dom` gained a hard build dependency on a bundled `lexbor` extension that a standalone `docker-php-ext-install dom` can't produce as a loadable module on Debian trixie — but this project never runs that command, and the official `php:8.5-apache` image already ships `dom`/`lexbor` built in, so it just works.

The Compose stack runs the `web` app plus three supporting services that all reuse the same `laravel-app:dev` image (built once): `db` (MySQL), `cron` (runs `php artisan schedule:run` every minute — Laravel's scheduler decides what fires), and `worker` (`php artisan queue:work` — drains the background-job queue, see [Background Jobs](#background-jobs)).

Local development uses the `dev` stage through Docker Compose. Handy lifecycle shortcuts (see `make help` for the full list):

```bash
make up        # start the stack
make down      # stop and remove the stack
make sh        # open a shell inside the web container
make rebuild   # rebuild the web image via Buildx (after editing the Dockerfile)
make logs      # follow container logs
```

---

## File Storage

Photo storage is abstracted behind [Flysystem](https://flysystem.thephpleague.com/) (`League\Flysystem\FilesystemOperator`), and an upload passes through two independent seams:

| Seam | Class | Responsibility |
|---|---|---|
| `ImageEncoderInterface` | [`ImagickWebpEncoder`](app/Services/ImagickWebpEncoder.php) | source file → resized WebP bytes |
| `ImageStorageInterface` | [`ImageStorage`](app/Services/ImageStorage.php) | naming and persistence, through Flysystem |

The bounding box and quality (`500×500`, quality `80`) are a published API contract, so they live in [`config/params.php`](config/params.php) rather than in the encoder, which declares no defaults of its own. The application never touches the filesystem directly, so **where** files live is a single DI decision in [`app/Providers/AppServiceProvider.php`](app/Providers/AppServiceProvider.php):

```php
// local disk (default) — rooted at public/uploads/albums so the stored
// path is also the public URL (no /storage/ prefix)
$this->app->singleton(
    FilesystemOperator::class,
    static fn (): FilesystemOperator => new Filesystem(
        new LocalFilesystemAdapter(self::photoUploadRoot())
    )
);

// move everything to S3 — no application code changes:
// new Filesystem(new AwsS3V3Adapter(new S3Client([...]), 'my-bucket'))
```

Swapping the adapter for `AwsS3V3Adapter` (or putting a CDN in front of object storage) is config-only — `league/flysystem-aws-s3-v3` is already a production dependency in `composer.json`, so moving to S3 needs no `composer require`, just the DI change above plus AWS credentials. The testing environment roots the same binding under `storage/app/testing/uploads/albums` so test uploads never hit the public web root.

---

## CORS

Cross-origin requests are allowed from anywhere: [`config/cors.php`](config/cors.php) sets `paths: ['*']` (every path, not Laravel's default `api/*` — because `bootstrap/app.php` registers routes with no `/api` prefix, `api/*` would match nothing), `allowed_origins: ['*']`, `allowed_methods: ['*']`, `allowed_headers: ['*']`, and `supports_credentials: false`, mirroring the original Yii2 app's `corsFilter`. It's enforced by Laravel's built-in `HandleCors` middleware, on by default in the global middleware stack.

`OPTIONS` preflight requests are never authenticated and never throttled: both `jwt.auth` ([`JwtAuthenticate`](app/Http/Middleware/JwtAuthenticate.php)) and `login.throttle` ([`LoginRateLimiter`](app/Http/Middleware/LoginRateLimiter.php)) short-circuit and pass an `OPTIONS` request straight through.

---

## Background Jobs

Slow, retriable side-effects are pushed onto Laravel's native queue (the `database` driver) instead of blocking the request. The long-running **`worker`** Compose service runs `php artisan queue:work --tries=3`, draining jobs from the `jobs` table continuously and shutting down gracefully on `SIGTERM` (`pcntl` is baked into the `base` Docker stage). In tests the queue runs `sync` (in-process), so tests don't depend on a running worker.

The first use case is permanently deleting an album: the rows are removed in a transaction, and each album's on-disk directory cleanup is enqueued as a [`DeleteAlbumDirectoryJob`](app/Jobs/DeleteAlbumDirectoryJob.php) rather than done inline, so a large delete never blocks the response and a failure is retried by the worker instead of aborting the teardown.

> The Yii2 version had a hand-rolled `QueueInterface`/`DbQueue`/`SyncQueue` seam because `yiisoft/yii2-queue` conflicted with `symfony/process ^8`. Laravel has no such constraint, so the framework's own queue backs this directly.

---

## Database Migrations

Migrations are managed with the standard Laravel migration tool and run against **two** databases — the main one and an isolated test one — both of which should stay migrated.

```bash
make migrate         # both DBs (main + test)
make migrate-main    # main DB only          (php artisan migrate --force)
make migrate-test    # test DB only          (--database=mysql_testing)
```

The RBAC permission catalog and the three system roles (`moderator`/`admin`/`super_admin`) are **seeded by the migrations themselves**, so a freshly migrated database already has the full RBAC catalog in place.

---

## Seeders

Seeders populate the database with generated demo data (users, albums, photos).

```bash
make seed            # generate demo data (default 10; pass count=N, e.g. make seed count=20)
make seed-clear      # ⚠️ deletes every row in `users` — see below
```

> `make seed count=N` nests its loops: **N** users, **N×N** albums (N albums per user), **N×N×N**
> photos (N photos per album) — `count=10` (the default) creates 10 users / 100 albums / 1000
> photos; `count=50` would create 125,000 photo rows. Pick `count` accordingly.

> **`make seed-clear` is destructive, not just a seed-data cleanup.** It deletes **every row in
> `users`**, which cascades (via FK) to every album, photo and role assignment — including the
> `super_admin` account you appointed with `make rbac-assign`. Re-run `make rbac-assign` after
> using it.

Seeded photos (`Photo::SOURCE_SEED`) resolve their `url` to `{BASE_URL}/default-images/{file_name}`,
with `file_name` values `1.jpg`–`10.jpg` (`SeederService::seedPhotos()`). `public/default-images/`
ships with only a `.gitkeep`, so those URLs 404 until you drop matching image files there yourself.

### Prune expired refresh tokens

Refresh tokens are stored server-side; once they expire they're just dead rows. This is **automated** — the `cron` container runs `php artisan schedule:run` every minute and Laravel's scheduler (`routes/console.php`) fires `refresh-token:prune` daily at 03:30. You can also run it on demand:

```bash
make refresh-token-prune
```

It deletes only fully-expired tokens and keeps still-valid ones (which reuse detection still needs). Watch the scheduled runs with `docker compose logs cron`.

---

## Testing

The project uses [PHPUnit](https://phpunit.de/) for feature and unit tests, running against a dedicated test database (`TEST_DB_DATABASE`, the `mysql_testing` connection). Test configuration lives in `.env.testing`, loaded mutably by `tests/bootstrap.php` so the test overrides (isolated DB, `sync` queue, `array` cache) win over the container's ambient environment.

```bash
make test              # the full suite
make test-functional   # feature (integration) tests only
make test-unit         # unit tests only

# a single class or method:
make test-one class=UsersTest
make test-one class=UsersTest::test_it_lists_users
```

There are three test base classes; pick the cheapest one that works:

| Base | Gives you | Use for |
|---|---|---|
| `Tests\UnitTestCase` | PHPUnit only — no application | a class in isolation, collaborators doubled |
| `Tests\AppTestCase` | a booted app, no fixtures, no auth | middleware, form requests, anything reaching a facade |
| `Tests\TestCase` | the above plus truncation, fixtures and a Bearer token | endpoint tests and anything touching the DB |

`Tests\TestCase` truncates per-test tables (keeping the migration-seeded RBAC catalog/roles), authenticates as a `super_admin` fixture, and provides RBAC and fixture helpers (`actingAsUserWithRole()`, `assignRole()`, `insertUser()`, `insertAlbum()`, …), all backed by the model factories in `database/factories/`.

### Code Coverage

The suite is held at **100% line coverage** of `app/` (excluding `app/Contracts/`, which is pure interfaces). Coverage is collected with [pcov](https://github.com/krakjoe/pcov), which is baked into the image but disabled by default, so ordinary test runs pay nothing for it.

```bash
make coverage        # run the suite with coverage and enforce the gate
make coverage-html   # the same, then print the HTML report path
```

Reports land in `tests/_output/` (gitignored): `coverage.xml` (Clover) and `coverage/index.html`. The gate itself is [`tests/bin/coverage-check.php`](tests/bin/coverage-check.php), which names every offending file and its uncovered lines:

```
Files below 100% line coverage (1):

  app/Services/PhotoUrlBuilder.php                            75.00%  (6/8)
      uncovered lines: 17, 23

Total line coverage: 99.80% (1022/1024 statements), required 100.00%

Coverage gate FAILED.
```

Worth knowing:

- **`make coverage` calls PHPUnit directly, not `php artisan test`** — Collision re-execs PHPUnit in a child process that never inherits `-d pcov.enabled=1`, so routing it through artisan would silently collect nothing.
- **Both suites run in one PHPUnit process**: coverage is merged at the end of a run, so splitting them would have the second report overwrite the first.
- **`@codeCoverageIgnore` needs a written justification** explaining why the code is unreachable *by construction*. There is exactly one in the tree.
- **Never add `@covers` / `#[CoversClass]`** — they narrow what a test is credited with and silently lower the total.

---

## Test-Driven Development

New behaviour is written test-first: write the test, watch it fail for the right reason, write the least code that makes it pass, then refactor. A test that has never been seen red has not been shown to test anything.

```bash
make test-one class=UsersTest   # the tight loop
make coverage                   # before calling anything done
```

Adding an endpoint, in order:

1. Migration, model, and the OpenAPI entry in `resources/openapi/openapi.yaml`.
2. **Failing tests first** — a Feature test for the endpoint, unit tests for any new service logic.
3. Repository and service (with their contracts in `app/Contracts/`).
4. Create/update/search FormRequests.
5. A controller extending `ApiController`, implementing `accessResource()` and `resource()`.
6. Permissions seeded in a migration — and granted to `super_admin`.
7. Routes, registered *before* the generic `apiResource` calls.
8. `make coverage` green, then `make cs-check` and `make stan`.

---

## Code Style

The project follows the [PSR-12](https://www.php-fig.org/psr/psr-12/) coding standard, enforced with [PHP CS Fixer](https://github.com/PHP-CS-Fixer/PHP-CS-Fixer) (configuration in `.php-cs-fixer.dist.php`).

```bash
make cs-check    # show violations and a diff, without changing files
make cs-fix      # auto-reformat all project files to comply with PSR-12
```

---

## Static Analysis

The project is analysed with [PHPStan](https://phpstan.org/) via the [Larastan](https://github.com/larastan/larastan) extension (level 5, configuration in `phpstan.neon.dist`).

```bash
make stan
```

---

## AI-Assisted Development (CodeGraph)

The repo is indexed with [CodeGraph](https://github.com/colbymchenry/codegraph) — a local knowledge graph of symbols, calls and dependencies — so AI coding assistants (e.g. Claude Code) can look up "where is X" / "who calls X" / "what breaks if I change X" directly from the index instead of grepping or reading whole files. **It's required tooling for this repo**: [`CLAUDE.md`](CLAUDE.md) instructs every AI assistant to prefer it over `grep`/`find`/reading whole files for "where is X" style questions. The index lives in `.codegraph/` (local to each machine, gitignored) and is rebuilt with:

```bash
codegraph init       # first-time index for a fresh checkout
codegraph sync       # refresh after a batch of local changes
codegraph status     # check whether the index is stale
```

This is a local dev-tooling aid, not part of the running application — nothing under `.codegraph/` is deployed or required to run the app.

#### Installing CodeGraph

```bash
# macOS/Linux — self-contained binary, no Node.js required
curl -fsSL https://raw.githubusercontent.com/colbymchenry/codegraph/main/install.sh | sh

# Windows (PowerShell)
irm https://raw.githubusercontent.com/colbymchenry/codegraph/main/install.ps1 | iex

# npm (any platform with Node.js)
npm i -g @colbymchenry/codegraph
```

Verify with `codegraph --version`, then run `codegraph init` from the project root to build the initial index.

---

## Continuous Integration & Delivery

The project ships a two-stage GitHub Actions pipeline — the two badges at the top of this README reflect the latest runs on the default branch:

- **CI** ([`ci.yml`](.github/workflows/ci.yml)) — runs on every push and pull request. It installs dependencies (natively on the runner via `shivammathur/setup-php`, PHP 8.5 + Imagick), spins up a MySQL service, and runs the same four gates as locally: code style (PHP CS Fixer), static analysis (PHPStan / Larastan), the full PHPUnit suite, and the 100% coverage gate — whose HTML report uploads as a build artifact when it goes red. Keep it in sync with the `Makefile` targets (`cs-check`, `stan`, `test`, `coverage`).
- **CD** ([`cd.yml`](.github/workflows/cd.yml)) — runs only *after* CI passes on `master`. It builds the self-contained production image (the `prod` stage of the [`Dockerfile`](Dockerfile), via Buildx with GHA layer cache) to prove the app containerises and is deployable, then runs a deployment through a `production` GitHub Environment. The release step itself is **simulated** — this sample intentionally provisions no real server — but the complete CI → build → deploy chain runs on every green build.

---

## Project Structure

```
├── .github/workflows/     # CI (cs-fixer, phpstan, tests) + CD (build image, deploy) pipelines
├── Dockerfile             # Multi-stage image: base → dev → prod
├── .dockerignore          # Build-context excludes for the prod image
├── docker-compose.yml     # Local dev stack (web + db + phpMyAdmin + cron + worker), builds the dev stage
├── docker/                # Container entrypoints (cron, …)
├── app/
│   ├── Console/Commands/   # Artisan commands: rbac:assign, seeder:create/clear, refresh-token:prune
│   ├── Contracts/          # Interfaces (service + repository contracts, OwnableInterface)
│   ├── DTOs/               # readonly Data Transfer Objects (TokenResponse, SearchCriteria, …)
│   ├── Exceptions/         # ApiExceptionRenderer (envelope), ImageProcessingException
│   ├── Http/
│   │   ├── Controllers/Api/  # ApiController (base) + resource controllers
│   │   ├── Middleware/       # JwtAuthenticate, LoginRateLimiter, WrapJsonEnvelope
│   │   ├── Requests/         # FormRequest validation (write forms + Search/ query forms)
│   │   └── Resources/        # API Resources (fields exposed per model)
│   ├── Jobs/               # Background-queue jobs (DeleteAlbumDirectoryJob)
│   ├── Models/             # Eloquent models (User, Album, Photo, Role, Permission, …)
│   ├── Providers/          # AppServiceProvider (DI bindings: Flysystem, RBAC, …)
│   ├── Repositories/       # Repository layer (all Eloquent DB access)
│   ├── Rules/              # Reusable validation rules (e.g. AllExistInColumn)
│   └── Services/           # Service layer (business logic: Auth, RBAC, Photo, Image, JWT, …)
├── bootstrap/app.php       # Routing (apiPrefix: ''), middleware and exception wiring
├── config/                 # Application configuration (jwt.php, params.php, cors.php, …)
├── database/
│   ├── factories/          # Eloquent model factories (User/Album/Photo/Role) — currently unused by
│   │                       #   the test suite, which builds fixtures via Tests\TestCase's raw-insert
│   │                       #   helpers instead; prefer them for any new tests needing generated data
│   └── migrations/         # Schema + RBAC catalog/role seeding
├── public/
│   ├── default-images/     # Image root for seeded (make seed) photos — ships empty, see Seeders
│   └── uploads/albums/     # Image root for uploaded photos
├── resources/openapi/      # openapi.yaml — source of truth for the API docs (/docs)
├── routes/
│   ├── api.php             # REST route table (explicit routes before generic apiResource)
│   └── console.php         # Scheduler (refresh-token:prune daily)
├── tests/
│   ├── Feature/            # Feature (integration) tests
│   ├── Unit/               # Unit tests
│   ├── bin/                # coverage-check.php — the 100% coverage gate
│   ├── _output/            # Generated coverage reports (gitignored)
│   └── bootstrap.php       # Loads .env.testing mutably
├── init.sh                 # First-time project initialization (.env)
├── setup.sh                # Docker up, deps, key, DB creation + migration
└── Makefile                # Short aliases for docker compose exec commands (make help)
```

---

## Authentication

All resource endpoints require a JWT. The auth endpoints below are public (and rate-limited per IP); the token-issuing ones return a pair — a short-lived **access token** (a stateless JWT) for the `Authorization` header and a long-lived **refresh token** (an opaque, server-stored credential) to obtain a new pair without re-entering credentials.

| Method | Endpoint | Description |
|--------|----------|-------------|
| POST | `/auth/register` | Create an account and receive a token pair (201) |
| POST | `/auth/login` | Exchange `email` + `password` for a token pair |
| POST | `/auth/refresh` | Exchange a valid `refresh_token` for a fresh token pair |
| POST | `/auth/logout` | Revoke the refresh token's session — log out this device (204) |
| POST | `/auth/logout-all` | Revoke every session of the token's owner — log out everywhere (204) |

**Register** a new account (no token required — this is how you bootstrap the first user):

```bash
curl -X POST http://localhost:8090/auth/register \
    -H 'Content-Type: application/json' \
    -d '{"first_name": "John", "last_name": "Doe", "email": "user@example.com", "password": "secret123"}'
```

**Log in** with an existing account:

```bash
curl -X POST http://localhost:8090/auth/login \
    -H 'Content-Type: application/json' \
    -d '{"email": "user@example.com", "password": "secret123"}'
```

Both return the same shape (register responds with `201`, login with `200`):

```json
{
    "success": true,
    "data": {
        "access_token": "eyJ0eXAiOiJKV1Qi...",
        "refresh_token": "def50200a1b2c3...",
        "token_type": "Bearer",
        "expires_in": 3600
    },
    "code": 200
}
```

Send the access token with every other request (`/users/me` works for any authenticated user; most other endpoints are gated by [role](#authorization-rbac)):

```bash
curl http://localhost:8090/users/me -H 'Authorization: Bearer <access_token>'
```

Once the access token expires, **refresh** it. Refresh tokens **rotate**: each one is single-use and the response carries a new refresh token to replace it. Reusing an already-spent refresh token is treated as a leak — the whole session family is revoked and you must log in again.

```bash
curl -X POST http://localhost:8090/auth/refresh \
    -H 'Content-Type: application/json' \
    -d '{"refresh_token": "<refresh_token>"}'
```

**Log out.** Because refresh tokens are stored server-side, they can be revoked. Log out just the current device, or everywhere at once (handy when you signed in on a shared machine):

```bash
# this device only
curl -X POST http://localhost:8090/auth/logout \
    -H 'Content-Type: application/json' \
    -d '{"refresh_token": "<refresh_token>"}'

# all devices of this user
curl -X POST http://localhost:8090/auth/logout-all \
    -H 'Content-Type: application/json' \
    -d '{"refresh_token": "<refresh_token>"}'
```

Requests without a valid (unexpired, correctly signed) access token get a `401` — a refresh token is opaque and cannot be used as a bearer credential. Invalid credentials on login, and an invalid/expired/revoked refresh token, also return `401`; validation errors (e.g. a duplicate email on register) return `422`.

---

## Authorization (RBAC)

Authentication proves *who* you are; authorization decides *what* you may do. Access control here is **flat** — there is no role hierarchy or inheritance. A **role** is just a named set of permissions, a user may hold **several** roles, and their effective permissions are the **union** of all of them. A caller lacking a permission gets a `403`.

**A freshly registered account has no roles — it is a "base user".** Registration and admin-created accounts assign no role. Base abilities are granted implicitly to *every* authenticated user by **ownership**, not by a role: anyone can create albums, and view/update/delete **their own** albums and photos and edit **their own** profile. A role is therefore an *upgrade* stacked on top of the base — it only ever adds power, never removes it.

### Roles

Three roles are seeded (they cannot be deleted or renamed, but a super admin can re-compose their permissions):

| Role | What it adds on top of the base user |
|------|--------------------------------------|
| `moderator` | See all users; manage **any** album but delete only via **soft-delete** (pending admin review); full access to **any** photo, including permanent deletion |
| `admin` | Full user CRUD; permanently delete or restore **any** album; list roles and **assign** them to users |
| `super_admin` | Everything, including composing custom roles and viewing the permission catalog |

Permissions are code-checked and therefore defined **only in migrations** (there is no create/update/delete for them) — the `GET /permissions` catalog exists so a super admin can compose new roles from it.

### Appointing the first super admin

Every role-management action needs an existing super admin, so the very first one is appointed from the console (idempotent):

```bash
make rbac-assign role=super_admin email=user@example.com
```

### Two safety rules

- **Anti-escalation** — an admin (who can *assign* roles but not *manage* them) can hand out unprivileged roles but can never grant or revoke a role carrying `role.manage`/`role.assign`. So an admin cannot mint or demote another admin/super admin — only a super admin can.
- **Last-role-manager invariant** — no operation (deleting a role, re-composing it, changing assignments, deleting a user) may leave the system with **zero** users able to manage roles. Such an attempt returns `409` (e.g. the last super admin trying to strip their own role).

These mutations are **atomic and concurrency-safe**: each runs inside a DB transaction (injected via `TransactionRunnerInterface`) and takes a `SELECT ... FOR UPDATE` lock on the current role-managers before checking the invariant, so two concurrent requests can't each pass the check and *together* remove the last manager. User deletion (account + all its albums, photos and files) is wrapped in the same way.

---

## API Endpoints

> **Interactive docs:** a full OpenAPI 3.0 specification is served with **Swagger UI at [`/docs`](http://localhost:8090/docs)** (raw spec at [`/docs/openapi.yaml`](http://localhost:8090/docs/openapi.yaml)). The spec lives in [`resources/openapi/openapi.yaml`](resources/openapi/openapi.yaml) — the single source of truth for request/response shapes and RBAC gates. The tables below are a quick reference.

All endpoints below require the `Authorization: Bearer <token>` header. The **Who can access** column summarises the RBAC gate — "base user" means any authenticated caller (see [Authorization](#authorization-rbac)).

### Public

| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/health` | Liveness + database check (`200` healthy, `503` otherwise); wrapped in the JSON envelope |
| GET | `/up` | Laravel's built-in framework liveness probe. **Not** wrapped in the envelope (plain framework HTML) and does not check the database — use `/health` for that. Registered via `bootstrap/app.php`'s `health: '/up'` |
| GET | `/docs` | Swagger UI (loads swagger-ui-dist from a CDN — requires internet access) |
| GET | `/docs/openapi.yaml` | Raw OpenAPI spec, served locally |
| POST | `/auth/*` | Login / register / refresh / logout / logout-all (see [Authentication](#authentication)) |

### The current user

| Method | Endpoint | Description | Who can access |
|--------|----------|-------------|----------------|
| GET | `/users/me` | The authenticated user's profile + their role names | Base user |
| GET | `/users/me/permissions` | The caller's roles + the union of their permissions (so a client can build its UI) | Base user |

### Users

| Method | Endpoint | Description | Who can access |
|--------|----------|-------------|----------------|
| GET | `/users` | List all users | `moderator`+ |
| GET | `/users/{id}` | Get user with albums | `moderator`+ |
| POST | `/users` | Create a user (assigned no role) | `admin`+ |
| PUT | `/users/{id}` | Update a user | Owner (self) or `admin`+ |
| DELETE | `/users/{id}` | Delete a user | `admin`+ |
| GET | `/users/{id}/roles` | List a user's roles | `admin`+ |
| PUT | `/users/{id}/roles` | Replace a user's role set (`{"roles": [...]}`, empty array revokes all) | `admin`+ |

> The `albums` embedded in `GET /users/{id}` and `GET /users/me` only ever includes **live** albums
> — `User::albums()` filters out soft-deleted ones, even for a `super_admin`. To see a user's
> flagged albums, use `GET /albums?user_id={id}&is_deleted=1`.

### Albums

| Method | Endpoint | Description | Who can access |
|--------|----------|-------------|----------------|
| GET | `/albums/my` | List **the caller's own** albums | Base user |
| GET | `/albums` | List all albums (the admin/moderator view) | `moderator`+ |
| GET | `/albums/{id}` | Get album with photos and user info | Owner or `moderator`+ |
| POST | `/albums` | Create an album (owned by the caller) | Base user |
| PUT | `/albums/{id}` | Update an album | Owner or `moderator`+ |
| DELETE | `/albums/{id}` | Delete an album — see below | Owner, `moderator` or `admin`+ |
| POST | `/albums/{id}/restore` | Restore a soft-deleted album | `admin`+ |

### Photos

| Method | Endpoint | Description | Who can access |
|--------|----------|-------------|----------------|
| GET | `/albums/{albumId}/photos` | List the photos of an album | Album owner or `moderator`+ |
| POST | `/albums/{albumId}/photos` | Upload a photo to an album (`multipart/form-data`) | Album owner or `moderator`+ |
| GET | `/photos/{id}` | Get a single photo | Album owner or `moderator`+ |
| PUT | `/photos/{id}` | Update a photo (title only) | Album owner or `moderator`+ |
| DELETE | `/photos/{id}` | Delete a photo (removes its file, permanent) | Album owner or `moderator`+ |

### Roles & permissions

| Method | Endpoint | Description | Who can access |
|--------|----------|-------------|----------------|
| GET | `/roles` | List roles (name + description) | `admin`+ |
| GET | `/roles/{id}` | Get a role including its permissions | `super_admin` |
| POST | `/roles` | Compose a custom role from catalog permissions | `super_admin` |
| PUT | `/roles/{id}` | Update a role's description/permission set | `super_admin` |
| DELETE | `/roles/{id}` | Delete a custom role | `super_admin` |
| GET | `/permissions` | The permission catalog (to compose roles from) | `super_admin` |

Photos are always scoped to an album — there is no flat `GET /photos` listing. Uploads take `title` + `file` as `multipart/form-data`; the image (`jpg, jpeg, png, webp, gif, avif` extension — the actual content is re-validated by Imagick, so a renamed non-image still 422s) is converted to WebP (quality 80), resized to fit 500×500 preserving aspect ratio (never upscaled), and stored under `public/uploads/albums/{albumId}/`.

A photo's `url` field is built by [`PhotoUrlBuilder`](app/Services/PhotoUrlBuilder.php) and resolves differently depending on where the photo came from:

| Photo's `source` | `url` resolves to |
|---|---|
| `photo` (uploaded via the API) | `{BASE_URL}/uploads/albums/{albumId}/{file_name}` |
| `seed` (created by `make seed`) | `{BASE_URL}/default-images/{file_name}` — see the [Seeders](#seeders) note above; this directory ships empty |
| anything else | `{BASE_URL}/uploads/default/{file_name}` |

**Deleting an album** (`DELETE /albums/{id}`) is one endpoint with two outcomes decided by the caller's permissions:

- **Permanent** for whoever may delete it outright — its **owner**, or an **admin** (`album.delete.any`). The album, its photos and their files are removed (the on-disk directory cleanup is queued).
- **Soft** (pending review) for a **moderator** (`album.soft-delete.any`): the album is flagged (with an optional `{"reason": "..."}` body) instead of removed, and the request is idempotent. Soft-deleted albums are hidden from every listing by default and become a `404` for their owner until an admin restores them (`POST /albums/{id}/restore`). To review the queue, an admin lists them with `?is_deleted=1`.

```bash
curl -X POST http://localhost:8090/albums/1/photos \
  -H "Authorization: Bearer <token>" \
  -F "title=My Photo" \
  -F "file=@/path/to/image.jpg"
```

### Request Validation Limits

| Field | Constraint |
|---|---|
| `password` | 6–72 characters (72 is bcrypt's own limit) |
| `email` | ≤255 chars, valid email, unique (update excludes the record's own id) |
| `first_name` / `last_name` | ≤255 chars |
| album / photo `title` | ≤255 chars |
| album soft-delete `reason` | ≤255 chars, optional |
| role `name` | ≤64 chars, unique |
| photo upload `file` | extension in `jpg,jpeg,png,webp,gif,avif` (see the note above — content is re-checked) |
| `roles` (role assignment body) | must be **present**; `[]` is valid (revokes every role); an unknown role name → `422` |

### Response Format

Every response is a unified JSON envelope (wrapped automatically — endpoints never hand-build it):

**Success:**
```json
{
    "success": true,
    "data": {},
    "code": 200
}
```

**Error:** `data` is always `{"message": "...", "error": {...}}`, never `{}`:
```json
{
    "success": false,
    "data": {
        "message": "Album not found",
        "error": {}
    },
    "code": 404
}
```

A `ValidationException` (422) keeps `message` generic (`"An error occurred during execution"`) and
puts the field → messages map in `error`. Every other exception uses its own message in `error`'s
place and, only when `APP_DEBUG=true`, adds `file`/`line`/`trace` to `error` — with `APP_DEBUG=false`
a `500` additionally masks its message to `"An unexpected error occurred."` (`app/Exceptions/ApiExceptionRenderer.php`).

**Paginated list** (`GET /users`, `GET /albums`) — items are wrapped alongside a `pagination` block:
```json
{
    "success": true,
    "data": {
        "items": [
            { "id": 1, "title": "..." },
            { "id": 2, "title": "..." }
        ],
        "pagination": {
            "total": 100,
            "per_page": 20,
            "current_page": 1,
            "last_page": 5,
            "from": 1,
            "to": 20
        }
    },
    "code": 200
}
```

### List query parameters

The list endpoints (`GET /users`, `GET /albums`, `GET /albums/my`, `GET /albums/{albumId}/photos`, `GET /roles`) accept optional query parameters for pagination, sorting and filtering:

| Parameter | Description |
|-----------|-------------|
| `page` | Page number to return (default `1`). |
| `per_page` | Items per page, `1`–`100` (default `20`). |
| `sort` | Comma-separated attribute list; prefix an attribute with `-` for descending order (e.g. `sort=-created_at,title`). |
| *filters* | One parameter per filterable attribute (see below). |

Sortable / filterable attributes per resource:

| Resource | Sortable | Filterable |
|----------|----------|------------|
| Users | `id`, `first_name`, `last_name`, `email`, `created_at`, `updated_at` | `first_name`, `last_name`, `email` (partial match) |
| Albums | `id`, `user_id`, `title`, `created_at`, `updated_at` | `title` (partial match), `user_id` (exact), `is_deleted` (exact — the review queue on `GET /albums`) |
| Photos | `id`, `title`, `created_at` | `title` (partial match) |
| Roles | `id`, `name` | `name` (partial match) |

An unknown `sort` attribute or an out-of-range `per_page` returns `422`. Example:

```bash
curl "http://localhost:8090/users?first_name=jo&sort=-created_at&per_page=50&page=2" \
  -H "Authorization: Bearer <token>"
```

A few edge cases worth knowing:

- **Default order is `id` ascending** on every list endpoint when `sort` is omitted, or resolves to
  no whitelisted field.
- **An out-of-range `page` returns an empty `items` array**, not the last valid page.
- **`pagination.last_page` is `0`** for an empty result set (`total: 0`) — a deliberate departure
  from the framework default of `1`.
- **LIKE-filter values are escaped**: literal `%`, `_` and `\` in `first_name`, `title`, etc. are
  matched as literal characters, not SQL wildcards.
- An empty filter value (`?title=`) is treated as **absent**, never as `title = NULL`.
