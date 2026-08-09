# The component manifest

Every WPDS component is described by one file: `component.json`. The framework
compiles it into a WordPress block — attributes, supports, rendering strategy and
asset wiring all follow from it.

The manifest is **strictly validated**. A component whose manifest breaks a rule
below does not register, and the reason appears as an admin notice and in
`wpds()->diagnostics()`. This is deliberate: a design system that silently accepts a
broken component and renders it wrong fails much later and much further from the
cause.

Every rule here is enforced by `WPDS\Component_API::validate_manifest()` and asserted
in `tests/phpunit/ManifestValidationTest.php`. If the three ever disagree, that is a
bug in WPDS.

---

## The four categories

```
Component
├── Content     per-instance data           → becomes block attributes
├── Structure   per-instance, enum-bounded  → becomes block attributes
├── Design      global tokens + variants    → does NOT become free-form attributes
└── Behavior    declarative capabilities    → becomes no attributes
```

The separation is the contract. **Design is not per-instance** because if an author
can set a colour on one card, a token change can no longer restyle that card — and
"change a token, everything updates" is the entire promise of the framework. Where a
component genuinely needs a per-instance design knob, it grants exactly one, by name,
through `design.instanceOverrides`.

---

## Full example

```json
{
  "$schema": "https://wpds.dev/schema/component/1.0.json",
  "name": "acme/pricing-card",
  "title": "Pricing Card",
  "version": "1.0.0",
  "render": "static",
  "category": "wpds-cards",

  "requires": { "wpds": ">=0.3.0" },
  "uses": [ "wpds/button" ],

  "content": {
    "planName":  { "type": "string", "control": "text",     "default": "Starter" },
    "price":     { "type": "string", "control": "text",     "default": "" },
    "features":  { "type": "array",  "control": "textarea", "default": [] },
    "featured":  { "type": "boolean", "control": "toggle",  "default": false }
  },

  "structure": {
    "variant":   { "type": "enum", "options": [ "default", "elevated" ], "default": "default" },
    "alignment": { "type": "enum", "options": [ "start", "center" ],     "default": "center" }
  },

  "design": {
    "tokens": [ "--wpds-radius-card", "--wpds-space-card", "--wpds-color-surface" ],
    "instanceOverrides": []
  },

  "behavior": { "interactions": [ "hover-lift" ], "reducedMotion": true },
  "supports": { "align": [ "wide" ], "anchor": true },
  "a11y":     { "role": "region" }
}
```

---

## Field reference

### `name` — required

`vendor/component`, lowercase, hyphenated. Matches `^[a-z][a-z0-9-]*\/[a-z][a-z0-9-]*$`.

This is the block name WordPress registers and the identifier other components use
in `uses`. Use your own vendor prefix — `wpds/` is reserved for first-party
components.

### `title` — required

The human name shown in the block inserter.

### `version` — required

SemVer, e.g. `1.0.0`. Component versions are independent of the framework version;
see [`VERSIONING.md`](VERSIONING.md).

### `render` — `"static"` (default) or `"dynamic"`

Whether the component saves its own markup (`save.js`) or is rendered on the server
(`render.php`). Declaring `"dynamic"` without a `render.php` is an error. The
decision rule is in [`STATIC-VS-DYNAMIC.md`](STATIC-VS-DYNAMIC.md); the short version
is that dynamic is for components whose output depends on live server state, and
static for everything else.

### `requires` — optional

```json
"requires": { "wpds": ">=0.3.0" }
```

The framework version the component needs. Accepts `>=`, `>`, `<=`, `<`, `=` or a
bare version (treated as a minimum). If the running framework does not satisfy it,
the component does not register and says so — much better than registering and
calling a method that does not exist yet.

### `uses` — optional

```json
"uses": [ "wpds/button" ]
```

Components this one renders internally. The framework turns each entry into a real
stylesheet dependency, transitively. See [`COMPOSITION.md`](COMPOSITION.md).

A component may not list itself, and every entry must name a registered component —
a typo here is an error, not a silent no-op.

### `content` — per-instance data

```json
"content": {
  "title": { "type": "string", "control": "text", "default": "", "required": true }
}
```

- Keys must be JS-safe identifiers (they become block attribute names).
- `type` is one of `string`, `number`, `integer`, `boolean`, `array`, `object`.
- `default` is optional; the empty value for the type is used when it is absent.
- `control` is a hint for the editor UI; the framework does not enforce it.

Values are coerced to their declared type at render time.

### `structure` — bounded per-instance choices

```json
"structure": {
  "layout": { "type": "enum", "options": [ "vertical", "horizontal" ], "default": "vertical" }
}
```

Structure is per-instance but **bounded**. Every structure field must declare a
non-empty `options` array, and `default` must be one of them.

The bound is the point. An enum compiles to a fixed set of class names, so a
structure choice can never introduce an unknown selector or an arbitrary style. If
you find yourself wanting free-form structure, what you actually have is content.

At render time a value outside its enum falls back to the declared default rather
than emitting an unrecognised class.

### `design` — what the component consumes, and what it exposes

```json
"design": {
  "tokens": [ "--wpds-radius-card" ],
  "instanceOverrides": [ "--wpds-radius-card" ]
}
```

- `tokens` — every WPDS token the component's CSS reads. Names must match
  `--wpds-*`. This list is documentation *and* a checked contract: `bin/lint.php`
  fails if it disagrees with what `component.css` actually uses, in either direction.
- `instanceOverrides` — tokens an author may override on a single instance. Each
  must also appear in `tokens`; a component may not expose a token it does not
  consume.

Each whitelisted override becomes exactly one block attribute, named
`ovr_<token without prefix, hyphens to underscores>` — so `--wpds-radius-card`
becomes `ovr_radius_card`. Values are sanitised (see below) and emitted as a custom
property on the wrapper.

**Default to an empty `instanceOverrides` list.** Every entry is a small hole in the
design system, and holes do not close on their own.

#### `design.providesTokens` — tokens set for descendants

*Added in 0.4.0.*

```json
"design": {
  "tokens": [ "--wpds-color-surface", "--wpds-color-text" ],
  "providesTokens": [ "--wpds-color-heading" ]
}
```

Tokens this component repoints **for the components nested inside it**, rather than
consuming itself. Hero's `contrast` variant sets `--wpds-color-heading` so the
Heading inside it inverts; Hero's own stylesheet never reads that token.

Without this key such a token has nowhere honest to live: listing it in `tokens`
makes the manifest claim a dependency the CSS does not have, and leaving it out
means a variant silently repoints something the manifest never mentions.

A token may be in `tokens` **or** `providesTokens`, not both — it is either one this
component reads, or one it sets for its descendants.

**A variant may only repoint a token that appears in one of the two lists.** A typo
in a variant used to emit a custom property nothing reads, which looks like it works
and does nothing at all.

### `behavior` — declarative capabilities

```json
"behavior": { "interactions": [ "hover-lift", "focus-ring" ], "reducedMotion": true }
```

Documentation for humans and a hook for future tooling. Behavior contributes no
attributes and no generated CSS today.

### `supports` — native block supports

Passed through to WordPress, with one hard rule:

```json
"supports": { "color": false, "typography": false, "spacing": false }
```

**`color`, `typography` and `spacing` must be false or absent.** A component that
sets any of them to a truthy value is rejected. Native design supports would put
colour and spacing controls in the inspector and write resolved values into
`post_content` — which is precisely the thing the framework exists to prevent.
Per-instance design is granted one token at a time, or not at all.

Other supports (`anchor`, `align`, `html`) are unrestricted.

### `a11y` — optional

Accessibility metadata (`role`, `headingLevel`). Documentation today; a place for
generated checks later.

---

## Safe CSS values

Any value that reaches CSS from an instance — an override, a variant token — passes
through `Component_API::safe_css_value()`, which:

- rejects `;`, `{`, `}`, `<`, `>`, `\`, `/*`, `*/`, `@`, `url(`, `expression(`,
  `javascript:` and `image-set(`;
- allows only `[a-zA-Z0-9 #%.,()_+*/-]`;
- caps length at 200 characters.

Anything else becomes an empty string, and the declaration is dropped rather than
escaped into something that still parses. The allow-list means novel syntax is
rejected by default instead of having to be enumerated as it appears.

---

## Validation errors

Every failure is reported with the component name and an actionable message:

```
wpds/pricing-card — Structure field "layout" has default "diagonal", which is not
one of its options (vertical, horizontal).
```

Read them with:

```php
foreach ( wpds()->diagnostics() as $problem ) {
    error_log( "{$problem['source']}: {$problem['message']}" );
}
```

Administrators also see them as an admin notice, and `php bin/lint.php` reports them
in CI before anything reaches a site.
