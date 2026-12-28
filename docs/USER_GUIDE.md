# Customer & Dispatch Rider User Guide

---

## Part 1: Customer Guide

### 1. Storefronts & Shared Account
- **Lick & Bite Kitchen:** `https://<YOUR_MAIN_DOMAIN>` — Restaurant ordering and dine-in reservations.
- **PITCH & THREAD:** `https://jerseys.<YOUR_MAIN_DOMAIN>` — Football jersey shopping.
- You can browse and check out as a **Guest** or **Register / Sign In** once to use your account across both storefronts. Your restaurant cart and jersey shopping bag remain completely separate.

### 2. Ordering Food (Lick & Bite Kitchen)
1. Select your preferred branch (**Osogbo** or **Ilesha**) and browse menu categories.
2. Add dishes to your cart and adjust quantities as needed.
3. Proceed to **Checkout**, choose **Delivery** (select your delivery zone and address or saved address) or **Pickup**, and choose an enabled payment method (Paystack online payment, Pay on Delivery, or Pay on Pickup).
4. After placing your order, bookmark your **Order Tracking** link (or view **My Orders** when signed in) to follow order status updates and live delivery tracking.

### 3. Booking a Dine-In Reservation (Lick & Bite Kitchen)
1. Visit **Reserve a Table** (`/reserve`).
2. Choose your branch (**Osogbo** or **Ilesha**), date, available time slot, and number of guests.
3. Submit your contact details and any special requests. You will receive your reservation reference code and confirmation updates from the restaurant.

### 4. Buying Football Jerseys (PITCH & THREAD)
1. Visit the jersey storefront (`https://jerseys.<YOUR_MAIN_DOMAIN>`), choose your branch (**Osogbo** or **Ilesha**), and browse jerseys.
2. Open a jersey to choose your **Size / Variation** and view real-time stock availability at your selected branch.
3. Add to your bag and complete **Checkout** (Delivery or Pickup).
4. For online Paystack checkout, your jersey stock is reserved for **15 minutes** while you complete payment.

### 5. Tracking Your Order & Live Delivery Map
- Open your order tracking page to see the full status timeline and (for active delivery orders) the **Live Delivery Tracking** map:
  - **Live GPS:** Rider's device sent a fresh location update within the last 90 seconds.
  - **Location Stale:** Shows the rider's last known position and exact timestamp when no update has arrived recently.
  - **Location Unavailable:** Rider's device has not reported GPS coordinates yet.
  - **Tracking Stopped:** Live map stops automatically once your order is delivered or cancelled.

---

## Part 2: Dispatch Rider Portal Guide (`/rider`)

**Portal URL:** `https://<YOUR_MAIN_DOMAIN>/rider` (mobile-first web app; requires an active Dispatch Rider account).

### 1. Availability & Assigned Deliveries
1. Sign in with your rider credentials and open `/rider`.
2. Toggle **Available / Offline** at the top of the dashboard to control whether branch managers can assign new deliveries to you.
3. Tap any active delivery card to view the customer's name, delivery zone, street address, instructions, payment status (**PAID ONLINE** vs. **COLLECT ON DELIVERY**), and tap-to-call button.

### 2. Delivery Status Workflow
Advance each delivery in order:
1. **Accept Assignment** — Acknowledge receipt of the delivery.
2. **Confirm Pickup from Branch** — Confirm you have collected the order from Osogbo or Ilesha.
3. **Start Delivery (Out for Delivery)** — Notify the customer you are on the way.
4. **Mark Delivery Completed** — Complete the delivery upon handover to the customer.
5. **Report Failed Delivery Attempt** — If the customer is unreachable or delivery cannot be completed, select this option and enter a clear reason so branch managers are alerted and can follow up or reassign.

### 3. Live Browser GPS Sharing
- After confirming pickup, tap **Start Live GPS Sharing** and allow browser location permission when prompted.
- **Important Mobile Browser Limitation:** Mobile browsers pause GPS updates when the screen is locked or when you switch to another app/tab. Keep the `/rider` browser tab open in the foreground while actively delivering. If GPS permission is denied or network drops, the portal notifies you clearly and the customer map honestly displays **Location Stale** or **Location Unavailable**.
