<?php

use Dotenv\Dotenv;

require __DIR__.'/../vendor/autoload.php';

// docker-compose's `env_file: .env` injects the whole .env (APP_ENV=local,
// DB_CONNECTION=mysql, …) into the container as real OS environment variables,
// so they land in $_SERVER/$_ENV/getenv() before PHPUnit runs. Laravel's Env
// reader consults $_SERVER first, and its own `.env.testing` load uses
// safeLoad() (never overrides an already-set var) — so without intervention
// the suite would run in the `local` environment against the MAIN database.
//
// phpunit.xml's <env force="true"> entries only set $_ENV (not $_SERVER), so
// they lose to the container's $_SERVER values. Loading `.env.testing`
// *mutably* here — before Laravel bootstraps — overrides putenv/$_ENV/$_SERVER
// alike, so the test environment (isolated test database, storage-rooted
// uploads, sync queue, array cache) reliably wins.
Dotenv::createMutable(dirname(__DIR__), '.env.testing')->load();
