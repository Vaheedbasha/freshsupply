# FreshSupply: audit and redesign proposal

Date: 2026-12-09. Scope agreed with the owner: full redesign (UX + visuals + hardening),
keep PHP/MySQL on Hostinger, audience = hotels/restaurants (B2B) and public customers,
English only. Tested on a local copy (PHP 8.2 + MariaDB, test database); the live site
was only read, never ordered from.

Method: Superpowers (design, then plan, then small verified steps), GSD (phases with a
check at the end of each), UI UX Pro Max (design rules and accessibility checklist).

## 1. Findings

### Critical (money and trust)

| # | Finding | Evidence |
|---|---|---|
| C1 | **The server trusts prices sent by the browser.** `api/place-order.php` takes `subtotal`, `delivery_fee` and each item's `price` from the request. | Local test: 100 kg of tomatoes (about Rs 4,000 at list price) ordered with `delivery_fee: -50` for a total of Rs 50, no login needed. |
| C2 | **A fake online payment is accepted.** For `payment_method: razorpay` the server only checks that the ids start with `pay_` and `order_`, then marks the order `confirmed` (pre-paid). The signature check lives in a separate endpoint that `place-order` never calls. | Code reading (`place-order.php` lines 131-146). Not executed. |
| C3 | **No CSRF protection anywhere.** Logged-in users and admins can be made to submit actions from another site. | No CSRF code in any file. |

### High

| # | Finding |
|---|---|
| H1 | No rate limiting or lockout on login, register, forgot-password or place-order. Open to password guessing, email bombing and fake-order spam. |
| H2 | `includes/seed.php` re-creates a default customer with the `DEFAULT_PUBLIC_*` password every time `login.php` loads, and `ADMIN_PASSWORD` is a legacy admin fallback. Both must be strong or removed. |
| H3 | No security headers (CSP, X-Frame-Options, X-Content-Type-Options, HSTS, Referrer-Policy). Session cookie has no `Secure`/`HttpOnly`/`SameSite` set explicitly. `api/submit.php` sends `Access-Control-Allow-Origin: *`. |
| H4 | The call link on the live site is `tel:+9550...` (missing the 91 country code), so tapping Call dials a wrong number. The WhatsApp link is correct. |
| H5 | PHP errors are not disabled globally (only in `admin/orders.php`). A fatal error prints file paths to visitors, as seen locally. To verify what Hostinger shows. |

### Medium

- Password reset tokens are stored in plain text (store a hash).
- No `<meta description>`, Open Graph tags or canonical links on any page; the home page has no `<h1>`.
- 6 to 61 inline `style` attributes per page; one 3,530-line stylesheet; Bootstrap JS loaded from a CDN without integrity hash.
- Vegetable images are one placeholder icon; no categories, filters or stock status.
- Quantity box is a text field for Kg items and a number field for Piece/Bunch items.
- No automated tests, no CI, no staging site, no database backup routine, no custom error pages, no uptime monitoring.
- Admin area has no audit trail of price or order changes.

### Fixed during this audit

- The clean GitHub copy was missing `includes/seed.php`, which `login.php` requires. A fresh deploy would have fatalled on login. Added in commit `f96b539`. (The live site was unaffected because Hostinger keeps the old file.)
- Hostinger's Composer step failed; fixed earlier by bundling PHPMailer and removing `composer.json`.

### Works well

- All queries I checked use prepared statements; no `eval`/`exec` on user input.
- Admin pages redirect to login; admin API returns 403 without a session.
- Passwords are hashed with bcrypt; remember-me cookie is `HttpOnly` and `SameSite=Lax`.
- Mobile layout (375px) works: bottom navigation, readable cards, 44px-class buttons.
- Dark mode toggle exists.

## 2. Proposed approach

Keep the PHP/MySQL stack and the green brand. Work in phases; each ends with a check.

| Phase | What | Check |
|---|---|---|
| 0. Safety net | PHP test script for place-order, auth and pricing; local staging; DB backup before any live change | Tests run green locally |
| 1. Security | Server-side pricing from the `vegetables` table; verify Razorpay signature before "confirmed"; CSRF tokens; rate limits; security headers; secure cookies; hash reset tokens; remove default-user seeding; hide PHP errors; fix `tel:` link | Tampering test from C1 now rejected; headers visible with curl |
| 2. Design system | Tokens (colour, type, spacing), components (product card, stepper, cart, forms), real vegetable photos or consistent illustrations | Checked at 375, 768, 1024, 1440px |
| 3. Pages | Redesign home/ordering, cart, login, track-order, account, admin | Click-through of each flow in a browser |
| 4. Quality | Accessibility (contrast 4.5:1, focus, keyboard), SEO meta, performance (image sizes, caching, gzip), custom 404/500 | Lighthouse-style checks |
| 5. Production | Deploy to a Hostinger staging copy, smoke tests, then live; backups and uptime monitor | Checklist below |

### Design direction (from UI UX Pro Max, adapted)

- Pattern: trust plus conversion; a clear "Order now" path. Style: accessible and high contrast.
- Colour: fresh green primary and warm amber accent. The tool's grocery palette uses
  `#059669`; white text on it is only 3.8:1, so I would use a darker green (`#047857`, about 5.5:1) for buttons and text.
  Background `#ECFDF5`, text `#0F172A`, border `#E1F2ED`, error `#DC2626`.
- Type: one clean sans (Plus Jakarta Sans or the current Poppins), 16px minimum body.
- Rules: SVG icons not emoji, visible focus rings, 44x44px touch targets, reduced-motion respected.
- The tool's top generic result was a navy "enterprise" theme; I rejected it as wrong for a produce brand.

## 3. Production checklist (to tick at the end)

- [ ] Order tampering rejected (test in repo)
- [ ] Fake payment rejected (test in repo)
- [ ] CSRF, rate limits, headers, cookie flags in place
- [ ] No default or demo passwords in config or database
- [ ] No PHP errors shown to visitors
- [ ] All pages pass contrast and keyboard checks
- [ ] Meta tags and sitemap
- [ ] Custom 404/500 pages
- [ ] Database backup tested by restoring
- [ ] Uptime monitor and an email alert
- [ ] Rollback plan (previous Git commit)

## 4. Open questions for the owner

1. Is online payment (Razorpay) used on the live site today, or is everything cash on delivery?
2. Do you have real vegetable photos and a logo file, or should I use consistent illustrations?
3. Is there a custom domain, or only the `hostingersite.com` address?
4. Who processes orders (admin screens, WhatsApp, Google Sheet)? I need to keep that flow working.
5. Can I use a Hostinger staging copy (subdomain or second site) before changing the live site?

## 5. Phase 1 result (security) - branch `phase1-security`

Tests: `php tests/security.php` against the local copy (23 tests, 0 failures; they failed
18 of 22 before the fixes). Also clicked through in a browser: place an order, admin login,
sign-up + email verify + login.

| Finding | Fix |
|---|---|
| C1 client-controlled prices | `includes/pricing.php` prices every cart from the database; subtotal, fee, total and unit prices from the browser are ignored; quantities validated (250/500/750 g or whole kg up to 100); unknown/unavailable items refused; `hotel_id` from the browser ignored |
| C2 fake payment | `place-order.php` verifies the HMAC signature AND asks Razorpay for the payment (paid, same order, our exact amount, INR); one payment can pay one order; Razorpay `create_order` now prices the cart itself instead of taking an amount |
| C3 CSRF | `includes/bootstrap.php` requires a token on every POST/PUT/DELETE; token is injected into every page (meta tag + `fetch` and `<form>` helper) |
| H1 rate limits | login, register, forgot/resend, reset, admin login, place order, Razorpay create (table `rate_limits` is created on first use) |
| H2 default accounts | `seed.php` removed (no demo customer is created); legacy `ADMIN_PASSWORD` login is off unless `ALLOW_LEGACY_ADMIN` is set |
| H3 headers/cookies | CSP, X-Frame-Options, nosniff, Referrer-Policy, Permissions-Policy, HSTS on https; session cookie HttpOnly + SameSite=Lax (+ Secure on https); CORS wildcard removed |
| H4 call link | `tel:` and `wa.me` links built with the 91 country code in one helper |
| H5 error display | PHP errors hidden unless `APP_DEBUG` is true |
| M1 reset/verify tokens | stored as SHA-256 hashes |

Found and fixed while testing:
- **The admin login page printed a default username and password on screen** (also on the live site). Removed. If the real admin password is the one shown, change it now.
- `forgot-password` built emailed links from the request Host header (link poisoning). Now uses `APP_URL`.
- `mail-log.txt` stored working reset and verify links. Links are logged only when `MAIL_LOG_LINKS` is true (local testing).
- Internal error text (exception messages) was returned to the browser on registration and ordering.
- `api/orders.php` `save`/`update` and `api/submit.php` were unused and trusted client data; they now answer 410.
- Google Sheet rows could be formula-injected (`=...`); values are now made literal.
- Minimum password length raised from 6 to 8.

Not covered by tests: a real Razorpay payment (needs live keys; the code fails closed), email sending, and the
Hostinger environment (LiteSpeed, `.htaccess`). These need a staging check.

### Deploy notes (what the owner must do on Hostinger)

1. Add to `includes/config.php` (it is not in Git): `define('APP_URL', 'https://<your real address>');`
   `define('APP_DEBUG', false);` `define('MAIL_LOG_LINKS', false);` (see `config.example.php`).
   Without `APP_URL` the code falls back to the hostingersite.com address.
2. Existing password-reset and verify links stop working once (tokens are now hashed). Users just request a new one.
3. Legacy `ADMIN_PASSWORD` login stops working. Make sure a row exists in the `admins` table first.
4. Change the admin password if it matches the one that was shown on the login page.
5. Test: place an order, sign-up, forgot password, admin login. Then check `curl -I` shows the new headers.

## 6. Phase 2a: hardening against the owner's 20-point checklist

Tests: 38 passing (`php tests/security.php`). 12 of the new ones were red before the fixes.

| Checklist item | Result |
|---|---|
| SQL injection | All queries use prepared statements. One query built a string from an int; now prepared. |
| Cross-site scripting | Admin pages already escaped. Fixed unescaped output in `order-success.php`, `app.js`; `dashboard.js` escaper now also escapes quotes. Test posts a hostile order and checks the admin page. |
| CSRF | Done in Phase 1. |
| File uploads | **Real hole fixed:** an admin could upload `evil.php` (type was trusted from the browser, name kept). Now: real type check (finfo + image decode), random file name, only jpg/png/webp, script files denied in the upload folder. |
| Broken object-level authorization | Reviews could be posted through someone else's order; now the order must be yours, delivered/confirmed, and contain the item. Order history, cancel and addresses were already scoped to the owner. |
| Rate limiting | Added to order tracking, admin 2FA codes, 2FA setup (on top of Phase 1). |
| JWT secrets | Not used. Sessions are server-side cookies. |
| API secrets server side | Razorpay secret was printed into the admin settings page; it is no longer sent to the browser (blank box keeps the saved one). |
| Password hashing | bcrypt (`password_hash`), minimum 8. |
| Multi-factor | **Added:** TOTP (Google/Microsoft Authenticator, Authy) for admin accounts. Turn on at Admin > Two-factor sign-in. Off until the admin enables it. |
| CORS | No CORS headers at all (same-origin only). |
| Auth tokens in local storage | None stored. Only the cart is in local storage. Service worker used to cache `/api/` answers (order history, CSRF tokens); it no longer touches API calls. |
| Server-side permissions | Every admin API checks the session. Verified by tests (anonymous gets 403). |
| RLS | Not applicable (MySQL, no row-level security feature). Access is enforced in code per owner id. |
| Webhook signatures | The site has no webhook endpoint. Payment confirmation checks the Razorpay signature and asks Razorpay directly (Phase 1). |
| SSRF | Only outbound call is to the fixed Razorpay API address; no user-supplied URLs are fetched. |
| Source maps | None in the repo. |
| Default credentials | Removed from the login page (Phase 1); `seed.php` removed. |
| Sensitive data in logs | Removed request dump from `admin-orders.php`; no password logging (test scans for it). `mail-log.txt` is blocked from the web and holds no links unless `MAIL_LOG_LINKS`. |
| Vulnerable dependencies | PHPMailer 6.9.3 to 6.12.0. Bootstrap and Chart.js loaded from the CDN now carry integrity hashes (SRI). |

Owner action: after deploy, open Admin > Two-factor sign-in and turn it on for your admin account. Keep your setup key somewhere safe; to recover, someone with database access clears `admins.totp_secret`.

## 7. Phase 2b: design system v1 and the "30 AI tells" check

Chosen with the owner: warm "market-fresh" look, vegetable photos later (none yet), draft policy pages, ordering page first.

Design system: `assets/css/fs-design.css` (loaded last on public pages). Leaf green `#2F5D3A` is the only brand colour, saffron `#B85C0A`
is used for the main order button only, warm off-white page `#F7F2E8`, surface `#FFFDF8`. Fraunces for headings, Source Sans 3 for text.
Corners: 6px controls, 10px cards, pill badges. Borders instead of shadows (shadows kept for pop-ups and menus).

| # | Tell (PDF) | Status on ordering page | Elsewhere |
|---|---|---|---|
| 1 | Harsh gradients | gone (header flat) | admin login, a progress bar still use one |
| 3 | Pure white background | warm off-white | admin is still white |
| 4,20,27,28 | Rainbow, purple/black, neon, pastel | one green + one saffron | cart/account use old tints for status chips |
| 5 | Shadow on everything | removed from cards and bars | admin pages |
| 7 | Emojis | removed (dark mode toggle, banner, free-delivery text) | **237 emoji lines left**: cart, account, tracking, admin |
| 8,22,23 | Glass, orbs, dot grid | none present | |
| 10 | Default font | Fraunces + Source Sans 3 | |
| 11 | Left colour stripe | none on ordering page | 3 in other CSS |
| 12 | Fake testimonials | none on site | |
| 18 | No real photos | placeholder leaf icons removed; text-first list. Needs real photos | |
| 19 | Same rounded corners | 3 sizes | |
| 21 | Skeleton loaders | animation off | |
| 9 | Em dashes | removed from ordering page and page titles | 22 more in other pages |
| 29 | Policy pages | Terms and Refund pages added (drafts with [placeholders]); footer links to Privacy, Terms, Refund, Contact, About, FAQ | |
| 2 | Lucide-style icons | still the feather icon set in the header and nav | |

Invented claims to review (About page): "Before 8 AM guaranteed", "No middlemen markup", "Easy Returns, satisfaction guaranteed", "Farm Fresh". Replace with what is true.

Next screens (one at a time): cart and checkout, login and sign-up, my account and order tracking, About/FAQ/support copy, admin.

## 8. Phase 3: cart and checkout restyle

Branch `phase3-cart-restyle`. Cart, checkout dialogs and order-success page: all emoji removed (including `\uXXXX` escapes), colours moved to the
design palette (also in the shared CSS files), inline shadows removed, long dashes removed from copy, empty photo boxes no longer shown in the cart,
cart item names and units escaped. Placed a real test order through the browser (guest-style address flow, saved address, confirm dialog, success page).
Tests: 45 passing. Still to restyle: login and sign-up, my account and tracking, About/FAQ/support copy, admin.

## 9. Phase 3b: login, sign-up and reset-password restyle

- login.php and reset-password.php: emoji and long dashes removed (including the three dialog titles), Poppins replaced with Fraunces headings and Source Sans 3 body, old greens/blues/reds mapped to the palette, box-shadows removed, fs-design.css loaded last.
- Text sizes raised to 14px minimum in the forms (the old 12 and 13px helper text was hard to read on phones).
- Checked in the browser at 1280 and 375 widths: login, sign-up, sign-up success, wrong-password error, invalid reset link. A real sign-up through the form created an account and showed the verification notice.
- Tests: 3 new (no emoji/dash, palette and fonts, design file loaded). 48 passed, 0 failed.
- Not covered: the email text itself, the forgot-password success state, the logged-in redirect, Razorpay.

## 10. Phase 3c: dark theme, My Account and order tracking

**Why this phase started with the dark theme.** Phases 2 and 3 were only checked in light mode. In dark mode the order page showed cream cards with pale text (names almost unreadable), a cream search bar, white quantity boxes and a washed-out header, because the design file used new `--fs-*` colours and the old dark theme only changed the old variable names. This was live.

**Dark theme (assets/css/fs-design.css).** A warm charcoal palette (page #1A1914, surface #23221C, ink #EDE7D8) defined in the same tokens as the light theme, so every page that uses tokens follows it. Greens are lightened so green text reads on dark; filled green buttons use dark text. Standalone pages (login, reset) now read the saved `fs_dark_mode` setting too (they ignored it before).

**Status badges.** Five rainbow colours (amber, blue, purple, grey, red, with emoji icons) replaced by one muted set: saffron tint for pending, leaf tints for confirmed and processing, a deeper saffron for out for delivery, neutral for delivered, red for failed or cancelled. They are CSS tokens (`--st-*-fg/bg`) with light and dark values, so inline badges follow the theme.

**My Account and tracking.** Hub tile emoji removed (rows are text and a chevron), dialog titles, toasts, rating faces and step icons de-emoji'd, profile banner gradient replaced by a flat colour, shadows removed, Poppins removed, inline colours moved to theme tokens. The plain text star is kept as the rating control.

**Method.** Each page was checked in the browser at light and dark, desktop and phone width, with a script that lists every visible text element under 3.5:1 contrast and every light box on a dark page. Dark pages checked: order page, cart, login, sign-up, reset, My Account (hub, orders, profile, addresses, support, about), tracking.

**Bugs my own scripted edit caused, found by opening the pages (not by the test suite) and now covered by tests:**
- A removed check-mark escape left `'\'` and broke all of the My Account page script (test: `node --check` on the page scripts).
- It also collapsed the space in two SQL fragments, so the hub quietly showed 0 / 0 / 0 (test: place orders as a logged-in user and read the hub counts).

**Tests.** 54 passed, 0 failed (6 new: dark tokens defined, dark contrast of the token pairs, auth pages follow the saved theme, no emoji/dash/old colours on account and tracking, JavaScript parses, hub counts are real).

**Not checked:** the confirm-order, cancel-order, delete-address and rating dialogs in dark mode (they only show after an action), the About/FAQ/support pages and admin in dark mode, the profile save flow, the cancel-order action, and real email.

## 11. Phase 3d: info pages, theme icon, compact mobile

**Changed.**
- Theme toggle is now a sun/moon icon button (aria-pressed and label update; saved theme applied before first paint, so no flash).
- About, FAQ and Customer Support rewritten in the design system. About states only facts the code backs (ordering steps, minimum order, delivery fee and free threshold, Cash on Delivery, contact). Removed unverifiable claims ("since 2024", "before 8 AM guaranteed", "no middlemen", "satisfaction guaranteed", "within 24 hours"). FAQ and support: no emoji.
- Dark-mode gaps fixed: Terms/Refund draft notice, FAQ contact button, dim login line, floating cart bar, saved-address picker, delivery accordion header.
- 43 hard-coded light surface backgrounds in the public stylesheets now use theme tokens, so dark mode follows by itself.
- Phone pass (375px, measured on every public page in light and dark): no horizontal overflow, text no smaller than 12px, tap targets at least 36px, no text under 3.5:1 contrast, tighter padding and header (56px).

**Tests.** 61 passed, 0 failed (new: theme icon, info pages, claims, dark draft notice, compact mobile CSS, no hard-coded surface colours).

**Not checked:** dialogs that only show after an action (confirm order, cancel, delete address, rating) in dark mode, admin pages, real email.

## 12. Phases 4 and 5: catalogue photos, service worker, admin panel

- Catalogue and cart use photo cards with a letter-tile fallback; cart rows use a small 48px (44px on phones) thumbnail.
- The service worker is network-first for pages, scripts and styles, so a deploy reaches users on the next load. Images and fonts stay cache-first. API calls are never cached.
- Admin login and the four admin pages (Dashboard, Orders, Vegetables, Settings) plus Two-factor now share one chrome (`admin/chrome.php`) and one skin (`assets/css/fs-admin.css`) built on the same tokens as the shop, with light and dark themes and a theme button.
- Desktop: the menu stays open beside the page. Phone: top bar, bottom tab bar and a slide-in menu with Log out.
- Removed: emoji, gradients, shadows, Poppins, the old greens and reds, em dashes. Status colours come from tokens. Charts read their colours from the active theme and redraw on switch.
- Vegetables: photo thumbnails, a labelled Upload button, an icon Delete button, labelled status toggle.
- Fixed: the menu button on the Two-factor page did nothing (no `toggleSidebar`); it now lives in the shared chrome.
- Checked in a browser: five pages, light and dark, 1280px and 375px; no horizontal scroll, text contrast at least 4.5:1, tap targets at least 36px except inline text links.
