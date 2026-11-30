# 027 — Give the view switcher and breadcrumbs the house hover timing

- **Status**: DONE (2026-11-30). Mechanical checks passed: lint, build, and 72 browser tests with 984 assertions. The feel check is still open.
- **Commit**: 3dccb41 (plus the uncommitted remove-animations edits, which changed `toggle.tsx:6` from `transition-all` to `transition-colors`)
- **Severity**: LOW
- **Category**: Cohesion & tokens
- **Estimated scope**: 2 files, 2 class strings

## Problem

Every colour hover in the app uses `duration-160 ease-out`. `ease-out` resolves to the shared token `--ease-out: cubic-bezier(0.25, 0.46, 0.45, 0.94)` in `resources/css/app.css:35`. For example:

```tsx
// resources/scripts/components/filemax.tsx:419 — exemplar (tabs)
'-mb-px inline-flex min-h-11 items-center gap-2 border-b-2 border-transparent px-3 text-sm font-medium text-muted-foreground transition-colors duration-160 ease-out hover:text-foreground',
```

Two components still use bare `transition-colors`, which falls back to Tailwind's defaults (150ms and `cubic-bezier(0.4, 0, 0.2, 1)`):

```tsx
// resources/scripts/components/ui/toggle.tsx:6 — current (excerpt)
"... whitespace-nowrap transition-colors outline-none hover:bg-muted ..."
```

```tsx
// resources/scripts/components/ui/breadcrumb.tsx:55 — current
'transition-colors hover:text-foreground',
```

The difference is small, but these are the view switchers on the transfers, drops and secrets lists and the breadcrumbs, which are swept by the cursor all day. Next to the tabs they feel subtly different.

## Target

```tsx
// toggle.tsx:6 — target (excerpt)
"... whitespace-nowrap transition-colors duration-160 ease-out outline-none hover:bg-muted ..."
```

```tsx
// breadcrumb.tsx:55 — target
'transition-colors duration-160 ease-out hover:text-foreground',
```

## Repo conventions to follow

- Copy the tabs exemplar above: `transition-colors duration-160 ease-out`.
- Don't add new tokens. `ease-out` already maps to the shared `--ease-out` token.

## Steps

1. `resources/scripts/components/ui/toggle.tsx` line 6: directly after `transition-colors`, insert ` duration-160 ease-out`. Change nothing else in the string.
2. `resources/scripts/components/ui/breadcrumb.tsx` line 55: change `'transition-colors hover:text-foreground'` to `'transition-colors duration-160 ease-out hover:text-foreground'`.

## Boundaries

- Do NOT revert `transition-colors` to `transition-all` on toggle.tsx. That was removed on purpose.
- Do NOT touch any other class in either string.
- These files live in `components/ui`, which is shadcn registry code restyled in place. Edit them directly and don't move them.
- If either line doesn't match the excerpts (drift), STOP and report.

## Verification

- **Mechanical**: run `bun run lint`, then `node_modules/.bin/vp check` (no new errors), then `bun run build`, then `php artisan test --compact tests/Browser/TransferManagementBrowserTest.php`. All must pass.
- **Feel check**: on `/transfers`, sweep the cursor back and forth across the view switcher and then across the page tabs:
  - Both fade their hover colour at the same speed. Neither one lags.
  - On a page with breadcrumbs, hovering a crumb fades the same way.
- **Done when**: both lines contain `transition-colors duration-160 ease-out` and the checks pass.
