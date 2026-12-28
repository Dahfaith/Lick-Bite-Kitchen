# Production Deployment Guide — Lick & Bite Kitchen + PITCH & THREAD

**Target Environment:** Linux VPS (Ubuntu 24.04 LTS recommended, 2 vCPU / 4 GB RAM minimum)  
**Architecture:** Single Laravel 13 modular monolith serving both `YOUR_MAIN_DOMAIN` (Lick & Bite Kitchen, `/admin`, `/rider`) and `YOUR_JERSEY_SUBDOMAIN` (PITCH & THREAD) backed by PostgreSQL 16.

> **Important:** Do not hardcode a domain anywhere in application code. All hostnames are controlled exclusively via `.env`.

---

## 1. Server Requirements

- **OS:** Ubuntu 24.04 LTS (or Debian 12)
- **PHP:** 8.3, 8.4, or 8.5 (`php-fpm` + CLI) with required extensions:
  `pdo_pgsql`, `pgsql`, `mbstring`, `openssl`, `fileinfo`, `curl`, `zip`, `bcmath`, `intl`, `xml`, `gd`
- **Database:** PostgreSQL 16
- **Web Server:** Nginx
- **Process Manager:** Supervisor (queue workers)
- **SSL:** Certbot (Let's Encrypt)
- **Build Tools (for deploy/CI):** Composer 2.x, Node.js 22/24 LTS + npm

---

## 2. DNS Requirements (Once Domain Is Purchased)

Create the following DNS records pointing to your VPS public IPv4 (and IPv6 if applicable):

| Type | Host / Name | Target | Purpose |
| :--- | :--- | :--- | :--- |
| `A` | `@` (`YOUR_MAIN_DOMAIN`) | `<VPS_IP>` | Lick & Bite Kitchen storefront, `/admin`, `/rider`, `/webhooks/paystack` |
| `A` | `www` | `<VPS_IP>` | Optional redirect to apex |
| `A` | `jerseys` (`YOUR_JERSEY_SUBDOMAIN`) | `<VPS_IP>` | PITCH & THREAD storefront |

---

## 3. Production `.env` Configuration

Copy `.env.example` to `.env` on the server (`chmod 600 .env`) and set:

```dotenv
APP_NAME="Lick & Bite Platform"
APP_ENV=production
APP_KEY=base64:... # generate with: php artisan key:generate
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

PAYSTACK_PUBLIC_KEY=<LIVE_OR_TEST_PUBLIC_KEY>
PAYSTACK_SECRET_KEY=<LIVE_OR_TEST_SECRET_KEY>
PAYSTACK_BASE_URL=https://api.paystack.co
```

> **Paystack Webhook URL:** Configure `https://YOUR_MAIN_DOMAIN/webhooks/paystack` in the Paystack Dashboard once SSL is active.

---

## 4. Exact Initial Deployment Commands

```bash
# 1. Clone repository into /var/www/lick-and-bite
cd /var/www
git clone https://github.com/Dahfaith/Lick-Bite-Kitchen.git lick-and-bite
cd lick-and-bite

# 2. Install backend & frontend dependencies
composer install --no-dev --optimize-autoloader
npm ci
npm run build

# 3. Prepare environment & key (edit .env first)
cp .env.example .env
php artisan key:generate

# 4. Run database migrations & base seeders (roles, permissions, businesses, branches)
php artisan migrate --force
php artisan db:seed --force

# 5. Link public storage and cache Laravel configuration
php artisan storage:link
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan filament:optimize

# 6. Permissions for Nginx / PHP-FPM (www-data)
chown -R www-data:www-data storage bootstrap/cache
chmod -R 775 storage bootstrap/cache
```

---

## 5. Nginx, SSL, Queue Worker & Scheduler

1. Copy [deploy/nginx/platform.conf.example](file:///c:/Users/owner/Documents/Lick%20&%20Bite%20Kitchen/deploy/nginx/platform.conf.example) to `/etc/nginx/sites-available/lick-and-bite.conf`, replace `YOUR_MAIN_DOMAIN` and `YOUR_JERSEY_SUBDOMAIN`, enable it, and reload Nginx:
   ```bash
   sudo ln -s /etc/nginx/sites-available/lick-and-bite.conf /etc/nginx/sites-enabled/
   sudo nginx -t && sudo systemctl reload nginx
   ```
2. Issue HTTPS certificate covering both hostnames (required for browser GPS on `/rider` and secure cookies):
   ```bash
   sudo certbot --nginx -d YOUR_MAIN_DOMAIN -d jerseys.YOUR_MAIN_DOMAIN
   ```
3. Configure Supervisor using [deploy/supervisor/laravel-worker.conf.example](file:///c:/Users/owner/Documents/Lick%20&%20Bite%20Kitchen/deploy/supervisor/laravel-worker.conf.example):
   ```bash
   sudo cp deploy/supervisor/laravel-worker.conf.example /etc/supervisor/conf.d/lick-and-bite-worker.conf
   sudo supervisorctl reread && sudo supervisorctl update && sudo supervisorctl start lick-and-bite-worker:*
   ```
4. Add Laravel scheduler cron entry for `www-data` (`sudo crontab -u www-data -e`):
   ```cron
   * * * * * cd /var/www/lick-and-bite && php artisan schedule:run >> /dev/null 2>&1
   ```
   This runs `inventory:release-expired` every minute (15-min Paystack hold & offline deadline expiry) and `dispatch:prune-locations --days=30` daily at 03:00 WAT.

---

## 6. Database Backup & Restoration Strategy

### Automated Daily PostgreSQL Backup (Cron at 02:00 WAT)
```bash
mkdir -p /var/backups/postgresql
chmod 700 /var/backups/postgresql
```
Cron entry (`/etc/cron.d/lick-and-bite-pg-backup`):
```cron
0 2 * * * postgres pg_dump -Fc --no-owner lick_and_bite_prod > /var/backups/postgresql/lick_and_bite_$(date +\%Y\%m\%d_\%H\%M).dump && find /var/backups/postgresql -name "*.dump" -mtime +14 -delete
```

### Verified Restoration Procedure
```bash
# 1. Put application in maintenance mode
php artisan down

# 2. Restore into a clean target database
sudo -u postgres dropdb --if-exists lick_and_bite_prod_restore
sudo -u postgres createdb -O lick_and_bite_app lick_and_bite_prod_restore
sudo -u postgres pg_restore -d lick_and_bite_prod_restore --no-owner /var/backups/postgresql/<BACKUP_FILE>.dump

# 3. Verify row counts, swap DB name (or update DB_DATABASE), and bring app back up
php artisan up
```

---

## 7. Release Update & Rollback Procedure

### Standard Release Update
```bash
cd /var/www/lick-and-bite
php artisan down --retry=30
git fetch origin main
git checkout <RELEASE_COMMIT_OR_TAG>
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan optimize:clear
php artisan config:cache && php artisan route:cache && php artisan view:cache && php artisan filament:optimize
sudo supervisorctl restart lick-and-bite-worker:*
php artisan up
```

### Rollback Procedure
```bash
cd /var/www/lick-and-bite
php artisan down --retry=30
git checkout <PREVIOUS_KNOWN_GOOD_COMMIT>
composer install --no-dev --optimize-autoloader
npm ci && npm run build
# Only roll back migrations if a schema change in the failed release must be reverted (restore pg_dump backup if destructive)
php artisan optimize:clear
php artisan config:cache && php artisan route:cache && php artisan view:cache && php artisan filament:optimize
sudo supervisorctl restart lick-and-bite-worker:*
php artisan up
```
