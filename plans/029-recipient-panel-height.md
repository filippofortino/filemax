# 029 — Let the recipient details panel open with its chevron

- **Status**: DONE (2026-11-30). Mechanical checks passed: lint, build, and 72 browser tests with 984 assertions. The feel check is still open.
- **Commit**: 3dccb41
- **Severity**: LOW
- **Category**: Missed opportunities
- **Estimated scope**: 1 file, about 6 lines

## Problem

On a transfer's page (`resources/scripts/pages/transfers/show.tsx`, via `People` in `resources/scripts/components/recipients.tsx`), each recipient row expands to show their activity and a resend form. The chevron rotates over 160ms, but the panel appears in a single frame and pushes the rows below it down at once:

```tsx
// resources/scripts/components/recipients.tsx:337 — chevron (current, animated)
className="shrink-0 text-muted-foreground transition-transform duration-160 ease-out group-data-panel-open:rotate-180 motion-reduce:transition-none"

// resources/scripts/components/recipients.tsx:341 — panel (current, not animated)
<CollapsibleContent className="flex flex-col gap-2.5 pb-4 pl-12">
    …children…
</CollapsibleContent>   {/* closes at line 419 */}
```

This is an occasional action on a short list, so a brief height transition is worth it: it shows that the rows below are moving to make room, rather than teleporting.

**Not in scope:** the folder tree in `resources/scripts/components/filemax.tsx:912` stays instant. It can hold hundreds of files, people browse it often, and animating height on a large list costs layout on every frame.

## Target

Base UI's Collapsible panel exposes `--collapsible-panel-height` and `data-starting-style` / `data-ending-style` (see `node_modules/@base-ui/react/docs/react/components/collapsible.md`). Animate height between 0 and that variable. Padding must move to an inner wrapper, because `height: 0` doesn't hide padding.

```tsx
// target
<CollapsibleContent className="h-(--collapsible-panel-height) overflow-hidden transition-[height] duration-200 ease-out data-ending-style:h-0 data-starting-style:h-0">
    <div className="flex flex-col gap-2.5 pb-4 pl-12">
        …children unchanged…
    </div>
</CollapsibleContent>
```

- Duration is 200ms, within the 150–250ms dropdown budget.
- `ease-out` resolves to the shared token `--ease-out: cubic-bezier(0.25, 0.46, 0.45, 0.94)` in `resources/css/app.css:35`.
- Reduced motion needs no extra work. The global rule in `resources/css/app.css:121-127` limits transitions to opacity and colours, so height snaps instantly for those users.

## Repo conventions to follow

- Base UI data attributes are written as Tailwind variants elsewhere, for example `data-starting-style:opacity-0` in `resources/scripts/components/ui/dialog.tsx:34`.
- Tailwind v4 CSS-variable shorthand: `h-(--collapsible-panel-height)`.
- Keep `resources/scripts/components/ui/collapsible.tsx` unchanged, and style at the call site.

## Steps

1. In `resources/scripts/components/recipients.tsx` at line 341, change the `CollapsibleContent` className to:
   `h-(--collapsible-panel-height) overflow-hidden transition-[height] duration-200 ease-out data-ending-style:h-0 data-starting-style:h-0`
2. Directly inside that `CollapsibleContent`, wrap all existing children in `<div className="flex flex-col gap-2.5 pb-4 pl-12">…</div>`. The div closes just before `</CollapsibleContent>` at line 419. Don't change the children.
3. Run `bun run lint` so the formatter re-indents the wrapped block.

## Boundaries

- Do NOT touch the folder tree's `CollapsibleContent` in `filemax.tsx`.
- Do NOT change the chevron or the trigger.
- Do NOT edit `components/ui/collapsible.tsx`.
- Do NOT add dependencies.
- If line 341 doesn't match the current excerpt (drift), STOP and report.

## Verification

- **Mechanical**: run `bun run lint`, then `node_modules/.bin/vp check` (no new errors), then `bun run build`, then `php artisan test --compact tests/Browser/TransferManagementBrowserTest.php tests/Browser/TransferUploadBrowserTest.php`. All must pass. If an assertion right after expanding a recipient fails because content is still growing, add `->wait(0.25)` after that click. Pest's `assertSee` doesn't wait for transitions (see `plans/README.md`, "Dependencies").
- **Feel check**: open a transfer that has at least two recipients and expand the first one:
  - The panel grows from the row while the chevron rotates, and the rows below glide down instead of jumping.
  - Click the trigger twice quickly: the panel reverses from its current height and doesn't restart from zero.
  - Expand a recipient whose resend form shows a validation error: the panel content isn't clipped once the open state settles (the height variable updates).
  - Turn on `prefers-reduced-motion` (Rendering panel): the panel opens instantly.
- **Done when**: the recipient panel animates height over 200ms, the folder tree is unchanged, and the checks pass.
