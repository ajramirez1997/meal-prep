<?php

namespace App\Http\Controllers;

use App\Models\Dish;
use App\Models\Promotion;
use App\Models\Setting;
use App\Models\Testimonial;
use App\Support\Settings;
use App\Support\Site;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Renders the shared storefront home page. One controller serves /onyx, /leaf
 * and /sunny; the Site resolved by the "site" middleware drives every prop.
 */
class SiteHomeController extends Controller
{
    /**
     * Featured dishes pinned to the hero best-seller cards.
     */
    private const BEST_SELLER_COUNT = 4;

    /**
     * Dishes shown in the popular carousel.
     */
    private const POPULAR_COUNT = 10;

    /**
     * Testimonial cards shown per storefront.
     */
    private const TESTIMONIAL_COUNT = 8;

    public function __invoke(Request $request): Response
    {
        $site = Site::current();

        abort_if($site === null, 404);

        $promotion = Promotion::running($site->key())->first();

        return Inertia::render('site/home', [
            'promotion' => $promotion === null ? null : [
                'title' => $promotion->title,
                'description' => $promotion->description,
                'starts_at' => $promotion->starts_at->toIso8601String(),
                'ends_at' => $promotion->ends_at->toIso8601String(),
            ],
            'bestSellers' => $this->dishes(
                Dish::featured()->take(self::BEST_SELLER_COUNT)->get(),
                withMacros: false,
            ),
            'popular' => $this->dishes(
                Dish::popular()->take(self::POPULAR_COUNT)->get(),
                withMacros: true,
            ),
            'testimonials' => Testimonial::forStorefront($site->key())
                ->take(self::TESTIMONIAL_COUNT)
                ->get()
                ->map(fn (Testimonial $testimonial): array => [
                    'id' => $testimonial->id,
                    'name' => $testimonial->name,
                    'location' => $testimonial->location,
                    'quote' => $testimonial->quote,
                    'rating' => $testimonial->rating,
                    'is_sample' => $testimonial->is_sample,
                ])
                ->all(),
            'businessHours' => [
                'cutoff_time' => Settings::globalString('cutoff_time', '17:00'),
                'delivery_window_options' => Settings::globalList('delivery_window_options'),
            ],
            // Business contact details (Phase 5 JSON-LD): storefront rows
            // first with a global fallback, mirroring ContactController.
            'contact' => $this->businessContact($site->key()),
        ]);
    }

    /**
     * Maps dishes onto the lean shape the storefront pages render.
     *
     * @param  Collection<int, Dish>  $dishes
     * @return list<array<string, mixed>>
     */
    private function dishes(Collection $dishes, bool $withMacros): array
    {
        $mapped = [];

        foreach ($dishes as $dish) {
            $mapped[] = $this->dish($dish, $withMacros);
        }

        return $mapped;
    }

    /**
     * The contact details the home page needs for its JSON-LD, storefront
     * rows first with a global fallback. Same pattern as ContactController.
     *
     * @return array{phone: string|null, email: string|null, address: string|null}
     */
    private function businessContact(string $storefront): array
    {
        $contact = [];

        foreach (['phone' => 'contact_phone', 'email' => 'contact_email', 'address' => 'contact_address'] as $prop => $key) {
            $contact[$prop] = $this->setting($key, $storefront);
        }

        return $contact;
    }

    /**
     * A single string setting. Rows store their value as a JSON array; the
     * canonical scalar is the first element.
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
     * @return array<string, mixed>
     */
    private function dish(Dish $dish, bool $withMacros): array
    {
        $data = [
            'id' => $dish->id,
            'name' => $dish->name,
            'slug' => $dish->slug,
            'description' => Str::limit($dish->description, 110),
            // Formatted for display: two decimals with a peso prefix.
            'price' => '₱'.number_format((float) $dish->price, 2),
            'calories' => $dish->calories,
            'protein' => (float) $dish->protein,
            'image_path' => $dish->image_path === null
                ? null
                : Storage::disk('public')->url($dish->image_path),
        ];

        if ($withMacros) {
            $data['carbs'] = (float) $dish->carbs;
            $data['fiber'] = (float) $dish->fiber;
        }

        return $data;
    }
}
