<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use App\Models\DeliveryArea;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Admin "Contact Us": the shared contact detail settings, the shared
 * delivery areas and the contact form inbox, presented as three tabs of
 * one page. The storefronts are style demos of one business, so there is
 * no storefront picker: details and areas are stored once (storefront =
 * null rows) and shown on every site. Tabs are URL-driven (?tab=) so
 * every write lands back where the admin was.
 *
 * The former chatbot FAQ editor was retired: FAQs are configured in
 * Meta's Messenger console now. The faqs table and its data are kept in
 * the database; this controller no longer reads or writes them.
 *
 * Settings rows mirror the SettingsSeeder shape: value is a JSON array
 * whose first element is the scalar the public contact page reads.
 *
 * @phpstan-type ContactDetails array<string, string|null>
 * @phpstan-type AdminArea array{id: int, name: string, province: string|null, fee: float, active: bool}
 * @phpstan-type AdminMessage array{id: int, name: string, email: string, phone: string|null, message: string, handled: bool, handled_at_formatted: string|null, created_at_formatted: string}
 */
class ContactSettingsController extends Controller
{
    /**
     * The shared contact detail settings, in form order. The form posts
     * these exact keys; each is upserted on the storefront-null row.
     *
     * @var list<string>
     */
    private const SETTING_KEYS = [
        'contact_phone', 'contact_email', 'contact_address', 'opening_hours',
        'social_facebook', 'social_messenger', 'map_query',
    ];

    /**
     * The three tabs of the page, in display order.
     *
     * @var list<string>
     */
    private const TABS = ['details', 'areas', 'inbox'];

    /**
     * How many inbox messages are sent to the page (newest first).
     */
    private const INBOX_LIMIT = 200;

    /**
     * The Contact Us admin page: everything the three tabs render.
     */
    public function index(Request $request): Response
    {
        return Inertia::render('admin/contact', [
            'tab' => $this->tab($request),
            'details' => $this->details(),
            'areas' => $this->areas(),
            'messages' => $this->messages(),
            'unreadCount' => ContactMessage::query()->whereNull('handled_at')->count(),
            // Flash set by the write handlers' back() redirects.
            'success' => $request->session()->get('success'),
        ]);
    }

    /**
     * Saves the shared contact detail settings. Empty inputs clear the
     * shared row (the public page then falls back to its built-in
     * default); filled ones are stored as single-element JSON arrays,
     * matching the seeder shape.
     */
    public function storeContactDetails(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'contact_phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9 +\-()]+$/'],
            'contact_email' => ['nullable', 'string', 'email', 'max:190'],
            'contact_address' => ['nullable', 'string', 'max:255'],
            'opening_hours' => ['nullable', 'string', 'max:255'],
            'social_facebook' => ['nullable', 'string', 'max:255'],
            'social_messenger' => ['nullable', 'string', 'max:255'],
            'map_query' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            DB::transaction(function () use ($validated): void {
                foreach (self::SETTING_KEYS as $key) {
                    $value = $validated[$key] ?? null;

                    Setting::query()->updateOrCreate(
                        ['storefront' => null, 'key' => $key],
                        // Null clears the shared value; the public reader
                        // falls back to its default.
                        ['value' => is_string($value) && $value !== '' ? [$value] : null],
                    );
                }
            });
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('success', 'The contact details could not be saved — please try again.');
        }

        return back()->with('success', 'Contact details saved.');
    }

    /**
     * The shared delivery areas as JSON — a small helper endpoint for
     * external refreshes.
     */
    public function areasIndex(): JsonResponse
    {
        return response()->json([
            'areas' => $this->areas(),
        ]);
    }

    /**
     * Adds or updates one shared delivery area. Every area created here
     * applies to all storefronts (storefront = null); editing never
     * changes a row's scope.
     */
    public function storeArea(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'id' => ['nullable', 'integer', Rule::exists('delivery_areas', 'id')],
            'name' => ['required', 'string', 'max:80'],
            'province' => ['nullable', 'string', 'max:80'],
            'fee' => ['required', 'numeric', 'min:0', 'max:10000'],
        ]);

        $active = $request->boolean('active');
        $id = isset($validated['id']) && is_numeric($validated['id']) ? (int) $validated['id'] : null;

        try {
            DB::transaction(function () use ($validated, $active, $id): void {
                $attributes = [
                    'name' => $validated['name'],
                    'province' => $validated['province'] ?? null,
                    'fee' => $validated['fee'],
                    'active' => $active,
                ];

                if ($id !== null) {
                    DeliveryArea::query()->whereKey($id)->update($attributes);

                    return;
                }

                DeliveryArea::query()->create([
                    ...$attributes,
                    'storefront' => null,
                    // New rows sort after every existing one.
                    'sort_order' => (int) DeliveryArea::query()->max('sort_order') + 1,
                ]);
            });
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('success', 'The delivery area could not be saved — please try again.');
        }

        return back()->with('success', 'Delivery area saved.');
    }

    /**
     * Removes one delivery area. Shared rows disappear from every
     * storefront.
     */
    public function destroyArea(DeliveryArea $area): RedirectResponse
    {
        $area->delete();

        return back()->with('success', 'Delivery area deleted.');
    }

    /**
     * Flips a contact message between unhandled and handled. Messages are
     * read-only otherwise — they come from the public forms.
     */
    public function toggleHandled(ContactMessage $message): RedirectResponse
    {
        $handled = $message->handled_at === null;

        $message->update(['handled_at' => $handled ? now() : null]);

        return back()->with('success', $handled ? 'Message marked as handled.' : 'Message marked as unhandled.');
    }

    /**
     * The shared contact detail values. Prop keys match the settings keys
     * so the form posts them straight back.
     *
     * @return ContactDetails
     */
    private function details(): array
    {
        $details = [];

        foreach (self::SETTING_KEYS as $key) {
            $details[$key] = $this->setting($key);
        }

        return $details;
    }

    /**
     * A single shared string setting. Rows store their value as a JSON
     * array; the canonical scalar is the first element.
     */
    private function setting(string $key): ?string
    {
        $value = Setting::query()
            ->where('key', $key)
            ->whereNull('storefront')
            ->value('value');

        if (is_array($value)) {
            $value = $value[0] ?? null;
        }

        return is_string($value) ? $value : null;
    }

    /**
     * The shared delivery areas (storefront = null), in sort order.
     *
     * @return list<AdminArea>
     */
    private function areas(): array
    {
        $areas = DeliveryArea::query()
            ->whereNull('storefront')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        /** @var list<AdminArea> $mapped */
        $mapped = $areas
            ->map(fn (DeliveryArea $area): array => [
                'id' => (int) $area->getKey(),
                'name' => $area->name,
                'province' => $area->province,
                'fee' => (float) $area->fee,
                'active' => $area->active,
            ])
            ->all();

        return $mapped;
    }

    /**
     * The newest contact messages across every storefront. Messages keep
     * their recorded storefront in the database; the admin simply shows
     * them as one inbox.
     *
     * @return list<AdminMessage>
     */
    private function messages(): array
    {
        /** @var list<AdminMessage> $mapped */
        $mapped = ContactMessage::query()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(self::INBOX_LIMIT)
            ->get()
            ->map(fn (ContactMessage $message): array => [
                'id' => (int) $message->getKey(),
                'name' => $message->name,
                'email' => $message->email,
                'phone' => $message->phone,
                'message' => $message->message,
                'handled' => $message->handled_at !== null,
                'handled_at_formatted' => $message->handled_at?->format('M j, Y g:i A'),
                'created_at_formatted' => $message->created_at->format('M j, Y g:i A'),
            ])
            ->all();

        return $mapped;
    }

    /**
     * The active tab (?tab=), defaulting to the contact details.
     */
    private function tab(Request $request): string
    {
        $tab = $request->query('tab');

        return is_string($tab) && in_array($tab, self::TABS, true) ? $tab : 'details';
    }
}
