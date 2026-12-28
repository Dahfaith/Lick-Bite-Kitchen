# Technical Architecture Documentation

**Platform:** Lick & Bite Kitchen + PITCH & THREAD Unified Business Platform  
**Architecture Style:** Modular Monolith (Single Laravel 13 Application + Shared PostgreSQL 16 Database)

---

## 1. High-Level System Architecture

Both businesses run inside one Laravel application while presenting completely separate customer-facing storefronts via environment-driven domain routing (`config/platform.php`):

- **Main Domain (`APP_MAIN_DOMAIN`):**
  - `/` — Lick & Bite Kitchen storefront (`routes/kitchen.php`)
  - `/admin` — Central Filament v5 Admin Panel (`AdminPanelProvider`)
  - `/rider` — Mobile-first Dispatch Rider Portal (`routes/rider.php`)
  - `/webhooks/paystack` — CSRF-exempt, HMAC-SHA512 verified Paystack webhook endpoint
  - `/admin/reports/export/{type}` — Authenticated, role- and branch-scoped CSV report exports
- **Jersey Subdomain (`APP_JERSEY_SUBDOMAIN`):**
  - `/` — PITCH & THREAD storefront (`routes/jersey.php`)

No domain is hardcoded anywhere in the codebase. `App\Http\Middleware\ResolveBusinessContext` resolves the active business (`lick_and_bite` or `pitch_and_thread`) from the incoming request host and shares brand context with Inertia.

---

## 2. Application Module Structure

```text
app/
├── Console/Commands/       # ReleaseExpiredInventoryReservations, PruneOldRiderLocations
├── Enums/                  # BusinessCode, OrderStatus, PaymentStatus, PaymentMethod,
│                           # FulfillmentMethod, DeliveryAssignmentStatus, ReservationStatus, UserRole
├── Filament/
│   ├── Pages/              # ReportsDashboard
│   ├── Resources/          # Businesses, Branches, Users, AdminActivityLogs, RestaurantCategories,
│   │                       # MenuItems, BranchMenuItemOverrides, Reservations, Orders,
│   │                       # JerseyCategories, JerseyProducts, JerseyVariations, BranchInventories,
│   │                       # InventoryAdjustments, InventoryReservations, JerseyOrders,
│   │                       # DeliveryZones, Riders, DispatchQueue, RiderAssignments, Payments
│   └── Widgets/            # PlatformOverviewStatsWidget, RecentOrdersWidget
├── Http/
│   ├── Controllers/        # Kitchen/*, Jersey/*, Rider/*, Admin/*, Webhooks/*, Settings/*
│   ├── Middleware/         # ResolveBusinessContext, SecurityHeaders, HandleInertiaRequests
│   └── Requests/           # FormRequest validation classes per module
├── Models/                 # Eloquent models with strict enum casts and relations
├── Notifications/          # DeliveryEventNotification, OrderRequiresAttentionNotification
├── Policies/               # Business-, branch-, and owner-scoped Laravel Policies
└── Services/
    ├── Admin/              # UserManagementService, AdminAuditLogger
    ├── Delivery/           # RiderAssignmentService, RiderLocationService
    ├── Jersey/             # InventoryService, JerseyOrderService
    ├── Orders/             # CartService, OrderStatusService
    ├── Payments/           # PaystackService
    ├── Reporting/          # PlatformReportService
    └── Restaurant/         # MenuAvailabilityService, ReservationService, RestaurantOrderService
```

---

## 3. Business & Branch Isolation

- **Businesses (`businesses`):** `lick_and_bite` and `pitch_and_thread`. Each stores independent payment policy flags (`allow_paystack`, `allow_pay_on_delivery`, `allow_pay_on_pickup`, `offline_confirmation_deadline_hours`).
- **Branches (`branches`):** `Osogbo` (`osogbo`) and `Ilesha` (`ilesha`). Additional branches can be added without schema restructuring.
- **Business-Branch Pivot (`business_branch`):** Holds per-branch activation, `reservation_capacity`, `reservation_slot_minutes`, and `operating_hours_override`.
- **Staff Scoping (`branch_user`):** Assigns Branch Managers and Staff to specific branches and optional business scopes (`business_id = NULL` grants access to both businesses at that branch). Partial unique indexes prevent duplicate assignments.
- **Server-Side Enforcement:** Every Filament resource overrides `getEloquentQuery()` using `User::accessibleBusinessIds()` and `User::accessibleBranchIds()`, paired with Laravel Policies on every action.

---

## 4. Core PostgreSQL 16 Schema & Integrity Constraints

| Domain | Tables | Key PostgreSQL Constraints |
| :--- | :--- | :--- |
| **Organization & Access** | `users`, `businesses`, `branches`, `business_branch`, `branch_user`, `customer_addresses`, Spatie tables, `admin_activity_logs` | Partial unique index on `customer_addresses` (1 default per user); partial unique indexes on `branch_user` |
| **Lick & Bite Kitchen** | `restaurant_categories`, `menu_items`, `branch_menu_item_overrides`, `delivery_zones`, `reservations` | Shared menu & pricing; per-branch override unique `(branch_id, menu_item_id)`; composite index `(branch_id, reservation_date, status)` |
| **PITCH & THREAD** | `jersey_categories`, `jersey_products`, `jersey_product_images`, `jersey_variations`, `branch_inventories`, `inventory_reservations`, `inventory_adjustments` | `CHECK (quantity >= 0 AND reserved_quantity >= 0 AND reserved_quantity <= quantity)`; unique `(branch_id, jersey_variation_id)` |
| **Orders & Payments** | `carts`, `cart_items`, `orders`, `order_items`, `payments`, `order_status_histories` | Cart isolation by `business_id` + `branch_id`; order item snapshots; unique `payments.reference`; composite reporting indexes |
| **Dispatch & GPS** | `riders`, `rider_assignments`, `rider_locations`, `notifications` | Partial unique index `rider_assignments_one_active_per_order` (max 1 active assignment per order); `CHECK` bounds on lat/lng |

---

## 5. Authentication, Cross-Subdomain Sessions & RBAC

- **Authentication:** Laravel Fortify with email verification, password reset, and optional 2FA/passkeys.
- **Cross-Subdomain Sessions:** Configured via `SESSION_DOMAIN=.YOUR_MAIN_DOMAIN`, `SESSION_HTTP_ONLY=true`, `SESSION_SAME_SITE=lax`, `SESSION_DRIVER=database`, and `SESSION_SECURE_COOKIE=true` (in HTTPS production). Customers sign in once and remain recognized across both storefronts while shopping carts stay strictly isolated by `business_id`.
- **Roles (7):** `super_admin`, `restaurant_manager`, `jersey_store_manager`, `branch_manager`, `staff`, `dispatch_rider`, `customer` mapped to 26 granular permissions via `RolesAndPermissionsSeeder`.
- **Privilege Escalation Prevention:** `UserManagementService` and `UserPolicy` strictly block non-`super_admin` users from assigning `super_admin` or modifying/deactivating any `super_admin` account, and block self-deactivation or removing the last active `super_admin`.

---

## 6. Payment Processing & Webhook Verification (`PaystackService`)

- **Canonical Successful Status:** `PaymentStatus::Paid` (`paid`) is used consistently across callbacks, webhooks, orders, and reports.
- **Server-Side Initialization & Verification:** Checkout initializes Paystack transactions server-side; frontend redirects are never trusted alone.
- **Webhook Security:** `PaystackWebhookController` validates `X-Paystack-Signature` using `hash_equals(hash_hmac('sha512', $rawBody, $secret), $signature)`. Invalid signatures return `401`.
- **Idempotency:** `Payment` rows are locked with `lockForUpdate()` inside `DB::transaction()`. Duplicate callbacks or webhook retries for already-`paid` references exit safely without double-deducting stock or duplicating order history.

---

## 7. Dual-Policy Jersey Inventory Management (`InventoryService`)

All stock mutations execute inside PostgreSQL transactions using ascending-ID `SELECT ... FOR UPDATE` locks to prevent overselling and deadlocks:

1. **Online Paystack Checkout (`online_checkout`):** Reserves stock immediately for `PAYSTACK_RESERVATION_TTL_MINUTES` (default: 15 minutes). On verified `paid` confirmation, converts reservation into a permanent deduction. Unpaid holds auto-release every minute via `php artisan inventory:release-expired`.
2. **Pay on Delivery / Pickup (`offline_confirmation`):** Reserves stock immediately upon submission using `businesses.offline_confirmation_deadline_hours` (default: 24 hours). Permanent deduction occurs only when authorized staff confirms the order; rejection/cancellation or deadline expiry releases the hold.
3. **Late Payment Conflict (`OrderStatus::RequiresAttention`):** If Paystack confirms a payment after its 15-minute hold expired and the final unit was sold to another buyer, the system preserves `payment_status = paid`, transitions the order to `requires_attention`, never deducts negative stock, and alerts authorized administrators to resolve via restock/transfer or manual cancellation/refund.

---

## 8. Shared Dispatch & Browser-Based Live GPS Tracking

- **Manual Shared Dispatch (`RiderAssignmentService`):** Authorized staff manually assign active, available branch riders to both Lick & Bite Kitchen and PITCH & THREAD delivery orders. Reassignment cancels the previous active assignment atomically. Failed delivery attempts require a reason, log audit history, return the order to `processing`, and allow safe reassignment.
- **Live GPS Tracking (`RiderLocationService` + Leaflet/OSM):**
  - Riders share coordinates via `POST /rider/deliveries/{assignment}/location` (`throttle:12,1`) only while `picked_up` or `in_transit`.
  - Customer tracking polls `GET /orders/track/{token}/tracking` (`throttle:30,1`) every 12 seconds while active.
  - Honest freshness states: `live` (<= `STALE_GPS_THRESHOLD_SECONDS`, default 90s), `stale` (> 90s, clearly badged as last known position), `unavailable`, `awaiting_pickup`, `unassigned`, and `stopped`.
  - Tracking stops immediately and hides coordinates once an order is `delivered`, `completed`, `cancelled`, or its assignment ends (`failed`).
  - Historical breadcrumbs older than 30 days are pruned daily via `dispatch:prune-locations --days=30`.

---

## 9. Notifications & Reporting

- **Notifications:** `DeliveryEventNotification` and `OrderRequiresAttentionNotification` use Laravel's `mail` and `database` channels (no paid SMS/WhatsApp in V1). Duplicate delivery notifications are prevented via `rider_assignments.last_notified_status`.
- **Reporting (`PlatformReportService`):** Provides scoped executive KPIs, business/branch comparisons, restaurant & reservation summaries, jersey sales & inventory health, payment balances, rider performance, and formula-safe CSV exports (`orders`, `payments`, `reservations`, `jersey_inventory`, `rider_performance`).
