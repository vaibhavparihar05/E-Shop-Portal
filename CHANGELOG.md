# Changelog

All notable changes to E-Shop Portal v2. Dates are IST.

## 2026-12-27 — Order tracking timeline + printable invoice

- New `order_status_history` table: in `database/schema.sql` for fresh
  installs, plus idempotent
  `database/migrations/2026-12-27_order_status_history.sql` for existing
  databases. The migration backfills only each existing order's
  `placed` step from its `created_at`.
- Status changes are recorded transactionally: checkout records
  `placed`; admin status updates (already existing) now write a history
  row in the same transaction, skipping no-op re-sets so the timeline
  never gains duplicates.
- My-orders shows a placed → confirmed → shipped → delivered timeline
  (cancelled as a terminal step) with recorded timestamps; steps that
  were never recorded (pre-history orders) show no timestamp instead of
  an invented one. Pure logic in `OrderService::timeline()`.
- Printable invoice at `/orders/{id}/invoice` (owner or admin only,
  others 404): item lines, subtotal, discount, taxable value,
  GST-included component, shipping, total, payment method, tracking
  timeline, print stylesheet. Coupon code/discount are still not
  persisted on the order, so the discount is derived exactly as
  subtotal + shipping − total and labelled "code not stored";
  inconsistent stored figures are flagged on the invoice.
- 9 new DB-free PHPUnit tests (45 total): timeline states for
  placed/shipped/delivered/cancelled, no invented timestamps,
  earliest-history-wins, invoice totals with/without coupon,
  free-shipping coupon, GST-after-discount arithmetic, inconsistency
  detection.
- Honest limits: no email/push notification on status change yet, no
  PDF generation (browser print only), no GSTIN/seller tax details on
  the invoice (demo store), coupon code still not stored per order.
  PHP is not available in the authoring sandbox, so lint/tests run in
  GitHub CI. Commit/CI recorded after push.
- Why: order tracking was a status badge only; a real timeline +
  invoice is what customers expect after checkout and exercises
  transactional history recording.

## 2026-12-27 — Product reviews

- New `product_reviews` table (FKs to products/users with cascade delete,
  `CHECK (rating BETWEEN 1 AND 5)`, `UNIQUE(product_id, user_id)`):
  in `database/schema.sql` for fresh installs, plus idempotent
  `database/migrations/2026-12-27_product_reviews.sql` for existing
  databases (Docker init scripts only run on an empty volume).
- Logged-in customers post 1–5 star reviews with headline + body
  (server-side validation in pure `ReviewService`, POST + CSRF, all
  output escaped with `e()`); posting again edits your existing review
  instead of stacking duplicates. Guests see a sign-in prompt.
- Average rating + review count on product cards (home/catalog/wishlist)
  and the detail page via a LEFT JOIN aggregate in `ProductRepository`;
  detail page lists reviews newest-first, 5 per page with pagination.
- Delete your own review — ownership is enforced in the DELETE query
  itself (`WHERE id = ? AND user_id = ?`), so a forged id deletes nothing.
- 8 new DB-free PHPUnit tests (36 total): rating bounds (incl. fractional
  and non-numeric), title/body limits, aggregation average/distribution,
  star/label rendering, page clamping.
- Honest limits: no verified-purchase badge, no moderation queue, no
  helpful votes; validation errors flash the first message and the form
  does not preserve input across the redirect. PHP is not available in
  the authoring sandbox, so lint/tests run in GitHub CI.
- Why: reviews/ratings were the top remaining storefront roadmap item and
  the first feature needing a real migration — done properly with both
  fresh-schema and existing-DB paths.
- Commit/CI: recorded after push.

## 2026-12-27 — Coupons

- Config-defined coupon codes (no schema migration): `WELCOME10` (10% off,
  capped at ₹500, min subtotal ₹499) and `FREESHIP` (free shipping, min
  subtotal ₹299), both expiring 2027-12-31. Codes are forgiving to type
  (case/spaces/hyphens ignored) and advertised in the cart as demo coupons.
- Pure `CouponService` (normalize/validate/discount) + `CartService::totals()`
  integration. Pricing order, documented in code: free-shipping threshold on
  the pre-coupon subtotal, discount before the GST component is reported
  (discount reduces taxable value, so GST-included is recomputed on the
  discounted amount), shipping last.
- Apply/remove in the cart (POST + CSRF, session-stored, one at a time);
  validation covers unknown/expired/below-minimum codes. The coupon is
  re-validated on every totals calculation and at checkout — if the cart
  shrank below the minimum, checkout sends the customer back to the cart
  instead of charging a different price. Coupon clears after ordering.
- 9 new DB-free PHPUnit tests (28 total): normalization, unknown/empty,
  minimum, expiry boundary, cap, GST-after-discount arithmetic, free
  shipping, below-minimum error surfacing, no-coupon regression.
- Honest limits: no per-user redemption tracking or usage limits, and the
  coupon code/discount are not persisted on the order record yet (stored
  total is correct) — DB-backed coupons stay on the roadmap.
- Why: coupons were a roadmap item; config-defined codes ship the full
  customer flow safely without a migration, mirroring the session cart/wishlist.
- Commit/CI: recorded after push.

## 2026-12-27 — Wishlist

- Session-based wishlist (no schema migration; works for guests): save/remove
  toggle on product cards and product detail pages, including out-of-stock
  items, with `aria-pressed` state and a saved/unsaved flash message.
- New `/wishlist` page: saved items in saved order, stock state, move-to-cart
  (stock-clamped, removes from wishlist) and remove actions; deleted products
  are pruned silently. Header shows a wishlist count badge next to the cart.
- Pure `WishlistService` (normalize/add/remove/toggle/contains/count, dedupe,
  positive ids only, 50-item cap) + `WishlistController`; every mutation is
  POST + CSRF, and the post-toggle return path is allow-listed
  (`/`, `/catalog`, `/wishlist`, `/product/{id}`) to prevent open redirects.
- 6 new DB-free PHPUnit tests for wishlist logic (19 total).
- Honest limit: session storage means the wishlist does not persist across
  devices or logins — DB-backed per-account wishlist stays on the roadmap.
- Why: wishlist was the top roadmap UX item; session storage ships it safely
  without a migration, mirroring the existing session cart.
- Commit/CI: recorded after push.
