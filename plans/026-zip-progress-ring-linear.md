# 026 — Make the zip progress ring move continuously

- **Status**: DONE (2026-11-30). Mechanical checks passed: lint, build, and 30 browser tests with 384 assertions. The feel check is still open.
- **Commit**: 3dccb41 (plus the uncommitted remove-animations edits, which changed this line from `duration-500` to `duration-250`)
- **Severity**: LOW
- **Category**: Easing & duration
- **Estimated scope**: 1 file, 1 class string

## Problem

While a folder or the whole transfer is being zipped, the download button shows a progress ring. The server is polled every 1500ms:

```ts
// resources/scripts/components/downloads.tsx:39 — current
await new Promise((resolve) => window.setTimeout(resolve, 1500));
```

Each poll moves the ring with a 250ms ease-out, then it sits still for about 1250ms:

```tsx
// resources/scripts/components/downloads.tsx:391 — current
className="transition-[stroke-dashoffset] duration-250 ease-out motion-reduce:transition-none"
```

So the ring moves in visible steps, decelerating at each one, which reads as "stuck, jump, stuck". Progress is constant motion, and constant motion uses `linear` easing over the interval between updates. That way each segment flows into the next and the ring never stops while work is happening.

## Target

```tsx
// resources/scripts/components/downloads.tsx:391 — target
className="transition-[stroke-dashoffset] duration-1500 ease-linear motion-reduce:transition-none"
```

- `duration-1500` matches the 1500ms poll interval exactly. The 300ms UI budget doesn't apply because this is progress, not an entrance.
- `ease-linear` follows the audit rule for progress: "Constant motion (marquee, progress) → `linear`".
- Keep `motion-reduce:transition-none` so reduced-motion users get the honest step-wise value.

## Repo conventions to follow

- Tailwind v4 utilities written inline in `className`. Tailwind v4 accepts `duration-1500` as a bare number, with no brackets needed.
- The shared `--ease-out` token in `resources/css/app.css:35` is for entrances and exits. Don't use it here.

## Steps

1. In `resources/scripts/components/downloads.tsx`, find the second `<circle>` inside `function ProgressRing` (around line 391). In its `className`, replace `duration-250 ease-out` with `duration-1500 ease-linear`. Leave `transition-[stroke-dashoffset]` and `motion-reduce:transition-none` as they are.

## Boundaries

- Do NOT change the 1500ms poll interval on line 39.
- Do NOT touch the indeterminate state (`value === null`, which uses `animate-spin`).
- Do NOT edit any other file.
- If line 391 doesn't contain `duration-250 ease-out` (drift), STOP and report.

## Verification

- **Mechanical**: run `bun run lint`, then `node_modules/.bin/vp check` (no new errors), then `bun run build`, then `php artisan test --compact tests/Browser/SharedTransferBrowserTest.php tests/Browser/TransferManagementBrowserTest.php`. All must pass.
- **Feel check**: open a shared transfer that has a folder, click a folder's download button, and watch the ring while the zip is prepared:
  - The ring keeps moving between polls. It never pauses and then jumps.
  - At 10% playback in DevTools (Animations panel), each segment is a straight sweep with no deceleration at the end.
  - Turn on `prefers-reduced-motion` (Rendering panel): the ring steps to each new value with no sweep.
- **Done when**: line 391 reads `transition-[stroke-dashoffset] duration-1500 ease-linear motion-reduce:transition-none` and the checks above pass.
