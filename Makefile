DC  := docker compose
WEB := $(DC) exec -T web
# laravel/pao only detects an AI agent via the calling process's own
# environment, which docker compose exec does not forward into the container
# — force it on so `make test*` gets pao's compact output when run by an agent.
WEB_PAO := $(DC) exec -T -e PAO_FORCE=1 web

.PHONY: help init setup up down restart rebuild logs sh \
        migrate migrate-main migrate-test \
        seed seed-clear \
        refresh-token-prune rbac-assign \
        test test-unit test-functional test-one \
        cs-check cs-fix stan

help:
	@echo "Available targets:"
	@echo "  init                 Create .env from .env.example"
	@echo "  setup                Start Docker, install deps, create DBs, run migrations"
	@echo "  up / down / restart  Docker Compose lifecycle"
	@echo "  rebuild              Rebuild the web image via BuildKit/buildx (after changing the Dockerfile)"
	@echo "  logs                 Follow container logs"
	@echo "  sh                   Shell into the web container"
	@echo "  migrate              Run migrations on main + test DBs"
	@echo "  migrate-main         Run migrations on main DB only"
	@echo "  migrate-test         Run migrations on test DB only"
	@echo "  seed [count=N]       Seed the DB (default count: 10)"
	@echo "  seed-clear           Clear seeded data"
	@echo "  refresh-token-prune  Delete expired refresh tokens (run on a cron)"
	@echo "  rbac-assign role=<name> email=<email>   Assign a role to a user (bootstrap the first super_admin)"
	@echo "  test                 Run the full test suite"
	@echo "  test-unit            Run unit tests only"
	@echo "  test-functional      Run feature tests only"
	@echo "  test-one class=<TestClass[::testMethod]>   Run one class/test"
	@echo "  cs-check             Show PSR-12 code style violations (dry-run)"
	@echo "  cs-fix               Auto-fix PSR-12 code style violations"
	@echo "  stan                 Run PHPStan (Larastan) static analysis"

init:
	./init.sh

setup:
	./setup.sh

up:
	$(DC) up -d

down:
	$(DC) down

restart:
	$(DC) restart

rebuild:
	$(DC) build web
	$(DC) up -d web cron worker

logs:
	$(DC) logs -f

sh:
	$(DC) exec web sh

migrate: migrate-main migrate-test

migrate-main:
	$(WEB) php artisan migrate --force

migrate-test:
	$(WEB) php artisan migrate --force --database=mysql_testing

seed:
	$(WEB) php artisan seeder:create $(count)

seed-clear:
	$(WEB) php artisan seeder:clear

refresh-token-prune:
	$(WEB) php artisan refresh-token:prune

rbac-assign:
	$(WEB) php artisan rbac:assign "$(role)" "$(email)"

test:
	$(WEB_PAO) php artisan test

test-unit:
	$(WEB_PAO) php artisan test --testsuite=Unit

test-functional:
	$(WEB_PAO) php artisan test --testsuite=Feature

test-one:
	$(WEB_PAO) php artisan test --filter="$(class)"

cs-check:
	$(WEB) php vendor/bin/php-cs-fixer fix --dry-run --diff

cs-fix:
	$(WEB) php vendor/bin/php-cs-fixer fix

stan:
	$(WEB) php vendor/bin/phpstan analyse --no-progress --memory-limit=512M
