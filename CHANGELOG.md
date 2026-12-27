# Changelog

All notable changes to E-Shop Portal v2. Dates are IST.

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
