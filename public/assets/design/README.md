# Design system (public/assets/design)

The shared control surface for every exhibit: overlay buttons, the single
dialog owner, panels, toasts, pills, the guide dialog, the icon subset, and
the capability contract. Built by issue #70 (Slice 7A). No exhibit copies
these files; every exhibit mounts them from this one directory.

## Files

- `tokens.css` — colour, radius, shadow, size, gap, inset, and focus-ring custom properties on `:root` (all prefixed `--jdv-`).
- `overlay.css` — the overlay button, button groups, movement cluster, zoom control, pills, modal dialogs, dropdown panels, toasts, guide dialog, and switch styles.
- `overlay.js` — the overlay behaviour and the one dialog owner. This file alone opens and closes dialogs and panels.
- `icons.js` — an inline SVG subset vendored from Lucide `1.94.0` (see `LICENSE-lucide.txt`). Exactly the 26 icons named by issue #70, and no others.
- `capabilities.js` — the capability object format and each exhibit's entry. Police (`police-murders`) is the reference entry.

## Mounting from an exhibit that uses the shared engine

Nothing is copied and no page tags are added. `public/assets/engine/engine.js`
injects `tokens.css` and `overlay.css`, imports `overlay.js`, reads the
exhibit's entry from `capabilities.js` by slug, and mounts the overlay
surface. To add an exhibit:

1. Add the exhibit's entry to `capabilities.js` in this directory, in the
   same `{ slug, buttons, cluster, below }` shape. Absent or `false` means
   the control is not rendered.
2. Give the entry the exact icon names and labels the exhibit's issue rules.
   Only icon names that exist in `icons.js` can be used.
3. Wire handlers for the controls the engine already owns (they render
   automatically); controls the engine cannot execute yet stay contract-only
   until a named issue wires them.

No per-exhibit CSS fork is part of this system. An exhibit that needs styles
the shell does not hold raises it on its own issue; the change lands here.

## Mounting from a page that does not use the engine

Link the stylesheets in the head and import the modules by URL, carrying the
engine cache version as a query string so deploys bust caches:

```html
<link rel="stylesheet" href="/assets/design/tokens.css?v=1.3.0">
<link rel="stylesheet" href="/assets/design/overlay.css?v=1.3.0">
<script type="module">
  import { createDialogOwner, createOverlayButton, createPanel, createToast } from '/assets/design/overlay.js?v=1.3.0';
</script>
```

Create one dialog owner per page and register every dialog and panel with it:

```js
const owner = createDialogOwner(surfaceRoot);
const panel = createPanel({ id: 'my-panel', label: 'My controls', withClose: true, owner });
owner.bindTrigger(triggerButton, panel.registration);
```

## Rules this system enforces

- One dialog owner. `overlay.js` alone shows, hides, and Escape-closes dialogs
  and panels; opening one closes any other; focus returns to the opening
  button; a modal backdrop blocks the controls under it. No dialog keeps its
  own open or close state, and no other file holds dialog open/close logic.
- Overlay buttons are dark charcoal rounded squares, 44 px, white icons,
  8–12 px apart, 12–16 px inset from the viewer edges, in a top-left group
  (view and download tools) and a top-right group (controls).
- Every button has an accessible name and a visible tooltip on hover and
  focus, and every button shows a visible focus ring.
- Panel controls use switches (`createSwitchRow`), never checkboxes.
- The zoom control (`createZoomControl`) is a vertical slider, mid-right.
- The help control uses the `?` form (`circle-help`) and the guide dialog
  (per-step visual, progress dots, Previous, Next, close, dimmed backdrop).

## Icons

`icons.js` is a vendored subset. Do not hand-draw or placeholder an icon. If
a name you need is missing, a named issue replaces or extends the subset from
a stated Lucide version, and `LICENSE-lucide.txt` records that version. A
Lucide name that differs in a later Lucide version does not change these
files until a named update does it.
