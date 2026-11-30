# 028 — Ease out the Grinch when he ducks away

- **Status**: DONE (2026-11-30). Mechanical checks passed: lint, build, and 72 browser tests with 984 assertions. The feel check is still open.
- **Commit**: 3dccb41
- **Severity**: LOW
- **Category**: Easing & duration
- **Estimated scope**: 1 file, 1 class string

## Problem

In Account settings, while the Christmas decorations are in season (26 Nov to 6 Jan, or with `?christmas=on`), turning Grinch Mode on makes the Grinch pop up from behind the setting strip. Turning it off makes him slide back down. That exit uses `ease-in`:

```tsx
// resources/scripts/christmas/index.tsx:480-484 — current
className={cn(
    'block size-full translate-y-full transition-transform duration-250 ease-in',
    grinch &&
        'translate-y-0 delay-1100 duration-500 ease-[cubic-bezier(0.34,1.56,0.64,1)]',
)}
```

`ease-in` starts slowly, so the moment after the click looks like nothing happened, and then he accelerates away. Exits should use `ease-out` so the response starts immediately. The entrance (the bouncy curve with a 1100ms delay that waits for the hat steal) is deliberate playful motion for a rare moment. Leave it alone.

## Target

```tsx
// resources/scripts/christmas/index.tsx:481 — target
'block size-full translate-y-full transition-transform duration-250 ease-out',
```

`ease-out` resolves to the shared token `--ease-out: cubic-bezier(0.25, 0.46, 0.45, 0.94)` in `resources/css/app.css:35`. The 250ms duration stays.

## Repo conventions to follow

- The same file already uses `ease-out` for the strip background on line 466: `transition-colors duration-200 ease-out`.
- Everything seasonal stays inside `resources/scripts/christmas/` (see the header comment at the top of `index.tsx`).

## Steps

1. In `resources/scripts/christmas/index.tsx` at line 481, replace `ease-in` with `ease-out`. Don't change line 483.

## Boundaries

- Do NOT change the entrance (line 483), its delay or its cubic-bezier.
- Do NOT touch `christmas.css`, its keyframes or any other decoration.
- If line 481 doesn't end in `duration-250 ease-in` (drift), STOP and report.

## Verification

- **Mechanical**: run `bun run lint`, then `node_modules/.bin/vp check` (no new errors), then `bun run build`, then `php artisan test --compact tests/Browser/ChristmasBrowserTest.php`. All must pass.
- **Feel check**: open `/account/settings?christmas=on`, turn Grinch Mode on, wait for the Grinch to appear, then turn it off:
  - He starts moving down the instant you click, with no hesitation.
  - At 10% playback (DevTools Animations panel), the first frames after the click cover the most distance.
  - Flip the switch on and off quickly: he reverses smoothly from wherever he is (it's a transition, so it retargets).
- **Done when**: line 481 ends in `duration-250 ease-out` and the checks pass.
