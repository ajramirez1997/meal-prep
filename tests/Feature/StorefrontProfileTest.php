<?php

use App\Models\DeliveryArea;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

// The storefront profile pages (/{site}/profile): profile details plus the
// password change for signed-in users of any role, while /settings/* stays
// the admin shell's area (customers are 403'd there).

test('guests are redirected to login from the storefront profile pages', function () {
    $this->get('/onyx/profile')->assertRedirect(route('login'));

    $this->post('/onyx/profile', ['name' => 'Juan'])->assertRedirect(route('login'));

    $this->put('/onyx/profile/password')->assertRedirect(route('login'));
});

test('a customer sees their own profile details on the storefront profile page', function () {
    $user = User::factory()->create([
        'name' => 'Maria Santos',
        'phone' => '+63 917 555 0101',
        'address' => '12 Rizal St, Imus, Cavite',
    ]);

    $this->actingAs($user)
        ->get('/leaf/profile')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('site/profile')
            ->where('user.name', 'Maria Santos')
            ->where('user.phone', '+63 917 555 0101')
            ->where('user.address', '12 Rizal St, Imus, Cavite')
            ->where('saved', false)
            ->where('passwordSaved', false),
        );
});

test('unverified users can still open their storefront profile', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)->get('/onyx/profile')->assertOk();
});

test('an admin sees their own profile on the storefront profile page too', function () {
    $admin = User::factory()->admin()->create(['name' => 'Ada Admin']);

    $this->actingAs($admin)
        ->get('/sunny/profile')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('site/profile')
            ->where('user.name', 'Ada Admin'),
        );
});

test('updating profile details persists them and redirects back with the saved flag', function () {
    $user = User::factory()->create(['name' => 'Old Name']);

    $response = $this->actingAs($user)->post('/onyx/profile', [
        'name' => 'Juan Dela Cruz',
        'phone' => '+63 917 000 0000',
        'address' => '34 Mabini Ave, Bacoor, Cavite',
    ]);

    $response->assertRedirect('/onyx/profile?saved=1');
    $response->assertSessionHas('status', 'saved');

    $user->refresh();

    expect($user->name)->toBe('Juan Dela Cruz')
        ->and($user->phone)->toBe('+63 917 000 0000')
        ->and($user->address)->toBe('34 Mabini Ave, Bacoor, Cavite');
});

test('the profile page offers the delivery details with the areas and windows', function () {
    $area = DeliveryArea::factory()->create([
        'name' => 'Imus',
        'province' => 'Cavite',
        'fee' => 50.0,
        'sort_order' => 1,
    ]);

    $user = User::factory()->create([
        'landmark' => 'Blue gate across the chapel',
        'allergies' => 'Peanuts',
        'delivery_area_id' => $area->id,
        'delivery_window' => '9AM - 12NN',
    ]);

    $this->actingAs($user)
        ->get('/onyx/profile')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('site/profile')
            ->where('user.landmark', 'Blue gate across the chapel')
            ->where('user.allergies', 'Peanuts')
            ->where('user.delivery_area_id', $area->id)
            ->where('user.delivery_window', '9AM - 12NN')
            ->has('areas', 1)
            ->where('areas.0.fee_label', '₱50.00')
            ->has('deliveryWindows'),
        );
});

test('updating profile details persists landmark, area, window and allergies', function () {
    Setting::create([
        'storefront' => null,
        'key' => 'delivery_window_options',
        'value' => ['1PM - 4PM', '4PM - 6PM'],
    ]);

    $area = DeliveryArea::factory()->create(['name' => 'Dasmariñas', 'fee' => 60.0]);

    $user = User::factory()->create();

    $response = $this->actingAs($user)->post('/leaf/profile', [
        'name' => 'Juan Dela Cruz',
        'phone' => '+63 917 000 0000',
        'address' => '34 Mabini Ave, Bacoor, Cavite',
        'landmark' => 'Beside the blue chapel',
        'allergies' => 'Peanuts, shellfish',
        'delivery_area_id' => (string) $area->id,
        'delivery_window' => '1PM - 4PM',
    ]);

    $response->assertRedirect('/leaf/profile?saved=1');

    $user->refresh();

    expect($user->landmark)->toBe('Beside the blue chapel')
        ->and($user->allergies)->toBe('Peanuts, shellfish')
        ->and($user->delivery_area_id)->toBe($area->id)
        ->and($user->delivery_window)->toBe('1PM - 4PM');
});

test('profile details validation rejects an unknown delivery area and window', function () {
    $area = DeliveryArea::factory()->create(['active' => false]);
    $user = User::factory()->create();

    $this->actingAs($user)
        ->from('/onyx/profile')
        ->post('/onyx/profile', [
            'name' => 'Juan Dela Cruz',
            'delivery_area_id' => $area->id,
            'delivery_window' => 'Midnight express',
        ])
        ->assertRedirect('/onyx/profile')
        ->assertSessionHasErrors(['delivery_area_id', 'delivery_window']);

    $user->refresh();

    expect($user->delivery_area_id)->toBeNull()
        ->and($user->delivery_window)->toBeNull();
});

test('profile details validation rejects a malformed phone and an over-long address', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->from('/onyx/profile')
        ->post('/onyx/profile', [
            'name' => 'Juan Dela Cruz',
            'phone' => 'call me maybe!',
            'address' => str_repeat('x', 501),
        ])
        ->assertRedirect('/onyx/profile')
        ->assertSessionHasErrors(['phone', 'address']);

    $user->refresh();

    expect($user->name)->not->toBe('Juan Dela Cruz');
});

test('a wrong current password fails and leaves the password unchanged', function () {
    $user = User::factory()->create(['password' => 'current-secret']);

    $this->actingAs($user)
        ->from('/onyx/profile')
        ->put('/onyx/profile/password', [
            'current_password' => 'not-the-password',
            'password' => 'brand-new-secret',
            'password_confirmation' => 'brand-new-secret',
        ])
        ->assertRedirect('/onyx/profile')
        ->assertSessionHasErrors(['current_password']);

    $user->refresh();

    expect(Hash::check('current-secret', $user->password))->toBeTrue()
        ->and(Hash::check('brand-new-secret', $user->password))->toBeFalse();
});

test('a correct current password changes the password', function () {
    $user = User::factory()->create(['password' => 'current-secret']);

    $response = $this->actingAs($user)->put('/onyx/profile/password', [
        'current_password' => 'current-secret',
        'password' => 'brand-new-secret',
        'password_confirmation' => 'brand-new-secret',
    ]);

    $response->assertRedirect('/onyx/profile?password-saved=1');
    $response->assertSessionHas('status', 'password-saved');

    $user->refresh();

    expect(Hash::check('brand-new-secret', $user->password))->toBeTrue();
});

test('the settings area is admin-only: customers get 403 on every settings route', function () {
    $customer = User::factory()->create();

    $this->actingAs($customer)->get('/settings/profile')->assertForbidden();
    $this->actingAs($customer)->get('/settings/security')->assertForbidden();
    $this->actingAs($customer)->put('/settings/password', [
        'current_password' => 'password',
        'password' => 'brand-new-secret',
        'password_confirmation' => 'brand-new-secret',
    ])->assertForbidden();
    $this->actingAs($customer)->get('/settings')->assertForbidden();
});

test('the settings area still works for admins', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get('/settings/profile')->assertOk();
    $this->followingRedirects()->get('/settings')->assertOk();
});
