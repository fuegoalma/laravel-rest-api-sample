# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

Laravel (latest) REST API for **users, albums and photos** with JWT authentication, a custom flat RBAC layer, Imagick-based photo processing, and a unified `{success, data, code}` response envelope. PHP 8.4, MySQL 8, everything runs inside Docker (Compose **v2** — invoke it as `docker compose`, with a space, not the legacy `docker-compose`) — all PHP/artisan commands must be executed through `docker compose exec web` (use the `Makefile` shortcuts below, e.g. `make test` instead of typing the full command).

The environment is defined by a single multi-stage `Dockerfile` (`base` → `dev` → `prod`); the **Imagick** extension (used for photo uploads) plus `pdo_mysql`/`mysqli`/`pcntl` (the queue worker's graceful shutdown) and Composer are baked into the `base` stage. `docker-compose.yml` builds the `dev` stage (`target: dev`) and bind-mounts the project directory, so `composer install` and the code live on the host and container startup is instant; the CD pipeline builds the self-contained `prod` stage. Keep the `Dockerfile`'s `base` stage as the single source of truth for the runtime — don't reintroduce runtime extension installs in compose.

Alongside `web` there are two supporting services that reuse the same image (shared `image: laravel-app:dev` name → built once):

- **`cron`** — its entrypoint (`docker/cron/entrypoint.sh`) runs a single cron line, `* * * * * php artisan schedule:run`; Laravel's own scheduler (`routes/console.php`) decides what actually fires (currently just the daily `refresh-token:prune`). Watch it with `docker compose logs cron`.
- **`worker`** — runs the long-running `php artisan queue:work --tries=3` instead of Apache, with `restart: unless-stopped` — see **Background jobs**.

`make rebuild` builds the image and (re)starts `web`, `cron` and `worker`.

> This project was migrated from a Yii2 implementation; the original still lives in `yii2-version/` as historical reference and will be removed. PHP is pinned to **8.4** (not 8.5): PHP 8.5's `ext-dom` gained a hard build dependency on a bundled `lexbor` extension that `docker-php-ext-install` cannot produce as a loadable module on Debian trixie, and `ext-dom` is required by PHPUnit.

## Codebase Navigation (CodeGraph) and rtk — mandatory tooling

**CodeGraph and rtk are mandatory, not optional.** Fall back to direct tools (`grep`, `find`, reading whole files, raw `git`/shell commands) **only** when CodeGraph/rtk can't answer the question — e.g. the index is stale and `codegraph sync` doesn't fix it, or the operation genuinely has no `rtk`/CodeGraph equivalent. Don't reach for the direct tool first "to be safe" — that's the token cost these tools exist to avoid.

This repo has a [CodeGraph](https://github.com/colbymchenry/codegraph) index (`.codegraph/`, local-only, gitignored). **Use it instead of `grep`/`find`/reading whole files** when the question is "where is X" / "who calls X" / "what does X touch" — it answers directly from the index instead of spending tokens scanning file contents:

- `codegraph query "<name>"` — find a symbol (class/method/interface/file) by name.
- `codegraph explore "<question>"` — relevant symbols' source + call paths for an area, in one shot (e.g. `codegraph explore "how are refresh tokens rotated"`).
- `codegraph node <name>` — one symbol's source plus its callers/callees.
- `codegraph callers <symbol>` / `codegraph callees <symbol>` — who calls a method / what it calls.
- `codegraph impact <symbol>` — what else would be affected by changing a symbol (use before refactoring a shared class like `BaseCrudService`, `ApiController`, `BaseRepository`, or a contract in `app/Contracts/`).
- `codegraph affected <files...>` — which test files cover a set of changed source files.

Run `codegraph sync` after a batch of edits (or `codegraph status` to check if the index is stale) so later lookups reflect the current code. Still use `Read`/`Edit` for the actual file content once you know where to look — CodeGraph replaces the *searching*, not the reading.

**rtk** (Rust Token Killer, see `~/.claude/RTK.md`) is the token-optimized proxy for everyday dev/CLI operations (git, etc.) — a Claude Code hook transparently rewrites commands (e.g. `git status` → `rtk git status`) so it's used by default at zero extra effort, but meta commands (`rtk gain`, `rtk gain --history`, `rtk discover`, `rtk proxy <cmd>`) must be invoked directly. Only fall back to the raw/unfiltered command (`rtk proxy <cmd>`, or bypassing rtk entirely) when rtk can't handle the case — don't do it as a default habit.

**All code MUST follow SOLID, DRY, and KISS.** Non-negotiable for every change: no duplicated logic (extract shared code into base classes/traits/helpers, including tests), depend on the interfaces in `app/Contracts/` rather than concretions, keep each class to a single responsibility, and prefer the simplest design that works — don't add abstractions for hypothetical future needs. When touching existing code that violates these principles, fix the violation rather than extending it.

## Commands

All PHP/artisan commands run inside the `web` container; use the `Makefile` shortcuts (`make help` lists all of them) instead of typing `docker compose exec web ...` by hand:

```bash
# First-time setup
./init.sh          # creates .env from .env.example
./setup.sh         # starts Docker, composer install, key:generate, creates main + test DBs, migrates both, prepares upload dirs

# Migrations (two DBs: main and test — keep both migrated)
make migrate                  # both DBs (main + test)
make migrate-main             # main DB only      (php artisan migrate --force)
make migrate-test             # test DB only      (--database=mysql_testing)

# Seed / maintenance
make seed [count=N]           # seeder:create (default 10)
make seed-clear               # seeder:clear
make refresh-token-prune      # delete expired refresh tokens (also runs daily via cron)
make rbac-assign role=super_admin email=<email>   # bootstrap the first super admin

# Tests (PHPUnit, run against the mysql_testing connection)
make test                     # all
make test-unit                # unit only
make test-functional          # feature only
make test-one class=<TestClass[::testMethod]>     # one class/test

# Quality gates
make cs-check / cs-fix        # PHP CS Fixer (PSR-12)
make stan                     # PHPStan (Larastan), level 5
```

The `Makefile` wraps `docker compose exec -T web ...` (see `make sh` for an interactive shell into the container, which keeps a TTY). Adding a new recurring command should get a `Makefile` target rather than being typed out in full each time.

App is served at http://localhost:8090, phpMyAdmin at http://localhost:8091, MySQL on host port 3310. Ports were shifted off the Yii2 defaults (8084/8085/3307) so both stacks can run side by side.

## Architecture

Layered flow for every endpoint: **Controller → FormRequest → Service → Repository → Eloquent Model**, with interfaces in `app/Contracts/` defining the service and repository shapes.

- `app/Http/Controllers/Api/ApiController.php` — abstract base. Constructor-injects an `ApiServiceInterface` (`$service`) and an `AccessControlInterface` (`$access`), and provides the generic **`show`**/**`destroy`** actions plus the `{items, pagination}` list shape via `paginatedResponse()` (`PaginationMeta::fromPaginator()`). It gates member actions through `requireMemberAccess()` (calls `assertVisible()`, then `access->requireOn(<resource>.<action>, $model)`) and collection actions through `requireCollectionAccess()` (`.index.any` / `.create`). Concrete controllers implement `accessResource()` (the permission-name prefix, e.g. `'album'`) and `resource()` (the model → `JsonResource` mapping) and declare their own `index`/`store`/`update` — each of those three needs its own type-hinted FormRequest for Laravel's automatic validation, so (unlike Yii's base controller) they can't be generalized in the base. `RolesController` overrides the gate methods (its permissions — `role.index`/`role.view`/`role.manage`/`role.assign` — don't follow the standard `<resource>.<action>[.any]` naming); `AlbumsController`/`PhotosController` mix in `Concerns/AlbumVisibilityTrait` to override `assertVisible()` (a soft-deleted album is a 404 outside the review audience).
- `PhotosController` — photos are a **child resource of albums**, so listing and creation are nested (`GET|POST /albums/{albumId}/photos`) while member actions stay flat (`GET|PUT|DELETE /photos/{id}`); there is deliberately no flat `/photos` listing (the `apiResource` is `->only(['show','update','destroy'])`). `index(int $albumId)`/`store(int $albumId)` pin the album scope via `PhotoService::getByAlbum()`/`createInAlbum()`; `show`/`update`/`destroy` reuse the generic base actions. `PhotoService` additionally depends on `AlbumRepository` (to 404 on a missing album) and `ImageProcessorInterface` (`ImageProcessor`'s contract in `app/Contracts/Service/`).
- `app/Services/` — `readonly` classes implementing the `*ServiceInterface` contracts; business logic. They throw `Symfony\...\NotFoundHttpException` (404) / `AccessDeniedHttpException` (403) / `ConflictHttpException` (409), or `Illuminate\Validation\ValidationException` (422) — all rendered into the unified envelope by the exception handler. `BaseCrudService` holds the shared `findOrFail()`/`delete()` plumbing; concrete services declare their `modelClass()` and add resource-specific logic.
- `app/Repositories/` — implement `ApiRepositoryInterface`, extending `BaseRepository`; all DB access (Eloquent query builder). `getAllDP(?SearchCriteria)` builds the paginator (default page size 20) from the criteria: forced `scope` conditions, user `filters` (empty operands skipped, mirroring Yii's `andFilterWhere`), `likeFilters` (LIKE wildcards `%`/`_`/`\` escaped so they match literally), `orderBy`, and page size. View relations are eager-loaded **only** in `findById()` (a single-resource view), never on index listings.
- `app/Http/Requests/` — `FormRequest` classes extending `ApiFormRequest`. Two flavours:
  - **Write forms** (`*CreateRequest`/`*UpdateRequest`, often over a shared per-resource `*FormRequest` base): validate body params. Create adds `required`; update is partial (`sometimes`). Laravel's `validated()` already returns only the keys present in the request, so server-managed fields (`auth_key`, `access_token`, `password_hash` — clients send plain `password`, hashed in `UserService`) can't be set. Album ownership is also server-managed: `AlbumCreateRequest` omits `user_id`, so the controller forces the album to the authenticated caller and update can never reassign it. Email uniqueness is validated at the form level (`UserCreateRequest` plain unique; `UserUpdateRequest` excludes the record's own id).
  - **Search forms** (`app/Http/Requests/Search/ApiSearchRequest` + per-resource `*SearchRequest`): validate the *query* params of index endpoints (`sort`, `per_page` ≤ 100, one attribute per filter) and produce a `SearchCriteria` DTO. Each resource declares a `sortableAttributes()` whitelist (an unknown `sort` field 422s) and `likeAttributes()`/`exactAttributes()` for filtering; a `-` prefix means descending.
- `app/Models/` — Eloquent models (`User`, `Album`, `Photo`, `Role`, `Permission`, `RefreshToken`). `Album`/`Photo`/`User` implement `OwnableInterface::getOwnerId()` (so the RBAC ownership check needs no `instanceof` switch). `Photo::getUrl()` delegates to `App\Services\PhotoUrlBuilder` (the single source of truth for a photo's URL — never hand-concatenate one; a seeded photo and an uploaded one resolve differently).
- `app/DTOs/` — `readonly` DTOs: `TokenResponse`, `SearchCriteria`, `PaginationMeta`, `AlbumViewResponse`, `HealthCheckResult`, `BasicResponse`.

**Photo uploads**: `POST /albums/{id}/photos` is `multipart/form-data` (`title` + `file`; extension whitelist `jpg,jpeg,png,webp,gif,avif`, validated by `PhotoCreateRequest`). `app/Services/ImageProcessor.php` (Imagick) converts every upload to **WebP quality 80**, scaled to fit **500×500** preserving aspect ratio (never upscaled); it validates the real content (a renamed non-image 422s) and delegates persistence to an injected `League\Flysystem\FilesystemOperator`. The binding lives in `AppServiceProvider` (local adapter rooted at `public/uploads/albums`, or `storage/app/testing/uploads/albums` under the test environment) — swap for `AwsS3V3Adapter` to move to S3 with no code change. Files are keyed `<albumId>/<random>.webp`. `PhotoService::createInAlbum()` deletes the freshly-stored file if the DB insert then fails (no orphan files); `delete()` removes the row and its file together. `PhotoUpdateRequest` allows changing **only the title** — the album and stored file are immutable.

**Background jobs**: Laravel's native queue (`database` driver; `sync` in tests, so tests don't need a worker). Slow, retriable side-effects are enqueued instead of blocking the request. `app/Jobs/DeleteAlbumDirectoryJob.php` (`ShouldQueue`) cleans up an album's upload directory after a permanent delete; `AlbumService::purgeAlbums()` dispatches it inside the delete flow so a large delete never blocks the response and a failure is retried by the worker instead of aborting the teardown. (The Yii2 version had a hand-rolled `QueueInterface`/`DbQueue`/`SyncQueue` seam because `yiisoft/yii2-queue` conflicted with `symfony/process ^8`; Laravel has no such constraint, so the framework's own queue backs this directly.)

**Transactions & concurrency**: multi-row mutations run inside a DB transaction via the injected `TransactionRunnerInterface` (`app/Services/DbTransactionRunner.php` wraps `DB::transaction()`; unit tests pass an inline fake so services stay DB-free). `RoleService` (create/update/delete/assign) and `UserService::delete` (account + owned albums/photos/files) are wrapped. The RBAC last-role-manager invariant is made concurrency-safe by `RoleRepository::lockManageHolders()` — a `SELECT ... FOR UPDATE` on the `user_role` rows granting `role.manage`, taken inside the transaction before the count check, so concurrent mutations serialize instead of both passing the check and *together* removing the last manager.

**Authentication (two-token model)**: access tokens are **stateless**, refresh tokens are **stateful**. The split is deliberate — the access token is checked on every request (so it must be cheap = no DB hit), while the refresh token is checked rarely (once per access-token lifetime), which is exactly where we can afford DB state to gain **revocability**.

- **Access token** — a stateless HS256 JWT issued/validated by `app/Services/JwtService.php` (`firebase/php-jwt`; secret ≥ 32 chars from `JWT_SECRET`, TTL from `JWT_TTL`, both in `config/jwt.php`). The `jwt.auth` middleware (`app/Http/Middleware/JwtAuthenticate.php`) resolves the user from the token's `sub` claim — nothing is stored in the DB.
- **Refresh token** — an **opaque** high-entropy string (NOT a JWT), managed by `RefreshTokenService` over `RefreshTokenRepository` + the `refresh_tokens` table. Only the token's **SHA-256 hash** is stored (a DB leak exposes no usable tokens); the raw value is returned to the client once. Each row belongs to a **family** (`family_id` = one login session/device); the table has a unique index on `token_hash` and a `user_id` FK with `ON DELETE CASCADE`, so a deleted user's tokens vanish. TTL from `JWT_REFRESH_TTL` (default 30 days).
  - **Rotation + reuse detection** (`RefreshTokenService::consume()`): a refresh token is single-use — exchanging it revokes it (soft `revoked_at`, rows kept for reuse detection) and issues a successor in the same family. Presenting an already-revoked token means a copy is loose, so the **whole family is revoked** (forces re-login).

The auth flow lives in `AuthController` / `AuthService` (all endpoints public, all rate-limited). `AuthService` composes `UserService` (account creation), `RefreshTokenService` (refresh lifecycle) and `JwtService` (access tokens); its private `issueTokens()` returns the `TokenResponse` DTO (`access_token` + `refresh_token` + `token_type` + `expires_in`) for login/register/refresh:
- `POST /auth/login` — `LoginRequest` → bad credentials 401; starts a new token family.
- `POST /auth/register` — public self-registration (reuses `UserCreateRequest`, delegates to `UserService::create()`), then logs the user straight in → 201; duplicate email / missing field → 422.
- `POST /auth/refresh` — `RefreshTokenRequest` → `RefreshTokenService::consume()` issuing a fresh pair in the same family; unknown/expired/revoked token → 401.
- `POST /auth/logout` — revokes the presented token's **family** (this device). Best-effort and idempotent: unknown token → still 204.
- `POST /auth/logout-all` — revokes **every** family of the token's owner (all devices). Both logout endpoints return **204**.

**Authorization (RBAC)**: flat, no role hierarchy or inheritance. A role is a named set of permissions; a user may hold **several** roles and their effective permissions are the **union**. Storage is four own tables (not a package): `permissions` (catalog, `name` PK), `roles` (`is_system` protects the seeded roles), `role_permission`, `user_role` (all links cascade on delete) — created by `2026_07_12_000004` and seeded by `2026_07_12_000005`.

- **Permissions** are code-checked strings, so they live **only in migrations** (their lifecycle is the code's) — there is no create/update/delete for them, only `GET /permissions` (needs `permission.index`) for the role-composition UI. Catalog permissions are all `.any`-scoped "upgrades" (e.g. `album.update.any`, `photo.delete.any`, `user.index.any`, `role.manage`). Every new migration that adds a permission **must also grant it to `super_admin`** (defined as "holds every permission").
- **`app/Services/AccessControlService.php`** (`AccessControlInterface`, memoized per request, injected everywhere) answers the two questions controllers ask: `can('user.index.any')` (global) and `canOn('album.update', $model)` (per-record). `canOn` allows the action when a role grants the `.any` variant **or** the caller **owns** the subject and the ability is one of the implicit `OWN_ABILITIES` (own album/photo/profile — what a base user gets without any role; ownership resolved via `OwnableInterface::getOwnerId()`). Deliberately *not* ownership-granted: `user.view`/`user.delete` and all `*.index`. Because each action checks **only its own** permission, a custom role of just `photo.delete.any` can delete any photo without being able to view it. There is **no `user` role**: a roleless account is a "base user" with only implicit ownership abilities. `/users/me` and `/users/me/permissions` are the only never-gated endpoints (so any exotic role can still ask "who am I / what may I do").
- **The three system roles**: `moderator` (see all users; manage all albums but delete only via **soft-delete**; full photo access incl. permanent delete), `admin` (full user CRUD, permanent album delete + restore, `role.index`/`role.assign`), `super_admin` (everything, incl. `role.manage`).
- **Role API** (`RolesController` + `RoleService`): `GET /roles` (`role.index`), `GET /roles/{id}` (`role.view`, +permissions), create/update/delete (`role.manage`) composing a role from catalog permissions (unknown name → 422; system roles can be re-composed but not renamed/deleted → 422/409). Assignment is a child resource of users: `GET|PUT /users/{id}/roles` (`role.assign`; PUT is a full replacement, empty array revokes all). Two safety rules in `RoleService`: **anti-escalation** (a `role.assign` holder without `role.manage` can't grant/revoke any role carrying `role.manage`/`role.assign` — so an admin can't mint or demote admins) and the **last-role-manager invariant** (no operation may leave zero `role.manage` holders → 409). The same guards protect user mutation (an admin can't update/delete a `role.manage` holder's account; the last super admin can't delete themselves).
- **First super admin**: everything RBAC-driven needs an existing `role.manage` holder, so bootstrap from the console — `make rbac-assign role=super_admin email=<email>` (idempotent). Registration/user-creation assign **no** role.

**Pseudo-deletion of albums** (`albums.is_deleted` + optional `delete_reason`): `DELETE /albums/{id}` has one route, outcome by permission — permanent for whoever may delete outright (the owner, or `album.delete.any`; permanent wins if a role has both), soft (flag + optional `reason`, idempotent) for `album.soft-delete.any` only. Soft-deleted albums are hidden from every listing by default (`?is_deleted=1` surfaces the review queue for `album.index.any`) and are a 404 for their owner until an admin `POST /albums/{id}/restore` (`album.restore`). The review audience (`album.view.any`/`photo.view.any`) still sees them.

**Login rate limiting (brute-force protection)**: `app/Http/Middleware/LoginRateLimiter.php` (the `login.throttle` alias, attached to the `auth` route group) is a cache-backed limiter that throttles the auth endpoints per client IP, with an **independent counter per action** (login/register/refresh/logout don't share a budget) — max attempts / window from `LOGIN_RATE_LIMIT_ATTEMPTS`/`LOGIN_RATE_LIMIT_WINDOW` (defaults 5 / 60s, via `config/params.php`, injected in `AppServiceProvider`). Every request increments the counter and refreshes the window; exceeding it → 429 with a `Retry-After` header; a response < 400 (a success) resets the counter, while failures (401/422) do not. It uses the cache store (the `array` store under tests, cleared between tests) — deliberately **not** Laravel's built-in `throttle` middleware, whose semantics differ.

**Health check**: `GET /health` (`HealthController`, public, unauthenticated, no rate limiting) calls `HealthService::check()` (`HealthServiceInterface`), which runs `SELECT 1` against the injected `ConnectionInterface` and returns a `HealthCheckResult` DTO (`{"status": "ok"|"error", "checks": {"database": ...}}`). 200 when healthy, 503 otherwise (the 503 status is set explicitly and still wrapped by the envelope middleware).

**API documentation**: `resources/openapi/openapi.yaml` (OpenAPI 3.0) is the **single source of truth** for request/response shapes and RBAC gates — keep it in sync whenever an endpoint changes (there is no generated-from-code spec; the trade-off for zero code clutter is a hand-updated YAML). `DocsController` serves Swagger UI at `GET /docs` and the raw spec at `GET /docs/openapi.yaml`, both public and outside the JSON envelope.

**Response envelope**: every JSON response is `{"success": bool, "data": ..., "code": int}`. Success (and manually-set error statuses like Health's 503) are wrapped by `app/Http/Middleware/WrapJsonEnvelope.php`; uncaught exceptions are rendered in the same shape by `app/Exceptions/ApiExceptionRenderer.php` (registered in `bootstrap/app.php`), with file/line/trace only when `APP_DEBUG`. `JsonResource::withoutWrapping()` is set in `AppServiceProvider::boot()` so API Resources don't add a second `{"data": ...}`. New endpoints get the envelope automatically; don't hand-build it.

**Routing** (`routes/api.php`, registered with **no `/api` prefix** — `bootstrap/app.php` passes `apiPrefix: ''` to `withRouting()` so paths match the original Yii2 shape, e.g. `/health`, `/auth/login`, `/users`; `routes/web.php` has no routes, so any unmatched path renders a 404 through the same JSON envelope). Explicit routes (docs, health, auth, `users/me*`, `users/{id}/roles`, `albums/my`, `albums/{id}/restore`, nested `albums/{albumId}/photos`, `permissions`) are registered **before** the generic `apiResource` calls for `users`/`albums`/`roles`, since Laravel matches in registration order and a wildcard resource route (`users/{id}`) would otherwise swallow a literal path like `users/me`. Photos is a restricted resource (`show`/`update`/`destroy` only — listing/creation are nested under albums). Adding a resource means: migration, Eloquent model, repository + service (with contracts), create/update/search FormRequests, a controller extending `ApiController` that implements `accessResource()`+`resource()`, seeding its permissions in a migration (and granting them to `super_admin`), and registering its routes before the generic `apiResource` calls.

**Console commands** (`app/Console/Commands/`, auto-discovered): `rbac:assign` (`RbacAssign` — appoints the first super admin, idempotent), `seeder:create`/`seeder:clear` (`SeederCreate`/`SeederClear`), `refresh-token:prune` (`RefreshTokenPrune` — hard-deletes fully-expired `refresh_tokens` rows; still-valid revoked rows are kept for reuse detection). The scheduler (`routes/console.php`) runs `refresh-token:prune` daily at 03:30.

## Testing

PHPUnit (`tests/Unit`, `tests/Feature`). **Test config comes from `.env.testing`, loaded mutably by `tests/bootstrap.php`** — this is required because docker-compose injects the container's own environment (`APP_ENV=local`, `DB_CONNECTION=mysql`) which would otherwise win over `phpunit.xml`'s `<env>` block; the mutable load forces the test overrides (isolated `mysql_testing` database via `TEST_DB_DATABASE`, `sync` queue, `array` cache, a throwaway `JWT_SECRET`). `.env.testing` deliberately does **not** set the DB host/port/user/password — those are inherited so the same file works under Docker (host `db`) and CI (host `127.0.0.1`).

- Feature tests extend `Tests\TestCase`, which truncates per-test tables in `setUp()` (keeping the migration-seeded RBAC catalog/roles as reference data), authenticates as a `super_admin` fixture user (`auth.user@example.com`) with a Bearer token for every request (so the shared CRUD tests aren't blocked by RBAC; user-list totals include this user), and provides helpers: `actingAsUserWithRole($role, $overrides)` (pass `null` for a base user), `assignRole()`/`insertRole()`/`roleId()`, `insertRecord()`/`grabFromTable()`/`seeInTable()`/`dontSeeInTable()`, the fixture builders `insertAlbum()`/`insertPhoto()`, and the upload-dir helpers `uploadRoot()`/`albumDir()`/`createAlbumFile()` (the latter delegates to `AppServiceProvider::photoUploadRoot()`, so the test and production upload paths can never drift apart).
- Unit tests mock repositories (and `ImageProcessor` for `PhotoService`) — no DB. `RoleServiceTest`/`UserServiceTest` mix in the shared `Tests\Unit\Concerns\InteractsWithTransactions` trait (an inline `TransactionRunnerInterface` fake) so services stay DB-free.
- `PhotosTest` generates image fixtures with Imagick and asserts the stored file is WebP and correctly resized.

Keep the CI steps in sync with the `Makefile` targets (`cs-check`, `stan`, `test`) — they must stay runnable both ways.

## CI/CD & Static Analysis

**CI** (`.github/workflows/ci.yml`) runs on every push and pull request: `composer install`, then three gates — PHP CS Fixer (`--dry-run`), PHPStan/Larastan (level 5, `--memory-limit=512M`), and the full PHPUnit suite (`php artisan migrate --database=mysql_testing`, then `php artisan test`) against a MySQL 8 service. It runs natively on the runner (PHP 8.4 + Imagick via `shivammathur/setup-php`, with `dom`/`xml` for PHPUnit), not through Docker; DB/JWT/rate-limit config is passed as workflow `env:` (the DB connection details the test suite leaves to the environment; the throwaway `JWT_SECRET` comes from `.env.testing`, loaded mutably).

**CD** (`.github/workflows/cd.yml`) is chained to CI via `workflow_run` (triggers only after the **CI** workflow completes on `master`) and both its jobs guard on `github.event.workflow_run.conclusion == 'success'`, so a red CI never deploys. Two jobs: `build-image` builds the `prod` stage of the multi-stage `Dockerfile` (`composer install --no-dev` + baked app code, on top of the shared `base` stage) with buildx + GHA layer cache, then smoke-tests it (`php --version` inside the image); `deploy` runs through a `production` GitHub Environment (so it shows in the repo's Environments/Deployments tab) but the actual release is **simulated** (echoed steps) — this sample deliberately provisions no real server. The image is built with `push: false`/`load: true` (never pushed to a registry).

PHP CS Fixer config: `.php-cs-fixer.dist.php` (PSR-12). PHPStan config: `phpstan.neon.dist` (Larastan extension, level 5, scans `app`/`config`/`database`/`routes`). Fix real type errors rather than lowering the level or adding ignores.
