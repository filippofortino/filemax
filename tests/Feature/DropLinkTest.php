<?php

declare(strict_types=1);

use App\Models\Drop;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->withoutVite();
    config(['inertia.testing.ensure_pages_exist' => false]);
});

it('keeps Drop links out of the Drops list and its counts', function (): void {
    $user = User::factory()->create();
    Drop::factory()->for($user)->create(['title' => 'Fiera']);
    Drop::factory()->for($user)->personal()->create();

    $this->actingAs($user)->get(route('drops.index'))->assertInertia(fn (Assert $page): Assert => $page
        ->has('drops.data', 1)->where('statusCounts.all', 1));
});

it('hides Drop links from the API', function (): void {
    $user = User::factory()->create();
    $link = Drop::factory()->for($user)->personal()->create();
    $this->withToken(plainToken($user));

    $this->getJson(route('api.drops.index'))->assertJsonCount(0, 'data');
    $this->getJson(route('api.drops.show', $link))->assertNotFound();
    $this->postJson(route('api.drops.close', $link))->assertNotFound();
});

it('refuses to close a Drop link like a Drop', function (): void {
    $user = User::factory()->create();
    $link = Drop::factory()->for($user)->personal()->create();

    $this->actingAs($user)->post(route('drops.close', $link))->assertNotFound();
    expect($link->fresh()->closed_at)->toBeNull();
});

it('treats a paused Drop link as not open but lets started uploads continue', function (): void {
    $link = Drop::factory()->personal()->create(['paused_at' => now()]);

    expect($link->isOpen())->toBeFalse()
        ->and($link->acceptsUploadsUntil())->toBeNull();
});

it('gives a turned off Drop link the same grace day as a closed Drop', function (): void {
    $link = Drop::factory()->personal()->create(['closed_at' => now()->subHour()]);

    expect($link->isOpen())->toBeFalse()
        ->and($link->acceptsUploadsUntil()->isFuture())->toBeTrue();
});

it('counts only live submissions created since midnight in the app timezone', function (): void {
    $this->travelTo(now('Europe/Rome')->setTime(10, 0));
    $link = Drop::factory()->personal()->create();
    $make = fn (array $attributes = []) => $link->submissions()->create([
        'user_id' => $link->user_id, 'organization_id' => $link->organization_id, 'title' => 't', ...$attributes,
    ]);
    $make();
    $make(['revoked_at' => now()]);
    $make()->forceFill(['created_at' => now()->subDay()])->save();

    expect($link->submissionsToday())->toBe(1);
});
