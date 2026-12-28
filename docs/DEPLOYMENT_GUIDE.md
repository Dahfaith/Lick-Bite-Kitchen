# Installation & Production Deployment Guide

**Target Environment:** Linux VPS (Ubuntu 24.04 LTS recommended, 2 vCPU / 4 GB RAM minimum)  
**Architecture:** Single Laravel 13 application serving both `YOUR_MAIN_DOMAIN` (Lick & Bite Kitchen, `/admin`, `/rider`) and `YOUR_JERSEY_SUBDOMAIN` (PITCH & THREAD) backed by PostgreSQL 16.

> **Important:** Never hardcode a domain in application code. All hostnames are configured strictly through `.env`.

---

## 1. Server & Runtime Requirements

- **OS:** Ubuntu 24.04 LTS (or Debian 12)
- **PHP:** 8.3, 8.4, or 8.5 (`php-fpm` + CLI) with extensions:
  `pdo_pgsql`, `pgsql`, `mbstring`, `openssl`, `fileinfo`, `curl`, `zip`, `bcmath`, `intl`, `xml`, `gd`
- **Database:** PostgreSQL 16
- **Build Tools:** Composer 2.x, Node.js 22/24 LTS + npm
- **Web Server & Process Management:** Nginx, Supervisor, Certbot (Let's Encrypt), Cron

---

## 2. DNS Configuration (Once Domain Is Purchased)

Point the following DNS records to your VPS public IP address:

| Type | Host / Name | Target | Purpose |
| :--- | :--- | :--- | :--- |
| `A` | `@` (`YOUR_MAIN_DOMAIN`) | `<VPS_IP>` | Lick & Bite Kitchen storefront, `/admin`, `/rider`, `/webhooks/paystack` |
| `A` | `www` | `<VPS_IP>` | Optional redirect to apex |
| `A` | `jerseys` (`YOUR_JERSEY_SUBDOMAIN`) | `<VPS_IP>` | PITCH & THREAD storefront |

---

## 3. PostgreSQL 16 Database Creation

```bash
sudo -u postgres psql -c "CREATE USER lick_and_bite_app WITH PASSWORD '<STRONG_UNIQUE_PASSWORD>';"
sudo -u postgres psql -c "CREATE DATABASE lick_and_bite_prod OWNER lick_and_bite_app ENCODING 'UTF8';"
```

---

## 4. Production `.env` Configuration

Copy `.env.example` to `.env` (`chmod 600 .env`) and populate real values on the server only (never commit `.env` to Git):

```dotenv
APP_NAME="Lick & Bite Platform"
APP_ENV=production
APP_KEY=base64:... # generated via: php artisan key:generate
APP_DEBUG=false
APP_TIMEZONE=Africa/Lagos

APP_SCHEME=https
APP_MAIN_DOMAIN=YOUR_MAIN_DOMAIN
APP_JERSEY_SUBDOMAIN=jerseys.YOUR_MAIN_DOMAIN
APP_URL=https://YOUR_MAIN_DOMAIN

LOG_CHANNEL=stack
LOG_STACK=daily
LOG_LEVEL=warning

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=lick_and_bite_prod
DB_USERNAME=lick_and_bite_app
DB_PASSWORD=<STRONG_UNIQUE_PASSWORD>

SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_ENCRYPT=true
SESSION_DOMAIN=.YOUR_MAIN_DOMAIN
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax

QUEUE_CONNECTION=database
CACHE_STORE=database
FILESYSTEM_DISK=local

MAIL_MAILER=smtp
MAIL_HOST=<SMTP_HOST>
MAIL_PORT=587
MAIL_USERNAME=<SMTP_USER>
MAIL_PASSWORD=<SMTP_PASSWORD>
MAIL_FROM_ADDRESS="orders@YOUR_MAIN_DOMAIN"
MAIL_FROM_NAME="Lick & Bite Platform"

PAYSTACK_RESERVATION_TTL_MINUTES=15
OFFLINE_CONFIRMATION_DEADLINE_HOURS=24
STALE_GPS_THRESHOLD_SECONDS=90

PAYSTACK_PUBLIC_KEY=<PAYSTACK_PUBLIC_KEY>
PAYSTACK_SECRET_KEY=<PAYSTACK_SECRET_KEY>
PAYSTACK_BASE_URL=https://api.paystack.co
```

> **Paystack Webhook URL:** Configure `https://YOUR_MAIN_DOMAIN/webhooks/paystack` in the Paystack Dashboard once HTTPS is active.

---

## 5. Initial Deployment Commands

```bash
cd /var/www
git clone https://github.com/Dahfaith/Lick-Bite-Kitchen.git lick-and-bite
cd lick-and-bite

composer install --no-dev --optimize-autoloader
npm ci
npm run build

cp .env.example .env
# Edit .env with production values above before running key:generate & migrate
php artisan key:generate
php artisan migrate --force
php artisan db:seed --force

php artisan storage:link
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan filament:optimize

chown -R www-data:www-data storage bootstrap/cache
chmod -R 775 storage bootstrap/cache
```

---

## 6. Nginx, SSL, Queue Workers & Laravel Scheduler

1. **Nginx:** Copy [deploy/nginx/platform.conf.example](../deploy/nginx/platform.conf.example) to `/etc/nginx/sites-available/lick-and-bite.conf`, replace `YOUR_MAIN_DOMAIN`, `YOUR_JERSEY_SUBDOMAIN`, and the PHP-FPM socket path, then enable and reload:
   ```bash
   sudo ln -s /etc/nginx/sites-available/lick-and-bite.conf /etc/nginx/sites-enabled/
   sudo nginx -t && sudo systemctl reload nginx
   ```
2. **HTTPS / SSL (Certbot):** Issue one certificate covering both domains (mandatory for secure cookies and mobile browser GPS):
   ```bash
   sudo certbot --nginx -d YOUR_MAIN_DOMAIN -d jerseys.YOUR_MAIN_DOMAIN
   ```
3. **Queue Worker (Supervisor):** Copy [deploy/supervisor/laravel-worker.conf.example](../deploy/supervisor/laravel-worker.conf.example) to `/etc/supervisor/conf.d/lick-and-bite-worker.conf` and start:
   ```bash
   sudo supervisorctl reread
   sudo supervisorctl update
   sudo supervisorctl start lick-and-bite-worker:*
   ```
4. **Laravel Scheduler (Cron):** Add to `www-data` crontab (`sudo crontab -u www-data -e`):
   ```cron
   * * * * * cd /var/www/lick-and-bite && php artisan schedule:run >> /dev/null 2>&1
   ```
   Scheduled jobs:
   - `inventory:release-expired` — every minute (releases expired 15-min Paystack holds & overdue offline holds).
   - `dispatch:prune-locations --days=30` — daily at 03:00 WAT (prunes GPS history older than 30 days).

---

## 7. Backup, Restoration & Rollback Procedures

### Daily Automated PostgreSQL Backup (02:00 WAT, 14-Day Retention)
```bash
sudo mkdir -p /var/backups/postgresql && sudo chmod 700 /var/backups/postgresql
```
Add `/etc/cron.d/lick-and-bite-pg-backup`:
```cron
0 2 * * * postgres pg_dump -Fc --no-owner lick_and_bite_prod > /var/backups/postgresql/lick_and_bite_$(date +\%Y\%m\%d_\%H\%M).dump && find /var/backups/postgresql -name "*.dump" -mtime +14 -delete
```

### Database Restoration
```bash
cd /var/www/lick-and-bite && php artisan down
sudo -u postgres dropdb --if-exists lick_and_bite_prod_restore
sudo -u postgres createdb -O lick_and_bite_app lick_and_bite_prod_restore
sudo -u postgres pg_restore -d lick_and_bite_prod_restore --no-owner /var/backups/postgresql/<BACKUP_FILE>.dump
# Verify restored data before swapping DB_DATABASE or renaming databases
php artisan up
```

### Application Release Update & Rollback
```bash
# Release Update
cd /var/www/lick-and-bite
php artisan down --retry=30
git fetch origin main && git checkout <RELEASE_COMMIT_OR_TAG>
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan optimize:clear
php artisan config:cache && php artisan route:cache && php artisan view:cache && php artisan filament:optimize
sudo supervisorctl restart lick-and-bite-worker:*
php artisan up

# Rollback to Previous Known-Good Commit
cd /var/www/lick-and-bite
php artisan down --retry=30
git checkout <PREVIOUS_KNOWN_GOOD_COMMIT>
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan optimize:clear
php artisan config:cache && php artisan route:cache && php artisan view:cache && php artisan filament:optimize
sudo supervisorctl restart lick-and-bite-worker:*
php artisan up
```
