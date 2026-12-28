# Security & Operational Handover Guide

This document defines the security controls built into the platform and the ongoing operational practices required after deployment.

---

## 1. Credential & Secret Management

- **Zero Secrets in Git:** `.env` is excluded by `.gitignore`. Never commit database passwords, `APP_KEY`, Paystack secret keys, or SMTP credentials to GitHub or share them in documentation.
- **File Permissions:** Restrict production `.env` to `chmod 600` owned by the deployment/web user.
- **Key Rotation:** If a Paystack secret key, SMTP password, or database password is ever suspected of exposure, rotate it immediately in the provider dashboard and update `.env` followed by `php artisan config:cache`.

---

## 2. Account, Password & Privilege Security

- **Password Hashing:** Bcrypt (`BCRYPT_ROUNDS=12`).
- **Role Isolation:** All admin panel and rider routes enforce Spatie permissions and Laravel Policies server-side.
- **Super-Admin Protection:** `UserManagementService` and `UserPolicy` prevent non-super-admins from assigning the `super_admin` role or modifying/deactivating any `super_admin` account. The system also prevents self-deactivation and removing the last active `super_admin`.
- **Immediate Offboarding:** When a staff member or rider leaves the business, deactivate their account (`is_active = false`) in **Users & Roles** (or **Dispatch Riders**). Deactivation immediately blocks Filament admin access, report exports, and `/rider` portal access.

---

## 3. Payment Reconciliation & Security

- **Server-Side Truth Only:** Frontend redirect callbacks never mark an order paid on their own; every Paystack payment is verified server-side or via HMAC-SHA512 signed webhooks (`X-Paystack-Signature`).
- **No Card Storage:** Card numbers, CVVs, and PINs are handled exclusively by Paystack and never touch the application database or logs.
- **Late-Payment Reconciliation (`requires_attention`):** Monitor the Filament dashboard KPI **Requires Attention** daily. If a Paystack payment succeeds after a 15-minute jersey hold expired and stock is exhausted, resolve it in **PITCH & THREAD -> Jersey Orders** by either restocking/transferring and confirming, or cancelling and issuing a manual refund in the Paystack Dashboard.

---

## 4. Inventory Audit Trail

- Every jersey stock addition, manual adjustment, reservation hold, deduction, branch transfer, and cancellation restoration is logged in **Inventory Adjustments** (`inventory_adjustments`) with the acting user, quantity delta, before/after quantities, and reason.
- PostgreSQL `CHECK` constraints enforce `quantity >= 0`, `reserved_quantity >= 0`, and `reserved_quantity <= quantity` at the database engine level.

---

## 5. Rider GPS Privacy & Retention

- **Active Delivery Only:** GPS coordinates can only be recorded while an assignment is `picked_up` or `in_transit`.
- **Strict Customer Isolation:** Customers can only track their own active delivery. Once an order is `delivered`, `completed`, `cancelled`, or an assignment ends (`failed`), tracking endpoints immediately return `tracking_active: false` and `location: null`.
- **30-Day Automatic Retention:** `dispatch:prune-locations --days=30` runs daily via the Laravel scheduler to delete historical GPS coordinates older than 30 days.

---

## 6. HTTP Security Headers & Transport Security

- `App\Http\Middleware\SecurityHeaders` applies `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy: geolocation=(self), camera=(), microphone=()`, and `Strict-Transport-Security` (over HTTPS in production).
- **HTTPS Requirement:** Both `YOUR_MAIN_DOMAIN` and `YOUR_JERSEY_SUBDOMAIN` must run on HTTPS in production so `SESSION_SECURE_COOKIE=true` and browser GPS (`navigator.geolocation`) operate securely.

---

## 7. Monitoring, Audit Logs & Backups

- **Admin Activity Logs:** Sensitive actions (user activation/deactivation, role updates, branch assignment syncs, CSV report exports) are recorded in **Audit & Visibility -> Admin Activity Logs** (`admin_activity_logs`, immutable).
- **Application Logs:** Configure `LOG_STACK=daily` and `LOG_LEVEL=warning` in production; ensure `APP_DEBUG=false` so stack traces and environment variables are never displayed to visitors.
- **Backups:** Daily `pg_dump` backups run at 02:00 WAT with 14-day retention (see [docs/DEPLOYMENT_GUIDE.md](DEPLOYMENT_GUIDE.md)). Perform a quarterly restore drill on a staging database to verify backup integrity.

---

## 8. Ongoing Maintenance Responsibilities

| Responsibility | Owner |
| :--- | :--- |
| Daily order, reservation, inventory & `requires_attention` operations | Client Operations Team |
| Staff onboarding/offboarding & branch role assignments | Client Super Administrator |
| Domain & VPS hosting renewals (after Year 1) | Client |
| Third-party operational fees (Paystack transaction fees, SMTP provider, optional SMS/WhatsApp) | Client |
| Security patches, Laravel/PHP upgrades & post-handover feature requests | VisioReach Concepts (under separate maintenance/retainer agreement) |
