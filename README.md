# Meal Prep Platform

A Laravel 13 + Inertia v3 (React 19 + TypeScript) meal-prep ordering platform with three storefronts — **/onyx**, **/leaf**, **/sunny** — sharing one menu, one ordering flow and one admin panel, plus a Messenger relay chat widget, promotion announcements by email, and full admin operations (orders, payments, deliveries with per-delivery admin status controls, contact inbox).

Built for local development on **Laragon (Windows)** with **PHP 8.4**, MySQL and Node. Everything below assumes that stack.

---

## Quick setup

```bash
# 1. Create the database (Laragon: HeidiSQL / phpMyAdmin, or the MySQL CLI)
#    Name: meal_prep   — leave root's password empty (Laragon default, local only)

# 2. Install dependencies
composer install
npm install

# 3. Environment
copy .env.example .env
php artisan key:generate

# 4. Point .env at MySQL (see .env keys below), then migrate + seed the demo data
php artisan migrate:fresh --seed

# 5. Front-end assets
npm run build

# 6. Run it (two terminals)
php artisan serve          # http://localhost:8000
npm run dev                # Vite dev server (or just use `composer run dev`)
```

`php artisan migrate:fresh --seed` builds a full demo: all three storefronts with copy, menu, orders, subscriptions, testimonials, contact settings, FAQs and three promotions (one running, one scheduled, one ended). **Tests use SQLite in memory — no `meal_prep_test` database is needed.**

## `.env` keys

| Key | Value for this project | Notes |
| --- | --- | --- |
| `DB_CONNECTION` | `mysql` | Tests override to SQLite in memory via `phpunit.xml` |
| `DB_HOST` / `DB_PORT` | `127.0.0.1` / `3306` | Laragon defaults |
| `DB_DATABASE` | `meal_prep` | Create before migrating |
| `DB_USERNAME` / `DB_PASSWORD` | `root` / *(empty)* | **Local only** — see Security notes |
| `SESSION_DRIVER` | `database` | No Redis in this project |
| `SESSION_SECURE_COOKIE` | *(unset)* | Auto-set in production by `config/session.php` (`config('app.env') === 'production'`) |
| `QUEUE_CONNECTION` | `database` | Jobs live in the `jobs` table — no Redis |
| `MAIL_MAILER` | `smtp` (or `log` while developing) | `log` writes emails to `storage/logs/laravel.log` instead of sending |
| `MAIL_SCHEME` | `smtps` | Required for Gmail on port **465** (implicit TLS) |
| `MAIL_HOST` / `MAIL_PORT` | `smtp.gmail.com` / `465` | For a Gmail app password |
| `MAIL_USERNAME` / `MAIL_PASSWORD` | Gmail address / **app password** | Regular Gmail passwords do not work — create an app password |
| `MAIL_FROM_ADDRESS` / `MAIL_FROM_NAME` | the Gmail address / display name | All outgoing mail is sent from here |
| `APP_URL` | `http://localhost:8000` | Must match the served URL — signed links (verification, unsubscribe) are generated from it |
| `FB_PAGE_ID` | the Facebook Page's numeric ID | From the Page's About info or the Messenger token generator |
| `FB_PAGE_ACCESS_TOKEN` | a long-lived Page token | Generated in the Meta app (steps below). Grants `pages_messaging` |
| `FB_APP_SECRET` | the Meta app secret | App Dashboard → App settings → Basic. Used to verify webhook signatures |
| `FB_VERIFY_TOKEN` | any random string you choose | Must match what you type into the Meta webhook settings — not a secret from Meta |
| `CHAT_WIDGET_ENABLED` | `false` locally, `true` when deployed | The chat bubble renders only when enabled — the Messenger relay needs a public HTTPS URL for Meta's webhook (see below) |

## Demo logins (local only)

Password for all demo accounts: **`password`**

| Account | Role | Notes |
| --- | --- | --- |
| `admin@example.com` | Admin | Full admin panel access |
| `maria@example.com` | Customer | Verified, opted in to promotional emails, active subscription and past orders |
| `juan@example.com` | Customer | **Unverified** — can browse, but ordering is server-gated until the email is verified |

All demo emails use `example.com` (which cannot receive mail) and fake phone numbers. The demo seeder refuses to run in production.

## Emails, queue and scheduler

- **Queue:** `QUEUE_CONNECTION=database`. A worker processes queued jobs (e.g. password-reset mail):
  `php artisan queue:work`
- **Scheduler:** Laravel's scheduler must be triggered by the OS:
  - **Laragon:** add `C:\laragon\bin\php\php-8.4.*\php.exe C:\laragon\www\meal-prep\artisan schedule:run` as a Cron job running **every minute** (Laragon → Menu → Tools → Cron).
  - **Linux cron:** `* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1`
- **Promotion campaigns:** the scheduler runs `promotions:send-emails` **every five minutes**. For each promotion that is active, has *Email this promotion* switched on and has **started** (and not yet ended), it emails **verified customers who opted in to marketing** exactly once. Every attempt is recorded in `promotion_email_sends` (sent / failed) and shown as Sent / Failed counts in Admin → Promotions. The command is idempotent — a promotion that already has send rows is never processed again.
- You can also run a campaign manually: `php artisan promotions:send-emails`

> ⚠️ **WARNING — real emails.** `promotions:send-emails` sends **real email** through the configured SMTP. The demo seeder creates no campaign rows, but the seeded running promotion has emailing enabled, so running the command (or leaving the scheduler on) against demo data will attempt to mail the ~11 opted-in `example.com` demo addresses and mark them failed. That is harmless but noisy — set `MAIL_MAILER=log` locally if you want to demo campaigns without real sends. In production keep `MAIL_MAILER=smtp` and let the scheduler handle it.

**Switching campaigns to the queue:** sends are currently synchronous inside the command (fine at storefront scale). To queue them, implement `ShouldQueue` on `App\Mail\PromotionAnnouncementMail` and dispatch from the command — the sent/failed bookkeeping stays the same.

## Server-side rendering (SSR)

```bash
npm run build:ssr         # client bundle + SSR bundle into bootstrap/ssr
node bootstrap/ssr/inertia-server.js   # (set in .env: APP_SSR_ENABLED=true)
```

`php artisan serve` + `npm run dev` work fine without SSR; enable it when you want first-render HTML from Node.

## Photo credits

Dish and promotion images are stored locally under `storage/app/public/` (linked via `php artisan storage:link`). Per-image sources and licenses live in `storage/app/public/dishes/credits.json` (photos from **Wikimedia Commons**, **Unsplash** and **Pexels**, each with author + license in that file). Review it before reusing any image. Do not ship without confirming every license permits commercial use.

## Testing

```bash
php artisan test
```

The suite runs on in-memory SQLite (`phpunit.xml`), so no test database is needed. It covers price calculation, subscription dates and cut-offs, the email-verification gate, admin access, promotion email consent (campaigns never mail unverified or opted-out users), the signed unsubscribe flow, contact form limits and more.

## Security notes

- The **empty root MySQL password is for this machine only** (Laragon's default). Production must use a dedicated database user with a strong password — see the deployment checklist.
- Sessions are database-backed, signed URLs (email verification, unsubscribe) are validated server-side, and all admin routes are guarded by `auth` + `admin` middleware, not just UI.
- Never commit `.env`. It holds the app key, database credentials and the SMTP app password.

## OWASP Top 10 — what this app does

| Risk | Mitigation in this app |
| --- | --- |
| A01 Broken access control | Admin panel behind `auth` + `admin` middleware; order/delivery ownership via `OrderPolicy` (404 for non-owners); verification gate enforced server-side on ordering routes |
| A02 Cryptographic failures | Passwords hashed (`bcrypt`), `password` cast; sessions database-backed; HTTPS enforced in production via `SESSION_SECURE_COOKIE` (auto on `production`) |
| A03 Injection | Eloquent/parameterized queries everywhere; user input validated in form requests; no raw string-built SQL |
| A04 Insecure design | One-time campaign dedupe via unique constraint; signed, expiring unsubscribe links; admins only creatable via artisan command |
| A05 Security misconfiguration | `APP_DEBUG=false` in production checklist; secrets in `.env` only; demo seeder refuses production |
| A06 Vulnerable components | `composer audit` + `npm audit` in the deployment checklist |
| A07 Auth failures | Rate-limited auth routes (Fortify), login throttling, email verification before ordering, optional 2FA support |
| A08 Integrity failures | CSRF protection on all POST/PUT/DELETE; signed URLs for email actions; uploads restricted by mime type and stored with generated names |
| A09 Logging failures | Order status changes logged to `order_status_logs`; failures from email campaigns recorded with reasons; Laravel log channel configured |
| A10 SSRF | No server-side URL fetching from user input |

## Deployment checklist

- [ ] `APP_ENV=production`, `APP_DEBUG=false`, real `APP_KEY`, correct `APP_URL` (HTTPS)
- [ ] **Dedicated database user with a strong password** (never root/empty); database `meal_prep`
- [ ] `SESSION_SECURE_COOKIE` — auto-enabled when `APP_ENV=production`; serve over **HTTPS** and add HSTS at the web server
- [ ] `php artisan storage:link` (public disk for dish/promotion images)
- [ ] `php artisan migrate --force` (never `--seed` in production; the demo seeder refuses anyway)
- [ ] Queue worker running (`php artisan queue:work`, supervised) and the scheduler cron entry (`* * * * * php artisan schedule:run`) — this also drives `promotions:send-emails` every 5 minutes
- [ ] SMTP credentials configured (`MAIL_MAILER=smtp`, Gmail app password or transactional provider)
- [ ] Messenger chat relay: `CHAT_WIDGET_ENABLED=true`, the four `FB_*` keys set, the Meta webhook points at `https://your-domain/api/messenger/webhook` with `messages` + `messaging_postbacks` subscribed, the FAQs/greeting configured in Meta's console (ice breakers + quick replies — step 7 below), and the app submitted for App Review (`pages_messaging`) before going public
- [ ] `npm run build` (and SSR if used) with production `APP_URL`
- [ ] `composer audit` and `npm audit` clean
- [ ] Review `storage/app/public/dishes/credits.json` licenses for commercial use

## Facebook Page & Messenger chat relay

Built (client-approved **Option B — Messenger relay**): the on-site chat widget has **no bot and no FAQ matching**. Every message typed in the widget is stored (`chat_messages`) and, once the visitor's conversation is linked to their Messenger thread, **relayed into the business's real Messenger thread** through the Graph API. The page admin answers in **Meta's inbox** (Meta Business Suite → Inbox), and the webhook writes those replies back into `chat_messages`, where the widget picks them up by polling every 20 seconds. **FAQs are configured in Meta's console** (greeting text, ice breakers, quick replies — step 7 below), not in the app.

Identity and binding:

1. The widget generates a random 16-character **guest token** per browser + storefront (kept in localStorage) and sends it with every request — **no login required**. Conversations bind to the signed-in account when there is one (`chat_conversations.user_id`, unique).
2. While a conversation is unlinked, the widget shows **Continue in Messenger**: `https://m.me/{page_id}?ref={guest_token}`. Opening it makes Meta deliver a `messaging_postbacks` webhook event whose `ref` is the guest token; the app binds Meta's page-scoped ID (PSID) to that conversation (`chat_conversations.psid`, unique — re-binding moves it, the newest link wins).
3. From then on, site messages are relayed into the Messenger thread, and the Page's replies flow back into the widget. Visitors who message the Page directly (without a ref) get an unbound conversation by PSID; the site can still bind it later.
4. History (both directions, oldest first) is shown for the **last 7 days**; a daily `prune-chat-messages` scheduler task deletes older messages and conversations that stayed empty past the window.

The webhook (`routes/api.php` → `/api/messenger/webhook`, no session/CSRF, `X-Hub-Signature-256` verified with `FB_APP_SECRET`) **never auto-replies**. Note Meta's **24-hour messaging window**: relaying a site message only works within 24 hours of the visitor's last message to the Page; outside the window Meta rejects the send, the message stays in the site chat and the widget keeps offering Continue in Messenger.

### Meta app setup (click path)

1. Go to [developers.facebook.com/apps](https://developers.facebook.com/apps) → **Create App** → use case **Other** → app type **Business**.
2. In the app dashboard, add the **Messenger** product.
3. **Messenger → Messenger API settings → Access tokens**: **Connect** the business Facebook Page, then **Generate token** (it auto-requests `pages_messaging`). Copy it — that is `FB_PAGE_ACCESS_TOKEN`.
4. Put the four values in `.env`: `FB_PAGE_ID` (the Page's numeric ID), `FB_PAGE_ACCESS_TOKEN`, `FB_APP_SECRET` (App settings → Basic), and `FB_VERIFY_TOKEN` (any random string you make up).
5. **Messenger → Messenger API settings → Webhooks**: **Callback URL** = `https://your-domain/api/messenger/webhook`, **Verify token** = the same string as `FB_VERIFY_TOKEN` → **Verify and save** (Meta sends a GET handshake the app answers when the tokens match).
6. Still in **Webhooks**, **subscribe to the webhook fields `messages` and `messaging_postbacks`** for the Page. Without these, no events are delivered.
7. In **Messenger → Messenger API settings**, set the Page's **greeting text** and **ice breakers** (the suggested-question buttons shown on first contact) and add quick replies to fit — **these are the FAQs now**: Meta-console settings, not app code. Keep them aligned with what the page admin actually answers in the inbox.
8. Restart the queue worker / web server if config caching is on (`php artisan config:clear`), and test by messaging the Page.

### Development mode, App Review and the 24-hour window

- A new app runs in **Development mode**: only app **admins, developers and testers** (App roles → People) can message the Page through it. Add the client as a tester to try it; for the public, submit **App Review** with the `pages_messaging` permission (the review notes should describe relaying customer questions into the Page inbox) and switch the app **Live**.
- Meta's **24-hour messaging window**: the Page may only message a person within 24 hours of that person's last message. Relaying a fresh site message usually satisfies it; an out-of-window relay is rejected by Meta and the message stays in the site chat. Never use the endpoint for unprompted broadcasts; those need extra permissions and message tags.
- **Every question lands in Meta's inbox** — there is no bot to fall back on. **Respond manually in the Page's Messenger inbox** (Meta Business Suite → Inbox). A real person replies within business hours (Monday to Saturday).
- The Graph API version is pinned in `app/Services/MessengerService.php` (`v21.0`); check [Meta's current Messenger Platform documentation](https://developers.facebook.com/documentation/business-messaging/messenger-platform) before bumping it — endpoints and permissions change.

---

*Placeholder legal pages (`/terms`, `/privacy`) are marked for legal review. Sample testimonials and demo data are labeled as samples — never present them as real.*
