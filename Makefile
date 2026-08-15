DC  := docker compose
WEB := $(DC) exec -T web
# laravel/pao only detects an AI agent via the calling process's own
# environment, which docker compose exec does not forward into the container
# — force it on so `make test*` gets pao's compact output when run by an agent.
WEB_PAO := $(DC) exec -T -e PAO_FORCE=1 web
# The coverage run turns pao off: it injects --no-output, which suppresses the
# failure detail you need when the gate goes red, and its JSON blob would bury
# the gate's own per-file report.
WEB_COV := $(DC) exec -T -e PAO_DISABLE=1 web

.PHONY: help init setup up down restart rebuild logs sh \
        migrate migrate-main migrate-test \
        seed seed-clear \
        refresh-token-prune rbac-assign \
        test test-unit test-functional test-one \
        coverage coverage-html \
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
	@echo "  coverage             Run the suite with coverage and enforce the 100% gate"
	@echo "  coverage-html        Same as coverage, then print the HTML report path"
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

# Both suites must run in ONE phpunit process: coverage is merged across suites
# at the end of the run, so two separate runs would have the second overwrite
# the first.
#
# This deliberately does NOT go through `php artisan test`. Collision's
# TestCommand re-execs `php vendor/phpunit/phpunit/phpunit` in a child process,
# forwarding argv and two COLLISION_* env vars but NOT the parent's `-d` ini
# overrides — so `php -d pcov.enabled=1 artisan test --coverage` would pass
# Collision's driver check in the parent and then silently collect nothing in
# the child. Calling PHPUnit directly is equivalent in every other respect: the
# child artisan spawns bootstraps the app the same way, via tests/bootstrap.php.
#
# The report destinations are on the command line, not in phpunit.xml: PHPUnit
# skips the whole test run when a report is configured but no driver is loaded,
# and pcov ships disabled in the image (see the Dockerfile), so putting them
# there would break `make test`.
coverage:
	$(WEB_COV) php -d pcov.enabled=1 vendor/bin/phpunit \
		--coverage-clover tests/_output/coverage.xml \
		--coverage-html tests/_output/coverage
	$(WEB_COV) php tests/bin/coverage-check.php tests/_output/coverage.xml

coverage-html: coverage
	@echo "HTML report: tests/_output/coverage/index.html"

cs-check:
	$(WEB) php vendor/bin/php-cs-fixer fix --dry-run --diff

cs-fix:
	$(WEB) php vendor/bin/php-cs-fixer fix

stan:
	$(WEB) php vendor/bin/phpstan analyse --no-progress --memory-limit=512M
