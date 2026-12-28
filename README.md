# Lick & Bite Kitchen + PITCH & THREAD — Unified Business Platform

A unified, multi-brand Laravel + React + TypeScript + PostgreSQL 16 business platform engineered by **VisioReach Concepts** for **OGUNBAYOR ABIDEMI Micheal**, serving two distinct brands operating across **Osogbo** and **Ilesha** from one modular backend and central Filament administration dashboard:

- **Lick & Bite Kitchen** (`https://<YOUR_MAIN_DOMAIN>`) — Restaurant menu ordering (delivery & pickup), shared menu with optional per-branch availability overrides, flat-fee delivery zones, and branch-configurable dine-in reservations.
- **PITCH & THREAD** (`https://jerseys.<YOUR_MAIN_DOMAIN>`) — Football jersey retail storefront with size/edition variations, independent Osogbo & Ilesha stock tracking, PostgreSQL row-locked inventory reservations, and late-payment reconciliation.
- **Central Administration Dashboard** (`https://<YOUR_MAIN_DOMAIN>/admin`) — Role- and branch-scoped Filament v5 control panel with unified reporting, CSV exports, user/role management, and immutable audit logs.
- **Dispatch Rider Portal** (`https://<YOUR_MAIN_DOMAIN>/rider`) — Mobile-first web interface for shared branch dispatch and honest browser-based live GPS tracking (Leaflet + OpenStreetMap).

---

## Technology Stack

| Layer | Technology |
| :--- | :--- |
| **Backend** | Laravel 13, PHP 8.3–8.5, Eloquent ORM, Form Requests, Laravel Policies |
| **Frontend** | React 19, TypeScript, Inertia.js, Tailwind CSS v4, shadcn/ui |
| **Database** | PostgreSQL 16 (transactions, `SELECT ... FOR UPDATE`, partial unique indexes, `CHECK` constraints) |
| **Administration** | Filament v5, Spatie Laravel Permission (7 roles, 26 permissions) |
| **Payments** | Paystack (server-side initialization, verification, HMAC-SHA512 webhooks) + per-business Pay on Delivery / Pay on Pickup |
| **Maps & Tracking** | Leaflet + OpenStreetMap tiles + Browser Geolocation API |

---

## Handover Documentation Index

| Document | Audience | Purpose |
| :--- | :--- | :--- |
| [docs/TECHNICAL_ARCHITECTURE.md](docs/TECHNICAL_ARCHITECTURE.md) | Developers / Architects | System design, schema, locking, payments, dispatch, security |
| [docs/DEPLOYMENT_GUIDE.md](docs/DEPLOYMENT_GUIDE.md) | DevOps / Developers | Linux VPS installation, Nginx, SSL, DNS, queues, backups, rollback |
| [docs/ADMIN_GUIDE.md](docs/ADMIN_GUIDE.md) | Owner, Managers & Staff | Filament administration workflows and role boundaries |
| [docs/USER_GUIDE.md](docs/USER_GUIDE.md) | Customers & Dispatch Riders | Storefront ordering, reservations, tracking, and `/rider` portal |
| [docs/SECURITY_AND_OPERATIONS.md](docs/SECURITY_AND_OPERATIONS.md) | Owner & Operations | Security controls, backups, reconciliation, GPS privacy, maintenance |
| [docs/CLIENT_HANDOVER_CHECKLIST.md](docs/CLIENT_HANDOVER_CHECKLIST.md) | Client & VisioReach | Outstanding business content vs. technical setup items |
| [docs/STAGING_ACCEPTANCE_CHECKLIST.md](docs/STAGING_ACCEPTANCE_CHECKLIST.md) | QA / Project Lead | Pre-production staging verification checklist (unchecked until staging) |

---

## Local Development Setup

```bash
# 1. Install dependencies
composer install
npm install

# 2. Configure environment (PostgreSQL 16 + local .test hostnames)
cp .env.example .env
php artisan key:generate

# 3. Run migrations & base seeders
php artisan migrate
php artisan db:seed

# 4. Build frontend assets
npm run build
```

### Verification Commands

```bash
# Full PostgreSQL 16 automated test suite
php artisan test

# Static analysis, formatting, TypeScript & production build
vendor/bin/phpstan analyse --memory-limit=512M --no-progress
vendor/bin/pint --test
npm run types:check
npm run build
```

---

**Project Owner / Developer:** Gideon Oluwatobi (Dahfaith) — **VisioReach Concepts**  
**Client:** OGUNBAYOR ABIDEMI Micheal
