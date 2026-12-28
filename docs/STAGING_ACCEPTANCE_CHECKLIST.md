# Pre-Production Staging Acceptance Checklist

**Status:** PENDING — No staging or production VPS has been provisioned yet.  
**Rule:** Do **not** check any item below until it has been executed on a real HTTPS staging environment with recorded evidence.

---

## 1. Paystack Sandbox End-to-End Verification
- [ ] Configure Paystack **Test Keys** (`sk_test_...` / `pk_test_...`) and staging webhook URL `https://<STAGING_MAIN_DOMAIN>/webhooks/paystack` in Paystack Dashboard.
- [ ] Complete a real Paystack test-card checkout for **Lick & Bite Kitchen** and confirm webhook delivery reconciles order to `paid` + `confirmed`.
- [ ] Complete a real Paystack test-card checkout for **PITCH & THREAD** and confirm 15-minute reservation converts to permanent stock deduction on webhook receipt.
- [ ] Test a declined/failed Paystack test card and confirm order remains unpaid and jersey stock is not deducted.
- [ ] Re-send a webhook from the Paystack Dashboard and verify idempotent handling (HTTP 200, zero duplicate deductions or duplicate history rows).

## 2. Transactional Email Delivery Verification
- [ ] Configure real SMTP credentials in staging `.env` (`MAIL_MAILER=smtp`).
- [ ] Verify actual inbox delivery (and SPF/DKIM pass) for:
  - [ ] Order & payment confirmation notifications.
  - [ ] Dine-in reservation notifications.
  - [ ] Rider assignment, pickup, out-for-delivery, delivered, and failed-attempt notifications.
  - [ ] Admin `requires_attention` late-payment alert email.

## 3. HTTPS, Dual-Domain & Reverse Proxy Verification
- [ ] Verify valid Let's Encrypt SSL certificate on both `https://<STAGING_MAIN_DOMAIN>` and `https://jerseys.<STAGING_MAIN_DOMAIN>`.
- [ ] Verify HTTP -> HTTPS 301 redirect on both hostnames.
- [ ] Verify `Strict-Transport-Security`, `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, and `Permissions-Policy` headers on live HTTPS responses.
- [ ] Verify cross-subdomain login persistence and isolated carts between apex domain and `jerseys.` subdomain over HTTPS with `SESSION_SECURE_COOKIE=true`.

## 4. Physical Mobile Device GPS Testing (Android & iOS over HTTPS)
- [ ] Test `/rider` on a physical Android phone and physical iOS phone over HTTPS:
  - [ ] GPS permission granted -> customer map updates to **Live GPS** with accurate pin and timestamp.
  - [ ] GPS permission denied -> rider sees clear error; customer map shows **Location Unavailable**.
  - [ ] Browser tab backgrounded / screen locked -> verify rider warning and honest **Location Stale** transition after 90 seconds on customer map.
  - [ ] Airplane mode / connectivity drop & reconnect -> verify graceful recovery without app crash.
  - [ ] Delivery completed -> verify customer map immediately transitions to **Tracking Stopped** and hides coordinates.

## 5. Background Workers, Scheduler & Backup Rehearsal
- [ ] Verify Supervisor `lick-and-bite-worker` processes queued jobs cleanly and auto-restarts on reboot.
- [ ] Verify Cron runs `php artisan schedule:run` every minute, releasing an expired test jersey reservation automatically after 15 minutes.
- [ ] Execute a real `pg_dump` backup and restore it into a test database using `pg_restore`, verifying table row counts match.

## 6. Concurrency & Load Verification on Staging VPS
- [ ] Re-run multi-client concurrent checkout test on the staging VPS (10+ concurrent buyers racing for limited jersey stock) and verify zero overselling, zero deadlocks, and acceptable response times under VPS CPU/RAM limits.

---

**Staging Sign-Off:**  
- Verified By (VisioReach Concepts): ______________________ Date: __________  
- Approved for Production Go-Live By: ______________________ Date: __________
