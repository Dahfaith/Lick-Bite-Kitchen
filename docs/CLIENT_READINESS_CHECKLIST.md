# Client Configuration Readiness Checklist

**Project:** Lick & Bite Kitchen + PITCH & THREAD Unified Business Platform  
**Client:** OGUNBAYOR ABIDEMI Micheal  
**Developer:** Gideon Oluwatobi (Dahfaith) — VisioReach Concepts

The following business data and operational settings are intentionally left unhardcoded so that no placeholder assumptions leak into production. Please supply each item before final production go-live:

---

## 1. Lick & Bite Kitchen (Restaurant)
- [ ] **Final Menu Categories & Items:** Exact dish names, descriptions, prices (NGN), availability flags, featured items, and approved food photos.
- [ ] **Branch Operating Hours:** Exact opening and closing times per weekday (Monday–Sunday) independently for **Osogbo** and **Ilesha**.
- [ ] **Dine-In Reservation Settings (per branch):**
  - [ ] Osogbo guest capacity per time slot & slot interval (e.g. 30 or 60 minutes).
  - [ ] Ilesha guest capacity per time slot & slot interval.
- [ ] **Delivery Zones & Flat Fees:** Approved zone names, flat delivery fee (NGN), and estimated delivery minutes for **Osogbo** and **Ilesha**.
- [ ] **Payment Policy Confirmation:** Confirm whether Paystack, Pay on Delivery, and Pay on Pickup should be enabled or disabled for Lick & Bite Kitchen.
- [ ] **Pickup Instructions & Branch Contact Details:** Street addresses, customer-facing phone numbers, and pickup instructions for Osogbo and Ilesha.

## 2. PITCH & THREAD (Football Jersey Store)
- [ ] **Official Branding Assets:** Official logo files (SVG/PNG), approved primary/accent brand colour palette, and store tagline (currently using clean temporary athletic tokens).
- [ ] **Jersey Product Catalogue:** Categories, club/national team names, product descriptions, base prices (NGN), featured items, and product images.
- [ ] **Sizes, Editions & Variations:** Exact sizes (S, M, L, XL, XXL, etc.), player/fan editions, variation SKUs, and price overrides if any.
- [ ] **Opening Branch Inventory:** Exact opening stock quantities and low-stock alert thresholds separately for **Osogbo** and **Ilesha**.
- [ ] **Payment & Offline Hold Policy:** Confirm enabled payment methods (Paystack, Pay on Delivery, Pay on Pickup) and confirm `offline_confirmation_deadline_hours` (default: 24 hours).

## 3. Shared Dispatch, Accounts & External Services
- [ ] **Staff & Rider Roster:** Full names, emails, phone numbers, assigned branches, and roles for Super Admin, Restaurant Manager, Jersey Store Manager, Branch Managers, Staff, and Dispatch Riders.
- [ ] **Delivery Operating Procedures:** Rider phone numbers, vehicle types, plate numbers, and customer escalation SOP for failed delivery attempts.
- [ ] **Domain & VPS Selection:** Final domain name to purchase (apex + `jerseys.` subdomain) and approved VPS hosting provider.
- [ ] **Paystack Account Access:** Test keys (for final staging verification) and Live keys (for production go-live only after approval).
- [ ] **Transactional Email (SMTP) Provider:** Approved SMTP credentials (e.g. Postmark, Resend, Brevo, Amazon SES, or domain SMTP) for production order/reservation/delivery emails.
