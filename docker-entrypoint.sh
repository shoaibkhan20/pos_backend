#!/usr/bin/env sh
set -e

cd /var/www/html

# Ensure storage directory structure exists (volume mount may be empty on first run)
mkdir -p storage/framework/cache/data
mkdir -p storage/framework/sessions
mkdir -p storage/framework/testing
mkdir -p storage/framework/views
mkdir -p storage/logs

# Ensure .env file exists. Laravel will read all configuration from the
# OS environment variables injected by Docker Compose, and write the
# generated APP_KEY here.
if [ ! -f .env ]; then
  touch .env
fi

# Ensure APP_KEY variable exists in .env so key:generate can replace it
if ! grep -q "^APP_KEY=" .env; then
  echo "APP_KEY=" >> .env
fi


# Generate APP_KEY if missing in .env
if ! grep -q "^APP_KEY=" .env || [ -z "$(grep "^APP_KEY=" .env | cut -d'=' -f2-)" ]; then
  php artisan key:generate --ansi --force
  export APP_KEY=$(grep "^APP_KEY=" .env | cut -d'=' -f2-)
fi


# Only run migrate + seed on first boot (marker file tracks this)
if [ ! -f storage/.migrated ]; then
  echo "First run detected — running migrations and seeders..."
  php artisan migrate --seed --force
  touch storage/.migrated
fi

php artisan config:cache
php artisan route:cache

exec php -d max_execution_time=0 artisan serve --host=0.0.0.0 --port=8000
