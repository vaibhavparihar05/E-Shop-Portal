# Changelog

All notable changes to E-Shop Portal v2. Dates are IST.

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
