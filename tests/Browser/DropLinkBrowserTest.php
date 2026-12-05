<?php

declare(strict_types=1);

use App\Models\Drop;
use App\Models\User;

it('turns on a Drop link from the Drops page', function (): void {
    $this->actingAs(User::factory()->create(['name' => 'Filippo Fortino']));

    $page = visit('/drops')->resize(1280, 1100)
        ->assertSee('Get a link that’s always open')
        ->assertSee(config('filemax.drop_domain').'/filippo')
        ->click('section[aria-labelledby="drop-link-title"] a:text-is("Turn on")')
        ->assertSee('Turn on your Drop link')
        ->assertSee('/filippo is available.')
        ->fill('#link-handle', 'filippo-studio')
        ->assertSee(config('filemax.drop_domain').'/filippo-studio is available.')
        ->click('button[type="submit"]:text-is("Turn on link")')
        ->assertSee('Your Drop link is on')
        ->assertSee('Always open · Any file type · up to 2 GB per file · senders confirm their email')
        ->assertValue('#share-link', route('drop-link.show', 'filippo-studio'))
        ->assertNoJavascriptErrors();

    expect(Drop::query()->where('personal', true)->sole()->handle)->toBe('filippo-studio')
        ->and($page->resize(390, 844)->script('() => document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue();
});

it('pauses and resumes from the card', function (): void {
    $user = User::factory()->create();
    $link = Drop::factory()->for($user)->personal('filippo')->create();
    $this->actingAs($user);

    visit('/drops')->resize(1280, 1100)
        ->assertSee('Your Drop link')
        ->click('section[aria-labelledby="drop-link-title"] button:text-is("Pause")')
        ->assertSee('Pause your Drop link?')
        ->click('[role="dialog"] button:text-is("Pause link")')
        ->assertSee('Paused since today')
        ->assertPresent('section[aria-labelledby="drop-link-title"] span:text-is("Paused")')
        ->click('section[aria-labelledby="drop-link-title"] button:text-is("Turn back on")')
        ->assertSee('Always open')
        ->assertNoJavascriptErrors();

    expect($link->fresh()->isPaused())->toBeFalse();
});

it('renames, pauses, unblocks and turns off from the settings page', function (): void {
    $user = User::factory()->create();
    $link = Drop::factory()->for($user)->personal('filippo')->create();
    $link->blockedSenders()->create(['email' => 'spam@example.com']);
    $this->actingAs($user);

    $page = visit('/drops/link')->resize(1280, 1100)
        ->assertSee('Drop link settings')
        ->fill('#link-handle', 'filippo-studio')
        ->assertSee('/filippo-studio is available.')
        ->assertSee('keeps forwarding there for 90 days')
        ->click('form button:text-is("Pause link")')
        ->click('[role="dialog"] button:text-is("Pause link")')
        ->assertSee('Drop link paused')
        ->assertValue('#link-handle', 'filippo-studio');

    expect($link->fresh())->handle->toBe('filippo')->isPaused()->toBeTrue();

    $page->click('form button:text-is("Turn back on")')
        ->assertSee('Drop link is on again')
        ->fill('#daily-limit', '40')
        ->click('button[aria-label="Unblock spam@example.com"]')
        ->assertSee('Sender unblocked')
        ->assertDontSee('Blocked '.now()->format('j M Y'))
        ->click('button[type="submit"]:text-is("Save changes")')
        ->assertSee('Settings saved')
        ->assertSee('This is your link now.');

    expect($link->fresh())->handle->toBe('filippo-studio')->daily_limit->toBe(40)->isPaused()->toBeFalse()
        ->and($link->blockedSenders()->count())->toBe(0);

    $page->click('section[aria-labelledby="link-off"] button:text-is("Turn off")')
        ->assertSee('Turn off your Drop link?')
        ->click('[role="dialog"] button:text-is("Turn off")')
        ->assertSee('Get a link that’s always open')
        ->assertPathIs('/drops')
        ->assertNoJavascriptErrors();

    expect($link->fresh()->closed_at)->not->toBeNull();
});
