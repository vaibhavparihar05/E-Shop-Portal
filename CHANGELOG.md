# Changelog

All notable changes to E-Shop Portal v2. Dates are IST.

## 2026-12-27 — Loyalty points (earn, redeem, expiry, history)

- Earn 5 points per ₹100 of the final order total (rounded down,
  computed in pure `LoyaltyService`). Points are pending while an
  order is in flight and credited when an admin marks it delivered;
  confirmation, cart, checkout, my-orders and invoice all show the
  pending/credited state honestly.
- Redeem in the cart (login required, CSRF): from 10 points,
  1 point = ₹1, capped at 20% of the after-coupon subtotal so points
  never pay for shipping or a whole order. Requests above the cap
  clamp with a notice; requests that cannot apply surface an error
  and checkout blocks rather than silently changing the price.
  Pricing order: coupon first, then points, GST component recomputed
  on the combined discounted subtotal.
- Ledger, not a counter: `loyalty_transactions` records earn /
  redeem / redeem_refund / earn_reversal with signed points and
  expiry; balance, expired, expiring-soon (30 days), next expiry and
  lifetime figures are computed FIFO by earliest-expiring lot in
  `LoyaltyService::summarize`. Points expire 365 days after credit;
  expiry is computed on read — no cron, no "expire" rows, no
  notifications (stated in UI/README).
- Transactional integrity: checkout deducts redemption inside the
  order transaction after a `FOR UPDATE` balance re-check (the same
  points cannot be spent by two simultaneous checkouts); delivery
  credit, cancellation refund/reversal, delivered→in-flight
  un-credit and cancelled→restored re-redemption all move points in
  the same transaction as the status change (`loyalty_state` on the
  order). A reversal cycle can take the balance negative; the
  deficit is carried and future earnings pay it off first.
- `/loyalty` page (login required, service-worker network-only):
  balance + rupee value, pending points, expiry warnings, programme
  rules and newest-first history with order links. Nav link added.
- Schema: loyalty columns on `orders` + `loyalty_transactions` table
  in `schema.sql`, run-once migration
  `database/migrations/2026-12-27_loyalty_points.sql` for existing
  DBs. Existing orders keep `loyalty_state = 'none'` and earn
  nothing retroactively — no invented balances.
- Invoice and admin analytics now split the stored loyalty discount
  from the derived coupon discount instead of mislabelling points
  as coupon.
- 11 new DB-free PHPUnit tests (86 total): earn rounding, redeem
  cap/balance/minimum, clamp + error cases, 365-day expiry, FIFO
  consumption with expired remainder, expired lots cannot be spent
  (deficit carried and repaid), refund/reversal/expiring-soon,
  cart coupon+loyalty stacking with GST/earn arithmetic, loyalty
  error leaving the price unchanged, invoice/analytics split.
  PHP is not available in the authoring sandbox, so lint/tests run
  in GitHub CI. Commit/CI recorded after push.
- Honest limits: no tiers, bonus campaigns, referral/review points,
  expiry reminders, or points transfer; earn rate is a flat demo
  5% with no margin modelling.
- Why: repeat-purchase mechanics are core e-commerce surface area;
  doing them as an auditable ledger with expiry lots and
  cancellation reversals proves transactional thinking, not just a
  balance column.

## 2026-12-27 — REST API (public catalog + API-key admin stats)

- Read-only JSON API: `GET /api/products` (relevance search `q` with
  typo tolerance via the existing `SearchService`, `category_id`,
  `brand`, `min_price`/`max_price`, `in_stock`, `featured` filters,
  sorting incl. rating, pagination with `per_page` capped at 50),
  `GET /api/products/{id}`, `GET /api/categories` with product counts
  (new `ProductRepository::categoriesWithCounts`).
- `GET /api/admin/stats?range=7|30`: headline orders/revenue, window
  analytics, orders by status, top products, low stock and review
  summary (reusing `AnalyticsService`). Requires the `X-Api-Key`
  header, compared with `hash_equals` against `ADMIN_API_KEY` from
  the environment; when the variable is unset the endpoint returns
  503 (disabled, never open). Documented in `.env.example`/README.
- Envelopes everywhere: success `{data, meta}` (pagination + echoed
  filters), errors `{error: {code, message, details?}}` — 422 with
  per-field validation details (unknown params rejected), 401, 404,
  405 for non-GET on known API paths, 429 when rate-limited.
  Unmatched `/api/*` paths return JSON, not the HTML 404 page.
- Rate limiting: fixed window per client IP + scope (public 60/min,
  admin 30/min), `X-RateLimit-Limit/Remaining/Reset` on every API
  response and `Retry-After` on 429. Decision arithmetic is pure in
  `ApiService`; state is a locked temp file keyed by a SHA-256 hash
  of the IP (raw addresses never stored), failing open on storage
  errors. Single-server scale — multi-server would use Redis/a
  gateway, stated in code and README.
- Docs: human page at `/api/docs`, OpenAPI 3.0 spec generated from
  `ApiService::openApiSpec()` at `/api/openapi.json`. Service worker
  now treats `/api/*` as network-only (policy in `PwaService`,
  mirrored in `sw.js`, assertion added to the existing PWA test).
- 8 new DB-free PHPUnit tests (75 total): query parsing/normalization
  and rejection cases, search/filter/sort/pagination over fixtures,
  serializers exposing only public fields, envelopes/pagination meta,
  API-key comparison incl. disabled-when-unset, fixed-window rate
  limits (block, retry-after, window reset, clock skew), OpenAPI
  coverage/auth claims. PHP is not available in the authoring
  sandbox, so lint/tests run in GitHub CI. Commit/CI recorded after
  push.
- Honest limits: no write endpoints; no token auth for orders —
  customer order data stays behind the session login and is
  deliberately not exposed; catalog filtering runs in PHP over the
  capped 1,000-product candidate set (same limit as search).
- Why: the roadmap's REST API item — a documented, rate-limited
  catalog API a mobile app or partner could consume, without
  weakening the session/CSRF model for customer data.

## 2026-12-27 — CI fix: numeric search tokens stay strings

- `SearchService::closestQueries` cast vocabulary words back to
  string before the strict-typed typo helpers: PHP silently turns
  numeric-string array keys (`"15"`, `"55"` from product names) into
  ints, which crashed `withinTypoTolerance(string $word)` with a
  `TypeError` in CI. A purely numeric corrected query is likewise
  cast back so the documented `string[]` return holds.
- Regression assertions added to the existing closest-queries test
  (`iphnoe 15` → `iphone 15`; exact numeric `55` → no correction),
  so the suite stays at 67 tests; the PWA increment is kept as-is.
  PHP is not available in the authoring sandbox, so lint/tests run
  in GitHub CI. Commit/CI recorded after push.

## 2026-12-27 — PWA shell and performance

- Installable PWA: `public/manifest.webmanifest` (standalone display,
  theme/background colours, catalog/cart/orders shortcuts, SVG icons
  including a maskable variant), theme-color + manifest/icon links in
  the layout, and an "Install app" button that appears only when the
  browser fires `beforeinstallprompt` (hidden after install).
- Service worker `public/sw.js`: precaches only the offline page,
  manifest, CSS, JS and icon; runtime-caches only `/assets/*` GETs.
  Page navigations are network-first and HTML is never stored (pages
  carry session state — cart counts, flash messages, account data);
  non-GET requests and login/register/logout/admin/cart/checkout/
  orders/wishlist/suggestions paths are never intercepted; offline
  navigations fall back to `public/offline.html`. Old caches are
  deleted on activate. The policy lives in pure, unit-tested
  `PwaService` and is mirrored in `sw.js` (update both together).
- Performance: versioned asset URLs via `asset_url()` (`?v=<mtime>`)
  so CSS/JS can be cached immutably (`.htaccess` cache headers;
  `sw.js` itself is `no-cache`, manifest cached 1 hour),
  `content-visibility: auto` on product cards, and JS that marks any
  images `loading=lazy`/`decoding=async` (product media is CSS
  gradients today, so this covers future uploaded images).
  Online/offline toasts in the progressive-enhancement JS.
- 4 new DB-free PHPUnit tests (67 total): precache list contains only
  static/offline URLs, only static GETs are cacheable, account and
  checkout paths are network-only (including prefix lookalikes like
  `/cartoon`), versioned-URL building with unsafe-character stripping.
  `sw.js`/`app.js` syntax-checked with `node --check`, manifest
  validated as JSON, policy logic mirrored in Python; PHP is not
  available in the authoring sandbox, so lint/tests run in GitHub
  CI. Commit/CI recorded after push.
- Honest limits: no offline catalog or cart — prices, stock and
  session data are deliberately never cached, so offline use is the
  fallback page only; no background sync or push notifications; SVG
  icons only (some browsers prefer PNG 192/512 for install prompts);
  service workers require HTTPS or localhost; cache headers in
  `.htaccess` apply to Apache (the Docker image), other servers need
  equivalent config.
- Why: the roadmap's "mobile-friendly PWA shell" — installability
  and instant repeat-visit asset loads, without ever risking stale
  prices or cached account pages.

## 2026-12-27 — Admin analytics dashboard

- Admin dashboard gained an analytics section (`/admin?range=7|30`):
  revenue by day with a 7/30-day toggle (zero-filled series, CSS bars),
  average order value, cancellation rate, orders by status (pipeline
  order, zero-filled), top 5 products by units, low-stock alerts
  (≤5 units, out-of-stock flagged, edit links), derived
  coupon-discount total, and review average + 1–5 distribution.
- Aggregation is pure and DB-free in `AnalyticsService`;
  `AnalyticsRepository` only fetches bounded rows with prepared
  statements (window orders, all-time summary capped at 5,000,
  items with order status, low-stock products, review ratings).
- 8 new DB-free PHPUnit tests (63 total): zero-filled revenue series
  excluding cancelled/out-of-window/malformed dates, 30-day window
  and range clamping, status counts keeping unknown statuses,
  top-product ranking excluding cancelled items, low-stock ordering,
  derived coupon discount (FREESHIP correctly derives 0), review
  average/distribution ignoring invalid ratings, AOV/cancellation
  rate. Arithmetic mirrored and verified in Python; PHP is not
  available in the authoring sandbox, so lint/tests run in GitHub
  CI. Commit/CI recorded after push.
- Honest limits: demo-store figures from recorded orders only —
  revenue is non-cancelled order totals by placement day, not
  payment settlement; coupon discount is derived
  (subtotal + shipping − total) because the code is not stored;
  all-time aggregates cap at the most recent 5,000 orders /
  10,000 items, fine at demo scale, not a data warehouse.
- Why: the dashboard showed lifetime totals only; daily revenue,
  best sellers and low-stock alerts are what an admin actually
  checks each morning.

## 2026-12-27 — Relevance search with typo tolerance

- Catalog search is now relevance-ranked instead of SQL `LIKE` order:
  pure `SearchService` scores a capped candidate set (1,000 products,
  `ProductRepository::candidates`) with field weights
  title > brand > category > description, exact-token > prefix >
  substring > typo match strengths, and an exact-phrase title bonus.
  "Best match" is the default sort when searching; explicit
  price/name sorts still win, and pagination applies after ranking.
- Typo tolerance via Damerau edit distance (adjacent transposition
  costs 1, so `iphnoe` and `samsng` find the intended product);
  tolerance grows with token length and short tokens (<4 chars) never
  typo-match, so `tv` cannot match unrelated words.
- `GET /search/suggestions?q=…` JSON endpoint (names/brands/categories,
  prefix + typo matches, deduplicated) feeding a datalist in the
  catalog search box via debounced fetch — progressive enhancement,
  the plain form works without JS. Search no longer auto-submits while
  typing, so a suggestion can actually be picked.
- Recent searches kept in the session (max 8, case-insensitive dedupe,
  most recent first) as chips under the filters, with a CSRF-protected
  clear action. Zero-results pages show "did you mean" corrections
  built from the catalog vocabulary.
- 10 new DB-free PHPUnit tests (55 total): field-weight ordering,
  relevance ranking dropping non-matches, typo/prefix/phrase/multi-token
  matching, suggestions, closest-query corrections, recent-search
  dedupe/cap/cleanup, tokenization. Ranking arithmetic was mirrored
  and verified in Python; PHP is not available in the authoring
  sandbox, so lint/tests run in GitHub CI. Commit/CI recorded after push.
- Honest limits: this is in-PHP ranking over a capped candidate set,
  not Elasticsearch or MySQL FULLTEXT — fine at demo-catalog scale,
  wrong tool for a large catalog (roadmap). No stemming/synonyms,
  no faceted filters, suggestions cover names/brands/categories only,
  recent searches are session-only.
- Why: `LIKE %q%` with featured ordering buried exact title matches
  under description mentions and returned nothing for one-letter
  typos — the two most common ways real shoppers search.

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
