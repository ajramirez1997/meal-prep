<?php

use App\Http\Controllers\Admin\AdminMenuController;
use App\Http\Controllers\Admin\AdminOrderController;
use App\Http\Controllers\Admin\AdminOrderCreateController;
use App\Http\Controllers\Admin\ContactSettingsController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\PromotionController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\MessengerWebhookController;
use App\Http\Controllers\MyOrdersController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SiteHomeController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\SiteMenuController;
use App\Http\Controllers\UnsubscribeController;
use App\Support\Site;
use Illuminate\Support\Facades\Route;

// Temporary launcher page listing the demo storefronts (replaced in Phase 2).
Route::inertia('/', 'welcome', [
    'sites' => array_map(fn (Site $site) => $site->toArray(), Site::all()),
])->name('home');

// Placeholder legal pages (shared across storefronts until per-site copy lands).
Route::inertia('/terms', 'terms')->name('terms');
Route::inertia('/privacy', 'privacy')->name('privacy');

// Unsubscribe (Phase 5): the signed link at the bottom of every promotion
// announcement email. Deliberately NO auth — the reader opens it from an
// email client, usually logged out. The signature IS the authorization
// (30-day lifetime at generation time); one controller renders both the
// confirmed and the "link expired" state on the same page.
Route::get('/unsubscribe/{user}', [UnsubscribeController::class, 'show'])
    ->name('unsubscribe')
    ->whereNumber('user');

// One route group per storefront: /onyx, /leaf, /sunny. The "site" middleware
// resolves the site from the bound prefix and stores it via Site::setCurrent().
// Pages under pages/site/* are shared across all storefronts and vary through
// the "site" shared prop.
foreach (Site::all() as $site) {
    Route::prefix($site->path())
        ->middleware('site:'.$site->path())
        ->group(function (): void {
            // One controller serves all storefronts; it reads Site::current().
            Route::get('/', SiteHomeController::class);
            Route::inertia('/menu-plans', 'site/menu-plans');
            // Contact page + form. The POST is rate limited per IP by the
            // named "contact-form" limiter registered in AppServiceProvider.
            Route::get('/contact', [ContactController::class, 'show']);
            Route::post('/contact', [ContactController::class, 'store'])
                ->middleware('throttle:contact-form');
        });
}

// Menu/Plans pages (Phase 3): the shared dish catalog and per-dish detail
// views, one self-contained block per storefront. Registered AFTER the
// storefront loop above on purpose: Laravel stores routes by method + URI,
// so the last registration of /menu-plans wins over the placeholder inertia
// route in the loop above.
foreach (Site::all() as $menuSite) {
    Route::prefix($menuSite->path())
        ->middleware('site:'.$menuSite->path())
        ->group(function (): void {
            Route::get('/menu-plans', [SiteMenuController::class, 'index']);
            // Lightweight JSON count for the filter panel's live result count.
            Route::get('/menu-plans/count', [SiteMenuController::class, 'count']);
            Route::get('/dishes/{slug}', [SiteMenuController::class, 'show']);
        });
}

// Ordering flow (Phase 3): the step-by-step checkout, one self-contained
// block per storefront. Ordering is server-enforced verified-only: guests
// are sent to login by the Order Now links, and the "verified" middleware
// bounces unverified users to the verification notice before any
// controller code runs. The preview endpoint returns the live
// PriceBreakdown + delivery schedule JSON for the wizard's summary.
foreach (Site::all() as $orderSite) {
    Route::prefix($orderSite->path())
        ->middleware('site:'.$orderSite->path())
        ->group(function (): void {
            Route::middleware(['auth', 'verified'])->group(function (): void {
                Route::get('/order', [OrderController::class, 'create']);
                Route::post('/order/preview', [OrderController::class, 'preview'])
                    ->middleware('throttle:30,1');
                Route::post('/order', [OrderController::class, 'store'])
                    ->middleware('throttle:10,1');
                Route::get('/order/success/{orderNumber}', [OrderController::class, 'success'])
                    ->where('orderNumber', '[A-Za-z0-9\-]+');
            });
        });
}

// Chat relay (Option B): every widget message is stored and relayed into
// the business's Messenger thread; the page admin answers in Meta's inbox
// and the webhook writes replies back. One self-contained block per
// storefront, both endpoints PUBLIC — guests chat via their guest token
// (the m.me ?ref=), signed-in users are resolved by their account and may
// omit the token. The POST is throttled inline (30 requests per minute per
// IP) like the ordering preview endpoint. There are no FAQ endpoints:
// FAQs are configured in Meta's console, not in the app.
foreach (Site::all() as $chatSite) {
    Route::prefix($chatSite->path())
        ->middleware('site:'.$chatSite->path())
        ->group(function (): void {
            Route::get('/chat/messages', [ChatController::class, 'index']);
            Route::post('/chat/messages', [ChatController::class, 'store'])
                ->middleware('throttle:30,1');
        });
}

// My Orders (Phase 3): the customer's order history, delivery tracking and
// the skip-a-delivery feature, one self-contained block per storefront.
// Viewing orders is auth-only and deliberately NOT verified-gated: unverified
// customers may still look at their past orders and deliveries; only the
// ordering flow itself is gated. Ownership is enforced in the controller via
// App\Policies\OrderPolicy, with 404s for non-owners.
foreach (Site::all() as $myOrdersSite) {
    Route::prefix($myOrdersSite->path())
        ->middleware('site:'.$myOrdersSite->path())
        ->group(function (): void {
            Route::middleware(['auth'])->group(function (): void {
                Route::get('/orders', [MyOrdersController::class, 'index']);
                Route::get('/orders/{orderNumber}', [MyOrdersController::class, 'show'])
                    ->where('orderNumber', '[A-Za-z0-9\-]+');
                Route::post('/orders/{orderNumber}/deliveries/{delivery}/skip', [MyOrdersController::class, 'skipDelivery'])
                    ->where('orderNumber', '[A-Za-z0-9\-]+');
                // Spend a meal credit earned by a skip: put that delivery
                // back on the plan on a chosen future day and slot, guarded
                // by the same controller checks as the skip route above.
                Route::post('/orders/{orderNumber}/deliveries/{delivery}/credit', [MyOrdersController::class, 'useCredit'])
                    ->where('orderNumber', '[A-Za-z0-9\-]+');
                // Delivery edits: change the dish, move the date or restore
                // a skipped slot, guarded by the same controller checks as
                // the skip route directly above (owner-only via the policy,
                // status-checked in the controller, nothing else touched).
                Route::post('/orders/{orderNumber}/deliveries/{delivery}/dish', [MyOrdersController::class, 'changeDish'])
                    ->where('orderNumber', '[A-Za-z0-9\-]+');
                Route::post('/orders/{orderNumber}/deliveries/{delivery}/date', [MyOrdersController::class, 'reschedule'])
                    ->where('orderNumber', '[A-Za-z0-9\-]+');
                Route::post('/orders/{orderNumber}/deliveries/{delivery}/restore', [MyOrdersController::class, 'restore'])
                    ->where('orderNumber', '[A-Za-z0-9\-]+');
            });
        });
}

// Storefront profile: the customer's name, phone and delivery address plus
// the password change, one self-contained block per storefront. Auth-only
// and deliberately NOT verified-gated, like My Orders: every signed-in user
// manages their profile here, since /settings/* is reserved for the admin
// shell. The shared page lives at pages/site/profile.
foreach (Site::all() as $profileSite) {
    Route::prefix($profileSite->path())
        ->middleware('site:'.$profileSite->path())
        ->group(function (): void {
            Route::middleware(['auth'])->group(function (): void {
                Route::get('/profile', [ProfileController::class, 'edit']);
                Route::post('/profile', [ProfileController::class, 'update']);
                Route::put('/profile/password', [ProfileController::class, 'updatePassword']);
            });
        });
}

// Admin panel (Phase 4): a server-enforced admin-only area. Guests are sent
// to login by "auth"; any signed-in non-admin is aborted with 403 by the
// "admin" middleware alias. One self-contained block: the dashboard lives
// here, and Menu List / Order List / Promotions / Contact Us land in their
// own blocks as they are built.
Route::prefix('admin')->middleware(['auth', 'admin'])->group(function (): void {
    Route::get('/', [DashboardController::class, 'index']);
});

// Admin Menu List (Phase 4): full dish CRUD with image upload, the archive
// rule (dishes with order history are archived, never hard-deleted) and the
// deactivation/replacement flow for dishes in upcoming deliveries. A
// self-contained block next to the dashboard block above; "/menu/create" is
// registered before "/menu/{dish}/edit" so the literal route wins.
Route::prefix('admin')->middleware(['auth', 'admin'])->name('admin.menu.')->group(function (): void {
    Route::get('/menu', [AdminMenuController::class, 'index'])->name('index');
    Route::get('/menu/create', [AdminMenuController::class, 'create'])->name('create');
    Route::post('/menu', [AdminMenuController::class, 'store'])->name('store');
    Route::get('/menu/{dish}/edit', [AdminMenuController::class, 'edit'])->name('edit');
    Route::get('/menu/{dish}/deactivate-check', [AdminMenuController::class, 'deactivateCheck'])->name('deactivate-check');
    Route::put('/menu/{dish}', [AdminMenuController::class, 'update'])->name('update');
    Route::delete('/menu/{dish}', [AdminMenuController::class, 'destroy'])->name('destroy');
});

// Admin Order List (Phase 4): the operations screen for every order across
// the three storefronts. Server-enforced status transitions (confirm
// payment → ongoing, all deliveries finished → completed, cancel from
// unpaid/ongoing), per-delivery delivery-status controls (delivery
// changes are logged via order_status_logs with "delivery:"-prefixed
// statuses), every order change logged via order_status_logs, filters +
// search + "Today's deliveries", printable kitchen and delivery sheets, a
// formula-injection-safe CSV export and manual courier tracking links.
// A self-contained block next to the dashboard block above; the literal
// routes (export, sheets) are registered BEFORE "/orders/{order}", and
// {order}/{delivery} are numeric-only so they can never shadow them.
Route::prefix('admin')->middleware(['auth', 'admin'])->name('admin.orders.')->group(function (): void {
    Route::get('/orders', [AdminOrderController::class, 'index'])->name('index');
    Route::get('/orders/export', [AdminOrderController::class, 'export'])->name('export');
    Route::get('/orders/kitchen-sheet', [AdminOrderController::class, 'kitchenSheet'])->name('kitchen-sheet');
    Route::get('/orders/delivery-sheet', [AdminOrderController::class, 'deliverySheet'])->name('delivery-sheet');
    Route::get('/orders/{order}', [AdminOrderController::class, 'show'])->name('show')->whereNumber('order');
    Route::post('/orders/{order}/confirm-payment', [AdminOrderController::class, 'confirmPayment'])->name('confirm-payment')->whereNumber('order');
    Route::post('/orders/{order}/complete', [AdminOrderController::class, 'complete'])->name('complete')->whereNumber('order');
    Route::post('/orders/{order}/cancel', [AdminOrderController::class, 'cancel'])->name('cancel')->whereNumber('order');
    Route::post('/orders/{order}/deliveries/{delivery}/tracking', [AdminOrderController::class, 'saveTracking'])->name('tracking')->whereNumber(['order', 'delivery']);
    Route::post('/orders/{order}/deliveries/{delivery}/status', [AdminOrderController::class, 'setDeliveryStatus'])->name('deliveries.status')->whereNumber(['order', 'delivery']);
});

// Admin Customers (Phase 6): the customer list with search, the
// all/blocked/active filter, per-row block/unblock (an account switch —
// blocked customers keep every order) and create/edit CRUD for walk-in
// and messenger customers. A self-contained block next to the ones above;
// "/customers/create" is registered before "/customers/{user}/edit" so
// the literal route wins.
Route::prefix('admin')->middleware(['auth', 'admin'])->name('admin.customers.')->group(function (): void {
    Route::get('/customers', [CustomerController::class, 'index'])->name('index');
    Route::get('/customers/create', [CustomerController::class, 'create'])->name('create');
    Route::post('/customers', [CustomerController::class, 'store'])->name('store');
    Route::get('/customers/{user}/edit', [CustomerController::class, 'edit'])->name('edit')->whereNumber('user');
    Route::put('/customers/{user}', [CustomerController::class, 'update'])->name('update')->whereNumber('user');
    Route::post('/customers/{user}/toggle-block', [CustomerController::class, 'toggleBlock'])->name('toggle-block')->whereNumber('user');
});

// Admin order creation on behalf of a customer (walk-in / messenger /
// phone orders): the same PriceCalculator + DeliverySchedule + snapshot
// write path as the storefront checkout, with the storefront, customer
// and walk-in payment chosen in the form. "/orders/create" is registered
// BEFORE "/orders/{order}" (which is numeric-only anyway) and the POST
// "/orders" is free — the list index is a GET.
Route::prefix('admin')->middleware(['auth', 'admin'])->name('admin.order-create.')->group(function (): void {
    Route::get('/orders/create', [AdminOrderCreateController::class, 'create'])->name('create');
    Route::post('/orders/preview', [AdminOrderCreateController::class, 'preview'])->name('preview')->middleware('throttle:30,1');
    Route::post('/orders', [AdminOrderCreateController::class, 'store'])->name('store')->middleware('throttle:10,1');
});

// Admin Promotions (Phase 4): CRUD for the storefront announcement bars and
// hero promo blocks, the "email this promotion" switch (queued stamp only —
// the scheduled campaign job is Phase 5), the admin test email and the
// running-promotions-cannot-be-deleted rule. A self-contained block next to
// the dashboard block above; "/promotions/create" is registered before
// "/promotions/{promotion}/edit" so the literal route wins.
Route::prefix('admin')->middleware(['auth', 'admin'])->name('admin.promotions.')->group(function (): void {
    Route::get('/promotions', [PromotionController::class, 'index'])->name('index');
    Route::get('/promotions/create', [PromotionController::class, 'create'])->name('create');
    Route::post('/promotions', [PromotionController::class, 'store'])->name('store');
    Route::get('/promotions/{promotion}/edit', [PromotionController::class, 'edit'])->name('edit');
    Route::put('/promotions/{promotion}', [PromotionController::class, 'update'])->name('update');
    Route::delete('/promotions/{promotion}', [PromotionController::class, 'destroy'])->name('destroy');
    Route::post('/promotions/{promotion}/send-test', [PromotionController::class, 'sendTest'])->name('send-test');
    Route::post('/promotions/{promotion}/toggle-email', [PromotionController::class, 'toggleEmail'])->name('toggle-email');
});

// Admin Contact Us (Phase 4): the per-storefront contact detail settings,
// delivery areas (shared + storefront-specific) and the contact form inbox.
// The chatbot FAQ editor was retired — FAQs are configured in Meta's
// Messenger console now (the faqs table and its data are kept). All writes
// redirect back() so the admin stays on their tab; the helper JSON
// endpoints (areas) sit under the same admin-only middleware.
Route::prefix('admin')->middleware(['auth', 'admin'])->name('admin.contact.')->group(function (): void {
    Route::get('/contact-settings', [ContactSettingsController::class, 'index'])->name('index');
    Route::post('/contact-settings/details', [ContactSettingsController::class, 'storeContactDetails'])->name('details');
    Route::get('/contact-settings/areas', [ContactSettingsController::class, 'areasIndex'])->name('areas.index');
    Route::post('/contact-settings/areas', [ContactSettingsController::class, 'storeArea'])->name('areas.store');
    Route::delete('/contact-settings/areas/{area}', [ContactSettingsController::class, 'destroyArea'])->name('areas.destroy');
    Route::post('/contact-messages/{message}/toggle-handled', [ContactSettingsController::class, 'toggleHandled'])->name('messages.toggle-handled')->whereNumber('message');
});

// SEO (Phase 5): sitemap.xml lists ONLY the indexable URLs (launcher + legal
// pages; the three demo storefronts stay noindex by design) and robots.txt
// keeps crawlers out of the app areas while pointing at the sitemap. Both
// are route responses, not static files, so the URLs follow the request
// root.
Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('sitemap');
Route::get('/robots.txt', [SitemapController::class, 'robots'])->name('robots');

require __DIR__.'/settings.php';
