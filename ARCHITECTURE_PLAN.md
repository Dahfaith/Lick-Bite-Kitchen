# ARCHITECTURE PLAN
## Lick & Bite Kitchen + PITCH & THREAD — Unified Business Platform

| Field | Details |
|---|---|
| **Project** | Lick & Bite Kitchen + PITCH & THREAD Unified Business Platform |
| **Developer / Technical Lead** | Gideon Oluwatobi (Dahfaith) |
| **Development Company** | VisioReach Concepts |
| **Client** | OGUNBAYOR ABIDEMI Micheal |
| **Budget** | ₦1,800,000 (60% / 30% / 10% milestones) |
| **Timeline** | 8–10 Weeks |
| **Document Status** | Phase 1 — Final Audited Architecture Blueprint (Ready for Sign-Off) |

---

## 1. Executive Summary

This document defines the complete, internally consistent technical architecture, PostgreSQL database design, routing model, security boundaries, operational workflows, and delivery roadmap for the **Lick & Bite Kitchen + PITCH & THREAD Unified Business Platform**.

The platform is engineered as a **Modular Monolith** built with **Laravel (PHP 8.3+), React, TypeScript, Inertia.js, Tailwind CSS, shadcn/ui, PostgreSQL 16+, and Filament**. It powers two visually and operationally independent storefronts—**Lick & Bite Kitchen** (restaurant ordering and dine-in reservations) and **PITCH & THREAD** (football jersey e-commerce with branch-isolated inventory)—plus a mobile-first **Dispatch Rider Web App** and a centralized **Filament Administration Panel**, all sharing one unified backend and database.

### Status of Key Decisions

#### Confirmed Decisions
- **Architecture:** Modular Monolith (Laravel + React + TypeScript + Inertia.js + PostgreSQL + Filament).
- **Domain Structure:** Single main domain for Lick & Bite Kitchen (`https://{APP_MAIN_DOMAIN}`), Filament Admin (`/admin`), and Rider App (`/rider`), plus a dedicated subdomain for Pitch & Thread (`https://{APP_JERSEY_SUBDOMAIN}`). All hostnames are environment-driven—never hardcoded. Local development uses `.test` hostnames (`lickandbite.test` and `jerseys.lickandbite.test`); production domain purchase happens closer to deployment.
- **Hosting Model:** Provider-agnostic production Linux VPS design (PHP 8.3+, PostgreSQL 16+, Nginx/Caddy, queue workers, scheduler, HTTPS, file storage, and Laravel Reverb with an automatic polling fallback). Specific VPS provider will be selected closer to deployment after cost/requirement evaluation.
- **Jersey Inventory Policy (Two Separate Reservation Policies):**
  - **Online Payment (Paystack):** Reserve stock immediately when payment begins for a **15-minute hold**; automatically release on expiry and cancel the unpaid order; permanently deduct on verified `paid` payment. Late webhooks after expiry never silently oversell—if stock is gone, the order transitions to `requires_attention` and alerts administrators.
  - **Pay on Delivery / Pay on Pickup:** Reserve stock immediately on order submission; **do not** permanently deduct until authorized staff confirms the order; release on rejection/cancellation; enforce a **configurable staff-confirmation deadline** with escalation alerts and automatic release so pending orders cannot lock stock indefinitely.
- **Restaurant Availability & Reservations:** Shared menu and pricing across Osogbo and Ilesha with global availability **plus** optional per-branch temporary availability overrides. Operating hours, reservation slot intervals, and guest capacity are configured **independently per branch** in Filament (no invented/hardcoded values).
- **Payment Configuration:** Paystack, Pay on Delivery, and Pay on Pickup are configurable **independently per business** (simple enable/disable per business for V1; no maximum order-value cap). Canonical payment status for verified payment is `paid` across the entire codebase.
- **Customer Notifications (V1):** In-app/order tracking updates and Email notifications only (no paid SMS/WhatsApp in V1), built on an extensible channel architecture so SMS/WhatsApp can be added later without modifying order workflows.
- **Brand Design:** Lick & Bite Kitchen uses its official golden-yellow and espresso-brown logo palette; Pitch & Thread launches with temporary, swappable athletic retail design tokens (`resources/css/themes/jersey.css`) until official brand assets arrive.

#### Working Assumptions
- **Cross-Subdomain Customer Session:** Customers share one login session across `{APP_MAIN_DOMAIN}` and `{APP_JERSEY_SUBDOMAIN}` via `SESSION_DOMAIN=.{APP_MAIN_DOMAIN}` (toggleable to host-only cookies via `.env` with zero code changes).
- **Currency & Timezone:** All monetary values use NGN (`NUMERIC(12, 2)`); all business scheduling and reporting operates in `Africa/Lagos` (`UTC+1`), stored as `TIMESTAMPTZ` in PostgreSQL.
- **Branch Extensibility:** Osogbo and Ilesha are seeded initially with zero hardcoded branch IDs or names in business logic so future branches can be added from Filament.

---

## 2. Confirmed System Architecture

```mermaid
flowchart TB
    subgraph PublicWeb["Public & Operational Entry Points"]
        LB["Lick & Bite Kitchen\nhttps://APP_MAIN_DOMAIN\n(React + TS + Inertia)"]
        PT["PITCH & THREAD\nhttps://APP_JERSEY_SUBDOMAIN\n(React + TS + Inertia)"]
        RD["Dispatch Rider App\nhttps://APP_MAIN_DOMAIN/rider\n(Mobile React + GPS + Leaflet)"]
        AD["Central Admin Panel\nhttps://APP_MAIN_DOMAIN/admin\n(Filament Admin)"]
    end

    subgraph Edge["Web Server (Nginx / Caddy + SAN SSL)"]
        RP["Virtual Host Routing\nAPP_MAIN_DOMAIN & APP_JERSEY_SUBDOMAIN\n-> public/index.php"]
    end

    subgraph LaravelApp["Unified Laravel Modular Monolith"]
        MW["Middleware Layer\nResolveBusinessContext | Auth | Spatie RBAC | Rate Limit"]
        subgraph Modules["Domain Service Modules"]
            RM["Restaurant Module\nMenus, Branch Overrides, Reservations, Orders"]
            JM["Jersey Module\nCatalogue, Variations, Dual-Policy Stock Holds, Orders"]
            CM["Shared Core\nBusinesses, Branches, Customers, Carts, Zones"]
            PM["Payment Module\nPaystack Init, Verify, HMAC Webhooks, Per-Brand Config"]
            DM["Delivery & Tracking Module\nRiders, Assignments, GPS Ingestion, Stale Detection"]
            NM["Notification Module\nMail + Database (Extensible to SMS/WhatsApp)"]
        end
        BG["Background Processing\nQueue Worker + Scheduler (1-min Hold Expiry & Escalation)\n+ Reverb (or Polling Fallback)"]
    end

    subgraph DataInfra["Data & External Services"]
        PG[("PostgreSQL 16+\nRow-Locked Transactions")]
        PS["Paystack API"]
        SMTP["SMTP / Email Provider"]
        OSM["OpenStreetMap Tiles\n(via Leaflet)"]
        FS["File Storage\n(Local Disk / S3-Compatible)"]
    end

    LB & PT & RD & AD --> RP --> MW
    MW --> RM & JM & CM & PM & DM & NM
    RM & JM & CM & PM & DM & NM --> PG
    BG --> PG
    PM <--> PS
    NM --> SMTP
    LB & PT & RD -.-> OSM
    LaravelApp --> FS
```

### Core Architectural Principles
1. **Single Codebase, Strict Module Boundaries:** Restaurant logic and jersey retail logic live in separate controllers, form requests, services, models, policies, and frontend page trees.
2. **Database-Enforced Integrity:** Critical invariants (non-negative stock, `reserved_quantity <= quantity`, unique payment references, immutable order snapshots) are enforced at the PostgreSQL layer, not just in PHP.
3. **Zero Hardcoded Domains, Branches, or Operating Hours:** Every host, brand, branch, payment toggle, operating hour, and reservation capacity is driven by environment config or database records.

---

## 3. Updated Laravel Project Structure

```text
config/
└── platform.php                           # main_domain, jersey_domain, paystack_reservation_ttl_minutes (15),
                                           # offline_confirmation_deadline_hours, stale_gps_threshold_seconds

app/
├── Console/
│   └── Commands/
│       ├── ReleaseExpiredInventoryReservations.php  # Scheduled every minute (handles online 15m & offline deadline)
│       └── PruneOldRiderLocations.php               # Scheduled daily retention cleanup
├── Enums/
│   ├── BusinessCode.php                   # lick_and_bite, pitch_and_thread
│   ├── FulfillmentMethod.php              # delivery, pickup
│   ├── OrderStatus.php                    # pending, confirmed, processing, ready_for_pickup, assigned_to_rider,
│   │                                      # out_for_delivery, delivered, completed, cancelled, requires_attention
│   ├── PaymentMethod.php                  # paystack, pay_on_delivery, pay_on_pickup
│   ├── PaymentStatus.php                  # unpaid, pending, paid, failed, refunded
│   ├── ReservationStatus.php              # pending, confirmed, seated, completed, rejected, cancelled
│   ├── DeliveryAssignmentStatus.php       # assigned, accepted, picked_up, in_transit, delivered, failed, cancelled
│   ├── InventoryReservationType.php       # online_checkout, offline_confirmation
│   ├── InventoryReservationStatus.php     # active, converted, released, expired
│   └── InventoryAdjustmentType.php        # restock, sale, hold, release, expiry_release, damage, correction, return
├── Models/
│   ├── Business.php
│   ├── Branch.php
│   ├── BusinessBranch.php
│   ├── User.php
│   ├── CustomerAddress.php
│   ├── RestaurantCategory.php
│   ├── MenuItem.php
│   ├── BranchMenuItemOverride.php         # Optional per-branch temporary availability override
│   ├── Reservation.php
│   ├── JerseyCategory.php
│   ├── JerseyProduct.php
│   ├── JerseyProductImage.php
│   ├── JerseyVariation.php
│   ├── BranchInventory.php
│   ├── InventoryReservation.php           # Tracks both online_checkout (15m) & offline_confirmation holds
│   ├── InventoryAdjustment.php            # Full stock audit ledger
│   ├── DeliveryZone.php
│   ├── Cart.php
│   ├── CartItem.php
│   ├── Order.php
│   ├── OrderItem.php
│   ├── OrderStatusHistory.php
│   ├── Payment.php
│   ├── Rider.php
│   ├── RiderAssignment.php
│   └── RiderLocation.php
├── Services/
│   ├── Restaurant/
│   │   ├── MenuAvailabilityService.php    # Resolves global + branch override availability
│   │   ├── ReservationService.php         # Branch-configured hours, slot intervals & capacity checks
│   │   └── RestaurantOrderService.php
│   ├── Jersey/
│   │   ├── JerseyCatalogueService.php
│   │   ├── InventoryService.php           # Row-locked reserve, convert, release, adjust (dual-policy)
│   │   └── JerseyOrderService.php
│   ├── Orders/
│   │   ├── CartService.php                # Strictly scoped by (business_id, branch_id)
│   │   ├── OrderStatusService.php         # State machine per business, fulfillment & requires_attention workflow
│   │   └── OrderTrackingService.php
│   ├── Payments/
│   │   ├── PaymentMethodResolver.php      # Reads per-business enabled methods
│   │   └── PaystackService.php            # Server init, verify, HMAC-SHA512 webhook handler (canonical `paid`)
│   └── Delivery/
│       ├── RiderAssignmentService.php
│       └── RiderLocationService.php       # GPS ingestion & staleness calculation
├── Policies/
│   ├── BusinessPolicy.php
│   ├── BranchPolicy.php
│   ├── MenuItemPolicy.php
│   ├── ReservationPolicy.php
│   ├── JerseyProductPolicy.php
│   ├── BranchInventoryPolicy.php
│   ├── OrderPolicy.php
│   ├── PaymentPolicy.php
│   └── RiderAssignmentPolicy.php
├── Events/
│   ├── OrderPlaced.php
│   ├── OrderStatusUpdated.php
│   ├── OrderFlaggedForAttention.php
│   ├── PaymentConfirmed.php
│   ├── ReservationStatusUpdated.php
│   └── RiderLocationUpdated.php
├── Notifications/                         # Channel-agnostic (mail + database in V1; SMS/WhatsApp ready)
│   ├── OrderConfirmationNotification.php
│   ├── OrderStatusChangedNotification.php
│   ├── OrderRequiresAttentionNotification.php   # Urgent admin alert on late-webhook stock conflict
│   ├── PendingOrderEscalationNotification.php   # Staff alert before/on offline-order confirmation deadline
│   ├── PaymentReceiptNotification.php
│   └── ReservationUpdatedNotification.php
├── Http/
│   ├── Middleware/
│   │   ├── ResolveBusinessContext.php
│   │   ├── EnsureBusinessIsActive.php
│   │   └── HandleInertiaRequests.php
│   ├── Controllers/
│   │   ├── Kitchen/                       # Storefront, Menu, Cart, Checkout, Reservations, Track
│   │   ├── Jersey/                        # Storefront, Catalogue, Product, Cart, Checkout, Track
│   │   ├── Account/                       # Auth, Profile, Addresses, Order History
│   │   ├── Rider/                         # Auth, Deliveries, Status Updates, GPS Ping
│   │   └── Webhooks/
│   │       └── PaystackWebhookController.php
│   └── Requests/                          # Dedicated Form Requests per module
└── Filament/
    ├── Resources/
    ├── Widgets/
    └── Pages/

resources/
├── css/
│   ├── app.css
│   └── themes/
│       ├── kitchen.css                    # Lick & Bite tokens (#FFE100 golden yellow, #3B0D0C espresso)
│       └── jersey.css                     # Pitch & Thread temporary swappable athletic retail tokens
└── js/
    ├── Components/
    │   ├── ui/                            # shadcn/ui components
    │   └── shared/                        # BranchSelector, OrderStatusTimeline, LiveRiderMap (Leaflet)
    ├── Layouts/
    │   ├── KitchenLayout.tsx
    │   ├── JerseyLayout.tsx
    │   ├── RiderLayout.tsx
    │   └── AccountLayout.tsx
    ├── Pages/
    │   ├── Kitchen/
    │   ├── Jersey/
    │   ├── Account/
    │   └── Rider/
    └── Types/

routes/
├── web.php                                # Shared webhooks, account, health
├── kitchen.php                            # Bound to config('platform.main_domain')
├── jersey.php                             # Bound to config('platform.jersey_domain')
└── rider.php                              # Bound to config('platform.main_domain') under /rider
```

---

## 4. PostgreSQL Database Schema & ERD

### PostgreSQL Engineering Standards
- **Currency:** `NUMERIC(12, 2)` for all monetary values (`CHECK >= 0`).
- **Timestamps:** `TIMESTAMPTZ` everywhere.
- **Referential Integrity:** Explicit foreign keys (`ON DELETE RESTRICT` on financial/order links, `CASCADE` on child images/overrides).
- **Check Constraints:** Enforced on stock (`quantity >= 0`, `reserved_quantity >= 0`, `reserved_quantity <= quantity`), item quantities (`quantity > 0`), and reservation guest counts (`guest_count > 0`).
- **Indexes:** B-tree indexes on all foreign keys; composite index on `orders(business_id, branch_id, status, created_at DESC)`; partial index on `inventory_reservations(reservation_type, expires_at) WHERE status = 'active'`; descending index on `rider_locations(rider_assignment_id, recorded_at DESC)`.
- **Soft Deletes:** Applied selectively (`users`, `menu_items`, `jersey_products`, `jersey_variations`) so historical orders remain intact.

### Entity Relationship Diagram

```mermaid
erDiagram
    businesses ||--o{ business_branch : "operates_in"
    branches ||--o{ business_branch : "hosts"
    branches ||--o{ delivery_zones : "defines"
    branches ||--o{ branch_user : "scopes_staff"
    users ||--o{ branch_user : "assigned_to"
    users ||--o{ customer_addresses : "saves"
    delivery_zones ||--o{ customer_addresses : "maps_to"

    businesses ||--o{ restaurant_categories : "owns"
    restaurant_categories ||--o{ menu_items : "contains"
    menu_items ||--o{ branch_menu_item_overrides : "overridden_per_branch"
    branches ||--o{ branch_menu_item_overrides : "overrides"
    branches ||--o{ reservations : "receives"
    users ||--o{ reservations : "books"

    businesses ||--o{ jersey_categories : "owns"
    jersey_categories ||--o{ jersey_products : "contains"
    jersey_products ||--o{ jersey_product_images : "has"
    jersey_products ||--o{ jersey_variations : "has"
    branches ||--o{ branch_inventories : "stocks"
    jersey_variations ||--o{ branch_inventories : "tracked_in"
    branch_inventories ||--o{ inventory_reservations : "holds"
    branch_inventories ||--o{ inventory_adjustments : "audits"

    businesses ||--o{ orders : "receives"
    branches ||--o{ orders : "fulfills"
    users ||--o{ orders : "places"
    delivery_zones ||--o{ orders : "prices"
    orders ||--|{ order_items : "contains"
    orders ||--o{ order_status_histories : "logs"
    orders ||--o{ payments : "paid_by"
    orders ||--o{ inventory_reservations : "reserves"

    users ||--o| riders : "profile_for"
    branches ||--o{ riders : "bases"
    orders ||--o{ rider_assignments : "dispatched_via"
    riders ||--o{ rider_assignments : "executes"
    rider_assignments ||--o{ rider_locations : "records_gps"
```

### Schema Specification

| Module | Table | Key Columns, Types & Constraints |
|---|---|---|
| **Core** | `businesses` | `id`, `code` (`UNIQUE`: `lick_and_bite`, `pitch_and_thread`), `name`, `tagline`, `logo_path`, `allow_paystack` (`BOOL DEFAULT true`), `allow_pay_on_delivery` (`BOOL DEFAULT false`), `allow_pay_on_pickup` (`BOOL DEFAULT false`), `offline_confirmation_deadline_hours` (`SMALLINT` nullable — configurable deadline for Pay on Delivery/Pickup holds), `settings` (`JSONB`), `is_active` (`BOOL`) |
| **Core** | `branches` | `id`, `name` (`Osogbo`, `Ilesha`), `slug` (`UNIQUE`), `address`, `city`, `state`, `phone`, `email`, `latitude` (`NUMERIC(10,7)`), `longitude` (`NUMERIC(10,7)`), `operating_hours` (`JSONB` — configured per branch in Filament), `is_active` (`BOOL`) |
| **Core** | `business_branch` | `id`, `business_id` FK, `branch_id` FK, `is_active`, `reservation_capacity` (`SMALLINT` nullable — configured per branch in Filament), `reservation_slot_minutes` (`SMALLINT` nullable — configured per branch in Filament), `operating_hours_override` (`JSONB` nullable), `settings` (`JSONB`), `UNIQUE(business_id, branch_id)` |
| **Auth** | `users` | `id`, `name`, `email` (`UNIQUE`), `phone`, `password`, `email_verified_at`, `is_active`, `deleted_at` + Spatie RBAC tables |
| **Auth** | `branch_user` | `id`, `user_id` FK, `branch_id` FK, `business_id` FK (`NULL` = both businesses at that branch), `UNIQUE(user_id, branch_id, business_id)` |
| **Customer** | `customer_addresses` | `id`, `user_id` FK, `delivery_zone_id` FK (nullable), `label`, `recipient_name`, `phone`, `address_line`, `landmark`, `city`, `latitude`, `longitude`, `is_default` |
| **Restaurant** | `restaurant_categories` | `id`, `business_id` FK, `name`, `slug` (`UNIQUE`), `description`, `image_path`, `sort_order`, `is_active` |
| **Restaurant** | `menu_items` | `id`, `category_id` FK, `name`, `slug` (`UNIQUE`), `description`, `price` (`NUMERIC(12,2) CHECK(price >= 0)`), `image_path`, `is_available` (global toggle), `is_featured`, `prep_time_minutes`, `sort_order`, `deleted_at` |
| **Restaurant** | `branch_menu_item_overrides` | `id`, `branch_id` FK, `menu_item_id` FK, `is_available` (`BOOL`), `reason` (`VARCHAR` nullable), `expires_at` (`TIMESTAMPTZ` nullable), `updated_by` FK (`users`), `UNIQUE(branch_id, menu_item_id)` |
| **Restaurant** | `reservations` | `id`, `reference` (`UNIQUE`), `branch_id` FK, `user_id` FK (nullable), `customer_name`, `customer_phone`, `customer_email`, `reservation_date` (`DATE`), `reservation_time` (`TIME`), `guest_count` (`SMALLINT CHECK(guest_count > 0)`), `status` (`ReservationStatus`), `special_requests`, `confirmed_by` FK, `confirmed_at`, `cancellation_reason`, `notes` |
| **Jersey** | `jersey_categories` | `id`, `business_id` FK, `name`, `slug` (`UNIQUE`), `description`, `image_path`, `sort_order`, `is_active` |
| **Jersey** | `jersey_products` | `id`, `category_id` FK, `name`, `slug` (`UNIQUE`), `team_or_club`, `season`, `description`, `base_price` (`NUMERIC(12,2) CHECK(base_price >= 0)`), `is_active`, `is_featured`, `deleted_at` |
| **Jersey** | `jersey_product_images` | `id`, `jersey_product_id` FK, `image_path`, `alt_text`, `is_primary`, `sort_order` |
| **Jersey** | `jersey_variations` | `id`, `jersey_product_id` FK, `sku` (`UNIQUE`), `size`, `edition` (Home/Away/Third/Player/Fan), `color`, `price_override` (`NUMERIC(12,2)` nullable), `is_active`, `deleted_at` |
| **Jersey** | `branch_inventories` | `id`, `branch_id` FK, `jersey_variation_id` FK, `quantity` (`INT CHECK(quantity >= 0)`), `reserved_quantity` (`INT DEFAULT 0 CHECK(reserved_quantity >= 0 AND reserved_quantity <= quantity)`), `low_stock_threshold` (`INT DEFAULT 5`), `UNIQUE(branch_id, jersey_variation_id)` |
| **Jersey** | `inventory_reservations` | `id`, `branch_inventory_id` FK, `order_id` FK, `reservation_type` (`online_checkout` \| `offline_confirmation`), `quantity` (`INT CHECK(quantity > 0)`), `status` (`active`, `converted`, `released`, `expired`), `expires_at` (`TIMESTAMPTZ`), `escalated_at` (`TIMESTAMPTZ` nullable), `resolved_at` (`TIMESTAMPTZ` nullable), partial index `(reservation_type, expires_at) WHERE status = 'active'` |
| **Jersey** | `inventory_adjustments` | `id`, `branch_inventory_id` FK, `user_id` FK (nullable), `order_id` FK (nullable), `type` (`InventoryAdjustmentType`), `quantity_change` (`INT`), `quantity_before` (`INT`), `quantity_after` (`INT`), `reason`, `created_at` |
| **Cart** | `carts` | `id`, `business_id` FK, `branch_id` FK, `user_id` FK (nullable), `session_id` (nullable), `expires_at` (`TIMESTAMPTZ`) |
| **Cart** | `cart_items` | `id`, `cart_id` FK, `itemable_type`, `itemable_id`, `quantity` (`INT CHECK(quantity > 0)`), `unit_price_snapshot` (`NUMERIC(12,2)`), `notes` |
| **Orders** | `delivery_zones` | `id`, `branch_id` FK, `name`, `description`, `delivery_fee` (`NUMERIC(12,2) CHECK(delivery_fee >= 0)`), `estimated_minutes`, `is_active` |
| **Orders** | `orders` | `id`, `order_number` (`UNIQUE`, e.g. `LB-OSG-20260001` / `PT-ILS-20260001`), `business_id` FK, `branch_id` FK, `user_id` FK (nullable), `guest_tracking_token` (`UNIQUE`), `customer_name`, `customer_email`, `customer_phone`, `fulfillment_method`, `delivery_zone_id` FK (nullable), `delivery_address_snapshot` (`JSONB`), `delivery_instructions`, `status` (`OrderStatus`), `payment_method` (`PaymentMethod`), `payment_status` (`PaymentStatus`: `unpaid`, `pending`, `paid`, `failed`, `refunded`), `subtotal`, `delivery_fee`, `total`, `placed_at`, `confirmed_at`, `completed_at`, `cancelled_at`, `cancellation_reason` |
| **Orders** | `order_items` | `id`, `order_id` FK, `itemable_type`, `itemable_id`, `item_name_snapshot`, `variation_snapshot` (`JSONB`), `quantity`, `unit_price`, `line_total`, `special_instructions` |
| **Orders** | `order_status_histories` | `id`, `order_id` FK, `from_status`, `to_status`, `changed_by_user_id` FK (nullable), `notes`, `created_at` |
| **Payments** | `payments` | `id`, `order_id` FK, `provider` (`paystack`, `cash`, `pos`), `reference` (`UNIQUE`), `provider_reference`, `amount` (`NUMERIC(12,2)`), `currency` (`CHAR(3) DEFAULT 'NGN'`), `status` (`PaymentStatus`: `pending`, `paid`, `failed`, `refunded`), `gateway_response` (`JSONB`), `verified_at`, `webhook_received_at` |
| **Dispatch** | `riders` | `id`, `user_id` FK (`UNIQUE`), `branch_id` FK, `vehicle_type`, `plate_number`, `phone`, `is_available`, `is_active` |
| **Dispatch** | `rider_assignments` | `id`, `order_id` FK, `rider_id` FK, `assigned_by_user_id` FK, `status` (`DeliveryAssignmentStatus`), `assigned_at`, `accepted_at`, `picked_up_at`, `delivered_at`, `notes` |
| **Dispatch** | `rider_locations` | `id`, `rider_id` FK, `rider_assignment_id` FK, `latitude` (`NUMERIC(10,7)`), `longitude` (`NUMERIC(10,7)`), `accuracy_meters` (`REAL`), `heading` (`REAL`), `recorded_at` (`TIMESTAMPTZ`) |
| **Notify** | `notifications` | Laravel standard UUID `notifications` table (`id`, `type`, `notifiable_type`, `notifiable_id`, `data JSONB`, `read_at`, `created_at`) |

---

## 5. Business and Branch Relationships

1. **Multi-Branch Extensibility (`businesses` ↔ `business_branch` ↔ `branches`):**
   - `branches` stores physical locations once (**Osogbo**, **Ilesha**, and future cities).
   - `business_branch` attaches businesses to branches and stores branch-specific operational config (including independent restaurant operating hours override, reservation slot intervals, and guest capacity per branch—all editable in Filament without hardcoding).
2. **Restaurant Menu Sharing + Per-Branch Overrides:**
   - `menu_items` and prices belong to Lick & Bite Kitchen globally so Osogbo and Ilesha always share one menu and price list.
   - `branch_menu_item_overrides` enables branch managers to temporarily toggle an item unavailable at their branch without affecting the other branch. Effective availability is computed by `MenuAvailabilityService`:
     `effective_available = menu_item.is_available && (override == null || override.is_expired || override.is_available)`.
3. **Jersey Branch-Isolated Inventory:**
   - `jersey_products` and `jersey_variations` define the catalogue once, while `branch_inventories` tracks `(branch_id, jersey_variation_id)` stock separately for Osogbo and Ilesha.
4. **Shared Customers & Dispatch:**
   - Customers share one `users` record and `customer_addresses`.
   - Riders belong to a `branch_id` and can deliver orders for either brand originating from that branch, while order records and fulfillment workflows stay separated by `business_id`.

---

## 6. Main-Domain and Subdomain Routing Architecture

### Environment-Driven Configuration (`config/platform.php`)
No domain is ever hardcoded in routes, views, or services:

```env
# Local Development (using .test hostnames via Laragon / Herd / hosts file)
APP_SCHEME=http
APP_MAIN_DOMAIN=lickandbite.test
APP_JERSEY_SUBDOMAIN=jerseys.lickandbite.test
APP_URL=http://lickandbite.test

# Production (updated when domain is purchased)
APP_SCHEME=https
APP_MAIN_DOMAIN=yourdomain.com
APP_JERSEY_SUBDOMAIN=jerseys.yourdomain.com
APP_URL=https://yourdomain.com
```

### Host-to-Module Route Map

| Host / Path | Route File / Panel | Resolved Business Context | Purpose |
|---|---|---|---|
| `https://{APP_MAIN_DOMAIN}/*` | `routes/kitchen.php` | `lick_and_bite` | Lick & Bite Kitchen storefront, menu, cart, checkout, reservations, tracking |
| `https://{APP_JERSEY_SUBDOMAIN}/*` | `routes/jersey.php` | `pitch_and_thread` | Pitch & Thread storefront, catalogue, variations, cart, checkout, tracking |
| `https://{APP_MAIN_DOMAIN}/admin/*` | Filament Panel (`/admin`) | Central (all/scoped) | Owner, managers, and branch staff administration |
| `https://{APP_MAIN_DOMAIN}/rider/*` | `routes/rider.php` | Dispatch (cross-brand) | Mobile-first rider dashboard & live GPS updates |
| `https://{APP_MAIN_DOMAIN}/account/*` | `routes/web.php` | Shared Customer | Profile, saved addresses, unified order history (grouped/filtered by brand) |
| `https://{APP_MAIN_DOMAIN}/webhooks/paystack` | `routes/web.php` | Resolved via `Payment` | Single Paystack webhook endpoint for both brands |

### Business Context Resolution
- `ResolveBusinessContext` middleware inspects `$request->getHost()` against `config('platform.jersey_domain')` and `config('platform.main_domain')`, binding the resolved `Business` into the container and sharing public brand configuration with Inertia.
- Both hosts route through the same Nginx/Caddy server block to Laravel's `public/index.php`.

### Local Development vs. Production DNS/SSL
- **Local Development:** `.test` hostnames (`lickandbite.test` and `jerseys.lickandbite.test`) replicate subdomain routing, Vite asset loading, and `.lickandbite.test` session cookie sharing identically to production.
- **Production DNS & SSL:**
  - `A` record for `@` (`yourdomain.com`) → VPS IP.
  - `A` or `CNAME` record for `jerseys` (`jerseys.yourdomain.com`) → VPS IP (or wildcard `*.yourdomain.com`).
  - Let's Encrypt SAN certificate covering `yourdomain.com`, `www.yourdomain.com` (301 redirect to apex), and `jerseys.yourdomain.com`.

---

## 7. Customer Authentication and Cart Isolation

### Deliberate Cross-Subdomain Session Design
Because `{APP_MAIN_DOMAIN}` and `{APP_JERSEY_SUBDOMAIN}` share the same registrable apex domain, Laravel sessions are deliberately shared via:

```env
SESSION_DRIVER=database          # Or redis if installed on VPS
SESSION_DOMAIN=.yourdomain.com   # Leading dot shares session across apex + jerseys subdomain
SESSION_SECURE_COOKIE=true       # HTTPS-only in production
SESSION_HTTP_ONLY=true           # Prevents JS access to session cookie
SESSION_SAME_SITE=lax            # Preserves session on Paystack redirect while mitigating CSRF
```

- **Seamless Customer Experience:** A customer who registers or logs in on Lick & Bite Kitchen is recognized on Pitch & Thread with one account and shared saved addresses.
- **Asset Compatibility:** Vite builds use root-relative paths (`/build/...`) so both hosts load JS/CSS from their own origin with zero CORS errors.
- **Role Isolation Maintained:** Shared customer cookies never grant access to `/admin` or `/rider`; Filament `canAccessPanel()` and rider middleware strictly enforce Spatie roles on every request.
- **Host-Only Toggle:** Setting `SESSION_DOMAIN=null` switches to completely independent host-only login sessions with zero code changes if ever required.

### Guest Checkout & Tracking Security
- Guests can check out on either storefront without registering.
- Each order receives a cryptographically random 64-character `guest_tracking_token` used for tokenized tracking URLs (`/orders/track/{token}`), preventing enumeration of other customers' orders.

### Strict Cart Isolation
- Carts are strictly scoped by `(business_id, branch_id, user_id OR session_id)`.
- Restaurant items can never enter a Pitch & Thread cart, and switching branch on Pitch & Thread re-validates or isolates items to the chosen branch's stock.
- Guest-to-user cart merging on login operates strictly within the active `(business_id, branch_id)`.

---

## 8. Restaurant and Jersey Workflows

### Lick & Bite Kitchen Workflow
1. **Menu & Availability:** Customer selects Osogbo or Ilesha. Menu displays shared items and prices with effective availability resolved from global status + optional branch override.
2. **Ordering:** Add to cart → Delivery (branch zone flat fee) or Pickup → choose an enabled Lick & Bite payment method → submit order.
3. **Dine-In Reservations:**
   - Operating hours, slot intervals, and max guest capacity are read dynamically from the selected branch's Filament-configured `branches` / `business_branch` records (no hardcoded defaults).
   - `ReservationService` rejects past dates, outside-hours slots, and bookings that exceed the branch's configured guest capacity for the requested window.
   - Staff can confirm, reject, mark seated, or complete reservations in Filament, triggering email + in-app updates.
4. **Restaurant Order Status Transitions:**
   - **Delivery:** `pending` → `confirmed` → `processing` → `assigned_to_rider` → `out_for_delivery` → `delivered` → `completed` (or `cancelled`).
   - **Pickup:** `pending` → `confirmed` → `processing` → `ready_for_pickup` → `completed` (or `cancelled`).

### Pitch & Thread Workflow
1. **Catalogue & Branch Stock:** Customer selects Osogbo or Ilesha; product listings and detail pages display `(quantity - reserved_quantity)` strictly for the selected branch.
2. **Variations:** Customer selects size/edition (`jersey_variation_id`); unavailable variations at the selected branch are disabled clearly.
3. **Ordering:** Add to cart → Delivery (branch zone flat fee) or Pickup → choose an enabled Pitch & Thread payment method → dual-policy stock reservation flow (Section 9).
4. **Jersey Order Status Transitions:**
   - **Delivery:** `pending` → `confirmed` → `processing` → `assigned_to_rider` → `out_for_delivery` → `delivered` → `completed` (or `cancelled`).
   - **Pickup:** `pending` → `confirmed` → `processing` → `ready_for_pickup` → `completed` (or `cancelled`).
   - **Exception State (`requires_attention`):**
     - Entered automatically **only** when a late Paystack `paid` confirmation arrives after the 15-minute checkout hold expired and stock is no longer available.
     - **Permitted Admin Transitions (Filament only):**
       - `requires_attention` → `confirmed` (after admin restocks/transfers stock into the branch and triggers atomic stock deduction).
       - `requires_attention` → `cancelled` (after admin processes refund / customer resolution and updates `payment_status` to `refunded`).

### Extensible Notification Architecture (V1: Email + In-App)
- Domain events (`OrderPlaced`, `OrderStatusUpdated`, `OrderFlaggedForAttention`, `PaymentConfirmed`, `ReservationStatusUpdated`) trigger Laravel Notifications using `['mail', 'database']` in V1.
- Adding SMS (e.g. Termii) or WhatsApp later requires only registering a new Notification Channel class—zero changes to order or payment services.

### Swappable Pitch & Thread Branding System
- `KitchenLayout.tsx` (`data-brand="kitchen"`) loads `kitchen.css` using the official Lick & Bite golden-yellow (`#FFE100`) and espresso-brown (`#3B0D0C`) palette.
- `JerseyLayout.tsx` (`data-brand="jersey"`) loads `jersey.css` using temporary, clean athletic retail tokens. Swapping in the official Pitch & Thread logo and colour palette later requires updating only the token file and logo asset.

---

## 9. Inventory Reservation and Stock Management

Preventing overselling on Pitch & Thread is enforced by **PostgreSQL transactions + row-level locking (`SELECT ... FOR UPDATE`) + explicit `inventory_reservations` records**.

### Available-to-Sell Formula
$$\text{Available Stock} = \text{quantity} - \text{reserved\_quantity}$$
Enforced in PostgreSQL via `CHECK (quantity >= 0 AND reserved_quantity >= 0 AND reserved_quantity <= quantity)`. Multi-item checkouts always sort `branch_inventory_id` ascending before `lockForUpdate()` to prevent deadlocks.

### Policy A: Online Payment (Paystack) — 15-Minute Hold (`reservation_type = online_checkout`)
```mermaid
sequenceDiagram
    participant C as Customer
    participant S as JerseyOrderService + InventoryService
    participant DB as PostgreSQL (branch_inventories)
    participant P as Paystack
    participant CR as Scheduler (Every 1 Min)

    C->>S: Checkout with Paystack
    S->>DB: BEGIN + SELECT ... FOR UPDATE (sorted by ID)
    alt Sufficient Available Stock
        S->>DB: reserved_quantity += qty
        S->>DB: INSERT inventory_reservations (online_checkout, active, expires_at=+15m)
        S->>DB: INSERT inventory_adjustments (type=hold)
        S->>DB: INSERT order (status=pending, payment_status=pending) + payment (status=pending)
        S->>DB: COMMIT
        S->>P: Initialize Transaction (server-side)
        P-->>C: Redirect to Paystack Checkout
    else Insufficient Stock
        S->>DB: ROLLBACK
        S-->>C: Error: Item unavailable at selected branch
    end

    alt Payment Verified (Webhook / Callback)
        P->>S: charge.success (HMAC Verified)
        S->>DB: BEGIN + Lock payment, reservation, inventory
        S->>DB: quantity -= qty, reserved_quantity -= qty
        S->>DB: reservation.status = converted, log sale adjustment
        S->>DB: order = confirmed, payment_status = paid, payment.status = paid + COMMIT
    else 15 Minutes Elapse Without Payment
        CR->>DB: Lock active online_checkout reservations WHERE expires_at <= NOW() SKIP LOCKED
        CR->>DB: reserved_quantity -= qty, reservation.status = expired
        CR->>DB: log expiry_release adjustment, order = cancelled, payment = failed
    end
```

#### Late Paystack Webhook Handling (Paid After 15-Min Expiry)
1. Webhook locks `payments` and `branch_inventories`.
2. Seeing the reservation already `expired`, `InventoryService` re-checks `(quantity - reserved_quantity) >= qty` under lock:
   - **Stock still available:** Atomically deduct `quantity -= qty`, log `sale` adjustment, set `payment.status = paid`, `order.payment_status = paid`, `order.status = confirmed`.
   - **Stock no longer available:** Set `payment.status = paid`, `order.payment_status = paid`, `order.status = requires_attention`, log `order_status_histories`, and dispatch `OrderRequiresAttentionNotification` to Super Admin, Jersey Store Manager, and Branch Manager. Stock is **never** decremented below zero.

### Policy B: Pay on Delivery / Pay on Pickup (`reservation_type = offline_confirmation`)
Kept strictly separate from the 15-minute Paystack checkout hold:
1. **Order Submission:** Lock `branch_inventories`, verify `(quantity - reserved_quantity) >= qty`, increment `reserved_quantity`, insert `inventory_reservations` (`reservation_type = offline_confirmation`, `status = active`, `expires_at = now() + business.offline_confirmation_deadline_hours`), and log `hold` adjustment. Physical `quantity` is **not** deducted yet.
2. **Staff Confirmation (Filament):** Lock inventory + active reservation, permanently deduct stock (`quantity -= qty`, `reserved_quantity -= qty`), mark reservation `converted`, log `sale` adjustment, and transition order `pending` → `confirmed`.
3. **Staff Rejection / Cancellation:** Lock inventory + active reservation, release hold (`reserved_quantity -= qty`), mark reservation `released`, log `release` adjustment, and transition order → `cancelled`.
4. **Configurable Staff-Confirmation Deadline & Escalation:**
   - The scheduled command monitors active `offline_confirmation` reservations:
     - **Pre-deadline escalation:** When approaching the deadline (e.g., 75% elapsed and `escalated_at IS NULL`), stamps `escalated_at` and sends `PendingOrderEscalationNotification` to branch staff and managers.
     - **Deadline expiry:** If still unconfirmed past `expires_at`, atomically releases `reserved_quantity -= qty`, marks reservation `expired`, logs `expiry_release`, cancels the unconfirmed order, and notifies both customer and branch management so pending orders can never reserve stock indefinitely.

---

## 10. Payment Architecture

### Per-Business Independent Payment Configuration
Each `businesses` record independently controls:
- `allow_paystack` (boolean)
- `allow_pay_on_delivery` (boolean — simple enable/disable in V1, no max order cap)
- `allow_pay_on_pickup` (boolean)

`PaymentMethodResolver` exposes only methods enabled for the active business and compatible with the chosen fulfillment method (`pay_on_delivery` for Delivery only; `pay_on_pickup` for Pickup only), enforced server-side in checkout Form Requests.

### Canonical Payment Statuses
Across the entire application (`PaymentStatus` enum, `payments.status`, `orders.payment_status`, webhooks, callbacks, and Filament):
- `unpaid` — Order placed with Pay on Delivery / Pickup (not yet collected).
- `pending` — Online Paystack payment initialized and awaiting verification.
- `paid` — **Single canonical successful payment status** (verified via Paystack server-side or marked collected by staff/rider for offline orders).
- `failed` — Payment attempt failed, declined, or abandoned/expired.
- `refunded` — Verified payment refunded.

### Paystack Security & Idempotency
1. **Server-Side Initialization:** `PaystackService::initialize()` computes totals strictly from database prices + branch delivery zone fee, creates a `payments` row (`status = pending`, unique `reference`), and calls Paystack `/transaction/initialize`.
2. **Webhook Signature Validation:** `POST /webhooks/paystack` verifies `x-paystack-signature` via `hash_equals(hash_hmac('sha512', $rawPayload, config('services.paystack.secret_key')), $signature)` and rejects invalid signatures with `401`.
3. **Server-Side Callback Verification:** Customer return redirects trigger a server-side call to Paystack `/transaction/verify/{reference}`—frontend redirects alone never mark an order `paid`.
4. **Idempotency:** Both webhook and callback handlers acquire a row lock on `payments` (`lockForUpdate()`). If `$payment->status === PaymentStatus::Paid`, the handler returns `200 OK` immediately without duplicate inventory deductions or notifications.
5. **Amount & Currency Check:** Verified Paystack `amount` (in kobo) must exactly match `round($payment->amount * 100)` and `currency === 'NGN'`.
6. **Zero Card Storage:** Card data never touches our servers or database.

---

## 11. Rider and Delivery Architecture

### Delivery Zones & Fees
- Configured per branch in Filament (`delivery_zones` linked to `branch_id`) using predefined distance-based zones and flat NGN fees (no dynamic live distance pricing).

### Mobile-First Rider Interface (`https://{APP_MAIN_DOMAIN}/rider`)
- Dedicated lightweight React + Inertia app restricted to authenticated users with the `Dispatch Rider` role.
- Displays only deliveries assigned to the logged-in rider: order number, brand badge, pickup branch, customer name, delivery address/landmark, tap-to-call phone (active deliveries only), payment collection status (`PAID` vs `COLLECT ₦X ON DELIVERY`), and status transitions (`Accept` → `Picked Up` → `Out for Delivery` → `Delivered`).

### Basic Live GPS Tracking & Stale-Location Handling
- **Lifecycle:** Browser Geolocation (`navigator.geolocation.watchPosition`) starts when a rider marks a delivery `picked_up` / `in_transit`, sending throttled pings (every 10–15s or ≥25m) to `POST /rider/assignments/{id}/location`. Pings are rejected server-side and `watchPosition` stops immediately upon `delivered`, `failed`, or `cancelled`.
- **Honest Stale-Location Indicator:** Every coordinate stores `recorded_at` (`TIMESTAMPTZ`). If no ping exists, the map displays *"Waiting for rider GPS signal."* If `now() - recorded_at > stale_gps_threshold_seconds` (default 90s), the UI shows *"Live location paused — last seen X mins ago"* and dims the pin—never simulating movement.
- **Maps & Real-Time Transport:** Leaflet + OpenStreetMap tiles (free/open-source). Status & GPS events broadcast over **Laravel Reverb** when enabled on the VPS, with automatic fallback to a lightweight 12-second polling endpoint if Reverb is not active.

---

## 12. Filament Administration Structure

Hosted at `https://{APP_MAIN_DOMAIN}/admin`, enforcing branch and business scoping at the query level (`getEloquentQuery()`) and via Laravel Policies.

| Navigation Group | Resources / Pages | Scoping & Key Features |
|---|---|---|
| **Dashboard** | Overview KPIs (Total/Pending/Completed Orders, Revenue by Brand & Branch, Low Stock Alerts, **`Requires Attention` Order Alert Widget**, Recent Activity) | Scoped to user's authorized businesses & branches |
| **Lick & Bite Kitchen** | Restaurant Orders, Dine-In Reservations, Menu Items, Food Categories, Branch Menu Availability Overrides | Owner, Restaurant Manager, Branch Manager/Staff (scoped) |
| **Pitch & Thread** | Jersey Orders (with `Requires Attention` filter & resolution actions: Restock & Confirm / Cancel & Refund), Jersey Products & Variations, Jersey Categories, Branch Inventory, Stock Adjustment Ledger, Active Inventory Reservations | Owner, Jersey Store Manager, Branch Manager/Staff (scoped) |
| **Delivery & Dispatch** | Riders, Rider Assignments, Delivery Zones & Fees | Owner, Managers, Branch Manager (scoped to branch) |
| **Finance & Reports** | Payments & Paystack Transactions, Reports Page (Sales by Brand/Branch, Top Menu Items, Top Jerseys, CSV Export) | Owner, Managers (scoped) |
| **Organization & Access** | Businesses (per-business payment toggles & offline confirmation deadline), Branches (Osogbo, Ilesha, independent operating hours, reservation slot intervals & guest capacities), Users, Customers, Roles & Permissions | Owner / Super Admin |

---

## 13. Role and Permission Matrix

Enforced at the backend via **Spatie Laravel Permission**, **Laravel Policies**, and **Filament `getEloquentQuery()` scoping**.

| Role | Businesses | Branches | Key Capabilities |
|---|---|---|---|
| **Super Admin / Owner** | Both | All | Full system control, business payment toggles, branch creation & hours/capacity config, `requires_attention` resolution, roles/permissions, all reports |
| **Restaurant Manager** | Lick & Bite only | All or Assigned | Manage categories, menu items, global/branch availability overrides, reservations, restaurant orders, restaurant reports |
| **Jersey Store Manager** | Pitch & Thread only | All or Assigned | Manage jersey products, variations, categories, branch inventory & adjustments, jersey orders (incl. `requires_attention`), jersey reports |
| **Branch Manager** | Assigned (or Both) | Assigned only | Manage branch orders, reservations, branch menu overrides, branch jersey inventory, branch riders & delivery zones |
| **Staff** | Assigned business | Assigned branch | Process orders, update permitted statuses, manage reservations (no destructive deletes, price edits, or global settings) |
| **Dispatch Rider** | Cross-brand (assigned only) | Assigned branch | Access `/rider` web app only; view/update own assigned deliveries and send GPS updates |
| **Customer** | Both storefronts | Any | Browse, order, reserve, pay, manage own profile/addresses, track own orders only |

---

## 14. Security Considerations

1. **Authorization & Isolation:** Backend Policies + Filament query scopes tested via automated feature tests (branch isolation, brand isolation, customer order privacy).
2. **Validation & Injection Prevention:** Dedicated Laravel Form Requests for every write endpoint; parameterized Eloquent queries; React auto-escaping.
3. **CSRF & Session Security:** CSRF verification on all state-changing routes; `HttpOnly`, `Secure`, `SameSite=Lax` cookies; session regeneration on login/logout.
4. **Rate Limiting:** Named limiters on auth, checkout, reservations, rider GPS pings, and public order tracking.
5. **Payment Security:** HMAC-SHA512 webhook validation, server-side Paystack verification, row-locked `PaymentStatus::Paid` idempotency, strict amount/currency check, zero card storage.
6. **File Uploads:** MIME whitelist (`jpg`, `jpeg`, `png`, `webp`), max size limits, randomized filenames, non-executable storage.
7. **Secrets Management:** All credentials and domain/service keys strictly in `.env` (excluded from Git).

---

## 15. Hosting and Production Deployment Strategy

### Provider-Agnostic Production VPS Specification
Standard Linux VPS (Ubuntu 24.04 LTS, starting at 2 vCPU / 4 GB RAM, vertically scalable):

- **Web Server:** Nginx (or Caddy) serving `{APP_MAIN_DOMAIN}` and `{APP_JERSEY_SUBDOMAIN}` from Laravel's `public/` directory with HTTP/2 and compression.
- **Runtime:** PHP 8.3+ (PHP-FPM + OPcache + `pdo_pgsql`, `mbstring`, `intl`, `bcmath`, `gd`/`imagick`).
- **Database:** PostgreSQL 16+ with automated daily compressed `pg_dump` backups synced off-server.
- **SSL/TLS:** Automated Let's Encrypt SAN certificate covering `{APP_MAIN_DOMAIN}`, `www.{APP_MAIN_DOMAIN}`, and `{APP_JERSEY_SUBDOMAIN}`.
- **Supervisor Processes:** `laravel-worker` (queue worker for emails/notifications/webhooks) and optional `laravel-reverb` (WebSocket server; polling fallback active if disabled).
- **Cron Scheduler:** `* * * * * php artisan schedule:run` (1-minute online & offline inventory reservation expiry/escalation, daily rider GPS log pruning, backup checks).
- **Deployment Flow:** Git pull → `composer install --no-dev` → `npm ci && npm run build` → `php artisan migrate --force` → `php artisan optimize` → `php artisan queue:restart`.

Before production deployment (Phase 8), we will evaluate 2–3 VPS providers (e.g., Hetzner, DigitalOcean, Vultr) on monthly cost, Nigeria latency (Frankfurt/London regions), backup reliability, and transactional email setup (e.g., Brevo/Resend free tier).

---

## 16. Technical Risks and Mitigations

| Risk | Severity | Mitigation |
|---|---|---|
| **Concurrent jersey checkout overselling** | High | PostgreSQL `SELECT ... FOR UPDATE` with ascending ID lock ordering + DB `CHECK (reserved_quantity <= quantity)` + separate online/offline reservation holds. |
| **Late Paystack webhook after 15-min hold expiry** | High | Re-check available stock under lock; fulfill if available, otherwise set `payment_status = paid`, `order.status = requires_attention`, and alert admins (never oversell). |
| **Unconfirmed Pay on Delivery/Pickup holding stock forever** | Medium | Configurable `offline_confirmation_deadline_hours`, pre-expiry escalation alert, and automated expiry release + order cancellation. |
| **Duplicate Paystack webhooks / callback races** | High | Unique `payments.reference`, row-locked verification, canonical `PaymentStatus::Paid` idempotency check. |
| **Cross-subdomain session / CSRF / asset issues** | Medium | Explicit `SESSION_DOMAIN=.{APP_MAIN_DOMAIN}`, root-relative Vite asset paths, verified locally with `.test` subdomains from Phase 2. |
| **Mobile browser GPS throttling when screen locks** | Medium | Honest stale-location banner (>90s), Wake Lock API where supported, never faking movement. |
| **Reverb WebSocket availability on chosen host** | Low–Med | Transport abstraction with automatic 12s polling fallback. |
| **Third-party operational costs (excluded from dev fee)** | Medium | Free/open-source defaults (PostgreSQL, OSM/Leaflet, Reverb, email free tier); Paystack fees and any future SMS/WhatsApp costs flagged upfront for client awareness. |

---

## 17. Updated 8–10-Week Development Roadmap

| Week(s) | Phase | Core Deliverables | Milestone |
|---|---|---|---|
| **Week 1** | **Phase 1 & 2:** Final Sign-off & Project Setup | Approved `ARCHITECTURE_PLAN.md`, Laravel + React/TS/Inertia + Tailwind + shadcn/ui, PostgreSQL setup, `config/platform.php` env-driven routing, `.test` local subdomain config, Auth, Filament, Git workflow | **Milestone 1 (60% — ₦1,080,000)** |
| **Week 2** | **Phase 3:** Business Foundation | Migrations & seeders for `businesses` (per-business payment flags & offline deadline), `branches` (Osogbo & Ilesha), `business_branch`, Spatie RBAC & policies, shared cross-subdomain customer auth, saved addresses, dual layouts & swappable CSS theme tokens | |
| **Weeks 3–4** | **Phase 4:** Lick & Bite Kitchen Module | Shared menu categories & items, `branch_menu_item_overrides`, Lick & Bite branded storefront (golden-yellow & espresso), cart & checkout, dine-in reservations reading branch-configured hours/slots/capacity, restaurant order workflow | |
| **Weeks 5–6** | **Phase 5:** Pitch & Thread Module | Jersey catalogue, multi-image gallery, sizes/editions, `branch_inventories`, dual-policy `inventory_reservations` (`online_checkout` 15m + `offline_confirmation` deadline) with row-locking & 1-min scheduler, `requires_attention` workflow, Pitch & Thread subdomain storefront | **Milestone 2 (30% — ₦540,000)** |
| **Weeks 7–8** | **Phase 6:** Payments & Delivery | Per-business payment resolver, Paystack server init/verify/HMAC webhook (`paid` idempotency), delivery zones & fees, rider management, mobile `/rider` dashboard, Leaflet map & live GPS tracking with stale-signal handling, Email + In-App notifications | |
| **Week 9** | **Phase 7:** Administration & Reporting | Complete Filament resources with branch/business scoping, `requires_attention` alert & resolution actions, owner KPI dashboard, sales/branch/product reports & CSV exports | |
| **Week 10** | **Phase 8 & 9:** Testing, Deployment & Handover | Feature & security test suite (branch isolation, inventory race conditions, 15m & offline deadline expiry, late/duplicate Paystack webhooks, stale GPS), VPS evaluation & provisioning, domain/DNS/SAN SSL setup, automated DB backups, admin guide & handover | **Milestone 3 (10% — ₦180,000)** |

---

## 18. Remaining Unanswered Business Decisions

**All Phase 1 architectural and business decisions are now resolved and locked in.** There are no blockers to starting **Phase 2 (Project Setup)**.

The following operational inputs will simply be supplied at their respective later phases (no architecture changes required):
- **Phase 4 (Data Entry):** Client's actual Osogbo and Ilesha restaurant operating hours, reservation slot intervals, and guest capacities (entered directly via Filament).
- **Phase 5 / Pre-Launch:** Official Pitch & Thread logo and colour palette (dropped into `resources/css/themes/jersey.css` and logo storage).
- **Phase 8 (Pre-Deployment):** Final production domain purchase and VPS provider selection following our cost/spec comparison.
