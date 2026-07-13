#!/bin/sh
# Entrypoint for the `cron` compose service: prepare the environment cron jobs
# need, install the schedule, then run the daemon in the foreground.
set -e

# cron executes jobs with a near-empty environment, so snapshot the container's
# runtime config (DB creds, JWT secret, …) into a file each job sources before
# running. Values are single-quoted so spaces/specials survive.
printenv \
  | grep -E '^(APP_|DB_|TEST_DB_|JWT_|LOGIN_RATE_|QUEUE_|CACHE_)' \
  | sed -E "s/^([^=]+)=(.*)$/export \1='\2'/" > /etc/container-env

# Laravel's own scheduler decides what actually runs and when (see
# routes/console.php) — cron's only job is to invoke it every minute.
printf '* * * * * root . /etc/container-env; cd /var/www/html && /usr/local/bin/php artisan schedule:run >> /proc/1/fd/1 2>&1\n' \
  > /etc/cron.d/app-cron
chmod 0644 /etc/cron.d/app-cron

echo "[cron] environment prepared; running Laravel's scheduler every minute"

# foreground so the container stays alive and job output streams to docker logs
exec cron -f
