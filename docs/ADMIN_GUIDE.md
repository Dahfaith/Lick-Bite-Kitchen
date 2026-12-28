# Administrator & Staff User Guide

**Admin Panel URL:** `https://<YOUR_MAIN_DOMAIN>/admin`

The central Filament dashboard manages both **Lick & Bite Kitchen** and **PITCH & THREAD** across **Osogbo** and **Ilesha** while enforcing strict role and branch boundaries on the server.

---

## 1. Roles & Access Boundaries

| Role | Access Scope | Permitted Activities |
| :--- | :--- | :--- |
| **Super Administrator / Business Owner** | Both businesses, all branches | Full control over businesses, branches, users/roles, menus, jerseys, inventory, orders, payments, dispatch, reports, and audit logs. |
| **Restaurant Manager** | Lick & Bite Kitchen only | Manage food categories, menu items, availability overrides, dine-in reservations, restaurant orders, restaurant dispatch assignments, payments, and restaurant reports. Cannot access PITCH & THREAD inventory or orders. |
| **Jersey Store Manager** | PITCH & THREAD only | Manage jersey categories, products, variations, branch inventory, stock transfers, jersey orders, `requires_attention` resolutions, jersey dispatch assignments, payments, and jersey reports. Cannot access restaurant menus or reservations. |
| **Branch Manager** | Assigned branch(es) only (Osogbo or Ilesha) | Manage branch availability overrides, reservations, branch orders, branch inventory, delivery zones, branch riders, dispatch assignments, and branch-scoped reports. Cannot view other branches' records. |
| **Staff** | Assigned branch(es) & business(es) only | Process assigned branch orders and reservations. Cannot manage users, roles, or cross-branch settings. |
| **Dispatch Rider** | `/rider` portal only (no `/admin` access) | View and update only deliveries assigned to them; toggle availability; share browser GPS during active delivery. |

---

## 2. Managing Businesses & Branches (`Organization & Access`)

1. **Businesses -> Edit:**
   - Enable or disable **Paystack Online Payment**, **Pay on Delivery**, and **Pay on Pickup** independently for Lick & Bite Kitchen and PITCH & THREAD.
   - Set **Offline Order Confirmation Deadline (Hours)** for Pay on Delivery / Pickup stock holds (default: 24 hours).
2. **Branches -> Edit (Osogbo / Ilesha):**
   - Update street address, contact phone, email, and weekday **Operating Hours (JSON)** (`monday` through `sunday`).
   - Scroll to **Business & Reservation Settings** to configure per-branch **Dine-In Guest Capacity per Slot** and **Reservation Slot Interval (Minutes)**.
3. **Users & Roles:**
   - Create staff accounts, assign a role, and add **Branch Assignments** (Branch + optional Business scope) for Branch Managers and Staff.
   - Use **Activate / Deactivate** to immediately suspend or restore an account (confirmation required; logged in **Admin Activity Logs**).

---

## 3. Managing Lick & Bite Kitchen

- **Food Categories & Menu Items:** Create categories and menu items with descriptions, images, and prices. Menu items and prices are automatically shared across Osogbo and Ilesha.
- **Branch Availability Overrides:** Temporarily mark a specific menu item unavailable at one branch (e.g. Osogbo sold out of a dish while Ilesha still has it) without affecting the other branch.
- **Dine-In Reservations:** Review incoming reservations, confirm or reject requests, or log walk-in bookings. The system validates branch operating hours, slot intervals, and guest capacity to prevent overbooking.
- **Restaurant Orders:** Track incoming orders, advance statuses (`Pending -> Confirmed -> Preparing -> Ready for Pickup / Assigned to Rider -> Delivered -> Completed`), and assign delivery orders to branch riders.

---

## 4. Managing PITCH & THREAD

- **Jersey Categories, Products & Variations:** Create jersey categories and products, upload product images, and define size/edition variations with unique SKUs and optional variation prices.
- **Branch Inventory:** Maintain independent stock quantities and low-stock thresholds for **Osogbo** and **Ilesha**. Use stock adjustment actions (restock, damage/loss, correction) or branch-to-branch **Stock Transfer** — every change is recorded in **Inventory Adjustments**.
- **Jersey Orders:**
  - **Paystack Orders:** Stock is held for 15 minutes during checkout and permanently deducted upon verified `paid` confirmation.
  - **Pay on Delivery / Pickup Orders:** Stock is held immediately on submission; click **Confirm & Deduct Stock** to confirm the order and deduct inventory permanently.
  - **Orders Requiring Attention (`requires_attention`):** Occurs if Paystack confirms payment after a 15-minute hold expired and the last unit was sold. Resolve via **Resolve: Restocked & Confirm** (after restocking/transferring) or **Resolve: Cancel / Refund** (after issuing a manual refund in Paystack).

---

## 5. Managing Delivery Zones, Riders & Manual Dispatch (`Delivery & Dispatch`)

1. **Delivery Zones & Fees:** Configure flat delivery fees and estimated delivery minutes per branch.
2. **Dispatch Riders:** Create rider profiles linked to a user account (automatically granted the `dispatch_rider` role), assigned to Osogbo or Ilesha, and optionally scoped to one business or left blank to serve both businesses. Monitor availability, delivered/failed counts, and latest GPS freshness.
3. **Awaiting Rider Assignment & Dispatch Assignments:**
   - Open **Awaiting Rider Assignment** (or click **Assign Rider** directly on a Restaurant or Jersey delivery order) to manually assign an active, available branch rider.
   - Use **Reassign Rider** on active assignments (or assign a new rider after a `Failed Attempt`) to hand off deliveries safely without duplicate active assignments.

---

## 6. Reports, CSV Exports & Audit Logs (`Overview & Reports` / `Audit & Visibility`)

- **Dashboard:** Displays scoped live KPIs (Total Orders, Verified Paid Revenue, Outstanding Balances, Active Deliveries & Attention Alerts) and recent orders.
- **Reports & Analytics:** Filter by Date Range, Business, and Branch to review Business Comparison, Branch Comparison, Restaurant Sales & Reservations, Jersey Sales & Inventory Health, Payments, and Rider Performance.
- **CSV Exports:** Export `Orders`, `Payments`, `Reservations`, `Jersey Inventory`, or `Rider Performance` directly to CSV (all exports are strictly scoped to your permissions and logged in **Admin Activity Logs**).
- **Admin Activity Logs:** Read-only audit trail of account status changes, role changes, branch assignment updates, and report exports.
