#!/bin/bash

if [ ! -f .env ]; then
    echo "❌ .env not found. Run ./init.sh first."
    exit 1
fi

set -a
source .env
set +a

echo "📦 Running docker..."
docker compose up -d

echo "⏳ Waiting for MySQL to be ready..."
until docker compose exec db mysqladmin ping -u${DB_USERNAME} -p"${DB_PASSWORD}" --silent 2>/dev/null; do
    echo "MySQL is not ready yet, waiting..."
    sleep 2
done
echo "✅ MySQL is ready!"

echo "📦 Installing composer dependencies..."
docker compose exec web composer install

echo "🔑 Ensuring app key..."
docker compose exec web php artisan key:generate --ansi --force

echo "🔐 Setting permissions..."
# photo uploads land in public/uploads/albums (prod/dev) and, for the test
# suite, under storage/app/testing — both must exist and be writable by the
# web server / test runner.
docker compose exec web mkdir -p storage bootstrap/cache public/uploads/albums storage/app/testing/uploads/albums
docker compose exec web chmod -R 777 storage bootstrap/cache public/uploads

echo "🗄️  Setting up databases..."

echo "Creating main database: ${DB_DATABASE}..."
docker compose exec db mysql -u${DB_USERNAME} -p"${DB_PASSWORD}" -e "CREATE DATABASE IF NOT EXISTS \`${DB_DATABASE}\`;"

echo "Creating test database: ${TEST_DB_DATABASE}..."
docker compose exec db mysql -u${DB_USERNAME} -p"${DB_PASSWORD}" -e "CREATE DATABASE IF NOT EXISTS \`${TEST_DB_DATABASE}\`;"

echo "🔄 Running migrations for main database..."
docker compose exec web php artisan migrate --force

echo "🔄 Running migrations for test database..."
docker compose exec web php artisan migrate --force --database=mysql_testing

echo "✅ Databases ready!"

# The RBAC permission catalog and the three system roles (moderator/admin/
# super_admin) are seeded by the migrations above. A fresh account has no role
# (a base user); appoint the first super admin once you have registered one:
echo "👑 To appoint the first super admin, register a user and then run:"
echo "     make rbac-assign role=super_admin email=<their-email>"
