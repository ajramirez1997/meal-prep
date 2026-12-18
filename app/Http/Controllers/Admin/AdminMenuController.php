<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DeliveryStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreDishRequest;
use App\Models\Category;
use App\Models\Delivery;
use App\Models\DeliveryItem;
use App\Models\Dish;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Admin Menu List: full dish CRUD with image upload, the archive rule
 * (dishes with order history are archived, never hard-deleted) and the
 * deactivation/replacement flow for dishes sitting in upcoming deliveries.
 * Unlike the storefront, the admin sees every dish — inactive and archived
 * included — searchable by name, filterable by category and status.
 *
 * @phpstan-type AdminFilters array{q: string|null, category: int|null, status: string}
 * @phpstan-type AdminStats array{total: int, active: int, inactive: int, archived: int}
 * @phpstan-type AdminDishShape array<string, mixed>
 * @phpstan-type SuggestionShape array{id: int, name: string, price: float, calories: int}
 */
class AdminMenuController extends Controller
{
    /**
     * Deliveries still ahead of the kitchen. Dishes referenced by these are
     * "upcoming" and need a replacement before deactivation.
     *
     * @var list<DeliveryStatus>
     */
    private const UPCOMING_STATUSES = [DeliveryStatus::Pending, DeliveryStatus::Preparing, DeliveryStatus::OutForDelivery];

    /**
     * The status filter options for the admin menu list.
     *
     * @var list<string>
     */
    private const STATUSES = ['all', 'active', 'inactive', 'archived'];

    /**
     * Redirect status flags the index page turns into success banners.
     *
     * @var list<string>
     */
    private const REDIRECT_STATUSES = ['created', 'updated', 'archived', 'deleted'];

    /**
     * Dishes per page on the admin list.
     */
    private const PER_PAGE = 15;

    /**
     * The full dish list: every dish (active, inactive and archived),
     * searchable by name, filterable by category and status, sorted by name.
     */
    public function index(Request $request): Response
    {
        $filters = $this->filters($request);
        $query = Dish::query()->with('category')->orderBy('name');

        if ($filters['q'] !== null) {
            // Plain parameterized LIKE: the value is safely bound.
            $query->where('name', 'like', '%'.$filters['q'].'%');
        }

        if ($filters['category'] !== null) {
            $query->where('category_id', $filters['category']);
        }

        if ($filters['status'] === 'active') {
            $query->where('active', true)->whereNull('archived_at');
        } elseif ($filters['status'] === 'inactive') {
            $query->where('active', false)->whereNull('archived_at');
        } elseif ($filters['status'] === 'archived') {
            $query->whereNotNull('archived_at');
        }

        /** @var LengthAwarePaginator<int, Dish> $dishes */
        $dishes = $query->paginate(self::PER_PAGE)->withQueryString();

        /** @var list<int> $pageIds */
        $pageIds = $dishes->getCollection()
            ->map(fn (Dish $dish): int => (int) $dish->getKey())
            ->values()
            ->all();

        $upcomingIds = $this->dishIdsInItems($pageIds, upcomingOnly: true);
        $historyIds = $this->dishIdsInItems($pageIds, upcomingOnly: false);

        $dishRows = $dishes->getCollection()
            ->map(fn (Dish $dish): array => $this->adminDish(
                $dish,
                in_array($dish->getKey(), $upcomingIds, true),
                in_array($dish->getKey(), $historyIds, true),
            ));

        // Same page, same options (path, query string, page name) — only the
        // items are mapped onto the admin shape.
        /** @var LengthAwarePaginator<int, AdminDishShape> $dishPage */
        $dishPage = new LengthAwarePaginator(
            $dishRows,
            $dishes->total(),
            $dishes->perPage(),
            $dishes->currentPage(),
            $dishes->getOptions(),
        );

        return Inertia::render('admin/menu', [
            'dishes' => $dishPage,
            'categories' => $this->categories(),
            'filters' => $filters,
            'stats' => $this->stats(),
            'status' => $this->redirectStatus($request),
        ]);
    }

    /**
     * The "Add dish" page.
     */
    public function create(): Response
    {
        return Inertia::render('admin/menu-create', [
            'categories' => $this->categories(),
        ]);
    }

    /**
     * The edit page for one dish. The dish prop carries the same flags as
     * the list rows, so the form can warn about upcoming deliveries and
     * explain the archive-vs-delete rule before the admin acts.
     */
    public function edit(Dish $dish): Response
    {
        $dish->loadMissing('category');

        $hasUpcoming = DeliveryItem::query()
            ->where('dish_id', $dish->getKey())
            ->whereHas('delivery', fn (Builder $query) => $query->whereIn('status', self::UPCOMING_STATUSES))
            ->exists();

        $hasHistory = DeliveryItem::query()->where('dish_id', $dish->getKey())->exists();

        return Inertia::render('admin/menu-edit', [
            'dish' => $this->adminDish($dish, $hasUpcoming, $hasHistory),
            'categories' => $this->categories(),
        ]);
    }

    /**
     * Stores a new dish with its optional photo (public disk, dishes/).
     */
    public function store(StoreDishRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $featured = $request->boolean('featured');

        $dish = Dish::create([
            ...collect($validated)->except(['image', 'remove_image', 'replacement_dish_id'])->all(),
            'fiber' => $validated['fiber'] ?? 0,
            'featured' => $featured,
            'featured_sort' => $featured ? ($validated['featured_sort'] ?? null) : null,
            'active' => $request->boolean('active'),
            'image_path' => $request->hasFile('image') ? $this->storeImage($request) : null,
        ]);

        return redirect()
            ->route('admin.menu.index', ['status' => 'created'])
            ->with('success', sprintf('“%s” was added to the menu.', $dish->name));
    }

    /**
     * Updates a dish; a new photo replaces the old file, and deactivating a
     * dish that sits in upcoming deliveries re-points those items at the
     * chosen replacement (past deliveries are never touched — the snapshot
     * rule).
     */
    public function update(StoreDishRequest $request, Dish $dish): RedirectResponse
    {
        $validated = $request->validated();
        $featured = $request->boolean('featured');
        $deactivating = $dish->active && ! $request->boolean('active');
        $oldImagePath = $dish->image_path;

        $newImagePath = $request->hasFile('image')
            ? $this->storeImage($request)
            : ($request->boolean('remove_image') && $oldImagePath !== null ? null : $oldImagePath);

        try {
            DB::transaction(function () use ($request, $dish, $validated, $featured, $newImagePath, $deactivating): void {
                $dish->update([
                    ...collect($validated)->except(['image', 'remove_image', 'replacement_dish_id'])->all(),
                    'fiber' => $validated['fiber'] ?? 0,
                    'featured' => $featured,
                    'featured_sort' => $featured ? ($validated['featured_sort'] ?? null) : null,
                    'active' => $request->boolean('active'),
                    'image_path' => $newImagePath,
                ]);

                if ($deactivating && isset($validated['replacement_dish_id'])) {
                    /** @var int $replacementId */
                    $replacementId = $validated['replacement_dish_id'];
                    $this->applyReplacement($dish, $replacementId);
                }
            });
        } catch (Throwable $exception) {
            // The freshly uploaded file must not outlive a failed update.
            if ($newImagePath !== null && $newImagePath !== $oldImagePath) {
                Storage::disk('public')->delete($newImagePath);
            }

            throw $exception;
        }

        if ($newImagePath !== $oldImagePath && $oldImagePath !== null) {
            Storage::disk('public')->delete($oldImagePath);
        }

        return redirect()
            ->route('admin.menu.index', ['status' => 'updated'])
            ->with('success', sprintf('“%s” was updated.', $dish->name));
    }

    /**
     * The archive rule: a dish with ANY order history (delivery items) is
     * archived — deactivated and stamped, its row kept — never hard-deleted.
     * Only dishes nobody ever ordered are removed, photo included.
     */
    public function destroy(Dish $dish): RedirectResponse
    {
        $hasHistory = DeliveryItem::query()->where('dish_id', $dish->getKey())->exists();

        if ($hasHistory) {
            $dish->forceFill(['active' => false, 'archived_at' => now()])->save();

            return redirect()
                ->route('admin.menu.index', ['status' => 'archived'])
                ->with('success', sprintf('“%s” was archived — it has order history, so it was not permanently deleted.', $dish->name));
        }

        if ($dish->image_path !== null) {
            Storage::disk('public')->delete($dish->image_path);
        }

        $dish->delete();

        return redirect()
            ->route('admin.menu.index', ['status' => 'deleted'])
            ->with('success', sprintf('“%s” was deleted.', $dish->name));
    }

    /**
     * JSON used by the edit form when the admin toggles Active off: how
     * many upcoming deliveries reference the dish and which active dishes
     * in the same category can replace it.
     */
    public function deactivateCheck(Dish $dish): JsonResponse
    {
        $suggestions = Dish::query()
            ->active()
            ->where('category_id', $dish->category_id)
            ->whereKeyNot($dish->getKey())
            ->orderBy('name')
            ->get(['id', 'name', 'price', 'calories']);

        /** @var list<SuggestionShape> $mapped */
        $mapped = $suggestions
            ->map(fn (Dish $other): array => [
                'id' => (int) $other->getKey(),
                'name' => $other->name,
                'price' => (float) $other->price,
                'calories' => (int) $other->calories,
            ])
            ->all();

        return response()->json([
            'upcoming' => $this->upcomingDeliveriesCount($dish),
            'suggestions' => $mapped,
        ]);
    }

    /**
     * Re-points every upcoming delivery item at the replacement dish and
     * recomputes the item totals. Delivered, skipped and cancelled
     * deliveries are deliberately out of reach: their snapshots are final.
     */
    private function applyReplacement(Dish $dish, int $replacementId): void
    {
        $replacement = Dish::query()->active()->findOrFail($replacementId);

        $items = DeliveryItem::query()
            ->where('dish_id', $dish->getKey())
            ->whereHas('delivery', fn (Builder $query) => $query->whereIn('status', self::UPCOMING_STATUSES))
            ->get();

        foreach ($items as $item) {
            $item->update([
                'dish_id' => $replacement->getKey(),
                'dish_name' => $replacement->name,
                'unit_price' => $replacement->price,
                'calories' => $replacement->calories,
                'protein' => $replacement->protein,
                'carbs' => $replacement->carbs,
                'fat' => $replacement->fat,
                'line_total' => round($item->quantity * (float) $replacement->price, 2),
            ]);
        }
    }

    /**
     * The admin shape for one dish: everything the list, the edit form and
     * the delete/archive dialog need.
     *
     * @return AdminDishShape
     */
    private function adminDish(Dish $dish, bool $hasUpcomingDeliveries, bool $hasOrderHistory): array
    {
        return [
            'id' => (int) $dish->getKey(),
            'name' => $dish->name,
            'slug' => $dish->slug,
            'description' => $dish->description,
            'ingredients' => $dish->ingredients,
            'serving_size' => $dish->serving_size,
            'price' => (float) $dish->price,
            'calories' => (int) $dish->calories,
            'protein' => (float) $dish->protein,
            'carbs' => (float) $dish->carbs,
            'fat' => (float) $dish->fat,
            'fiber' => (float) $dish->fiber,
            'allergens' => $dish->allergens ?? [],
            'diet_tags' => $dish->diet_tags ?? [],
            'image_path' => $dish->image_path,
            'image_url' => $dish->image_path === null
                ? null
                : Storage::disk('public')->url($dish->image_path),
            'category' => $dish->category?->name,
            'category_id' => $dish->category_id,
            'available_for' => $dish->available_for ?? ['lunch', 'dinner'],
            'featured' => $dish->featured,
            'featured_sort' => $dish->featured_sort,
            'active' => $dish->active,
            'archived_at' => $dish->archived_at?->toISOString(),
            'has_upcoming_deliveries' => $hasUpcomingDeliveries,
            'has_order_history' => $hasOrderHistory,
        ];
    }

    /**
     * Every category, for the filter and form selects.
     *
     * @return list<array{id: int, name: string, slug: string}>
     */
    private function categories(): array
    {
        $mapped = [];

        $categories = Category::query()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'slug']);

        foreach ($categories as $category) {
            $mapped[] = [
                'id' => (int) $category->getKey(),
                'name' => $category->name,
                'slug' => $category->slug,
            ];
        }

        return $mapped;
    }

    /**
     * Whole-table counts for the stat chips, unaffected by the filters.
     *
     * @return AdminStats
     */
    private function stats(): array
    {
        return [
            'total' => Dish::query()->count(),
            'active' => Dish::query()->where('active', true)->whereNull('archived_at')->count(),
            'inactive' => Dish::query()->where('active', false)->whereNull('archived_at')->count(),
            'archived' => Dish::query()->whereNotNull('archived_at')->count(),
        ];
    }

    /**
     * Dish ids among the given ones that appear in delivery items — either
     * only those in upcoming deliveries, or anywhere (order history).
     *
     * @param  list<int>  $dishIds
     * @return list<int>
     */
    private function dishIdsInItems(array $dishIds, bool $upcomingOnly): array
    {
        if ($dishIds === []) {
            return [];
        }

        $query = DeliveryItem::query()->whereIn('dish_id', $dishIds);

        if ($upcomingOnly) {
            $query->whereHas('delivery', fn (Builder $sub) => $sub->whereIn('status', self::UPCOMING_STATUSES));
        }

        /** @var list<int> $ids */
        $ids = $query->distinct()
            ->pluck('dish_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        return $ids;
    }

    /**
     * How many upcoming deliveries reference the dish.
     */
    private function upcomingDeliveriesCount(Dish $dish): int
    {
        return Delivery::query()
            ->whereHas('items', fn (Builder $query) => $query->where('dish_id', $dish->getKey()))
            ->whereIn('status', self::UPCOMING_STATUSES)
            ->count();
    }

    /**
     * Normalizes the query params into the filter shape echoed back to the
     * page; unknown values fall back to their defaults.
     *
     * @return AdminFilters
     */
    private function filters(Request $request): array
    {
        $q = $request->query('q');
        $category = $request->query('category');
        $status = $request->query('status');
        $trimmedQ = is_string($q) ? trim($q) : '';

        return [
            'q' => $trimmedQ === '' ? null : Str::limit($trimmedQ, 100, ''),
            'category' => is_numeric($category) ? (int) $category : null,
            'status' => is_string($status) && in_array($status, self::STATUSES, true) ? $status : 'all',
        ];
    }

    /**
     * The redirect status flag for the success banner, null when absent.
     */
    private function redirectStatus(Request $request): ?string
    {
        $status = $request->query('status');

        return is_string($status) && in_array($status, self::REDIRECT_STATUSES, true) ? $status : null;
    }

    /**
     * Stores the uploaded photo on the public disk under dishes/ with a
     * slug-based, collision-safe name.
     *
     * @throws Throwable
     */
    private function storeImage(StoreDishRequest $request): string
    {
        $file = $request->file('image');

        abort_if($file === null, 422);

        // Validation already restricted the upload to these mime types.
        $extension = match ($file->getMimeType()) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => 'jpg',
        };

        $original = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $base = $original !== '' ? Str::slug($original) : '';

        if ($base === '') {
            $base = 'dish';
        }

        $filename = $base.'-'.Str::lower(Str::random(8)).'.'.$extension;

        $path = $file->storeAs('dishes', $filename, 'public');

        if ($path === false) {
            throw new \RuntimeException('The dish photo could not be stored.');
        }

        return $path;
    }
}
