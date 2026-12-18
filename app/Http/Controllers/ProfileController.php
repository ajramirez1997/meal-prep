<?php

namespace App\Http\Controllers;

use App\Models\DeliveryArea;
use App\Models\User;
use App\Support\SettingsRepository;
use App\Support\Site;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The storefront profile page, shared by all three sites: the customer's
 * name, phone and full delivery details (address, landmark, delivery area,
 * delivery window, allergies) plus the password change, themed by the
 * "site" shared prop the way every other pages/site/* page is.
 *
 * Deliberately separate from the starter's Settings\ProfileController: that
 * one lives in the admin shell (gated to admins), while this controller
 * serves the per-storefront /{site}/profile area customers actually use.
 * There is no email editing here, so no re-verification flow is involved.
 */
class ProfileController extends Controller
{
    public function __construct(private readonly SettingsRepository $settings) {}

    /**
     * Show the storefront profile page for the signed-in user.
     */
    public function edit(Request $request): Response
    {
        $site = Site::current();

        abort_if($site === null, 404);

        $user = $request->user();

        abort_unless($user instanceof User, 403);

        return Inertia::render('site/profile', [
            'user' => [
                'name' => $user->name,
                'phone' => $user->phone,
                'address' => $user->address,
                'landmark' => $user->landmark,
                'allergies' => $user->allergies,
                'delivery_area_id' => $user->delivery_area_id,
                'delivery_window' => $user->delivery_window,
            ],
            // Areas are shared across the storefronts, so every active
            // area is offered here, in admin-defined sort order.
            'areas' => $this->areas(),
            'deliveryWindows' => $this->deliveryWindows($site->key()),
            // Set by the success redirects after a saved change, mirroring
            // the contact page's ?sent=1 pattern (one flag per card).
            'saved' => $request->boolean('saved'),
            'passwordSaved' => $request->boolean('password-saved'),
        ]);
    }

    /**
     * Update the signed-in user's profile details (name, phone and the
     * full delivery details the ordering wizard also uses).
     */
    public function update(Request $request): RedirectResponse
    {
        $site = Site::current();

        abort_if($site === null, 404);

        $user = $request->user();

        abort_unless($user instanceof User, 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9 +\-()]+$/'],
            'address' => ['nullable', 'string', 'max:500'],
            'landmark' => ['nullable', 'string', 'max:255'],
            'allergies' => ['nullable', 'string', 'max:500'],
            'delivery_area_id' => [
                'nullable',
                'integer',
                Rule::exists('delivery_areas', 'id')->where(
                    static fn ($query) => $query->where('active', true),
                ),
            ],
            'delivery_window' => [
                'nullable',
                'string',
                Rule::in($this->deliveryWindows($site->key())),
            ],
        ]);

        $user->fill($validated)->save();

        return redirect()
            ->to('/'.$site->path().'/profile?saved=1')
            ->with('status', 'saved');
    }

    /**
     * Change the signed-in user's password. The current password must
     * match (the "current_password" rule hashes it against the stored
     * value) and the new one must follow the app's password defaults and
     * be confirmed.
     */
    public function updatePassword(Request $request): RedirectResponse
    {
        $site = Site::current();

        abort_if($site === null, 404);

        $user = $request->user();

        abort_unless($user instanceof User, 403);

        $validated = $request->validate([
            'current_password' => ['required', 'string', 'current_password'],
            'password' => ['required', 'string', Password::defaults(), 'confirmed'],
        ]);

        // The model's "hashed" cast takes care of hashing.
        $user->update([
            'password' => $validated['password'],
        ]);

        return redirect()
            ->to('/'.$site->path().'/profile?password-saved=1')
            ->with('status', 'password-saved');
    }

    /**
     * Every active delivery area (shared across storefronts), in admin
     * sort order then name.
     *
     * @return list<array{id: int, name: string, province: string|null, fee_label: string}>
     */
    private function areas(): array
    {
        $areas = DeliveryArea::query()
            ->where('active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $mapped = [];

        foreach ($areas as $area) {
            $mapped[] = [
                'id' => $area->id,
                'name' => $area->name,
                'province' => $area->province,
                'fee_label' => '₱'.number_format((float) $area->fee, 2),
            ];
        }

        return $mapped;
    }

    /**
     * The storefront's configured delivery windows, always a clean
     * list of strings.
     *
     * @return list<string>
     */
    private function deliveryWindows(string $storefront): array
    {
        $value = $this->settings->get('delivery_window_options', $storefront, []);

        if (! is_array($value)) {
            return [];
        }

        $windows = [];

        foreach ($value as $entry) {
            if (is_string($entry) && $entry !== '') {
                $windows[] = $entry;
            }
        }

        return $windows;
    }
}
