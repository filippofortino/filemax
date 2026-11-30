# 031 — Give every copy button the same tick animation

- **Status**: DONE (2026-11-30). Mechanical checks passed: lint, build, and 13 browser tests with 163 assertions. The feel check is still open.
- **Commit**: 3dccb41
- **Severity**: LOW
- **Category**: Cohesion & tokens (feedback)
- **Estimated scope**: 2 files, 2 icon elements

## Problem

The "Copy link" button on the transfer and secret creation pages confirms a copy by animating its copy icon into a tick (plan 007):

```tsx
// resources/scripts/components/filemax.tsx:703-712 — exemplar (current, correct)
<HugeiconsIcon
    key={copied ? 'copied' : 'copy'}
    icon={copied ? Tick02Icon : Copy01Icon}
    size={18}
    aria-hidden="true"
    className={
        copied
            ? 'transition-[opacity,scale,filter] duration-150 ease-out starting:opacity-0 starting:blur-[2px] motion-safe:starting:scale-90'
            : undefined
    }
/>
```

Two other copy buttons switch the icon instantly, so the same action feels different depending on where you do it:

```tsx
// resources/scripts/pages/shared/secret.tsx:437-443 — current ("Copy secret")
<HugeiconsIcon
    key={copied ? 'copied' : 'copy'}
    icon={copied ? Tick02Icon : Copy01Icon}
    size={20}
    strokeWidth={2}
    aria-hidden="true"
/>
```

```tsx
// resources/scripts/pages/drops/index.tsx:185-189 — current (a drop row's "Copy link")
<HugeiconsIcon
    icon={copied ? Tick02Icon : Copy01Icon}
    size={16}
    aria-hidden="true"
/>
```

The drops icon also has no `key`. Without one, React updates the same SVG instead of mounting a new one, so a `starting:` entrance would never run.

## Target

Both icons get exactly the exemplar's `className` expression, and both carry the `key`:

```tsx
// target for both icons (keep each icon's own size / strokeWidth)
key={copied ? 'copied' : 'copy'}
className={
    copied
        ? 'transition-[opacity,scale,filter] duration-150 ease-out starting:opacity-0 starting:blur-[2px] motion-safe:starting:scale-90'
        : undefined
}
```

- **Timing:** 150ms, in the 100–160ms press-feedback range.
- **Easing:** `ease-out` resolves to the shared token `--ease-out: cubic-bezier(0.25, 0.46, 0.45, 0.94)` in `resources/css/app.css:35`.
- **Entrance:** scale from 0.9 (never 0), with a 2px blur and a fade.
- **Reduced motion:** `motion-safe:` drops the scale, and the global rule in `resources/css/app.css:121-127` drops the blur, leaving a fade.
- **Copy-back:** the reverse swap (back to the copy icon) stays instant, as in the exemplar.

## Repo conventions to follow

- Copy the exemplar at `resources/scripts/components/filemax.tsx:703-712` character for character. Don't create a shared constant or a new component for it.

## Steps

1. In `resources/scripts/pages/shared/secret.tsx`, on the `HugeiconsIcon` at lines 437-443 (it already has the `key`), add the `className` expression from the Target directly after `aria-hidden="true"`.
2. In `resources/scripts/pages/drops/index.tsx`, on the `HugeiconsIcon` at lines 185-189, add `key={copied ? 'copied' : 'copy'}` as the first prop and the same `className` expression after `aria-hidden="true"`.
3. Run `bun run lint` so the formatter lays the props out like the exemplar.

## Boundaries

- Do NOT change the labels (`Copied`, `Copy link`, `Copy secret`), the `role="status"` text, the `copy` handlers or the timeouts.
- Do NOT edit `components/filemax.tsx`. It's the exemplar.
- Do NOT touch any other copy button you find. If you find another one that also lacks the animation, report it rather than changing it.
- If either excerpt doesn't match (drift), STOP and report.

## Verification

- **Mechanical:** run `bun run lint`, then `node_modules/.bin/vp check` (no new errors in these files), then `bun run build`, then `php artisan test --compact tests/Browser/SecretBrowserTest.php tests/Browser/DropBrowserTest.php`. All must pass.
- **Feel check:**
  - On `/drops`, click "Copy link" on an open drop, and on a revealed secret click "Copy secret". In each case the tick pops in exactly like the "Copy link" button after creating a transfer.
  - Click repeatedly while it shows "Copied": nothing jitters or replays oddly.
  - At 10% playback (DevTools Animations panel), the tick grows from slightly small and sharpens. It never starts from nothing.
  - Turn on `prefers-reduced-motion` (Rendering panel): the tick only fades.
- **Done when:** both icons have the `key` and the exemplar's `className` expression, and the checks pass.
