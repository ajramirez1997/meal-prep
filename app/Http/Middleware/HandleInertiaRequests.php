<?php

namespace App\Http\Middleware;

use App\Support\Settings;
use App\Support\Site;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            // App root URL, used by the pages' head component to build
            // absolute canonical/Open Graph URLs server-side.
            'appUrl' => config('app.url'),
            'auth' => [
                'user' => $request->user(),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            // Resolved lazily: Inertia evaluates this callable when the page
            // props are assembled, after the site route middleware has run.
            'site' => fn (): ?array => Site::current()?->toArray(),
            // Every storefront keyed by its config key (e.g. "onyx"), from the
            // same config/sites.php mapping the launcher uses. The auth pages
            // read ?site= and look the storefront up here to theme themselves.
            // Additive: the resolved "site" prop above is unchanged.
            'sites' => collect(Site::all())
                ->mapWithKeys(fn (Site $site): array => [$site->key() => $site->toArray()])
                ->all(),
            // The Messenger relay chat widget renders only when the deploy
            // target has a public HTTPS URL for Meta's webhook (see README).
            'chatEnabled' => (bool) config('chat.widget_enabled'),
            // Single-business social links for the footer (shared settings).
            'socials' => [
                'facebook' => Settings::globalString('social_facebook'),
                'messenger' => Settings::globalString('social_messenger'),
            ],
        ];
    }
}
