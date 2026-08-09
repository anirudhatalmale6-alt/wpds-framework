# CSS loading strategy

The goal: **a page that uses 3 components must not pay for 50.** This page explains
how that is achieved, what is measured, and what is deliberately left alone.

---

## Three layers

| Layer | What it is | When it loads | Size today |
|---|---|---|---|
| **Tokens** | `build/tokens.css` — the `:root` custom-property layer | Every page | 4.7 KB |
| **Component CSS** | each component's `component.css` | Only when that component is on the page | 1–3 KB each |
| **Variant CSS** | compiled token overrides from `variants.json` | With its component, as inline CSS on the same handle | a few hundred bytes |

### Tokens are global on purpose

The token layer loads everywhere, including on pages with no WPDS components. It has
to: a theme, another plugin, or a later-rendered component may reference a token, and
per-page subsetting would break the "one change, everywhere" guarantee. At 4.7 KB
that is a cheap constant.

### Component CSS is per-component

Declared in `block.json`:

```json
"style": "file:./component.css"
```

WordPress enqueues a block's style handle only when the block is on the page. There
is no WPDS machinery here at all — the framework simply uses the mechanism core
already provides, which is why it keeps working as core evolves.

A component with no `style` entry gets no CSS loading *and* no dependency wiring; the
registry records a warning if such a component has variant CSS with nowhere to go.

### Variant CSS rides with its component

Compiled variants are attached to the component's own style handle:

```php
wp_add_inline_style( $block_type->style_handles[0], $variant_css );
```

so they load exactly when the component does, and never otherwise. Before 0.2.1 this
was a global enqueue — every page paid for every variant of every component.

**One asymmetry worth knowing:** Button emits no inline variant CSS. Its four
variants change *which* tokens are used rather than what a token points at, so they
live as ordinary rules in `component.css` and its `variants.json` entries are empty.
That is expected, and a test pins it down so it is not later mistaken for a bug.

---

## Composition: the part that is not obvious

Service Card renders a `.wpds-button` inside itself. Under naive on-demand loading,
Button's CSS loads only when a **Button block** is present — so a page of nothing but
Service Cards rendered every call-to-action as a plain underlined link.

That was a real defect. The fix is a manifest declaration:

```json
"uses": [ "wpds/button" ]
```

which the registry translates into a genuine WordPress stylesheet dependency.
WordPress then pulls Button's CSS in whenever — and only when — a Service Card is on
the page.

### Why the wiring is transitive

The first implementation wired direct edges. That breaks on a chain whose middle link
ships no stylesheet:

```
hero  →  container  →  button
         (no CSS of its own)
```

Hero would depend on Container's style handle, which does not exist, and Button's CSS
would never arrive. WPDS therefore resolves the **transitive closure** and wires
every dependency that actually has a handle. A fixture reproducing exactly this
three-link chain guards it permanently
(`RegistryTest::test_transitive_css_survives_a_dependency_that_ships_no_stylesheet`).

See [`COMPOSITION.md`](COMPOSITION.md).

---

## Measured

Twenty Twenty-Four inlines its own global styles into the document, so those bytes
land in the HTML rather than in a stylesheet request. The WPDS column counts
everything WPDS contributes, linked or inlined.

| Page | WPDS CSS | Components' CSS loaded |
|---|---|---|
| Empty page | 4.7 KB | tokens only |
| 1 Service Card | 9.4 KB | 2 of 14 — service-card + **button** (composition) |
| 3 Service Cards | 9.4 KB | 2 of 14 |
| 10 Service Cards | 9.4 KB | 2 of 14 |
| 50 Service Cards | 9.4 KB | 2 of 14 |
| 1 Button only | 6.8 KB | 1 of 14 — **no service-card CSS** |
| Hero + 3 Service Cards + CTA | 14.8 KB | 7 of 14 (composition resolved) |
| Every component in the library | 24.8 KB | 14 of 14 |

Three properties this establishes:

1. **Flat in instance count.** 1 card and 50 cards cost the same 9.4 KB. Component
   CSS is per-component, not per-instance.
2. **Proportional to components used, not library size.** The Button-only page loads
   6.8 KB of a 24.8 KB library and never sees Service Card's stylesheet. Growing the
   library from 3 components to 14 did not change what that page costs.
3. **Composition is visible and directional.** Service Card pages pull Button's CSS;
   Button pages do not pull Service Card's.

Both directions are asserted in `frontend.spec.js`, so this cannot regress quietly.

---

## HTTP requests

WPDS adds at most one request. WordPress inlines stylesheets below
`styles_inline_size_limit` (20 KB by default) via `wp_maybe_inline_styles`, and every
WPDS stylesheet is comfortably under it — so on most pages WPDS CSS arrives with no
extra round trip at all.

A site can tune the threshold:

```php
add_filter( 'styles_inline_size_limit', function () {
	return 40000;
} );
```

WPDS does not touch this. It is a site-wide decision that affects every plugin, and
a framework should not make it on the site's behalf.

---

## Zero front-end JavaScript

WPDS ships **0.0 KB** of front-end JS on every page measured. React is an
editor-only dependency: `build/index.js` is enqueued on
`enqueue_block_editor_assets` and nowhere else. Static components save plain markup;
dynamic components render in PHP. Asserted by
`frontend.spec.js::no React is shipped to the front end`.

---

## Not optimised, on purpose

| Idea | Saving | Why not |
|---|---|---|
| Prune unused variant CSS | a few hundred bytes | Requires knowing which variants a page uses before styles are enqueued. Real complexity, unreal saving. |
| Subset tokens per page | ~2 KB of 4.7 KB | Breaks the global-token guarantee for anything rendered later in the page. |
| Concatenate component CSS | one request | Core already inlines these files; concatenating would *increase* bytes on pages using few components. |

Numbers first. See [`PERFORMANCE.md`](PERFORMANCE.md) for the full baseline and the
conditions under which each of these becomes worth doing.
