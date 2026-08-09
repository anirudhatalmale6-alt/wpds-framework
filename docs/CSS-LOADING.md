# CSS loading strategy (as built in 0.2.1)

This describes what the **plugin actually does at runtime**, not an intention.

## The three layers

| Layer | What it is | How it loads | Size today |
|---|---|---|---|
| **1. Tokens** | `build/tokens.css` — the `:root` custom-property layer (primitives + semantic) | One stylesheet, **global**, enqueued on the frontend and in the editor (handle `wpds-tokens`) | ~2.5 KB uncompressed |
| **2. Component CSS** | `src/components/<name>/component.css`, declared as `"style": "file:./component.css"` in `block.json` | **Per block, on demand.** WordPress enqueues a block's style handle only when that block is rendered on the page | 1–3 KB per component |
| **3. Variant CSS** | Compiled from `variants.json` by `Variant_System::compile()` | Appended to **that component's own style handle** with `wp_add_inline_style()` — so it travels with layer 2 and inherits its on-demand behaviour | a few hundred bytes per component |

Tokens are global on purpose: they are the shared contract every component reads, they are
tiny, and splitting them per component would defeat the whole point of one source of truth.
Everything below that is per-component.

## Why variant CSS is *not* one global file

The registry compiles each component's variants when it registers the component, then does:

```php
$handle = $block_type->style_handles[0];   // the handle from block.json "style"
wp_add_inline_style( $handle, $variant_css );
```

`wp_add_inline_style` binds the CSS to a **handle**, not to the page. WordPress prints an
inline style only when its parent handle is enqueued, and block style handles are enqueued
only when the block is present. So variant CSS is on-demand for free, with no custom
enqueue logic and no `render_block` hook.

Earlier (v0.2.0-dev) the registry enqueued the compiled variant CSS globally. That was the
issue you flagged, and it is gone: there is no `wp_enqueue_scripts` / `enqueue_block_assets`
hook for variant CSS anywhere in the registry any more.

## Composition: `"uses"`

A component that renders another component's markup must declare it:

```json
{
  "name": "wpds/service-card",
  "uses": ["wpds/button"]
}
```

The registry turns that into a real stylesheet dependency on the Service Card style handle.
WordPress then resolves it the normal way: Service Card on the page ⇒ Button CSS loads too;
no Service Card ⇒ it does not.

Without this, on-demand loading *under-loads*: the nested `.wpds-button` inside a Service
Card rendered unstyled on a page that had no standalone Button block. This is exactly the
trade-off that comes with per-block CSS, and `"uses"` is the framework's answer to it.

## Measured result

Same install, two pages:

| Page | Blocks | WPDS stylesheets emitted |
|---|---|---|
| Services POC | 3 × Service Card | `wpds-tokens`, `wpds-service-card-style` (+ inline variant CSS), `wpds-button-style` (via `uses`) |
| Button Only | 1 × Button | `wpds-tokens`, `wpds-button-style` |

Card CSS appears on neither page — it has no block on either.

Note: Button's `variants.json` currently defines no token overrides (its four variants are
plain class selectors living in `component.css`), so it produces **no** inline variant CSS.
Service Card and Card do produce it. That difference is visible in the page source and is
expected, not a bug.

## What WordPress does on top

WordPress may *inline* a small block stylesheet instead of emitting a `<link>`
(`wp_maybe_inline_styles`, driven by `styles_inline_size_limit`). Both forms appear in the
POC output. This is core behaviour, applies equally to core blocks, and does not change
which components' CSS is loaded — only how it is delivered.

## Roadmap (not in 0.2.1)

- **Used-variant pruning.** Today a component ships CSS for *all* its variants once it is on
  the page. Emitting only the variants actually used is a further win for components with
  many variants; it needs render-time collection, so it is a performance milestone.
- **Critical-token subsetting.** Emit only the token subset a page's components declare in
  `design.tokens`, keeping the full sheet as a fallback.
- Both are measured-first: no change lands without a before/after byte count and a
  frontend render benchmark.
