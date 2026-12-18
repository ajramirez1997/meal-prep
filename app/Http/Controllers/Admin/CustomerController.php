<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\DeliveryArea;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The admin Customer List: every registered customer with search, an
 * all/blocked/active filter, per-row block/unblock and full create/edit
 * CRUD for walk-in customers ("create a customer first, then make an
 * order"). Blocking is an account-level switch — blocked_at — that only
 * ever locks the login (see LoginResponse); the customer's orders,
 * deliveries and payment history are never touched.
 *
 * Both forms carry the customer's full delivery details (landmark,
 * delivery area, delivery window, allergies) so an admin order for the
 * customer can prefill from them, exactly like the storefront profile.
 *
 * @phpstan-type CustomerRow array{id: int, name: string, email: string, phone: string, address: string, landmark: string, allergies: string, delivery_area_id: int|null, delivery_window: string, blocked: bool, blocked_at_label: string|null, orders_count: int, created_at_label: string}
 * @phpstan-type AreaOption array{id: int, name: string, province: string|null, fee_label: string}
 * @phpstan-type CustomerStats array{total: int, blocked: int, with_orders: int}
 * @phpstan-type CustomerFilters array{q: string, status: string|null}
 */
class CustomerController extends Controller
{
    /**
     * Customers per page on the admin list.
     */
    private const PER_PAGE = 15;

    /**
     * Valid block-state filter values; null means "all".
     *
     * @var list<string>
     */
    private const STATUS_FILTERS = ['blocked', 'active'];

    /**
     * The paginated customer list with its stats chips and filters.
     */
    public function index(Request $request): Response
    {
        $q = trim((string) $request->query('q', ''));
        $status = $this->allowedStatus($request->query('status'));

        $query = User::query()
            ->where('role', UserRole::Customer)
            ->withCount('orders')
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($q !== '') {
            // Plain parameterized LIKE: the value is safely bound.
            $like = '%'.$q.'%';

            $query->where(function (Builder $search) use ($like): void {
                $search->where('name', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('phone', 'like', $like);
            });
        }

        if ($status === 'blocked') {
            $query->whereNotNull('blocked_at');
        }

        if ($status === 'active') {
            $query->whereNull('blocked_at');
        }

        $customers = $query->paginate(self::PER_PAGE)
            ->withQueryString()
            ->through(fn (User $user): array => $this->customerRow($user));

        $base = User::query()->where('role', UserRole::Customer);

        /** @var CustomerStats $stats */
        $stats = [
            'total' => (clone $base)->count(),
            'blocked' => (clone $base)->whereNotNull('blocked_at')->count(),
            'with_orders' => (clone $base)->has('orders')->count(),
        ];

        /** @var CustomerFilters $filters */
        $filters = ['q' => $q, 'status' => $status];

        return Inertia::render('admin/customers', [
            'customers' => $customers,
            'stats' => $stats,
            'filters' => $filters,
        ]);
    }

    /**
     * The "Add customer" form (walk-in and messenger customers), with the
     * delivery-details fields every admin order can prefill from.
     */
    public function create(): Response
    {
        return Inertia::render('admin/customers-create', [
            'areas' => $this->areas(),
            'deliveryWindows' => Settings::globalList('delivery_window_options'),
        ]);
    }

    /**
     * Persist a new customer. Admin-created accounts are trusted: the
     * email starts verified so the customer can order right away, and the
     * role is hard-coded — an admin form can never mint an admin.
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateCustomer($request, requiredPassword: true);

        $user = User::create([
            ...$data,
            'password' => Hash::make((string) $data['password']),
            'role' => UserRole::Customer,
            'email_verified_at' => now(),
        ]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => sprintf('Customer %s added.', $user->name),
        ]);

        return redirect()->route('admin.customers.index');
    }

    /**
     * The "Edit customer" form. Only customers are editable here — an
     * admin account reaching this route is a 404, never an edit surface.
     */
    public function edit(User $user): Response
    {
        $this->abortUnlessCustomer($user);

        return Inertia::render('admin/customers-edit', [
            'customer' => $this->customerRow($user),
            'areas' => $this->areas(),
            'deliveryWindows' => Settings::globalList('delivery_window_options'),
        ]);
    }

    /**
     * Persist profile changes. The password is optional: leaving it blank
     * keeps the current one.
     */
    public function update(Request $request, User $user): RedirectResponse
    {
        $this->abortUnlessCustomer($user);

        $data = $this->validateCustomer($request, requiredPassword: false, ignoring: $user);

        $attributes = [
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'address' => $data['address'] ?? null,
            'landmark' => $data['landmark'] ?? null,
            'allergies' => $data['allergies'] ?? null,
            'delivery_area_id' => $data['delivery_area_id'] ?? null,
            'delivery_window' => $data['delivery_window'] ?? null,
        ];

        if (is_string($data['password'] ?? null) && $data['password'] !== '') {
            $attributes['password'] = Hash::make($data['password']);
        }

        $user->update($attributes);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => sprintf('Customer %s updated.', $user->name),
        ]);

        return redirect()->route('admin.customers.index');
    }

    /**
     * Flip the block switch. Blocked customers keep every order and
     * delivery — only the login is refused while the block is in place.
     */
    public function toggleBlock(Request $request, User $user): RedirectResponse
    {
        $this->abortUnlessCustomer($user);

        $blocked = $user->isBlocked();
        $user->update(['blocked_at' => $blocked ? null : now()]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $blocked
                ? sprintf('%s can sign in again.', $user->name)
                : sprintf('%s is blocked and can no longer sign in.', $user->name),
        ]);

        return back();
    }

    /**
     * A list row: identity, contact details, block state and order count.
     *
     * @return CustomerRow
     */
    private function customerRow(User $user): array
    {
        return [
            'id' => (int) $user->getKey(),
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone ?? '',
            'address' => $user->address ?? '',
            'landmark' => $user->landmark ?? '',
            'allergies' => $user->allergies ?? '',
            'delivery_area_id' => $user->delivery_area_id,
            'delivery_window' => $user->delivery_window ?? '',
            'blocked' => $user->isBlocked(),
            'blocked_at_label' => $user->blocked_at?->format('M j, Y'),
            'orders_count' => (int) $user->orders_count,
            'created_at_label' => $user->created_at->format('M j, Y'),
        ];
    }

    /**
     * Shared validation for store() and update(). The password is
     * required on create and optional on edit; the email uniqueness rule
     * ignores the edited user.
     *
     * @return array<string, mixed>
     */
    private function validateCustomer(Request $request, bool $requiredPassword, ?User $ignoring = null): array
    {
        $emailRule = Rule::unique('users', 'email');

        if ($ignoring !== null) {
            $emailRule = $emailRule->ignore($ignoring);
        }

        $passwordRules = $requiredPassword
            ? ['required', 'string', Password::defaults(), 'confirmed']
            : ['nullable', 'string', Password::defaults(), 'confirmed'];

        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:255', $emailRule],
            // Same relaxed phone shape as the ordering flow.
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9 +\-()]+$/'],
            'address' => ['nullable', 'string', 'max:500'],
            // The delivery details mirror the storefront profile rules: the
            // window must be a configured option and the area must be active.
            'landmark' => ['nullable', 'string', 'max:255'],
            'allergies' => ['nullable', 'string', 'max:255'],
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
                Rule::in(Settings::globalList('delivery_window_options')),
            ],
            'password' => $passwordRules,
        ]);
    }

    /**
     * Every active delivery area (shared across storefronts), in admin
     * sort order then name — the same option list the storefront profile
     * offers.
     *
     * @return list<AreaOption>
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
     * 404 unless the bound user is a customer.
     */
    private function abortUnlessCustomer(User $user): void
    {
        if ($user->role !== UserRole::Customer) {
            abort(404);
        }
    }

    /**
     * A query-string value kept only when it is in the allowlist.
     */
    private function allowedStatus(mixed $value): ?string
    {
        return is_string($value) && in_array($value, self::STATUS_FILTERS, true)
            ? $value
            : null;
    }
}
