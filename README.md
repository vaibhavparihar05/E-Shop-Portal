# E-Shop Portal v2

[![CI](https://github.com/vaibhavparihar05/E-Shop-Portal/actions/workflows/ci.yml/badge.svg)](https://github.com/vaibhavparihar05/E-Shop-Portal/actions/workflows/ci.yml)

A secure, modern rebuild of my PHP/MySQL e-commerce capstone (E&ICT Academy, IIT Kanpur) —
same store, rebuilt properly: PHP 8.2, PDO prepared statements, hashed passwords, CSRF
protection, a session cart with GST/shipping logic, checkout + order tracking, an admin
panel, unit tests, Docker and GitHub Actions CI. No heavy framework — vanilla PHP with a
clean layered structure (front controller → controllers → repositories/services → views).

> **Demo store:** product data is seed/demo data and no real payments are processed.
> Payment method at checkout (COD/UPI/Card) is recorded as the customer's choice only.

## What changed: v1 → v2

| Area | v1 (capstone) | v2 (this rebuild) |
|---|---|---|
| Passwords | Plaintext seed passwords | `password_hash` / `password_verify`, demo users hashed at seed time |
| Database access | Hardcoded `root` credentials, string-built queries | Env-based config, PDO with prepared statements everywhere |
| Cart | Cookie-based cart | Server-side session cart with stock clamping |
| Forms | No CSRF protection | CSRF tokens on every POST form |
| Sessions | Default settings | HttpOnly + SameSite=Lax cookies, session id regenerated on login |
| Output | Raw echoes | `e()` escaping helper on every dynamic value |
| Structure | Code nested under `E SHOP PORTAL/project` | `public/` front controller, `src/` PSR-4 layers, `database/`, `tests/` |
| UI | Dated HTML/CSS | Responsive design system (CSS custom properties, dark-mode friendly, mobile nav, empty states, focus states) |
| Catalog | Category listing | Search + category filter + sorting + pagination, product detail pages |
| Orders | Order placement | Transactional checkout, stock decrement, my-orders tracking, admin status updates |
| Quality | No tests/CI | PHPUnit unit tests, GitHub Actions CI, Dependabot + safe auto-merge |

## Features (implemented)

- **Storefront:** hero + featured products, category browsing, catalog search/filter/sort/pagination, product detail with stock state
- **Search:** relevance-ranked catalog search (title > brand > category > description, exact-phrase bonus) with typo tolerance (edit distance incl. transpositions, so `iphnoe`/`samsng` still find the product), "Best match" default sort for searches, JSON suggestions endpoint (`/search/suggestions?q=…`) feeding a datalist while typing, session recent-search chips with clear, and "did you mean" corrections on zero results. Ranking runs in PHP (`SearchService`) over a capped candidate set (1,000 products) fetched from MySQL — honest at demo-catalog scale, **not** Elasticsearch/MySQL FULLTEXT; a large catalog would need a real index (roadmap)
- **Cart:** add/update/remove, quantity clamped to stock, subtotal + GST-included breakdown + free shipping above ₹999 (₹79 below)
- **Loyalty points:** earn 5 points per ₹100 of the final order total (rounded down), pending while the order is in flight and credited on delivery; redeem in the cart from 10 points, 1 point = ₹1, capped at 20% of the after-coupon subtotal (points never pay for shipping or a whole order). Balance, pending points, next expiry and full ledger history at `/loyalty`; points expire 365 days after credit, redemption consumes earliest-expiring lots first (FIFO), and expiry is computed from the ledger — no cron job and no expiry notifications yet. Cancelling an order refunds its redemption and reverses credited points in the same transaction as the status change; checkout re-checks the balance under lock so the same points cannot be spent twice. Honest limits: no tiers, bonus campaigns, referral points or points on reviews; pre-loyalty orders earn nothing retroactively
- **Coupons:** config-defined demo codes (`WELCOME10` = 10% off up to ₹500 on ₹499+, `FREESHIP` = free shipping on ₹299+), apply/remove in cart, re-validated at checkout; discount applies before the GST component is reported (it reduces taxable value) and the free-shipping threshold uses the pre-coupon subtotal. Session-stored, one coupon at a time; no per-user redemption tracking yet
- **Wishlist:** save/remove from product cards and detail pages (works for guests, out-of-stock items included), wishlist page with move-to-cart, header count badge — session-based (max 50 items), so it does not persist across devices/logins; a DB-backed per-account wishlist is the roadmap upgrade
- **Reviews:** logged-in customers rate products 1–5 stars with headline + body (validated server-side, CSRF, escaped output); average rating + count on product cards and detail pages, paginated review list (5/page, newest first), one review per customer per product (posting again edits yours), delete your own review. No verified-purchase badge or moderation queue yet
- **Checkout:** login required, address + pincode validation, COD/UPI/Card recorded choice, order confirmation, stock decremented in a transaction
- **Order tracking:** my-orders shows a placed → confirmed → shipped → delivered timeline (cancelled shown as a terminal step) backed by an `order_status_history` table recorded transactionally at checkout and on every admin status change. Orders from before the history table only have their placed timestamp — later steps show without a time rather than an invented one
- **Invoice:** printable invoice per order (`/orders/{id}/invoice`, owner or admin only, others get 404) with item lines, discount, taxable value, GST-included component, shipping and total; print stylesheet hides site chrome. The coupon code is not stored on the order, so the coupon discount is derived as subtotal + shipping − total minus the stored loyalty discount, and labelled as such
- **Accounts:** register/login/logout, role-based admin guard
- **Contact:** query form stored in DB for admin review
- **Admin:** dashboard stats (revenue, orders, products, users, queries) plus analytics — revenue by day (7/30-day toggle, zero-filled), average order value, cancellation rate, orders by status, top products by units, low-stock alerts (≤5, out-of-stock flagged, edit links), derived coupon-discount total, review average + distribution; product CRUD, order status updates, user list, query list. Aggregation is pure PHP (`AnalyticsService`, unit-tested) over bounded prepared-query row fetches (`AnalyticsRepository`); figures are demo-store order totals, not payment settlement, and coupon discount is derived because the code is not stored on orders
- **REST API:** read-only JSON API — public catalog endpoints `GET /api/products` (relevance search `q` with typo tolerance, `category_id`/`brand`/`min_price`/`max_price`/`in_stock`/`featured` filters, sorting, pagination `page`/`per_page` max 50), `GET /api/products/{id}`, `GET /api/categories` (with product counts); admin headline stats at `GET /api/admin/stats?range=7|30` behind an `X-Api-Key` header compared in constant time against the `ADMIN_API_KEY` env var (endpoint returns 503/disabled until that variable is set — never open by default). Responses use a `{data, meta}` envelope, errors `{error: {code, message, details?}}` (422 validation with per-field details, 401/404/405/429), and every response carries `X-RateLimit-Limit/Remaining/Reset` headers (fixed window per client IP, hashed before storage: public 60/min, admin 30/min, 429 + `Retry-After` beyond). Docs at `/api/docs`, OpenAPI 3.0 spec at `/api/openapi.json`. Honest limits: no write endpoints and no token auth for orders (customer order data stays behind the session login, deliberately not exposed); filtering runs in PHP over the same capped 1,000-product candidate set as search; rate-limit state is a locked temp file, single-server scale (multi-server would use Redis/a gateway)
- **UX:** responsive layout, mobile nav, toast + debounced search suggestions (progressive enhancement — core flows work without JS), accessible labels and focus states
- **PWA + performance:** installable web app manifest (standalone display, shortcuts to catalog/cart/orders, SVG icons incl. maskable), service worker (`/sw.js`) caching **only** static assets + an offline fallback page — HTML pages are network-first and never stored (they carry session state), non-GET and account/cart/checkout/admin paths are never intercepted, offline navigations show `/offline.html`; install button appears when the browser offers `beforeinstallprompt`, online/offline toasts; versioned asset URLs (`asset_url()`, `?v=<mtime>`) with immutable cache headers (`.htaccess`, `sw.js` itself `no-cache`), `content-visibility` on product cards, lazy/async decoding applied to any images. Caching policy is pure PHP (`PwaService`, unit-tested) mirrored in `sw.js`. Honest limits: no offline catalog/cart (prices, stock and session data are deliberately never cached), no background sync or push notifications, SVG icons only (some browsers prefer PNG 192/512 for install prompts), service workers require HTTPS or localhost

## Screenshots

<!-- TODO: add real screenshots after first run, e.g. docs/screenshots/home.png, catalog.png, admin.png -->
_Screenshots to be added after the first local run — home, catalog, product, cart and admin dashboard._

## Quick start (Docker, recommended)

```bash
git clone https://github.com/vaibhavparihar05/E-Shop-Portal.git
cd E-Shop-Portal
docker compose up --build
# in a second terminal, seed demo users (passwords hashed at runtime):
docker compose exec app php database/seed.php
```

Open http://localhost:8080

Schema and demo catalog load automatically on first database start
(`database/schema.sql` + `database/seed.sql` via MySQL init scripts).
To reset everything: `docker compose down -v && docker compose up --build`, then re-run the seed.

## Quick start (local PHP + MySQL)

Requirements: PHP 8.2+ (`pdo_mysql`, `mbstring`), Composer, MySQL 8.

```bash
composer install
cp .env.example .env   # edit DB credentials
mysql -u root -p -e "CREATE DATABASE eshopdb;"
mysql -u root -p eshopdb < database/schema.sql
mysql -u root -p eshopdb < database/seed.sql
php database/seed.php
php -S localhost:8080 -t public
```

Existing database from before 2026-12-27? Apply the reviews, order-history
and loyalty migrations once:
`mysql -u root -p eshopdb < database/migrations/2026-12-27_product_reviews.sql`
`mysql -u root -p eshopdb < database/migrations/2026-12-27_order_status_history.sql`
`mysql -u root -p eshopdb < database/migrations/2026-12-27_loyalty_points.sql`
(the loyalty migration's `ALTER TABLE` is run-once; existing orders earn
no points retroactively)
(fresh installs get the tables from `schema.sql`; Docker volumes created earlier
need the migrations too, since MySQL init scripts only run on an empty volume.
The order-history migration backfills only each existing order's placed step
from its `created_at` — no later timestamps are invented).


## Demo accounts (local only)

| Role | Email | Password |
|---|---|---|
| Admin | `admin@eshop.local` | `Admin@123` |
| Customer | `customer@eshop.local` | `Customer@123` |

These exist only in your local database, created by `database/seed.php` with hashed
passwords. Never use them on a public deployment.

## Environment variables

| Variable | Default (Docker) | Purpose |
|---|---|---|
| `DB_HOST` | `db` | MySQL host |
| `DB_PORT` | `3306` | MySQL port |
| `DB_NAME` | `eshopdb` | Database name |
| `DB_USER` | `eshop` | Database user |
| `DB_PASS` | local-only value in compose | Database password |
| `APP_ENV` | `local` | Environment label |
| `ADMIN_API_KEY` | _(unset)_ | Enables `GET /api/admin/stats` via `X-Api-Key` header; unset = endpoint disabled (503) |

## Architecture

```
public/index.php        Front controller + router (session hardening, route table)
public/assets/          CSS design system + progressive-enhancement JS
public/sw.js, manifest.webmanifest, offline.html   PWA shell (static-asset cache + offline fallback)
src/Controllers/        Shop, Auth, Cart, Wishlist, Review, Order, Loyalty, Admin, Api (thin; validation + flow)
src/Repositories/       All SQL lives here — PDO prepared statements only
src/Services/           Pure logic: CartService (totals/GST/shipping), CouponService, LoyaltyService, WishlistService, ReviewService, SearchService, AnalyticsService, OrderService, PwaService, ApiService, Validator
src/Security/Csrf.php   CSRF token generation/validation
src/Views/              Templates rendered inside a shared layout, escaped with e()
database/               schema.sql, seed.sql (catalog), seed.php (demo users), migrations/ (existing DBs)
tests/                  PHPUnit unit tests (cart maths, coupons, loyalty points, wishlist, reviews, order timeline/invoice, search, analytics, PWA caching policy, REST API validation/serializers/rate limits, validation, CSRF, formatting) — 86 tests
```

## Security notes

- PDO prepared statements with emulated prepares disabled; no string-built SQL with user input
- Passwords hashed with `password_hash` (bcrypt via `PASSWORD_DEFAULT`); no plaintext anywhere
- CSRF tokens (`hash_equals` comparison) required on every POST
- Session cookies HttpOnly + SameSite=Lax (+ Secure on HTTPS); session id regenerated on login
- Role check on every admin route; output escaping on every dynamic value
- Secrets come from environment variables; `.env` is git-ignored
- Admin API key compared with `hash_equals`; unset `ADMIN_API_KEY` disables the stats endpoint rather than opening it; API rate-limit buckets key on a SHA-256 hash of the client IP, never the raw address

## Tests & CI

```bash
composer test        # PHPUnit unit tests (no database needed)
composer lint        # php -l across the codebase
```

GitHub Actions runs lint + tests on every push/PR to `main`. Dependabot opens weekly
Composer/Actions update PRs; the auto-merge workflow enables squash auto-merge only for
Dependabot or `automerge`-labelled PRs, and only after required checks pass
(repo setting “Allow auto-merge” must be enabled once).

## Roadmap

- Real payment gateway integration (Razorpay/Stripe) with webhook verification
- DB-backed per-account wishlist (session wishlist shipped 2026-12-27)
- Review upgrades: verified-purchase badge, moderation queue, helpful votes (basic reviews shipped 2026-12-27)
- DB-backed coupons with per-user redemption limits (config-defined coupons shipped 2026-12-27; coupon code/discount are not yet persisted on the order record — the stored total is correct)
- Product image uploads with validation + object storage
- API write endpoints + per-user token auth if a mobile app needs orders (read-only catalog + API-key admin stats shipped 2026-12-27; customer orders deliberately not exposed yet)
- Offline catalog/background sync/push (PWA shell shipped 2026-12-27: manifest, service worker, offline page)
- Email notifications for order status changes (status history now recorded; sending is the remaining piece)
- Persist coupon code/discount on the order record (invoice currently derives the coupon portion; the loyalty portion is stored — see Features)
- Loyalty upgrades: tiers, bonus-point campaigns, expiry reminder emails (basic earn/redeem/expire shipped 2026-12-27; expiry is computed from the ledger, no notifications yet)
- Faceted filters and a real search index (MySQL FULLTEXT or Meilisearch/Elasticsearch) once the catalog outgrows the in-PHP relevance ranking shipped 2026-12-27 (candidate set capped at 1,000)

## Author

**Vaibhav Parihar** — [GitHub](https://github.com/vaibhavparihar05) ·
[LinkedIn](https://www.linkedin.com/in/vaibhav-parihar-83b3b7217)

Origin: full-stack capstone via E&ICT Academy, IIT Kanpur. v2 is a ground-up rebuild;
the legacy version's product names, categories and INR prices were carried over as seed data.

## License

[MIT](LICENSE)
