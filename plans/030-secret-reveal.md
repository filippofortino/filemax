# 030 — Let the secret come into focus when it's revealed

- **Status**: DONE (2026-11-30). Mechanical checks passed: lint, build, and 13 browser tests with 163 assertions. The feel check is still open.
- **Commit**: 3dccb41
- **Severity**: LOW
- **Category**: Missed opportunities
- **Estimated scope**: 1 file, 1 class string

## Problem

On the shared secret page, a recipient clicks "View secret", the browser decrypts it, and the page switches from the `view` screen to the `open` screen. The secret text appears in a single frame:

```tsx
// resources/scripts/pages/shared/secret.tsx:424-430 — current
<div
    id="secret-body"
    translate="no"
    className="rounded-lg bg-muted px-4 py-3 font-mono text-base leading-relaxed wrap-anywhere whitespace-pre-wrap"
>
    {opened.text}
</div>
```

Each recipient sees this once per secret, often only once ever. It's the reason they came to the page, and right now it's the flattest moment in the app. A short blur-to-sharp fade shows the state change ("encrypted" to "readable") and fits the decryption metaphor. Because the moment is rare, a slightly longer beat is acceptable here.

Only the secret text should animate. The heading is rendered again in the `open` section, so fading the whole section would make the unchanged heading flicker.

## Target

```tsx
// resources/scripts/pages/shared/secret.tsx:427 — target className
className="rounded-lg bg-muted px-4 py-3 font-mono text-base leading-relaxed wrap-anywhere whitespace-pre-wrap transition-[opacity,filter] duration-300 ease-out starting:opacity-0 starting:blur-[4px]"
```

- **Properties:** `opacity` and `filter` only. The blur is 4px, well under the 20px limit for transition-time blur.
- **Timing:** 300ms. The limit for ordinary UI is under 300ms, but a rare reveal may use the top of the range.
- **Easing:** `ease-out` resolves to the shared token `--ease-out: cubic-bezier(0.25, 0.46, 0.45, 0.94)` in `resources/css/app.css:35`. That curve is a deliberate decision recorded in `plans/README.md`, so use it rather than inventing a new one.
- **Entrance mechanism:** `starting:` is Tailwind v4's `@starting-style` variant. `#secret-body` mounts fresh when `screen` becomes `'open'`, so the entrance runs without any JavaScript.
- **Reduced motion:** no extra work is needed. The global rule in `resources/css/app.css:121-127` limits transitions to opacity and colours, so the blur is dropped and a plain fade remains.

## Repo conventions to follow

- The exemplar is `resources/scripts/pages/transfers/create.tsx:519`: `transition-opacity duration-300 ease-out ... starting:opacity-0`. It's the same pattern with the same timing.
- The copy-confirmation icon at `resources/scripts/components/filemax.tsx:710` already uses `starting:blur-[2px]`, so a small blur on entry is established in this app.

## Steps

1. In `resources/scripts/pages/shared/secret.tsx`, find the `div` with `id="secret-body"` (line 424). At the end of its `className` string, append ` transition-[opacity,filter] duration-300 ease-out starting:opacity-0 starting:blur-[4px]`. Leave the existing classes, `id` and `translate` untouched.

## Boundaries

- Do NOT animate the surrounding `<section>`, the heading, the `role="status"` paragraph or the Copy button.
- Do NOT change `id="secret-body"` or `translate="no"`. Tests and accessibility depend on them.
- Do NOT add JavaScript, state or dependencies.
- If line 424-427 doesn't match the current excerpt (drift), STOP and report.

## Verification

- **Mechanical:** run `bun run lint`, then `node_modules/.bin/vp check` (no new errors in this file), then `bun run build`, then `php artisan test --compact tests/Browser/SecretBrowserTest.php`. All must pass. `$recipient->text('#secret-body')` reads the DOM text, so the blur doesn't affect it.
- **Feel check:** create a secret, open its link in a private window, and click "View secret":
  - The text fades in from slightly blurred to sharp in about a third of a second. It never looks like a flash or a slow wipe.
  - The heading above it doesn't flicker.
  - At 10% playback (DevTools Animations panel), the blur clears smoothly together with the fade.
  - Turn on `prefers-reduced-motion` (Rendering panel) and reopen a multi-view secret: the text fades in with no blur.
- **Done when:** the className ends with the four new utilities and the checks pass.
