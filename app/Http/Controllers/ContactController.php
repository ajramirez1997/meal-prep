<?php

namespace App\Http\Controllers;

use App\Enums\Storefront;
use App\Http\Requests\StoreContactMessageRequest;
use App\Models\ContactMessage;
use App\Models\DeliveryArea;
use App\Models\Setting;
use App\Support\Site;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Renders the storefront contact page and handles the contact form. One
 * controller serves /onyx, /leaf and /sunny; the Site resolved by the "site"
 * middleware drives every prop and the storefront messages are stored for.
 */
class ContactController extends Controller
{
    /**
     * Contact detail props mapped to their settings keys.
     */
    private const CONTACT_KEYS = [
        'phone' => 'contact_phone',
        'email' => 'contact_email',
        'address' => 'contact_address',
        'openingHours' => 'opening_hours',
        'facebook' => 'social_facebook',
        'messenger' => 'social_messenger',
        'mapQuery' => 'map_query',
    ];

    public function show(Request $request): Response
    {
        $site = Site::current();

        abort_if($site === null, 404);

        return Inertia::render('site/contact', [
            'contact' => $this->contactDetails($site),
            'areas' => $this->areas($site->key()),
            // Set by the success redirect after a stored (or trapped) message.
            'sent' => $request->boolean('sent'),
        ]);
    }

    public function store(StoreContactMessageRequest $request): RedirectResponse
    {
        $site = Site::current();

        abort_if($site === null, 404);

        // Honeypot trap: real users never see the hidden "website" field, so
        // a filled value means a bot. Store nothing, but return the ordinary
        // success redirect so the trap is not revealed.
        if ($request->filled('website')) {
            return $this->successRedirect($site);
        }

        $validated = $request->validated();

        ContactMessage::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'message' => $validated['message'],
            'storefront' => Storefront::from($site->key()),
        ]);

        return $this->successRedirect($site);
    }

    /**
     * Contact details for the storefront, storefront-specific rows first
     * with a global fallback.
     *
     * @return array<string, string|null>
     */
    private function contactDetails(Site $site): array
    {
        $details = [];

        foreach (self::CONTACT_KEYS as $prop => $key) {
            $details[$prop] = $this->setting($key, $site->key());
        }

        return $details;
    }

    /**
     * A single string setting for the storefront. Rows store their value as
     * a JSON array; the canonical scalar is the first element.
     */
    private function setting(string $key, string $storefront): ?string
    {
        $value = Setting::query()
            ->where('key', $key)
            ->where('storefront', $storefront)
            ->value('value');

        if ($value === null) {
            $value = Setting::query()
                ->where('key', $key)
                ->whereNull('storefront')
                ->value('value');
        }

        if (is_array($value)) {
            $value = $value[0] ?? null;
        }

        return is_string($value) ? $value : null;
    }

    /**
     * Active delivery areas for the storefront with peso-formatted fees.
     *
     * @return list<array{name: string, province: string|null, fee: string}>
     */
    private function areas(string $storefront): array
    {
        $mapped = [];

        foreach (DeliveryArea::forStorefront($storefront)->get(['name', 'province', 'fee']) as $area) {
            $mapped[] = [
                'name' => $area->name,
                'province' => $area->province,
                // Formatted for display: two decimals with a peso prefix.
                'fee' => '₱'.number_format((float) $area->fee, 2),
            ];
        }

        return $mapped;
    }

    /**
     * Back to the contact page for this storefront, flagged so the page
     * shows its success panel. Flash is kept for when flash sharing lands.
     */
    private function successRedirect(Site $site): RedirectResponse
    {
        return redirect()
            ->to('/'.$site->path().'/contact?sent=1')
            ->with('status', 'sent');
    }
}
