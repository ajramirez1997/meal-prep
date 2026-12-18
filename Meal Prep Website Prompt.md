# Build Prompt: Meal Prep Ordering Platform (3 Storefronts, 1 Backend)

## Your role

You are a senior Laravel and React developer and UI designer. Build on the **Laravel React starter kit already installed in this project**. Before writing code, inspect `composer.json`, `package.json`, the auth setup and the folder structure. Follow the versions and conventions you find (the kit normally uses Inertia, React, TypeScript, Tailwind, shadcn/ui and Fortify). Do not reinstall or replace the kit.

## Goal

A meal prep ordering website shown as **3 visually different storefronts** that share **one database, one backend and one admin panel**. The client will compare them and pick a favorite.

| Site                | Demo path | Ordering style                                | Look                      |
| ------------------- | --------- | --------------------------------------------- | ------------------------- |
| A: "Onyx Table"     | `/onyx`   | Food menu: customer picks dishes              | Black and blue, premium   |
| B: "Leaf & Measure" | `/leaf`   | Calorie plan: customer picks a calorie target | Green, fresh, healthy     |
| C: "Sunny Crate"    | `/sunny`  | Hybrid: pick dishes or follow a calorie plan  | Yellow and orange, fruity |

Brand names are placeholders. Keep name, colors, fonts, logo and copy in one config per site so they are easy to change, and allow each site to move to its own domain later. Orders record which site they came from. Accounts work across all three.

Assume the business is in the Philippines: PHP (₱), Asia/Manila timezone, courier delivery such as Lalamove.

## Local environment

- **No Docker and no Laravel Sail.** Run directly on my machine with PHP, Composer, Node and my own MySQL.
- MySQL is already running on `localhost:3306`, user `root`, no password. In `.env`:

```
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=meal_prep
DB_USERNAME=root
DB_PASSWORD=
```

- Create the `meal_prep` database if it does not exist. If it already has tables, ask me before touching them. Run `migrate:fresh` only against this project's database, and use a separate `meal_prep_test` database for tests.
- Use the `database` driver for queues, cache and sessions (no Redis). Use the `log` mail driver locally.
- The empty root password is for my computer only. The README and deployment checklist must require a dedicated database user with a strong password in production.

## Mobile first (top priority)

Assume almost all customers use a phone. **Design and build every customer page for a 360 to 430px screen first**, then expand to tablet and desktop. Where a desktop reference and the phone experience conflict, the phone wins.

- **Navigation:** compact header with a menu button, and a sticky bottom bar with Home, Menu/Plan, Order Now and Contact Us. Admins find the Admin link in the menu.
- **Touch:** targets at least 44x44px, main actions within thumb reach, nothing that depends on hover, swipe for carousels and day tabs.
- **Layout:** one column, body text at least 16px, no horizontal page scroll. Menu filters open in a bottom sheet. Grid view shows 2 cards per row and stays readable.
- **Ordering:** one step per screen, a sticky total and Next button, days as swipeable tabs, dishes picked from a bottom sheet, "copy to all days" always visible.
- **Forms:** correct keyboards for phone and email, address autofill, errors shown beside the field, payment proof uploaded from the camera or gallery.
- **Chat bubble:** never covers the bottom bar, prices or buttons.
- **Facebook and Messenger in-app browsers:** many visitors will arrive this way, so login, ordering and upload must work there.
- **Speed on mobile data:** small responsive images, lazy loading, little JavaScript on first load. Test on a throttled connection.
- **Emails** (verification, promotions) must read well on a phone.
- **Admin:** usable on a phone too, with tables turning into cards, especially today's deliveries and confirming payments.

Show me phone screenshots first at each design review.

## How to work

1. **Phase 0:** Inspect the project. Give me a short plan, the database schema, your assumptions and questions. **Stop and wait for my approval.**
2. **Phase 1:** Database, seeders, roles, auth.
3. **Phase 2:** The three Home pages. **Stop so I can review the designs.**
4. **Phase 3:** Menu/Plan, ordering flow, Contact Us, chatbot.
5. **Phase 4:** Admin panel.
6. **Phase 5:** Emails, security hardening, SEO, tests, README.

After each phase, tell me what works, what does not yet, and how to check it. Never report something as working unless you ran it.

## Shared public features (required on all 3 sites)

### Navigation

- Home
- Menu (site A), Plans (site B), Menu & Plans (site C)
- Contact Us
- Admin (shown only to admins)
- A primary **Order Now** button in place of "Login / Sign up". Guests who click it go to the login and sign-up page, then return to ordering. Signed-in users get an account menu (My Orders, Profile, Log out).

### Promotions

- The active promotion must be visible on first load: a top announcement bar **and** a promo block in the hero.
- Content and dates come from the admin. Hide both cleanly when nothing is active.

### Home page, in this order

1. **Hero banner (layout: Ref 3; per-dish changes: Ref 1).** Left: introduction, then the promotion below it. Center: the selected dish on a large plate. Right: the 4 best sellers as selectable cards. Bottom: Order Now button, never overlapping the food. Choosing a card changes the dish, name, price, calories and background accent with a smooth transition. It may advance slowly by itself, pausing on hover, focus or reduced motion. No search bar. Mobile layout as described in Ref 3.
2. **How ordering works:** choose food or plan → fill in your details → confirm and pay → we deliver. Include delivery method, cut-off time and delivery window.
3. **Popular dishes carousel:** top 10 by total quantity ordered in paid orders, with image, price, calories, protein and short description. Show 4 at a time on desktop, 2 on tablet, 1 on mobile. It moves slowly and only while the section is on screen and the tab is active. Arrows and swipe work. Pause on hover or focus, and do not auto-move if the visitor prefers reduced motion.
4. **Testimonials.** Seed clearly labeled sample testimonials. Never present invented reviews as real.
5. **One signature section per site** (see Design direction).

Before there are real orders, let the admin mark dishes as featured to fill the best seller and popular slots.

### Menu / Plans page

- All active dishes, with search and filters: category, meal (lunch or dinner), calorie range, protein range, diet tags, allergens to exclude, price.
- Sort by popularity, price, calories, protein.
- Grid and list toggle, **grid by default**, choice remembered.
- Each dish has a detail view: description, ingredients, serving size, calories, protein, carbs, fat, fiber, allergens, price.

### Contact Us

Address, map, phone, email, opening hours, social links and delivery areas, all editable in admin. Include a contact form with validation, spam protection and rate limiting.

## Ordering flow (the most important part)

A step-by-step form with a progress bar and a live price summary:

1. **Order type:** Single order or Subscription.
2. **If subscription:** number of days (admin-defined options, e.g. 5, 7, 14, 30) and start date.
3. **Meals:** Lunch, Dinner or Both. For a single order, also pick the delivery date.
4. **Food selection for every day and every meal slot**, shown as a calendar or day tabs. Include "copy this day to all days", "repeat week" and "auto-fill for me" so long plans are not tedious.
5. **Details:** name, phone, address, landmark, delivery time window, notes, allergies.
6. **Review and confirm:** full day-by-day summary, delivery fee, discount, total.
7. **Payment:** Cash on Delivery, or GCash/bank transfer with proof-of-payment upload. Structure it so an online gateway can be added later.

Site differences in step 4:

- **A (menu):** choose dishes directly.
- **B (calories):** choose a daily calorie target covering the selected meals (e.g. 400/500/700 kcal for one meal, 800/1000/1400 for both; admin-editable). The system suggests dishes for each slot; the customer can swap for dishes within about 10% of the target. Show daily calorie and protein totals. Do not present these as medical advice.
- **C (hybrid):** the customer chooses "Pick my own" or "Plan by calories", and can switch without losing the other details.

Rules:

- Cut-off time (default 5 PM): orders after it cannot start the next day.
- Admin can set closed weekdays and holidays; subscriptions skip them.
- The server calculates all prices, discounts and dates. Never trust values sent by the browser.
- Store dish names, prices and nutrition as they were when ordered, so later menu edits do not change old orders.
- Keep form progress if the visitor refreshes or has to log in.
- Customers can view their orders and upcoming deliveries in My Orders.

Suggested data model: `users`, `dishes`, `categories`, `orders`, `deliveries` (one per date and meal slot, with its own status), `delivery_items`, `payments`, `promotions`, `settings`, `faqs`, `testimonials`, `contact_messages`.

## Login and sign-up

- Separate pages, simple, styled to match the site the visitor came from.
- Login, sign-up, forgot and reset password, password confirmation field, email verification.
- Unverified users **can browse everything**, and see a top alert saying their email needs verification, with a resend button.
- Clicking Order Now while unverified shows a "Verify your email before ordering" page. Enforce this on the server for all ordering routes, not only in the interface.
- Sign-up checkboxes: **Terms and Conditions (required)** and **promotional emails (optional, unchecked by default)**. Record the date of consent.
- Add Terms and Privacy Policy pages with placeholder text marked for legal review (consider the Data Privacy Act of 2012).
- Sign-up can never create an admin. Create admins with an artisan command.

## Chatbot and Facebook Page

Meta has retired the old embedded Messenger Chat Plugin, so do not use it. Build:

1. **An on-site chat widget** on all 3 sites, matching each theme, with a greeting, suggested questions (menu, pricing, delivery areas, how subscriptions work, order cut-off), automatic answers and a "Chat with us on Messenger" `m.me` link for a human.
2. **A Messenger Platform webhook** for the Facebook Page with greeting, ice breakers, quick replies and the same automatic answers. Verify the request signature and respect Meta's messaging-window policy.

Both read from one FAQ list editable in admin. Keep Page tokens in `.env`. Check Meta's current documentation before implementing, and write the setup and app review steps in the README.

## Design references (follow these)

**Do not open or read image files or screenshots.** The written specs below replace them. Source links are for my own reference. Recreate layout and style with our own content; do not copy their text, logos or photos.

### Ref 1: changing hero behavior (colors change per dish)

[Figma](https://www.figma.com/design/HIufww264sGoSWrtSQNHSH/Animated-Website-Landing-Page-Design--Community-). Desktop frames are 1920x1080.

- **Top bar:** bold uppercase brand name at left; white text links with wide gaps at right; an outlined pill button at far right (ours is Order Now).
- **Background:** one flat saturated color with two very large circles in a second shade of it, one cut off at the top left and one at the bottom right behind the dish.
- **Left side:** large uppercase slab-serif heading (Sanchez, 96px), a short paragraph under it (Inter, 20px, white), then a row of 4 circular dish thumbnails with a short white underline below the active one.
- **Right side:** one large top-down plate, round, about a third of the screen width, centered vertically.
- **Per dish, the colors change** (background / circles): waffles `#880808` / `#A52A2A`; French toast `#0A4669` / `#0A3659`; pancakes `#953553` / `#A95C68`; crepes `#006666` / `#003333`. The big dish and underline change with it; the text stays in place.
- **Remove:** the search pill and the frosted bottom strip numbered 01 to 06.
- **Ours:** take only the changing behavior from this reference; the layout comes from Ref 3. On each change, cross-fade the background and rotate the new plate in (about 500 ms).

### Ref 2: simplicity and mobile

[Figma](https://www.figma.com/design/EbDoWwp5dCKvJp7daHVFtM/FOOD-WEBSITE-UI---BURGER-WEBSITE--Community-). Do not copy its menu page.

- **Colors:** deep green `#12372A`, cream `#FBFADA`, sage `#ADBC9F`.
- **Type:** script display (Sansita Swashed) with small, widely spaced uppercase lines above and below (Lexend Zetta).
- **Desktop:** very few elements and lots of empty space. Brand top left, links centered. Headline stack centered in the left half. A very large cut-out dish on the right with a soft oval shadow under it. Four rounded square thumbnails (120px, 20px radius) below the headline, and three small dots at bottom center.
- **Mobile (360x800):** everything centered in one column: headline stack in the upper third, large dish in the middle, dish name and price below it, dots near the bottom. Nothing else competes with the food.

### Ref 3: "Food Zone" hero (the main banner layout, my favorite)

[Image](https://s3-figma-hubfile-images-production-cdn-cgi.figma.com/cdn-cgi/image/format=auto,quality=85/hub/file/carousel/img/5971321016d88c0452892178a240c4874aeee8cd). Use this layout for the hero on all three sites, each in its own palette and fonts.

- **Canvas:** 16:9 desktop, very light grey background (about `#EEEEEE`), lots of empty space, one accent color (orange, about `#FF8026`).
- **Header:** small icon and wordmark at top left; spaced text links at right, active one bold; bag icon with a count badge. Our links stay as listed under Navigation.
- **Left:** huge two-line heading in a heavy high-contrast serif (looks like Playfair Display Black), near black. Below it a short thin line followed by two lines of small grey uppercase text.
- **Center:** one very large white plate seen from above, soft shadow, with the dish in the middle. It is the focus.
- **Right:** 4 stacked dish cards that bleed off the right edge, rounded only on their left side (full pill curve). Each has a round dish thumbnail, bold uppercase name and two lines of description. The selected card is filled with the accent color, sits a little further left and has white text; the others are white.
- **Button:** wide accent-colored pill under the plate reading price, short divider line, "ORDER NOW".
- **Change from the original:** the button must **not overlap the plate**. Make the plate about 10% smaller and leave at least 24px between plate and button.
- **Ours:** the 4 cards are the 4 best sellers. The promotion sits below the intro text on the left.

**Mobile (390px wide), top to bottom:** promotion bar; header (logo, menu icon, Order Now); heading on one or two lines; plate at about 70% of screen width; dish name, price, calories and protein; 4 round thumbnails in one row (selected has an accent ring); full-width Order Now pill; promotion card. No side cards, nothing overlaps the food, and the button is visible on a 390x844 screen without scrolling.

### Ref 4: section format (below the hero)

[Figma](https://www.figma.com/design/8ngKVsxFnRzhEck2oUjIpy/Restaurant-Food-Landing-page%F0%9F%98%8B--Community-). Desktop is 1440px wide with about 1300px of content. Use each site's own colors and fonts, keeping this style.

- **Look:** warm white background with soft peach-cream gradients, white cards with soft shadows and rounded corners (about 12 to 16px), pill buttons, rounded sans-serif (looks like Nunito). Original accents are a red and a golden orange.
- **Details:** centered bold headings, one word in a tilted colored pill, small floating info chips (delivery time, location, rating) with icons, a friendly illustrated icon on each step card, star ratings and a small "Buy Now" pill on dish cards, person cut-outs standing on a solid rounded color block (chef, happy customer). Use our own photos and icons.

1. **Hero structure:** two columns. Left: big multi-line headline with one word highlighted in a shape, paragraph, button. Right: large dish with small floating info cards, including a reviewer card (avatar, name, rating, likes). Our hero uses Ref 3 instead.
2. **How it works:** 4 equal cards in one row (about 307x330, 24px gaps). Use for our ordering steps.
3. **Why choose us:** large image on the left, 3 stacked feature rows on the right. Use for each site's signature section.
4. **Best sellers:** centered heading and one-line subtitle, then large dish cards (about 417x486, 3 across, 25px gaps). Use this card style, but keep our 10-item carousel with 4 visible.
5. **Testimonial:** heading, quote, author with avatar and slider dots on the left; large photo on the right.
6. **Footer:** newsletter bar, divider, link columns, divider, then logo, small links and copyright.

Extra inspiration (lower priority than my four):

| For   | Reference                                                                                     | Borrow                                                     |
| ----- | --------------------------------------------------------------------------------------------- | ---------------------------------------------------------- |
| Hero  | [Food Delivery Hero template](https://www.sliderrevolution.com/templates/food-delivery-hero/) | Background color changing with the slide                   |
| Onyx  | [CookUnity](https://www.cookunity.com)                                                        | Dark navy hero and carousels                               |
| Onyx  | [ICON Meals](https://iconmeals.com)                                                           | Dark and light contrast, promo banners                     |
| Leaf  | [Methodology](https://gomethodology.com)                                                      | Minimal green and cream layout                             |
| Leaf  | [beWellfed preview](https://bewellfed-wbs.framer.website/)                                    | Meal plan and pricing presentation                         |
| Sunny | [212 Meals](https://212meals.com)                                                             | Meal builder and product carousel (for layout, not colors) |

Borrow layout and interaction ideas only. Do not copy their logos, photos, text or artwork.

How to apply them:

- All three sites use the Ref 3 hero layout with Ref 1's per-dish changes, each with its own palette (from Design direction), background shapes, card style and transition. The ref 1 and ref 2 colors and fonts describe the originals; the Design direction wins.
- Keep it as simple and clean as ref 2, especially on mobile.
- Where a reference conflicts with the requirements in this document, the requirements win. Tell me about the conflict.

## Design direction

The three sites must differ in **layout, typography, components and motion**, not only color.

**A. Onyx Table (premium):** near-black `#0A0D14`, royal blue `#2F6BFF`, off-white text. Elegant serif headings. Editorial layout, large food photography, best sellers in an asymmetric bento grid, subtle glow and slow fades. Signature section: "Chef's Weekly Selection" with an order cut-off countdown.

**B. Leaf & Measure (healthy):** deep green `#1F5C3A`, leaf `#6BAA4F`, cream `#F7F5EC`. Friendly rounded sans-serif. Airy light layout, organic shapes, ingredient close-ups, nutrition rings and macro bars. Signature section: a calorie target helper that leads into a plan.

**C. Sunny Crate (fruity):** yellow `#FFC531`, orange `#FF7A1A`, dark brown text `#3A2410`. Bold playful headings. Color-block layout, circular fruit-slice shapes, sticker-style promo badges, gentle bounce on hover. Signature section: "Build Your Box", a visual tray of lunch and dinner slots.

For all sites and the admin:

- Rounded corners everywhere, no hard edges.
- Consistent 8px spacing scale, aligned grids, matching card heights.
- Smooth, restrained transitions.
- Mobile first, checked at 360, 390, 430, 768, 1024 and 1440 px with no horizontal scroll.
- Accessible contrast, keyboard navigation, visible focus states.
- Loading, empty, error and success states.
- Real-looking food photos (see Demo data), never empty grey boxes.

## Admin panel

A separate, calm and premium dashboard layout: simple, elegant, easy to navigate, rounded, carefully spaced. Admin-only, enforced on the server.

Navigation: **Dashboard, Menu List, Order List, Promotions, Contact Us**.

### Dashboard (required)

- Cards: **Ongoing orders** (paid, still being delivered); **Unclosed orders** (anything not completed or cancelled); **Orders to deliver today** (split by lunch and dinner); **Subscriptions ending soon** (3 or fewer delivery days left, configurable).
- **Revenue chart** with This month, Last 3 months, Last 6 months, This year. Count confirmed payments only.
- **Orders by dish:** breakdown showing the most popular items.
- **Current subscription picks:** dishes most chosen in active subscriptions' upcoming deliveries.
- Every card links to the matching filtered list.
- **Propose any other widget to me first. Do not build it without approval.** Ideas to offer: kitchen prep list for tomorrow, unpaid orders needing follow-up, new vs returning customers, revenue by storefront.

### Menu List

Create, read, update, delete, with image upload, all nutrition fields, allergens, tags, price, lunch/dinner availability, featured flag and active/inactive state. Only active dishes appear publicly. Dishes with order history are archived, not permanently deleted. Warn if deactivating a dish that is in upcoming deliveries, and let the admin choose a replacement.

### Order List

- Statuses: **Unpaid, Ongoing, Completed, Cancelled**.
- Confirming payment moves Unpaid to Ongoing. All deliveries done moves it to Completed. Log every status change.
- Each row shows customer, storefront, **Single or Subscription**, number of days, start and end date, meals (Lunch/Dinner/Both), progress (e.g. "Day 3 of 7"), total and status.
- Expanding a row shows a day-by-day table of dishes per meal and each delivery's status.
- Filters, search, "Today's deliveries" view, printable kitchen and delivery sheets, CSV export (protected against formula injection).
- Courier booking is manual for now, with a field for the tracking link.

### Promotions

- Title, description, banner, discount (optional), start and end date and time, storefronts, active state.
- "Email this promotion" option: queued, sent once when the promotion starts, **only to verified users who opted in**, with a working unsubscribe link.
- Preview, send test email, and show sent and failed counts.

### Contact Us

Form for phone, email, address, map, hours, social links and delivery areas, per storefront. Include an inbox for contact form messages and a tab to edit chatbot questions and answers.

## Security

- Form request validation on every input; policies so customers can see only their own orders.
- CSRF protection, output escaping, parameterized queries, mass-assignment protection.
- Rate limiting on login, sign-up, password reset, contact form, chat and webhook.
- Security headers (CSP, HSTS, X-Content-Type-Options, frame protection, Referrer-Policy), secure cookies.
- Uploads: restrict type and size, rename files, store payment proofs privately.
- Secrets only in `.env`; production runs with debug off.
- Run `composer audit` and `npm audit`, fix findings, and report anything left. Include a checklist mapped to the OWASP Top 10.

## SEO and performance

- Server-side rendering for public pages (Inertia SSR).
- Unique titles, meta descriptions, canonical URLs, Open Graph tags per page and site.
- JSON-LD for the business and menu items, using only real data.
- `sitemap.xml`, `robots.txt`, readable URLs, semantic headings, alt text.
- `noindex` on admin, account, auth and checkout pages.
- Optimized responsive images, lazy loading, code splitting. Target Lighthouse **mobile** scores of 90+ and report actual scores.
- Three demos with the same menu would compete as duplicate content: keep all `noindex` until one is chosen or each has its own domain and copy.

## Deliverables

- Working code, migrations, and the demo seeder described under Demo data.
- Tests for: price calculation, subscription dates and cut-off, verification gate, admin access, promotion email consent, webhook signature.
- README: setup, `.env` keys, queue and scheduler, SSR, demo logins for local use only, Facebook setup, deployment checklist.

## Demo data (required: no page may look empty)

This will be presented to a client, so all three sites and the admin must look like a running business right after `php artisan migrate:fresh --seed`. Build the seeder in Phase 1 and extend it as features are added.

**Content**

- At least 30 dishes across breakfast-style, chicken, beef, pork, seafood, vegetarian and snacks or drinks, with Filipino and international dishes. Each has a realistic name, description, ingredients, serving size, peso price, calories, protein, carbs, fat, fiber, allergens, tags, lunch/dinner availability and active state (a few inactive). Keep calories consistent with the macros.
- Calorie tiers with enough dishes in each to fill a 30-day plan without constant repeats.
- 4 best sellers and at least 10 popular dishes, driven by the seeded orders.
- One active promotion, one scheduled and one expired.
- 8 testimonials with a small "Sample" label.
- Contact details, opening hours, delivery areas and fees, chatbot questions and answers, Terms and Privacy text, and all section copy for each site. No lorem ipsum.

**Activity (dates relative to the day the seeder runs)**

- About 40 customers: verified and unverified, opted in and not.
- About 250 orders over the past 12 months across all 3 sites, mixing single and subscription and every status, so every revenue chart range has a believable shape.
- Several deliveries due today for both lunch and dinner, some ongoing subscriptions, some ending within 3 days, a few unpaid orders and a few contact messages.
- Order totals, deliveries, statuses and dashboard numbers must agree with each other.

**Photos**

- Every dish has a photo that matches its name. For the hero, use top-down round plate shots with transparent backgrounds.
- Use only images licensed for this use, stored locally with a credits file. Do not use photos from the design references. If you cannot get or verify suitable images, give me a list of the file names and sizes needed and I will supply them. Do not open image files yourself.

**Demo accounts and safety**

- One admin, one verified customer with an active subscription and past orders, one unverified customer. List the logins in the README.
- Use `example.com` emails and fake phone numbers. Send no real emails or Messenger messages from demo data.
- The demo seeder must refuse to run in production.

## Ask me before building

Anything not listed here. Suggestions I may want: pause or skip a delivery day, promo codes, delivery zones with different fees, reorder last plan, SMS updates, admin screen for testimonials.
