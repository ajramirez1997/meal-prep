<?php

use App\Enums\MealSelection;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('expects one delivery slot per day per meal', function () {
    $order = Order::factory()->create([
        'type' => OrderType::Subscription,
        'meals' => MealSelection::Both,
        'days' => 7,
    ]);

    expect($order->expectedDeliveryCount())->toBe(14);
});

it('counts progress from deliveries still counting towards the plan', function () {
    $order = Order::factory()->create([
        'type' => OrderType::Subscription,
        'meals' => MealSelection::Lunch,
        'days' => 5,
    ]);

    Delivery::factory()->count(2)->create([
        'order_id' => $order->id,
        'status' => 'delivered',
    ]);
    Delivery::factory()->create(['order_id' => $order->id, 'status' => 'skipped']);
    Delivery::factory()->create(['order_id' => $order->id, 'status' => 'pending']);

    expect($order->completedDeliveryCount())->toBe(2);
});

it('logs status changes through its relationship', function () {
    $order = Order::factory()->for(User::factory()->create())->create([
        'status' => OrderStatus::Unpaid,
    ]);

    $order->statusLogs()->create([
        'from_status' => 'unpaid',
        'to_status' => 'ongoing',
        'user_id' => null,
        'note' => 'Payment confirmed',
    ]);

    expect($order->statusLogs()->count())->toBe(1)
        ->and($order->statusLogs()->first()->to_status)->toBe('ongoing');
});
