# Client Content & Configuration Handover Checklist

**Project:** Lick & Bite Kitchen + PITCH & THREAD Unified Business Platform  
**Client:** OGUNBAYOR ABIDEMI Micheal  
**Developer:** Gideon Oluwatobi (Dahfaith) — VisioReach Concepts

To avoid inventing business data or operational rules, the items below remain configurable and must be confirmed prior to production go-live.

---

## Section A — Information To Be Supplied by the Client

### 1. Lick & Bite Kitchen (Restaurant)
- [ ] **Final Menu & Pricing:** Complete list of food categories, dish names, descriptions, prices (NGN), featured dishes, and approved food imagery.
- [ ] **Branch Operating Hours:** Exact opening and closing times per weekday (Monday–Sunday) independently for **Osogbo** and **Ilesha**.
- [ ] **Branch Reservation Settings:**
  - [ ] Osogbo dine-in guest capacity per slot & slot interval (e.g. 30 or 60 minutes).
  - [ ] Ilesha dine-in guest capacity per slot & slot interval.
- [ ] **Delivery Zones & Flat Fees:** Approved delivery zone names, flat fees (NGN), and estimated delivery minutes for **Osogbo** and **Ilesha**.
- [ ] **Payment Methods Policy:** Confirm which methods should be active for Lick & Bite Kitchen (Paystack, Pay on Delivery, Pay on Pickup).
- [ ] **Branch Contact & Pickup Details:** Street addresses, customer support phone numbers, and pickup instructions for Osogbo and Ilesha.

### 2. PITCH & THREAD (Football Jersey Store)
- [ ] **Official Branding:** Official logo files (SVG/PNG), approved primary/accent brand colour palette, and store tagline (platform currently uses clean temporary athletic design tokens).
- [ ] **Jersey Catalogue:** Categories, club/national team names, descriptions, base prices (NGN), featured products, and product photography.
- [ ] **Sizes & Variations:** Available sizes, fan/player editions, SKUs, and variation price overrides (if any).
- [ ] **Opening Branch Inventory:** Exact opening stock counts and low-stock thresholds separately for **Osogbo** and **Ilesha**.
- [ ] **Payment & Offline Hold Policy:** Confirm enabled payment methods and confirm the offline confirmation deadline (default: 24 hours).

### 3. Staff, Riders & Commercial Accounts
- [ ] **Staff & Rider Roster:** Full names, emails, phone numbers, roles, and branch assignments for the Owner/Super Admin, Managers, Staff, and Dispatch Riders.
- [ ] **Delivery Operating Procedures:** Rider vehicle details, plate numbers, and customer escalation SOP for failed delivery attempts.
- [ ] **Paystack Business Account:** Verified Paystack account with Test Keys (for staging verification) and Live Keys (for approved production launch).

---

## Section B — Technical Configuration Handled by VisioReach Concepts (Upon Approval)

- [ ] **Domain Registration & DNS:** Purchase agreed domain and configure apex (`@`) and `jerseys` subdomain DNS `A` records.
- [ ] **VPS Provisioning & Hardening:** Provision Linux VPS (Ubuntu 24.04 LTS), install PHP-FPM, PostgreSQL 16, Nginx, Supervisor, Certbot, and configure firewall/backups.
- [ ] **SSL Certificates:** Issue Let's Encrypt HTTPS certificates covering both apex domain and `jerseys.` subdomain.
- [ ] **Environment & Third-Party Wiring:** Configure production `.env`, transactional SMTP email credentials, Paystack webhook URL (`https://<YOUR_MAIN_DOMAIN>/webhooks/paystack`), queue workers, and cron scheduler.
- [ ] **Data Entry & Initial Seed:** Load client-supplied menu, jersey catalogue, opening inventory, delivery zones, and initial user/rider accounts.
- [ ] **Staging Acceptance & Go-Live Sign-Off:** Execute [docs/STAGING_ACCEPTANCE_CHECKLIST.md](STAGING_ACCEPTANCE_CHECKLIST.md) and obtain client sign-off before enabling live Paystack payments.
