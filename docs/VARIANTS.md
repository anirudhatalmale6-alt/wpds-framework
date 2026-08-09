# Variants

A variant is a **named set of token overrides on the same component** — never a
separate block, never a separate stylesheet.

```json
"elevated": {
  "tokens": {
    "--wpds-shadow-card": "var(--wpds-shadow-3)",
    "--wpds-radius-card": "var(--wpds-radius-4)"
  }
}
```

compiles to:

```css
.wpds-card--elevated {
	--wpds-shadow-card: var(--wpds-shadow-3);
	--wpds-radius-card: var(--wpds-radius-4);
}
```

That is the entire mechanism. The component's own CSS never changes; the variant
class simply repoints the tokens that CSS already reads.

---

## Why the restriction

A variant may **only** repoint `--wpds-*` tokens. It cannot add a declaration, a
selector, or a raw value. Compilation drops anything else, and validation reports it.

Two things follow, and they are the reason to accept the restriction:

1. **A variant is one JSON entry.** No new file, no new class to maintain, no
   registration step.
2. **Every variant inherits every future change to the component.** Add a hover
   state or fix a focus ring in `component.css`, and all four variants get it —
   because they were never a copy of the component in the first place.

If a variant needs different *markup*, it is not a variant; it is either a structure
option (a bounded enum that adds a class the component's own CSS handles) or a
different component.

---

## Declaring a variant

Two files must agree.

**`component.json`** — offers the choice to the author:

```json
"structure": {
  "variant": {
    "type": "enum",
    "options": [ "default", "elevated", "outlined", "minimal" ],
    "default": "default"
  }
}
```

**`variants.json`** — defines what each choice does:

```json
{
  "component": "wpds/card",
  "base": ".wpds-card",
  "variants": {
    "default": {},
    "elevated": {
      "tokens": {
        "--wpds-shadow-card": "var(--wpds-shadow-3)",
        "--wpds-radius-card": "var(--wpds-radius-4)"
      }
    },
    "outlined": {
      "tokens": {
        "--wpds-shadow-card": "none",
        "--wpds-color-border": "var(--wpds-color-primary)"
      }
    },
    "minimal": {
      "tokens": {
        "--wpds-shadow-card": "none",
        "--wpds-color-border": "transparent",
        "--wpds-space-card": "var(--wpds-space-3)"
      }
    }
  }
}
```

`default` is the base look and emits no CSS — the component's own stylesheet already
describes it.

---

## Drift is a registration error

The two lists must match **exactly**, in both directions:

| Drift | Consequence | What WPDS does |
|---|---|---|
| Option offered, no variant defined | The author picks a variant that does nothing | Registration refused |
| Variant defined, no option offered | CSS ships that nobody can reach | Registration refused |

```
fixture/variant-drift — component.json offers variant(s) [quiet] that
variants.json does not define.
fixture/variant-drift — variants.json defines variant(s) [loud] that
component.json never offers, so nobody can select them.
```

This is strict on purpose. Drift here is invisible until someone looks at a rendered
page and wonders why the control did nothing — one of those bugs that survives for
months because nothing is obviously broken.

---

## A variant may only repoint a declared token

*Added in 0.4.0.*

Every token a variant repoints must appear in the manifest — in `design.tokens` if
the component consumes it, or in `design.providesTokens` if it sets it for the
components nested inside it.

```
fixture/typo — Variant "loud" repoints "--wpds-color-primry", which the manifest
declares neither in design.tokens nor in design.providesTokens.
```

Before this rule a mistyped token name compiled happily into a custom property that
nothing read. The variant appeared to work, the class was applied, and nothing
changed — the worst kind of failure, because there is nothing to notice.

## Values are sanitised

Every variant token value passes through `Component_API::safe_css_value()`. A value
containing `;`, `{`, `}`, `url(`, `@` or markup is dropped, not escaped:

```json
"evil": {
  "tokens": {
    "color": "red",
    "--wpds-color-primary": "red;}body{display:none"
  }
}
```

```
fixture/variant-unsafe — Variant "evil" overrides "color", which is not a
"--wpds-*" token. Variants may only repoint WPDS tokens.
fixture/variant-unsafe — Variant "evil" gives token "--wpds-color-primary" a
value that is not a safe CSS value.
```

Compilation refuses to emit either even if validation is skipped.

---

## How variant CSS is loaded

Compiled variant CSS is attached to the component's **own** style handle with
`wp_add_inline_style()`. WordPress enqueues that handle only when the block is on
the page, so variant CSS follows the component. See
[`CSS-LOADING.md`](CSS-LOADING.md).

One asymmetry worth knowing, because it looks like a bug and is not: **Button emits
no inline variant CSS.** Its four variants (`primary`, `secondary`, `outline`,
`ghost`) change *which* tokens are used rather than what a token points at, so they
are expressed as ordinary rules in `component.css`. Its `variants.json` entries are
empty, and the compiler correctly produces nothing.
`RegistryTest::test_a_component_whose_variants_override_nothing_emits_no_inline_css`
pins that down.

---

## Variants versus structure

Both are per-instance and both compile to class names. The difference:

| | Variant | Structure |
|---|---|---|
| Changes | which values tokens point at | layout and arrangement |
| Compiles to | token overrides in a scoped class | a class the component's CSS handles |
| Examples | `elevated`, `outlined`, `minimal` | `alignment`, `layout`, `size` |

A card that is `elevated` has a different shadow. A card that is `horizontal` has a
different flex direction. Both are bounded enums; neither lets an author invent a
value.

---

## Inspecting variants

```php
wpds()->variants()->variants_for( $dir );
// [ 'default', 'elevated', 'outlined', 'minimal' ]

wpds()->variants()->classes_for( 'wpds-card', 'elevated' );
// 'wpds-card wpds-card--elevated'
```

The resolved class list passes through `wpds/variant/classes`, then every class
through `sanitize_html_class()` — so a filter cannot accidentally open an attribute
injection.
