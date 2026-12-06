# 032 — Personal Drop: an always-open link at drop.filemax.dev/{handle}

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

- **Status**: DONE (2026-12-05), commits 865f8da..5225d9c

**Goal:** A person turns on one permanent upload link, `drop.filemax.dev/{handle}`, that stays open until they pause it, with Drop-style limits plus anti-spam defaults (daily caps, email codes, blocking, and a daily summary email).

**Architecture:** A Personal Drop is a row in `drops` with `personal = true`, a nullable unique `handle`, `paused_at` and the anti-spam settings. `closes_at` becomes nullable. The existing submission, upload, finalize and Received pipeline is reused unchanged, and its public endpoints stay token-based and path-relative. Only the page `GET /{handle}` lives on the drop subdomain. Two small tables hold renamed or released handles for 90 days, and blocked sender emails.

**Tech Stack:** Laravel 13, PHP 8.5, Pest 5, Inertia v3 + React 19, Wayfinder, Tailwind v4, Hugeicons, shadcn base-nova (`components/ui`). One new JS dependency: `input-otp`, which needs the user's approval (Task 9).

**Spec:** the canvas page "Personal Drop", https://claude.ai/artifact/ViSGrvm7pMzFEH6VNCoWhJ#page-personal-drop (boards PD-*). This plan copies every value and line of copy an executor needs, because executors can't open the canvas. Where this plan and the older design plan file disagree, this plan wins.

## Global Constraints

- Name in the UI: "Drop link" ("Your Drop link", "Drop link settings", "Turn on your Drop link"). Code name: `DropLink` / `dropLink`.
- One Drop link per user at a time: a `drops` row with `personal = true` and `closed_at` null. Uploads go to the organization chosen on the form (`organization_id`), and the public page shows that org's `publicName()` and `branding()`.
- Handle: `^[a-z][a-z0-9-]{1,28}[a-z0-9]$` with no `--` (3–30 characters, starts with a letter, doesn't end with a hyphen). URL lookups are case-insensitive, and a non-lowercase URL redirects to the lowercase one.
- Reserved handles, defined as `Drop::RESERVED_HANDLES`: `admin, api, app, filemax, help, support, www, drop, drops, mail, login, logout, register, signup, settings, account, billing, about, terms, privacy, security, status, docs, blog, team, teams, received, transfers, secrets, storage, build, assets, static, drop-uploads, up, null, undefined`.
- Holds: renaming or turning off creates a `drop_handle_holds` row that lasts **90 days**. A hold blocks everyone except the user who owns it. A rename hold forwards (302) to the new handle while the link is open.
- Hold cap: one user may hold at most **3** live handles (`CheckDropHandle::MAX_HOLDS`). Renaming or turning on with a new handle is refused while they hold 3, with "You’ve changed your handle 3 times in the last 90 days. You can pick a new one on {date}." on `handle`, where the date is when the oldest hold expires. Taking back one of their own held handles is always allowed, and turning off is never refused.
- Pre-filled defaults on the turn-on form: title "Send files to {first name}", keep files **14** days (options 7, 14 or 30), **2 GB** per file (max 100 GB), **10 GB** per submission, **20** submissions a day (5–100), **3** a day from one sender (1–20), email code **on**, email me "A daily summary". File types: any. Custom extensions use the same rules as Drops (`^[a-z0-9]{1,16}$`, at most 20).
- Fixed limits:
  - Codes are 6 digits and expire after **10 minutes**. Only the latest code works.
  - Sending codes is limited to **1 per minute** and **5 per hour** per email, and **10 per hour** per network.
  - After **5** wrong codes, the sender waits **15 minutes**.
  - The existing `drop-submissions` limit (30/hour per network) still applies.
- Daily caps reset at midnight in `config('filemax.timezone')` (Europe/Rome).
  - The **link cap** counts this link's submissions created since that midnight with `revoked_at` null. Cancelled ones don't count, and creation is checked under `lockForUpdate` on the drop row.
  - The **sender cap** counts the same way when the email code is on: this link's submissions since that midnight with the same `sender_email` and `revoked_at` null. When the code is off there is no email, so it counts submission starts in a `RateLimiter` bucket keyed by network that decays at the next midnight.
- Pause stops new submissions. Uploads already started may finish (`acceptsUploadsUntil()` returns null for a Drop link that hasn't been turned off). Turning off sets `closed_at`, which gives the same 1-day grace as a closed Drop, and keeps every received transfer.
- Paused, unknown, held and reserved handles all return the **same** 404 response, `shared/unavailable` with `reason: 'link'`. It shows no owner and no organization.
- The handle page and its unavailable response send `X-Robots-Tag: noindex` and `Cache-Control: private, no-store`, and so does the unavailable response from `/d/{token}`. The rest of the app also answers on the drop host, because routes without a domain match any host. That is accepted: those pages need a session, and `/login` there behaves as it does on the main host.
- The public page always shows the owner's name. It ignores `show_name_on_transfers`, because the handle already names them.
- Email code off: no email field is shown, `sender_email` stays null, the sender cap counts by network, and blocking doesn't apply.
- Owner emails all respect `UserSettings::notify_drop_received`. Mode "each" uses the existing per-upload `DropReceived` email (still limited to 10 an hour). Mode "daily" sends one summary at **18:00** Rome time covering the **24 hours** before it, and nothing on days without uploads. The limit email goes out at most once a day, when the submission that fills the cap is created.
- Personal drops never appear in the Drops list, the Drops counts, `DropResource` or the API v1 Drops endpoints, which return 404 for them. API v1 Received does change: it shares `ReceivedTransferResource`, so for Drop link uploads `drop.closes_at` and `drop.closed_at` can be null, and it gains `drop.personal`, `sender_email`, `can_block` and `blocked`.
- New files are created with `php artisan make:* --no-interaction` (`make:migration`, `make:model -f`, `make:notification`, `make:command`, `make:request`, `make:class`), so the file names in this plan show intent and the migration's timestamp will differ.
- Copy uses curly quotes and apostrophes (’ “ ”), as the existing code does. Icons come only from Hugeicons.
- Config: `filemax.drop_domain` = `env('FILEMAX_DROP_DOMAIN', 'drop.'.parse_url(env('APP_URL', 'http://localhost'), PHP_URL_HOST))`. Tests reach the page through `route('drop-link.show', $handle)`, which produces the full domain URL.

## Review Focus

1. **A pause in the middle of an upload:** the sender's started upload still finishes and reaches the owner. → Task 4 test `lets uploads started before a pause finish`.
2. **A capitalised or trailing-slash URL** (`/Filippo`, `/filippo/`) lands on the right page and doesn't fall through to "unavailable". → Task 4 test `redirects a capitalised handle to the lowercase one`.
3. **The day boundary is Rome midnight, not UTC.** A submission at 00:30 Rome time (23:30 UTC the day before) counts toward the new day. → Task 4 test `resets the link cap at midnight Rome time`.
4. **Turning off and then on again within 90 days** with the same handle works for the owner and is blocked for everyone else. → Task 3 test `lets the owner reclaim a released handle`.
5. **A verified sender who reloads the page** doesn't need a second code in the same session, but the 3-a-day cap still applies. → Task 5 test `keeps a verified sender verified for the session` (the page gets `drop.verified_email`, and Task 9 skips the code step when it is set).

---

## File Structure

**Create**
- `database/migrations/2026_12_05_000001_add_drop_links.php`: the new `drops` columns, `transfers.sender_email`, `drop_handle_holds` and `drop_blocked_senders`.
- `app/Models/DropHandleHold.php`, `app/Models/DropBlockedSender.php`
- `app/Actions/CheckDropHandle.php`: returns a handle's status.
- `app/Actions/TurnOnDropLink.php`, `app/Actions/UpdateDropLink.php`, `app/Actions/TurnOffDropLink.php`
- `app/Http/Requests/DropLinkRequest.php`: shared by store and update.
- `app/Http/Controllers/DropLinkController.php` (create, store, edit, update, destroy), `PauseDropLinkController.php` (store, destroy), `DropHandleController.php` (`__invoke`), `DropBlockedSenderController.php` (store, destroy), `DropLinkPageController.php` (`__invoke`, public), `DropSenderController.php` (store, verify; public)
- `app/Http/Resources/DropLinkResource.php`
- `app/Notifications/DropSenderCode.php`, `DropLinkSummary.php`, `DropLinkLimitReached.php`
- `app/Console/Commands/SendDropLinkSummariesCommand.php`
- `routes/drop-domain.php`
- `resources/scripts/components/drop-fields.tsx`: size, file-type and extension fields extracted from `pages/drops/create.tsx`.
- `resources/scripts/components/drop-link-form.tsx`, `resources/scripts/pages/drops/link/create.tsx`, `resources/scripts/pages/drops/link/edit.tsx`
- `resources/scripts/components/ui/input-otp.tsx` (shadcn, Task 9)
- Tests: `tests/Feature/DropLinkTest.php` (owner side), `tests/Feature/DropLinkPublicTest.php` (public side), `tests/Feature/DropLinkMailTest.php`

**Modify**
- `app/Models/Drop.php`, `app/Models/User.php`, `app/Models/Transfer.php`, `database/factories/DropFactory.php`
- `app/Policies/TransferPolicy.php`
- `app/Http/Controllers/DropController.php`, `CloseDropController.php`, `Api/V1/DropController.php`, `Api/V1/CloseDropController.php`, `SharedDropController.php`, `DropSubmissionController.php`, `OrganizationMemberController.php`
- `app/Http/Requests/StoreDropSubmissionRequest.php`
- `app/Http/Resources/ReceivedTransferResource.php`
- `app/Notifications/DropReceived.php`
- `app/Providers/AppServiceProvider.php` (rate limiters)
- `config/filemax.php`, `routes/web.php`, `routes/drops.php`, `routes/shared.php`, `routes/console.php`
- `resources/scripts/pages/drops/index.tsx`, `pages/drops/create.tsx`, `pages/shared/drop.tsx`, `pages/shared/unavailable.tsx`, `pages/received/show.tsx`, plus the matching types in `resources/scripts/types`

---

### Task 1: Schema, model, and keeping personal drops out of the Drop surfaces

**Files:**
- Create: `database/migrations/2026_12_05_000001_add_drop_links.php`, `app/Models/DropHandleHold.php`, `app/Models/DropBlockedSender.php`, `database/factories/DropHandleHoldFactory.php`
- Modify: `app/Models/Drop.php`, `app/Models/User.php`, `app/Models/Transfer.php`, `database/factories/DropFactory.php`, `app/Policies/TransferPolicy.php`, `app/Http/Controllers/DropController.php`, `CloseDropController.php`, `Api/V1/DropController.php`, `Api/V1/CloseDropController.php`, `app/Http/Resources/ReceivedTransferResource.php`, `DropSubmissionController.php` (finalize response), `app/Notifications/DropReceived.php` (closes_at null-safe)
- Test: `tests/Feature/DropLinkTest.php`

**Interfaces:**
- Produces:
  - **`drops` columns:** `personal` bool default false; `handle` string(30) nullable unique; `paused_at` timestamp nullable; `require_email_code` bool default true; `daily_limit` unsignedSmallInteger nullable; `sender_daily_limit` unsignedTinyInteger nullable; `notify_each_upload` bool default false; `closes_at` changed to nullable.
  - **`transfers.sender_email`:** string(254), nullable.
  - **`drop_handle_holds`:** uuid `id`, `handle` string(30) unique, `user_id` FK cascade, `drop_id` nullable FK null-on-delete, `expires_at`, timestamps.
  - **`drop_blocked_senders`:** uuid `id`, `drop_id` FK cascade, `email` string(254), timestamps, unique(`drop_id`, `email`).
  - **`Drop`:**
    - `RESERVED_HANDLES` (list from Global Constraints) and `HANDLE_PATTERN = '/^[a-z][a-z0-9-]{1,28}[a-z0-9]$/'`
    - `isPaused(): bool`, `linkUrl(): ?string` (returns `route('drop-link.show', $this->handle)` when a handle is set)
    - `closesAt` handling: `closedAt(): ?CarbonInterface`, `acceptsUploadsUntil(): ?CarbonInterface`
    - `isOpen()` is true when `closed_at` and `paused_at` are null and `closes_at` is null or in the future.
    - `submissionsToday(): int` counts the cap as defined in Global Constraints. `startOfToday(): CarbonInterface` returns Rome midnight converted to UTC.
    - `blockedSenders(): HasMany`
  - **`User::dropLink(): HasOne<Drop>`:** `personal = true` and `closed_at` null.
  - **`Transfer`:** `sender_email` is fillable.
  - **`DropFactory::personal(string $handle = 'filippo')`:** sets `personal`, `handle`, `closes_at` null, `daily_limit` 20, `sender_daily_limit` 3, `keep_days` 14.

- [ ] **Step 1: Write the failing tests**

```php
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
    Sanctum::actingAs($user);

    $this->getJson(route('api.v1.drops.index'))->assertJsonCount(0, 'data');
    $this->getJson(route('api.v1.drops.show', $link))->assertNotFound();
    $this->postJson(route('api.v1.drops.close', $link))->assertNotFound();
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
```

Check the API route names with `php artisan route:list --path=api/v1/drops`, and the Sanctum import against an existing API test.

- [ ] **Step 2: Run them and see them fail**

Run: `php artisan test --compact tests/Feature/DropLinkTest.php`
Expected: FAIL (the `personal()` state doesn't exist yet).

- [ ] **Step 3: Implement**

- **Migration:** `closes_at` becomes `->nullable()->change()`.
- **Exclude personal drops:**
  - In `DropController::index` and `Api/V1/DropController::index`, add `->where('personal', false)` to the base query.
  - API `show`, web `CloseDropController` and API `CloseDropController` each start with `abort_if($drop->personal, 404)`.
- **`TransferPolicy::submit`:** compare against `acceptsUploadsUntil()` only when it isn't null.
- **Remaining `closes_at` readers:** `ReceivedTransferResource` (whose `drop` block also gains `personal`), the finalize response in `DropSubmissionController::update` and `DropReceived` use `?->toIso8601String()`. The frontend readers of these fields are updated in Task 9. `DropReceived` already shows its "stays open until" line only when the Drop is open, so guard it with `closes_at !== null`.
- **`DropResource`:** stays non-null, because personal drops never reach it.

- [ ] **Step 4: Run them and see them pass, together with the existing Drop suites**

Run: `php artisan test --compact tests/Feature/DropLinkTest.php tests/Feature/DropTest.php tests/Feature/DropUploadTest.php tests/Feature/ReceivedTest.php`
Expected: PASS

- [ ] **Step 5: Commit**: `feat(drop-link): schema and model for personal Drop links`

---

### Task 2: Handle rules, the availability check, and turning the link on

**Files:**
- Create: `app/Actions/CheckDropHandle.php`, `app/Actions/TurnOnDropLink.php`, `app/Http/Requests/DropLinkRequest.php`, `app/Http/Controllers/DropLinkController.php` (create, store), `app/Http/Controllers/DropHandleController.php`
- Modify: `routes/drops.php`, `config/filemax.php`
- Test: `tests/Feature/DropLinkTest.php`

**Interfaces:**
- Consumes: Task 1's columns, `User::dropLink()`, `DropHandleHold`.
- Produces:
  - **`CheckDropHandle::handle(string $handle, User $user): string`:** returns `'invalid' | 'reserved' | 'taken' | 'current' | 'available'`.
    - `reserved` covers `RESERVED_HANDLES` and any unexpired hold owned by another user.
    - `taken` means another user's live handle.
    - `current` means the user's own live handle.
  - **`CheckDropHandle::suggestions(string $handle, User $user): list<string>`:** up to 2 available candidates from `{handle}-{slug(last name)}`, `{slug(first name)}-{slug(last name)}` and `{slug(first name)}-{slug(org name)}`, each 30 characters at most.
  - **`TurnOnDropLink::handle(User $user, array $data): Drop`:** `$data` is `array{handle: string, organization_id: string, title: string, instructions?: ?string, keep_days: int, max_file_size?: ?int, max_submission_size?: ?int, file_types?: list<string>, extensions?: list<string>, require_email_code: bool, daily_limit: int, sender_daily_limit: int, notify_each_upload: bool}`.
  - **`DropLinkRequest`:** the rules for that shape.
    - `handle`: required, string, regex `HANDLE_PATTERN`, `not_regex:/--/`, plus an `after()` check that `CheckDropHandle` returns `available` or `current`. The error messages are the copy below.
    - `organization_id`: exists among the user's organizations.
    - `keep_days`: in 7, 14 or 30.
    - `daily_limit`: integer 5–100. `sender_daily_limit`: integer 1–20.
    - Sizes: same as `StoreDropRequest` (`max_file_size` at most `Drop::MAX_FILE_SIZE`; `max_submission_size` gte).
    - `file_types` and `extensions`: copy from `StoreDropRequest`, including the `prepareForValidation` normalisation.
  - **Routes** (inside the `auth`, `verified`, `drops.` group, registered before `/{drop}/close`):
    - `GET drops/link/create` → `drops.link.create`
    - `POST drops/link` → `drops.link.store`
    - `GET drops/link/handle?handle=` → `drops.link.handle`, returns JSON `{status, message, suggestions}`

Handle messages, shown under the field and returned by the check endpoint:
- available: "drop.filemax.dev/{handle} is available."
- current: "This is your link now."
- taken: "Someone already uses {handle}."
- reserved: "{handle} is reserved. Pick another name."
- invalid: "Use 3 to 30 lowercase letters, numbers or hyphens, starting with a letter."

Build the domain part from `config('filemax.drop_domain')`. Never hard-code it.

- [ ] **Step 1: Write the failing tests**

```php
it('reports each handle status', function (string $handle, string $status): void {
    $owner = User::factory()->create();
    Drop::factory()->for(User::factory())->personal('giulia')->create();
    DropHandleHold::factory()->create(['handle' => 'held', 'expires_at' => now()->addDays(30)]);

    $this->actingAs($owner)->getJson(route('drops.link.handle', ['handle' => $handle]))->assertOk()->assertJsonPath('status', $status);
})->with([
    ['filippo', 'available'], ['giulia', 'taken'], ['admin', 'reserved'], ['held', 'reserved'],
    ['fi', 'invalid'], ['9lives', 'invalid'], ['ends-', 'invalid'], ['a--b', 'invalid'], ['Filippo', 'invalid'],
]);

it('turns on a Drop link with the defaults', function (): void {
    $user = User::factory()->create(['name' => 'Filippo Fortino']);

    $this->actingAs($user)->post(route('drops.link.store'), newDropLinkInput(['handle' => 'filippo']))->assertRedirect(route('drops.index'));

    expect($user->dropLink)->handle->toBe('filippo')->personal->toBeTrue()->closes_at->toBeNull()
        ->daily_limit->toBe(20)->sender_daily_limit->toBe(3)->require_email_code->toBeTrue();
});

it('allows one Drop link per person', function (): void {
    $user = User::factory()->create();
    Drop::factory()->for($user)->personal('filippo')->create();

    $this->actingAs($user)->post(route('drops.link.store'), newDropLinkInput(['handle' => 'other']))->assertRedirect(route('drops.index'));
    expect(Drop::query()->where('personal', true)->count())->toBe(1);
});

it('rejects an organization the user is not in', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('drops.link.store'), newDropLinkInput(['organization_id' => Organization::factory()->create()->id]))
        ->assertSessionHasErrors('organization_id');
});

it('reserves every single-segment path the app already answers', function (): void {
    $paths = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route): bool => $route->getDomain() === null && preg_match('#^[a-z0-9-]+$#', $route->uri()) === 1)
        ->map(fn ($route): string => $route->uri())
        ->filter(fn (string $uri): bool => preg_match(Drop::HANDLE_PATTERN, $uri) === 1)
        ->unique();

    expect($paths->diff(Drop::RESERVED_HANDLES)->values()->all())->toBe([]);
});

it('turns a race for the same handle into a validation error', function (): void { /* insert the row between validation and create, by hooking Drop::creating; expect the session error 'handle' => 'Someone already uses filippo.' */ });
```

`newDropLinkInput(array $overrides = [])` lives at the top of `DropLinkTest.php`, shaped like `newDropInput` in `DropTest.php`, with the defaults from Global Constraints. Create `DropHandleHold::factory()` if no factory exists. When the reserved-path test fails, add the missing paths to `RESERVED_HANDLES` rather than changing the test.

- [ ] **Step 2: Run them and see them fail**

Run: `php artisan test --compact tests/Feature/DropLinkTest.php --filter="handle|turns on|one Drop link|organization"`
Expected: FAIL (the route isn't defined).

- [ ] **Step 3: Implement**

- **Controllers:**
  - `DropLinkController::create` redirects to `drops.index`, where the card shows the link, when the user already has a link. Otherwise it renders `drops/link/create` with:
    - `fileTypes`
    - `organizations` (id, name) and `defaults` (the Global Constraints values)
    - `dropDomain`
  - `store` uses `TurnOnDropLink`, flashes the toast "Your Drop link is on" / "People can send you files at drop.filemax.dev/{handle}.", and redirects to `drops.index`.
- **`TurnOnDropLink`:**
  - Locks the user row (`lockForUpdate`, as `OrganizationMemberController` does). If a link exists, it throws `HttpResponseException(redirect()->route('drops.index'))`.
  - Deletes an expired hold, or the user's own hold, on that handle.
  - Creates the drop with `closes_at` null.
  - Catches `UniqueConstraintViolationException` and turns it into a `ValidationException` on `handle` with the "taken" message.

- [ ] **Step 4: Run them and see them pass**

Run: `php artisan test --compact tests/Feature/DropLinkTest.php`
Expected: PASS

- [ ] **Step 5: Commit**: `feat(drop-link): claim a handle and turn the link on`

---

### Task 3: Settings, renaming, pause and resume, turning off, and member removal

**Files:**
- Create: `app/Actions/UpdateDropLink.php`, `app/Actions/TurnOffDropLink.php`, `app/Http/Controllers/PauseDropLinkController.php`, `app/Http/Resources/DropLinkResource.php`
- Modify: `DropLinkController.php` (edit, update, destroy), `routes/drops.php`, `OrganizationMemberController.php`
- Test: `tests/Feature/DropLinkTest.php`

**Interfaces:**
- Consumes: `CheckDropHandle`, `DropLinkRequest`, `User::dropLink()`.
- Produces:
  - **`UpdateDropLink::handle(Drop $link, array $data): Drop`:** same `$data` shape as `TurnOnDropLink`. When the handle changes, it `updateOrCreate`s a hold on the old handle with `{user_id, drop_id: $link->id, expires_at: now()+90d}`. Like `TurnOnDropLink`, it deletes an expired hold, or the user's own hold, on the new handle, and turns a `UniqueConstraintViolationException` into the "taken" error on `handle`.
  - **`TurnOffDropLink::handle(Drop $link): void`:** sets `closed_at = now()`, `paused_at = null` and `handle = null`, and creates the hold `{user_id, drop_id: null, expires_at: now()+90d}`. Received transfers stay.
  - **`DropLinkResource`**, used by the edit page and the Drops card:
    - Link: `{handle, url, title, instructions, organization: {id, name}, paused_at, keep_days, max_file_size, max_submission_size, file_types, extensions, require_email_code, daily_limit, sender_daily_limit, notify_each_upload}`
    - Activity: `today: int` (`submissionsToday()`), `last_7_days: {count, size}` (ready submissions), `latest: ?{sender_name, sender_email, received_at}`
    - Blocked senders: `blocked: list<{id, email, created_at}>`
  - **Routes:**
    - `GET drops/link` → `drops.link.edit`
    - `PUT drops/link` → `drops.link.update`
    - `DELETE drops/link` → `drops.link.destroy`
    - `POST drops/link/pause` → `drops.link.pause`
    - `DELETE drops/link/pause` → `drops.link.resume`
    - Each route resolves `$request->user()->dropLink` or returns 404.

Toasts:
- Pause: "Drop link paused" / "People who open it see that it isn’t accepting files."
- Resume: "Drop link is on again" / "drop.filemax.dev/{handle} accepts files."
- Save: "Settings saved"
- Turn off: "Drop link turned off" / "Files you’ve received stay in Received. drop.filemax.dev/{handle} stays reserved for you for 90 days."

- [ ] **Step 1: Write the failing tests**

```php
it('renames and holds the old handle for 90 days', function (): void {
    $this->freezeTime();
    $user = User::factory()->create();
    $link = Drop::factory()->for($user)->personal('filippo')->create();

    $this->actingAs($user)->put(route('drops.link.update'), newDropLinkInput(['handle' => 'filippo-fortino']))->assertRedirect();

    expect($link->fresh()->handle)->toBe('filippo-fortino')
        ->and(DropHandleHold::query()->where('handle', 'filippo')->first())
        ->drop_id->toBe($link->id)->expires_at->equalTo(now()->addDays(90))->toBeTrue();
});

it('pauses and resumes', function (): void { /* POST pause → paused_at set; DELETE pause → null */ });

it('lets uploads started before a pause finish', function (): void {
    $link = Drop::factory()->personal()->create(['require_email_code' => false]);
    // Start a submission (Task 4's helper startLinkSubmission), pause the link, then sign, upload, complete and finalize: each assertOk.
})->todo('written in Task 4, in DropLinkPublicTest.php');

it('keeps received files when the link is turned off', function (): void {
    $user = User::factory()->create();
    $link = Drop::factory()->for($user)->personal('filippo')->create();
    $received = Transfer::factory()->for($user)->create(['drop_id' => $link->id, 'status' => 'ready']);

    $this->actingAs($user)->delete(route('drops.link.destroy'))->assertRedirect(route('drops.index'));

    expect($received->fresh())->not->toBeNull()
        ->and($link->fresh())->handle->toBeNull()->closed_at->not->toBeNull()
        ->and($user->fresh()->dropLink)->toBeNull()
        ->and(DropHandleHold::query()->where('handle', 'filippo')->value('user_id'))->toBe($user->id);
});

it('lets the owner reclaim a released handle', function (): void {
    // Turn off 'filippo', then: the same user's store with 'filippo' succeeds; another user's check returns 'reserved'.
});

it('turns off the link when its owner leaves the receiving organization', function (): void {
    // Admin removes the member through OrganizationMemberController::destroy (use the route DropTest uses).
    // Expect the link closed, the handle null and a hold created; a link pointed at another org stays untouched.
});
```

- [ ] **Step 2: Run them and see them fail**

Run: `php artisan test --compact tests/Feature/DropLinkTest.php`
Expected: the new tests FAIL.

- [ ] **Step 3: Implement**

- **Controllers:**
  - `edit` renders `drops/link/edit` with `link: DropLinkResource`, plus `fileTypes`, `organizations` and `dropDomain`.
  - `update` and `destroy` use the actions.
  - `PauseDropLinkController` sets and clears `paused_at`.
- **`OrganizationMemberController::destroy`:** inside its transaction, after the existing Drops update, run `TurnOffDropLink` on `$user->dropLink` when its `organization_id` is this org. The existing `closes_at > now()` query keeps handling regular Drops.

- [ ] **Step 4: Run them and see them pass**

Run: `php artisan test --compact tests/Feature/DropLinkTest.php tests/Feature/DropTest.php`
Expected: PASS, apart from the one `todo`.

- [ ] **Step 5: Commit**: `feat(drop-link): settings, rename holds, pause and turn off`

---

### Task 4: The public page on the drop domain, submissions and daily caps

**Files:**
- Create: `routes/drop-domain.php`, `app/Http/Controllers/DropLinkPageController.php`
- Modify: `routes/web.php` (require `drop-domain.php` **before every other route file**), `SharedDropController.php`, `DropSubmissionController.php` (`store`), `StoreDropSubmissionRequest.php`, `pages/shared/unavailable.tsx` (the `reason: 'link'` copy only; the UI work is in Task 9)
- Test: `tests/Feature/DropLinkPublicTest.php`

**Interfaces:**
- Consumes: `Drop::isOpen()`, `submissionsToday()`, `startOfToday()`, `DropHandleHold`.
- Produces:
  - **Routes:** `Route::domain(config('filemax.drop_domain'))`, with:
    - `GET /`, which redirects to `config('app.url')`
    - `GET /{handle}` → `DropLinkPageController` named `drop-link.show`, where `handle` is `[A-Za-z0-9-]+`
  - **Page props:** `DropLinkPageController` renders `shared/drop` with the same `drop` prop shape `SharedDropController` builds, plus:
    - `personal: true`, `handle`, `require_email_code`
    - `limit_reached: 'link' | null` (`'link'` when `submissionsToday() >= daily_limit`)
    - the owner (name and avatar)
    - `open: true`, `closes_at: null`
  - **Submission errors:** the store response for personal drops can be a `429` with JSON `{message, reason: 'link_limit' | 'sender_limit'}`.
  - **Test helper** in `DropLinkPublicTest.php`: `startLinkSubmission(Drop $link, array $overrides = []): TestResponse` (POST `shared.drops.submissions.store` with the link's token).

How `GET /{handle}` resolves:
1. If the lowercase form differs, redirect to it.
2. A live handle (`personal`, `closed_at` null) that is open gets the page.
3. A live handle that is paused gets the unavailable response.
4. An unexpired hold whose `drop_id` points at an open link with a handle gets a 302 to that link's URL.
5. Everything else gets the unavailable response.

The unavailable response is `Inertia::render('shared/unavailable', ['reason' => 'link'])` with status 404. Every branch sets `X-Robots-Tag: noindex` and `Cache-Control: private, no-store`.

`SharedDropController::show` for a personal drop redirects to `linkUrl()` when it is open, and otherwise returns the same unavailable response.

`DropSubmissionController::store` for personal drops:
- Take `lockForUpdate` on the drop row instead of `sharedLock`.
- Return 410 when the link is not open (paused).
- Reject with `link_limit` when `submissionsToday() >= daily_limit`.
- Reject with `sender_limit` when the sender bucket has `sender_daily_limit` attempts, and otherwise hit it with a decay of seconds until the next Rome midnight. The sender key is the network while the email code is off; Task 5 switches it to the verified email.
- Save `sender_email` (null in this task).

Error copy, which Task 9 also shows:
- `link_limit`: "Try again tomorrow" / "{first name} has received a lot of files today, so this link is taking a break. It opens again at midnight, Rome time."
- `sender_limit`: "You’ve sent a lot today" / "You’ve already sent {first name} files {n} times today. You can send more tomorrow, or ask {first name} for a Drop just for you."
- Unavailable: "This link isn’t accepting files right now" / "It may be paused, or the address may be mistyped. If someone asked you for files, check the link with them."

- [ ] **Step 1: Write the failing tests**

```php
it('shows an open Drop link with its owner and organization', function (): void {
    $owner = User::factory()->create(['name' => 'Filippo Fortino']);
    $owner->settings->update(['show_name_on_transfers' => false]);
    Drop::factory()->for($owner)->personal('filippo')->create();

    $this->get(route('drop-link.show', 'filippo'))->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex')
        ->assertInertia(fn (Assert $page): Assert => $page->component('shared/drop')
            ->where('drop.personal', true)->where('drop.owner.name', 'Filippo Fortino')->where('drop.closes_at', null));
});

it('answers paused, unknown and held handles identically', function (): void {
    Drop::factory()->personal('paused')->create(['paused_at' => now()]);
    DropHandleHold::factory()->create(['handle' => 'released', 'drop_id' => null, 'expires_at' => now()->addDays(10)]);

    foreach (['paused', 'nobody', 'released', 'admin'] as $handle) {
        // Inertia payloads carry the request URL, so compare the component and props rather than raw bodies.
        $this->get(route('drop-link.show', $handle))->assertNotFound()->assertHeader('X-Robots-Tag', 'noindex')
            ->assertInertia(fn (Assert $page): Assert => $page->component('shared/unavailable')->where('reason', 'link')->missing('drop')->missing('branding'));
    }
});

it('forwards a renamed handle while the link is open', function (): void { /* hold 'filippo' → link 'filippo-fortino' gives a redirect to route('drop-link.show', 'filippo-fortino'); paused gives 404 */ });

it('redirects a capitalised handle to the lowercase one', function (): void {
    $this->get(route('drop-link.show', 'Filippo'))->assertRedirect(route('drop-link.show', 'filippo'));
});

it('does not serve handles on the main domain', function (): void {
    Drop::factory()->personal('filippo')->create();
    $this->get(url('/filippo'))->assertNotFound();
});

it('sends the /d/{token} address of a Drop link to its handle', function (): void { /* open gives a redirect to linkUrl(); paused gives 404 'shared/unavailable' */ });

it('accepts a submission without a code when the owner turned codes off', function (): void {
    $link = Drop::factory()->personal()->create(['require_email_code' => false]);
    startLinkSubmission($link)->assertCreated();
});

it('refuses a paused link', function (): void { /* 410 */ });

it('stops at the daily link cap and says so on the page', function (): void {
    $link = Drop::factory()->personal('filippo')->create(['require_email_code' => false, 'daily_limit' => 5, 'sender_daily_limit' => 20]);
    Transfer::factory()->count(5)->create(['drop_id' => $link->id, 'user_id' => $link->user_id]);

    startLinkSubmission($link)->assertStatus(429)->assertJsonPath('reason', 'link_limit');
    $this->get(route('drop-link.show', 'filippo'))->assertInertia(fn (Assert $page): Assert => $page->where('drop.limit_reached', 'link'));
});

it('does not count cancelled submissions toward the cap', function (): void { /* 5 with revoked_at set → still accepts */ });

it('resets the link cap at midnight Rome time', function (): void {
    $this->travelTo(Carbon::parse('2026-12-05 22:30', 'UTC')); // 23:30 in Rome
    // Fill the cap and expect 429, then travel to 23:05 UTC (00:05 in Rome) and expect 201.
});

it('caps one sender at their daily limit', function (): void { /* sender_daily_limit 2, codes off: 2 created, the 3rd gives 429 sender_limit */ });
```

Also replace Task 3's `todo` with the real pause-mid-upload test here, using `startLinkSubmission` and the `putDropPart` pattern from `DropUploadTest.php`.

- [ ] **Step 2: Run them and see them fail**

Run: `php artisan test --compact tests/Feature/DropLinkPublicTest.php`
Expected: FAIL (the route `drop-link.show` isn't defined).

- [ ] **Step 3: Implement** as described in Interfaces. `StoreDropSubmissionRequest::authorize` already returns 410 for a closed Drop. Leave it, and make sure it treats a paused link as closed through `isOpen()`.

- [ ] **Step 4: Run them and see them pass**

Run: `php artisan test --compact tests/Feature/DropLinkPublicTest.php tests/Feature/DropUploadTest.php`
Expected: PASS

- [ ] **Step 5: Commit**: `feat(drop-link): public page on the drop domain with daily caps`

---

### Task 5: Sender email codes and blocked senders

**Files:**
- Create: `app/Http/Controllers/DropSenderController.php`, `app/Notifications/DropSenderCode.php`
- Modify: `routes/shared.php`, `app/Providers/AppServiceProvider.php`, `DropSubmissionController.php` (`store`), `StoreDropSubmissionRequest.php`
- Test: `tests/Feature/DropLinkPublicTest.php`

**Interfaces:**
- Consumes: Task 4's store path, `Drop::blockedSenders()`.
- Produces:
  - **Request a code:** `POST d/{drop:token}/sender` → `shared.drops.sender.store`, with middleware `throttle:drop-sender-codes`.
    - Body `{email}`, required, `email:rfc`, max 254, lowercased.
    - Responds `202 {sent: true, resend_in: 60}`.
    - Responds the same whether or not that email has reached the sender cap today, so the cap isn't revealed before the code. The cap applies when an upload starts, which responds `429 {reason: 'sender_limit'}`.
  - **Verify it:** `POST d/{drop:token}/sender/verify` → `shared.drops.sender.verify`.
    - Body `{code}` (6 digits). Success responds `200 {verified: true}`.
    - Errors use `{reason}`:
      - `422 reason: 'wrong'` with `tries_left`
      - `422 reason: 'expired'`
      - `429 reason: 'too_many_tries'`
  - **Session keys:**
    - `drop_sender_pending.{drop_id}` holds the email a code was sent to.
    - `drop_senders.{drop_id}` holds the verified email.
  - **Cache:** `drop-code:{drop_id}:{sha1(email)}` holds `Hash::make(code)` for a TTL of 600 s. A new code overwrites the old one.
  - **Wrong tries:** `RateLimiter` key `drop-code-tries:{drop_id}:{sha1(email)}`, 5 attempts, decay 900 s.
  - **`RateLimiter::for('drop-sender-codes')`** returns three limits:
    - `Limit::perMinute(1)` by email
    - `Limit::perHour(5)` by email
    - `Limit::perHour(10)` by `$this->network(ip)`
    - Each responds with JSON 429 "Too many codes requested. Try again later."
  - **Page prop:** `DropLinkPageController` adds `drop.verified_email: ?string`, read from `session('drop_senders.{drop_id}')`.
  - **`DropSenderCode`** is a Notification sent on demand with `Notification::route('mail', $email)->notify(new DropSenderCode($drop, $code))`.

Rules:
- A blocked email or a paused link gives the same 202 as a normal request, and no code is sent.
- When the link has `require_email_code`, `store` takes `sender_email` from `session('drop_senders.{drop_id}')`, never from the request. With no verified email it responds 403 `{message: 'Confirm your email first.'}` before any row is written.
- `store` also re-checks the block list, and a blocked email gets the same 403.
- With the code on, the sender cap counts this link's submissions since Rome midnight with that `sender_email` and `revoked_at` null, under the same row lock, instead of the network bucket.

The code email, from board PD-Mail-Code:
- Subject: "{code} is your code to send files to {owner name}"
- Heading: "Confirm your email"
- Body:
  - "Enter this code on the upload page to send your files to {owner name} at {organization public name}."
  - The code, in a large monospace block.
  - "It expires in 10 minutes. Only the latest code works."
  - "Didn’t try to send files to {owner first name}? You can ignore this email: nothing is sent without this code."

Build it with `MailMessage`, following the line style of `DropReceived::toMail`.

- [ ] **Step 1: Write the failing tests**

```php
it('sends a 6-digit code and verifies it', function (): void {
    Notification::fake();
    $link = Drop::factory()->personal()->create();

    $this->postJson(route('shared.drops.sender.store', $link->token), ['email' => 'Giulia@StudioRossi.it'])->assertStatus(202);

    $code = null;
    Notification::assertSentOnDemand(DropSenderCode::class, function (DropSenderCode $mail, array $channels, object $notifiable) use (&$code): bool {
        $code = $mail->code;
        return $notifiable->routes['mail'] === 'giulia@studiorossi.it' && preg_match('/^\d{6}$/', $code) === 1;
    });
    $this->postJson(route('shared.drops.sender.verify', $link->token), ['code' => $code])->assertOk();
    startLinkSubmission($link, ['sender_email' => 'spoofed@evil.test'])->assertCreated();

    expect(Transfer::query()->latest()->value('sender_email'))->toBe('giulia@studiorossi.it');
});

it('refuses a submission before the email is confirmed', function (): void {
    $link = Drop::factory()->personal()->create();
    startLinkSubmission($link, ['sender_email' => 'giulia@studiorossi.it'])->assertForbidden();
    expect(Transfer::query()->count())->toBe(0);
});

it('rejects wrong and expired codes and locks after five tries', function (): void { /* 'wrong' with tries_left 4…; after the 5th, 429 too_many_tries; travel 11 min, then a correct old code gives 'expired' */ });

it('keeps only the latest code', function (): void { /* send twice (travel 61 s between); the first code gives 'wrong' */ });

it('throttles code requests per email and per network', function (): void { /* 2nd within a minute: 429; 11 different emails from one IP within an hour: the 11th gives 429 */ });

it('answers a blocked sender like anyone else but sends nothing', function (): void {
    Notification::fake();
    $link = Drop::factory()->personal()->create();
    $link->blockedSenders()->create(['email' => 'offers@quick-print-deals.biz']);

    $blocked = $this->postJson(route('shared.drops.sender.store', $link->token), ['email' => 'offers@quick-print-deals.biz']);
    $normal = $this->postJson(route('shared.drops.sender.store', $link->token), ['email' => 'giulia@studiorossi.it']);

    expect($blocked->status())->toBe($normal->status())->and($blocked->json())->toBe($normal->json());
    Notification::assertSentOnDemandTimes(DropSenderCode::class, 1);
});

it('keeps a verified sender verified for the session', function (): void { /* verify once, 3 submissions created, the 4th gives 429 sender_limit, with no second code needed */ });
```

- [ ] **Step 2: Run them and see them fail**

Run: `php artisan test --compact tests/Feature/DropLinkPublicTest.php --filter="code|confirmed|blocked|verified"`
Expected: FAIL

- [ ] **Step 3: Implement.** Generate the code with `random_int(0, 999999)` zero-padded to 6 digits, and compare it with `Hash::check`. Expose it on the notification as `public readonly string $code`.

- [ ] **Step 4: Run them and see them pass**

Run: `php artisan test --compact tests/Feature/DropLinkPublicTest.php`
Expected: PASS

- [ ] **Step 5: Commit**: `feat(drop-link): sender email codes and the block list`

---

### Task 6: Blocking from Received and unblocking from settings

**Files:**
- Create: `app/Http/Controllers/DropBlockedSenderController.php`
- Modify: `routes/drops.php`, `ReceivedTransferResource.php`
- Test: `tests/Feature/DropLinkTest.php`

**Interfaces:**
- Consumes: `DropBlockedSender`, Task 3's `DropLinkResource.blocked`.
- Produces:
  - **Block:** `POST transfers/received/{transfer}/block` → `received.block`.
    - Authorized by `TransferPolicy::view` (the existing received-detail policy). Also needs the transfer's drop to be `personal` with `sender_email` set; otherwise 404.
    - `firstOrCreate`s the block on that drop.
    - Toast: "Sender blocked" / "Nothing {email} sends through your Drop link will reach you."
  - **Unblock:** `DELETE drops/link/blocked/{blockedSender}` → `drops.link.blocked.destroy`. Owner only; 404 otherwise. Toast: "Sender unblocked".
  - **`ReceivedTransferResource`** gains:
    - `sender_email`
    - `can_block: bool` (personal, `sender_email` set, not yet blocked)
    - `blocked: bool`

- [ ] **Step 1: Write the failing tests**: one test each for blocking from Received, a second block being idempotent, refusing someone else's transfer, refusing a regular Drop's transfer, unblocking, and refusing another owner's unblock.
- [ ] **Step 2: Run them and see them fail**: `php artisan test --compact tests/Feature/DropLinkTest.php --filter=block`
- [ ] **Step 3: Implement**
- [ ] **Step 4: Run them and see them pass**: `php artisan test --compact tests/Feature/DropLinkTest.php tests/Feature/ReceivedTest.php`
- [ ] **Step 5: Commit**: `feat(drop-link): block senders from Received`

---

### Task 7: Owner emails: per upload, the daily summary, and the limit

**Files:**
- Create: `app/Notifications/DropLinkSummary.php`, `app/Notifications/DropLinkLimitReached.php`, `app/Console/Commands/SendDropLinkSummariesCommand.php`
- Modify: `app/Notifications/DropReceived.php`, `DropSubmissionController.php` (`update` and `store`), `routes/console.php`
- Test: `tests/Feature/DropLinkMailTest.php`

**Interfaces:**
- Consumes: `Drop::submissionsToday()`, `linkUrl()`, `transfers.sender_email`.
- Produces:
  - **`DropLinkSummary(Drop $link, Collection<Transfer> $transfers)`**
  - **`DropLinkLimitReached(Drop $link)`**
  - **Command** `filemax:send-drop-link-summaries`, scheduled `->dailyAt('18:00')->timezone(config('filemax.timezone'))->withoutOverlapping()`.

When each email is sent:
- **Finalize:** for personal drops with `notify_each_upload = false`, skip the immediate `DropReceived`. Everything else stays as it is.
- **Store:** right after creating the submission that brings `submissionsToday()` to `daily_limit`, notify the owner with `DropLinkLimitReached` when `Cache::add('drop-limit-mail:'.$id.':'.$romeDate, true, secondsToRomeMidnight)` succeeds and the owner has `notify_drop_received` on.
- **Command:** for each open or paused personal drop with `notify_each_upload = false` whose owner has `notify_drop_received` on, collect the `ready` submissions with `received_at` in `(now − 24h, now]`. When there is at least one, send `DropLinkSummary`.

Copy, from the boards. Every button links with `route()`, and every email ends with the same "trouble clicking" footer the other notifications use.

- **`DropReceived`, personal variant (PD-Mail-Upload):** subject and heading are unchanged ("{sender} sent you N files").
  - Lead line:
    - Code on: "Through your Drop link, {domain}/{handle}. Their email, **{email}**, was confirmed with a code."
    - Code off: "Through your Drop link, {domain}/{handle}."
  - The message, the file list and the "View files" button stay as they are.
  - "Only you can see these files. They’re kept until {date}."
  - When `sender_email` is set: "Not expecting this? [Block {email}](received.show) and nothing else they send will reach you."
  - "You get an email for each upload. To get one summary a day instead, or to pause the link, open [Drop link settings](drops.link.edit)."
  - No "Drop stays open until…" line.
- **`DropLinkSummary` (PD-Mail-Summary):**
  - Subject: "{n} upload(s) through your Drop link today"
  - Heading: "{n} upload(s) today"
  - Lead: "Through {domain}/{handle} on {weekday d F}: {files} files, {size} in all."
  - One row per submission: sender name, email (or nothing), "{files} file(s) · {size}", and the time in Rome time as H:i.
  - Button "View in Received" (`received.index`).
  - "Files are kept for {keep_days} days after each upload."
  - "More than you expected? Pause the link or lower the daily limit in [Drop link settings]."
  - "This summary comes at 18:00 on days with uploads. You can switch to an email per upload in the same settings."
- **`DropLinkLimitReached` (PD-Mail-Limit):**
  - Subject and heading: "Your Drop link reached today’s limit"
  - Lead: "{domain}/{handle} has received {limit} submissions today, the most you allow. People who open it now are asked to try again tomorrow. It accepts files again at midnight."
  - Rows:
    - Submissions today: "{limit} of {limit}"
    - Different senders: distinct `sender_email` today; when the code is off, count the submissions instead
    - Received today: the size total
  - Button "Review uploads" (`received.index`).
  - "Expected the extra traffic? Raise the daily limit in [Drop link settings]."
  - "Looks like spam? Pause the link there, and block senders from their uploads in Received."
  - "We send this at most once a day."

Format sizes and times with the helpers `DropReceived` already uses (check `app/Notifications/Concerns`).

- [ ] **Step 1: Write the failing tests**:
  - The per-upload mail is skipped in daily mode and sent in each mode, with the block line present when an email is set.
  - The summary is sent once with 2 submissions and not at all on a day with none, and respects `notify_drop_received`.
  - The summary leaves out submissions older than 24 h.
  - The limit mail goes out once when the cap is reached, and not again the same Rome day.
  - The schedule contains the command at 18:00 Europe/Rome (assert through `Schedule::events()`).
- [ ] **Step 2: Run them and see them fail**: `php artisan test --compact tests/Feature/DropLinkMailTest.php`
- [ ] **Step 3: Implement**
- [ ] **Step 4: Run them and see them pass**: `php artisan test --compact tests/Feature/DropLinkMailTest.php tests/Feature/DropUploadTest.php`
- [ ] **Step 5: Commit**: `feat(drop-link): owner emails — per upload, daily summary, limit reached`

---

### Task 8: Owner UI: the Drops card, the turn-on page and the settings page

Activate the `inertia-react-development`, `wayfinder-development` and `tailwindcss-development` skills first. Match the PD-Drops-Off, PD-Drops-On, PD-Setup and PD-Manage boards. Existing code wins on spacing and radii.

**Files:**
- Create: `resources/scripts/components/drop-fields.tsx`, `components/drop-link-form.tsx`, `pages/drops/link/create.tsx`, `pages/drops/link/edit.tsx`
- Modify: `pages/drops/create.tsx` (use `drop-fields`), `pages/drops/index.tsx`, `DropController::index` (`dropLink` prop), `resources/scripts/types`
- Test: `tests/Feature/DropLinkTest.php` (Inertia props), `tests/Browser/DropLinkBrowserTest.php` (new; follow `tests/Browser/DropBrowserTest.php`), plus `bun run lint`, `bun run test:lint` and `bun run build` (check `package.json` for the exact script names)

**Interfaces:**
- Consumes: `DropLinkResource`, the routes `drops.link.*`, `received.block`, and `drops.link.blocked.destroy` through Wayfinder (`@/routes/drops/link`).
- Produces:
  - **`DropController::index`** passes `dropLink: DropLinkResource | null` for the signed-in user (whatever the current organization).
  - **`drop-fields.tsx`** exports `SizeField`, `FileTypeFields` and `ExtensionsField`. Move them out of `drops/create.tsx` unchanged and make `create.tsx` import them; its behaviour must not change.

What to build:
- **Drops card, off:** "Get a link that’s always open" / "One address people can save, like **drop.filemax.dev/{suggested handle}**. They send you files whenever they need to, no account and no new Drop each time. Pause it whenever you like." The button "Turn on" goes to `drops.link.create`.
- **Drops card, on:** pinned above the filters.
  - Header: "Your Drop link" with a "Paused" badge when paused.
  - The URL with `CopyLink`, Share (`navigator.share`, with the same pattern as the ready screens from commit 842cb61) and `QrCodeDialog`.
  - Summary line: "Always open · {file types} · up to {size} per file · senders confirm their email". Drop the last part when codes are off.
  - Stats: "Today — {today} of {daily_limit} submissions", "Last 7 days — {n} submissions · {size}", "Latest — {name} · {email} · {H:i}".
  - Buttons: "Pause" or "Turn back on", and "Settings" (`drops.link.edit`).
  - Paused note: "Paused since {when}. People who open it see that it isn’t accepting files. Your link and settings stay the same."
  - Pause dialog: "Pause your Drop link?" / "People who open {url} will see it isn’t accepting files. Uploads already started may finish. Turn it back on any time: the link and your settings stay the same." Buttons "Keep open" and "Pause link".
- **Turn-on and settings form** (`drop-link-form.tsx`, one component; the settings page adds three sections):
  - **Your link:** prefix `drop.filemax.dev/`. Check the handle with `useHttp` against `drops.link.handle`, debounced 300 ms, and show the status message and suggestion buttons ("Available:"). Note: "3 to 30 lowercase letters, numbers or hyphens. If you change it later, the old link keeps working for 90 days."
    - Settings page, when the handle changed: "Your link changes to **drop.filemax.dev/{new}** when you save. **drop.filemax.dev/{old}** keeps forwarding there for 90 days, until {date}, and no one else can take it until then. Update anything you’ve printed or shared."
  - **Files go to:** an organization select. Note: "Uploads arrive in My transfers › Received in this organization, and the upload page shows its name and branding."
  - **Title:** note "The heading of the upload page." **Instructions** (optional): note "Shown above the upload area."
  - **Keep received files for:** pills 7, 14 or 30 days. Note: "Counted from each upload. Pausing the link never deletes what you’ve received."
  - **Who can send:** switch "Ask senders to confirm their email".
    - On: "They get a 6-digit code before they can upload. You see their confirmed address on every upload, and you can block it."
    - Off: "Anyone with the link can send files under any name. The limits below then count by network instead of by email."
  - **Limits:** intro "Set to keep an always-open link safe from spam. Change them whenever you need to."
    - "Submissions per day", unit "from everyone", note "When it’s reached, the page asks people to come back tomorrow. Between 5 and 100."
    - "From one sender", unit "a day", note "Counted by confirmed email."
    - "Max size per file", note "Up to 100 GB per file."
    - "Max total per submission", note "Everything someone sends at once."
    - Then the file types and other extensions from `drop-fields`.
  - **Email me:** pills "A daily summary" and "For each upload".
    - Daily note: "One email at 18:00 listing what arrived that day. Nothing on days without uploads."
    - Each note: "An email every time someone sends you files."
  - **Submit:** "Turn on link" with the note "You can pause it or change these settings from Drops. Uploads arrive in My transfers › Received." On the settings page: "Save changes".
  - **Settings page only:**
    - Status row "Open · {today} of {limit} submissions today" with a "Pause link" button.
    - **Blocked senders:** "They can still open the page, but no code is sent and nothing they upload reaches you. Block someone from any upload in Received." Each row shows the email, "Blocked {d M Y}" and "Unblock".
    - **Turn off Drop link:** "Deletes the link and these settings. Files you’ve received stay in Received. {url} stays reserved for you for 90 days." Button "Turn off", behind a confirm dialog with the same text.

- [ ] **Step 1: Write the failing tests:**
  - Feature: the Drops index has a `dropLink` prop (null without a link; with one, `today` and `url` set to `route('drop-link.show', 'filippo')`).
  - Browser: `turns on a Drop link from the Drops page` (Turn on → type a handle → see "is available." → Turn on link → the card shows the URL), and `pauses and resumes from the card` (Pause → the dialog → Pause link → the "Paused" badge → Turn back on).
- [ ] **Step 2: Run it and see it fail**: `php artisan test --compact tests/Feature/DropLinkTest.php --filter=dropLink`
- [ ] **Step 3: Implement the prop, then the components.** Run `php artisan wayfinder:generate` if the Vite plugin isn't running.
- [ ] **Step 4: Verify**: the feature and browser tests pass (`php artisan test --compact tests/Browser/DropLinkBrowserTest.php`), and `bun run lint`, `bun run test:lint` and `bun run build` are clean. Do one manual pass in the browser at `https://{worktree}.test/drops` (resolve the URL with Boost `get-absolute-url`) covering turn on, pause, resume, rename and turn off.
- [ ] **Step 5: Commit**: `feat(drop-link): Drops card, turn-on and settings pages`

---

### Task 9: Public UI: the upload page, the email-code step, limit screens, the unavailable page and the Block button

**Requires the user's approval first:** run `bunx --bun shadcn@latest add input-otp`, which adds the `input-otp` dependency and `components/ui/input-otp.tsx` in the base-nova style. If it isn't approved, use the existing `Input` with `autocomplete="one-time-code" inputMode="numeric" maxLength={6}` instead, and leave everything else in this task the same.

**Files:**
- Modify: `pages/shared/drop.tsx`, `pages/shared/unavailable.tsx`, `pages/received/show.tsx`, `resources/scripts/lib/types.ts`
- Test: `tests/Browser/DropLinkBrowserTest.php`, plus `bun run lint`, `bun run test:lint` and `bun run build`

**Interfaces:**
- Consumes:
  - Task 4's `drop.personal`, `drop.require_email_code` and `drop.limit_reached` props
  - The 429 `reason`s
  - Task 5's `shared.drops.sender.store` and `shared.drops.sender.verify` (Wayfinder, path-relative)
  - Task 6's `can_block`, `blocked` and `received.block`

What to build:
- **`shared/drop.tsx` when `drop.personal`:**
  - Header: "**{owner}** is accepting files" with the organization name under it. The heading is the title. The instructions follow.
  - The rules list's first item is "Open any time" (icon `Globe02Icon`) instead of the deadline.
  - When codes are on, add a "Your email" field after "Your name" (`type=email autocomplete=email`) with the note "We’ll send you a 6-digit code to confirm it’s you. {first name} sees this address."
  - The primary button reads "Continue" and posts to `sender.store`.
  - **Code step** (PD-Email-Code): "Check your email" / "We sent a 6-digit code to **{email}**. Enter it to send your {n} files to {first name}."
    - Field: the label "Code" over an OTP field of 6 slots.
    - Note: "It expires in 10 minutes. Check your spam folder if it isn’t there."
    - Errors: wrong is "That code isn’t right. {n} tries left.", expired is "That code has expired. Send a new one.", and too many tries is "Too many wrong codes. Wait 15 minutes, then send a new code."
    - Button "Confirm and send" calls verify, then starts the existing submission and upload flow unchanged.
    - Under it: "Send a new code in 0:{ss}", which becomes the "Send a new code" button, and "Change email", which goes back to the form and keeps the files.
  - **`limit_reached === 'link'`** on load, or a 429 `link_limit`: show the "Try again tomorrow" screen (Task 4 copy) with the line "{owner} · {domain}/{handle}" under it. A 429 `sender_limit` shows "You’ve sent a lot today".
  - Footer: "Requested with Filemax."
  - **Already verified** (`drop.verified_email` set): no email field and no code step. Show "Sending as **{email}**" with a "Change email" button, which clears it on the client and brings back the email field and the code step.
  - **Sent screen:** `showSent` reads the finalize response, where `closes_at` is now null for a Drop link. Show no "open until" line in that case.
- **Nullable dates elsewhere:** in `lib/types.ts`, make the Received `drop.closes_at` and `drop.closed_at` `string | null` and add `drop.personal: boolean`, `sender_email`, `can_block` and `blocked`. In `received/show.tsx` (around line 240), a Drop link upload reads "Through your Drop link." in place of the "Open until …" and "Closed …" lines. `drops/index.tsx` and `drops/create.tsx` read `DropResource`, which stays non-null, so leave them.
- **`shared/unavailable.tsx` with `reason: 'link'`:** the Task 4 copy, icon `Unlink01Icon`, no organization, footer "Filemax".
- **`received/show.tsx`:** when `can_block`, show a "Block sender" button with the confirm dialog "Block {email}? Nothing they send through your Drop link will reach you. You can unblock them in Drop link settings." When `blocked`, show the muted text "Blocked".

- [ ] **Step 1: Ask for approval of `input-otp`** (if the controller hasn't already), then add it.
- [ ] **Step 2: Write the failing browser tests** in `tests/Browser/DropLinkBrowserTest.php`:
  - `sends files after confirming the email with a code`: fake notifications, read the code from `Notification::assertSentOnDemand`, type it into the OTP field, and expect the sent screen and a `ready` transfer with that `sender_email`.
  - `shows try again tomorrow when the cap is reached`.
  - `shows the same page for a paused link and an unknown handle`.
  
  Visit the page on the drop host: Chromium resolves `*.localhost` to loopback, so with `APP_URL=http://localhost` the drop domain is `drop.localhost`. Check how `DropBrowserTest` builds its base URL and port, and reuse that with the drop host. If the browser plugin can't reach the subdomain, say so in the task report rather than moving the page off the drop domain.
- [ ] **Step 3: Implement.** Keep every upload URL built with Wayfinder `.url()` from routes without a domain, so they stay path-relative on the drop host and the host-only session cookie and XSRF token keep working.
- [ ] **Step 4: Verify**: the browser tests pass, and `bun run lint`, `bun run test:lint` and `bun run build` are clean. In the browser, send files through a link with codes on (the code comes from the `log` mailer or Herd's mail viewer), with codes off, after hitting the cap (set `daily_limit` to 5), to a paused link, and to an unknown handle. Check the phone layout at 390 px against PD-Upload-Phone.
- [ ] **Step 5: Commit**: `feat(drop-link): public upload page with the email code step`

---

### Task 10: Whole-branch check

- [ ] Run `vendor/bin/pint --dirty --format agent`.
- [ ] Run `php artisan test --compact` (the whole suite) and expect PASS.
- [ ] Run `vendor/bin/phpstan analyse` (Larastan) and `vendor/bin/rector --dry-run` if the project runs them in CI (check `composer.json` scripts) and expect them to be clean.
- [ ] Run `bun run lint`, `bun run test:lint` (formatting), `bunx tsc --noEmit` (types) and `bun run build`, and expect them to be clean.
- [ ] Confirm `.env.example` documents `FILEMAX_DROP_DOMAIN`, and that `drop.{host}` resolves under Herd for local checks (`herd links`; add a link for the subdomain if needed).
- [ ] Update this plan's **Status** to DONE with the commit range.
- [ ] Commit: `chore(drop-link): formatting and plan status`

## Left to the implementer

- Folder for the new Inertia pages (`pages/drops/link/…` is the suggestion), and component splits inside `drop-link-form.tsx`.
- Exact Tailwind classes. Follow the boards and the existing `drops/create.tsx` and `drops/index.tsx`.
- Whether `DropHandleHold` rows past `expires_at` are cleaned up by `filemax:cleanup`. Expired holds are ignored either way.
