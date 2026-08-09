# Design tokens

> A developer should be able to redesign the system at the token level without
> editing individual component instances.

That sentence is the whole design of this layer. Everything below exists to make it
literally true, and the E2E suite proves it on a real page:
`tests/e2e/tokens.spec.js` changes one token, reloads the same URL, and asserts that
every instance restyled while `post_content` and `post_modified` stayed identical.

---

## The cascade

```
Primitive tokens      --wpds-radius-4: 16px
       ↓              raw values; components never read these
Semantic tokens       --wpds-radius-card: var(--wpds-radius-4)
       ↓              the layer components consume
Component tokens      the subset a component declares in design.tokens
       ↓
Variant tokens        .wpds-card--elevated { --wpds-radius-card: var(--wpds-radius-4) }
       ↓
Instance overrides    style="--wpds-radius-card: 2px"   (opt-in, whitelisted)
```

Each level points at the level above with `var()` rather than copying a value. That
live reference **is** the propagation mechanism: change `--wpds-radius-4` and every
semantic token built on it moves, and therefore every component, and therefore every
instance.

Inlining a literal at any level breaks the chain silently — the page still renders,
it just stops responding to token changes. `bin/tokens-build.php` therefore always
emits `var(--wpds-group-key)` for a `{group.key}` reference, and
`TokenEngineTest::test_no_semantic_token_inlines_a_primitive_value` asserts it for
every semantic token in the file.

Precedence is ordinary CSS custom-property cascade. **There is no `!important`
anywhere in WPDS**, so a theme can always win — asserted in both the unit suite and
the E2E suite.

---

## Naming conventions

Tokens are declared in `tokens/tokens.json` and emitted as `--wpds-<name>`.

### Primitives: `--wpds-{group}-{key}`

| Group | Keys | Examples |
|---|---|---|
| `color` | named or scaled | `--wpds-color-blue-600`, `--wpds-color-white` |
| `space` | numeric ramp | `--wpds-space-1` … `--wpds-space-7` |
| `radius` | numeric ramp + `full` | `--wpds-radius-3`, `--wpds-radius-full` |
| `shadow` | numeric ramp | `--wpds-shadow-2` |
| `font` | family names | `--wpds-font-sans` |
| `size` | named | `--wpds-size-text-lg`, `--wpds-size-icon` |

Primitives carry **no meaning** — `radius-4` says "the fourth step on the radius
ramp", not "the radius a card uses". That is the next layer's job.

### Semantic: `--wpds-{property}-{role}[-{modifier}]`

| Pattern | Examples |
|---|---|
| `color-{role}` | `color-primary`, `color-surface`, `color-border`, `color-muted` |
| `font-{role}` | `font-heading`, `font-body` |
| `font-size-{role}` | `font-size-title`, `font-size-body`, `font-size-sm` |
| `radius-{role}` | `radius-card`, `radius-button` |
| `space-{role}` | `space-card`, `space-stack`, `space-button-x` |
| `shadow-{role}` | `shadow-card`, `shadow-card-hover` |

Rules:

1. **Say what the token sets, not what it looks like.** `--wpds-font-size-title`,
   not `--wpds-text-title` — the latter reads as a colour next to `--wpds-color-text`.
   (That exact confusion is why both were renamed in 0.3.0.)
2. **State goes last**: `color-primary-hover`, `shadow-card-hover`.
3. **Lowercase, hyphenated**, matching `^[a-z][a-z0-9-]*$`. Enforced by
   `Token_Engine::validate_tokens()`.
4. **Never `--wp--`.** WPDS reads WordPress preset variables but never defines them.

### Primitives and semantic tokens must not collide

*Added in 0.4.0.*

A primitive and a semantic token that flatten to the same custom property are
rejected. `primitives.width.content` and `semantic.width-content` both emit
`--wpds-width-content`; the second declaration silently wins, so a component reading
what it believes is a semantic token gets a raw primitive and the layering is broken
with nothing to show for it.

Found while adding the layout width tokens for Container. The fix is to name
primitive ramps numerically — `width.1`, `width.2` — the way `space`, `radius` and
`shadow` already do.

### The rule components must follow

**Component CSS may only reference semantic tokens.** Reading a primitive directly —
`var(--wpds-space-2)` in a stylesheet — couples that component to a raw value and
means a re-theme can no longer be done at the semantic layer.

`bin/lint.php` enforces this, and it is not theoretical: Button was reading six
primitives directly until 0.3.0, while its own docblock claimed otherwise. The lint
exists because comments do not hold a rule in place; a failing build does.

---

## Inheritance and override order

Five levels, later wins, all on plain cascade:

| Level | Who sets it | How |
|---|---|---|
| 1. Framework defaults | WPDS | `build/tokens.css` on `:root` |
| 2. Theme / Global Styles | the theme | `theme.json`, `--wp--preset--*` aliases |
| 3. Site overrides | a plugin or `functions.php` | the `wpds/token_overrides` filter |
| 4. Variant | the component author | a scoped class from `variants.json` |
| 5. Instance | the content author | inline custom property, whitelisted only |

### Aliasing WordPress presets

Semantic tokens alias `theme.json` presets where one exists, with a WPDS fallback:

```json
"color-primary": "var(--wp--preset--color--primary, {color.blue-600})"
```

So a theme that defines a primary colour gets it for free, and one that does not
still gets a sensible default. WPDS ships its own palette as a *default* theme.json
fragment (`wp_theme_json_data_default`), which merges before the active theme — so
the theme always wins.

### Site-level overrides

```php
add_filter( 'wpds/token_overrides', function ( $overrides ) {
    $overrides['color-primary'] = '#7c3aed';
    $overrides['radius-card']   = '2px';
    return $overrides;
} );
```

Emitted as one inline `:root` block. Names are the token name **without** the
`--wpds-` prefix. Values are sanitised; anything that could close the declaration is
dropped and a warning is recorded.

---

## Deprecating a token

Renaming a token would break every third-party stylesheet using the old name. WPDS
does not do that. Instead, record the rename:

```json
"deprecated": {
  "text-title": {
    "replacement": "font-size-title",
    "since": "0.3.0",
    "removeIn": "1.0.0",
    "reason": "Read as a colour token next to --wpds-color-text."
  }
}
```

The build emits a live alias:

```css
--wpds-text-title: var(--wpds-font-size-title); /* deprecated since 0.3.0, removed in 1.0.0 */
```

Old CSS keeps working — including the *new* value, so a site using the old name
still benefits from changes to the new one. The alias is deleted only in the major
release named by `removeIn`. `bin/lint.php` fails if first-party CSS still uses a
deprecated name, so the framework migrates itself immediately even though everyone
else has until 1.0.0.

Validation rejects a deprecation whose `replacement` does not exist, which is the
one way this mechanism could quietly do nothing.

---

## Adding a token

1. Add it to `tokens/tokens.json` under `primitives` or `semantic`.
2. Run `php bin/tokens-build.php`.
3. Reference it from component CSS (semantic only) and list it in the component's
   `design.tokens`.
4. Run `php bin/lint.php`.

To add tokens from a plugin without editing the framework:

```php
add_filter( 'wpds/tokens', function ( $data ) {
    $data['semantic']['color-brand'] = '{color.blue-700}';
    return $data;
} );
```

Pair it with `wpds/token_overrides` to emit the value at runtime — `tokens.json` is
compiled at build time, so a filter alone changes the data without changing the
generated stylesheet.

---

## Current token set

29 semantic tokens over 36 primitives, plus 2 deprecated aliases. The generated
layer is **3.2 KB** and loads on every page; see
[`PERFORMANCE.md`](PERFORMANCE.md). Read the source of truth in
[`tokens/tokens.json`](../tokens/tokens.json).
