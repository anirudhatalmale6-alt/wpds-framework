# Public API

Everything listed here is **stable under SemVer** and covered by
[`VERSIONING.md`](VERSIONING.md). Anything not listed here is internal and may change
in any release, including a patch — even if it is technically reachable.

The surface is deliberately small. Every entry is a commitment to support that shape
indefinitely from 1.0.0, so nothing is promoted until three different components have
proved it is needed. **Easier to add later than to retract.**

`tests/phpunit/PublicApiTest.php` asserts that every method below exists, is public,
and keeps its required-argument count. Removing or narrowing one fails CI.

---

## Entry point

```php
wpds()                                  // WPDS\Framework — the facade
wpds_register_component( string $dir )  // register a component directory
wpds_components()                       // array<string,array>
```

`wpds()` is a singleton, so a plugin and a theme addressing "the framework" address
the same object.

---

## `WPDS\Framework`

| Method | Returns | Purpose |
|---|---|---|
| `Framework::instance()` | `Framework` | The shared instance |
| `version()` | `string` | Framework version |
| `tokens()` | `Token_Engine` | The token engine |
| `variants()` | `Variant_System` | The variant system |
| `api()` | `Component_API` | Manifest loading, validation, compilation |
| `registry()` | `Registry` | The component registry |
| `components()` | `array` | Every registered component, keyed by name |
| `component( string $name )` | `array\|null` | One component's registration record |
| `dependencies_of( string $name )` | `string[]` | Transitive composition dependencies |
| `diagnostics()` | `array` | Problems recorded during registration |

A registration record contains `name`, `title`, `version`, `render`, `base`,
`handle`, `uses`, `dir` and `manifest`.

---

## `WPDS\Registry`

| Method | Returns | Purpose |
|---|---|---|
| `register_component( string $dir )` | `$this` | Queue one component directory |
| `register_directory( string $parent_dir )` | `$this` | Queue every component under a path |
| `components()` | `array` | Registered components |
| `get( string $name )` | `array\|null` | One registration record |
| `resolver()` | `Dependency_Resolver` | The composition graph |
| `dependencies_of( string $name )` | `string[]` | Transitive dependencies |

`boot()` exists but is `@internal` — the plugin calls it once, on `init`.

---

## `WPDS\Component_API`

| Method | Returns | Purpose |
|---|---|---|
| `load_manifest( string $dir )` | `array\|null` | Load, validate and normalise a manifest |
| `validate_manifest( array $manifest, string $dir = '' )` | `string[]` | Problems; empty means valid |
| `compile_attributes( array $manifest )` | `array` | Block attribute definitions |
| `validate_instance( array $manifest, array $attrs )` | `array` | Coerced, clamped attributes |
| `instance_style( array $manifest, array $attrs )` | `string` | Inline style for whitelisted overrides |
| `override_attribute_name( string $token )` | `string` | `--wpds-radius-card` → `ovr_radius_card` |
| `Component_API::safe_css_value( string $value )` | `string` | Sanitised value, or `''` |

Constants `NAME_PATTERN`, `TOKEN_PATTERN`, `KEY_PATTERN`, `VALID_TYPES` and
`VALID_RENDER` are public and stable.

`override_attribute_name()` is stable **because saved content depends on it** —
changing the mapping would orphan every existing override.

---

## `WPDS\Token_Engine`

| Method | Returns | Purpose |
|---|---|---|
| `tokens()` | `array` | Token source after the `wpds/tokens` filter |
| `validate_tokens( array $data = null )` | `string[]` | Problems; empty means valid |
| `deprecations()` | `array` | Deprecated token aliases |
| `token_version()` | `string` | Cache-busting version |

---

## `WPDS\Variant_System`

| Method | Returns | Purpose |
|---|---|---|
| `compile( string $dir, string $base )` | `string` | Compiled variant CSS |
| `classes_for( string $base, string $variant )` | `string` | Resolved class list |
| `variants_for( string $dir )` | `string[]` | Declared variant slugs |
| `validate( string $dir, array $manifest )` | `string[]` | Problems; empty means valid |

---

## `WPDS\Dependency_Resolver`

| Method | Returns | Purpose |
|---|---|---|
| `add( string $name, string[] $uses )` | `$this` | Add a node and its edges |
| `graph()` | `array` | The adjacency list |
| `has( string $name )` | `bool` | Whether a component is in the graph |
| `resolve( string $name )` | `string[]` | Transitive dependencies, dependency-first |
| `order()` | `string[]` | Topological order of the whole graph |
| `cycles()` | `string[][]` | Cycles found during traversal |
| `missing()` | `array` | `uses` entries naming nothing registered |
| `dependents_of( string $name )` | `string[]` | What depends on this component |

---

## `WPDS\Icons`

| Method | Returns | Purpose |
|---|---|---|
| `Icons::registry()` | `array` | name → inline SVG, after the `wpds/icons` filter |
| `Icons::resolve( string $name )` | `string\|null` | Inline SVG, or null |
| `Icons::names()` | `string[]` | Registered icon names |
| `Icons::exists( string $name )` | `bool` | Whether a name resolves |

---

## `WPDS\Diagnostics`

| Method | Returns | Purpose |
|---|---|---|
| `Diagnostics::errors( string $level = null )` | `array` | Recorded problems |
| `Diagnostics::has_errors()` | `bool` | Whether anything failed |

Constants `ERROR` and `WARNING` are stable. The mutators (`add`, `error`, `warn`,
`reset`, `init`) are `@internal` — only WPDS core reports problems.

---

## `WPDS\Extension_API`

| Method | Returns | Purpose |
|---|---|---|
| `Extension_API::hooks()` | `array` | Every public hook, with type, `since` and summary |

---

## Hooks

Ten public hooks, all namespaced under `wpds/`. Full reference with examples:
[`HOOKS.md`](HOOKS.md). The canonical list lives in `Extension_API::hooks()`, and a
test asserts every advertised hook is actually fired somewhere in the source — a
documented hook that nothing fires is worse than an undocumented one.

| Hook | Type | Since |
|---|---|---|
| `wpds/register` | action | 0.2.0 |
| `wpds/booted` | action | 0.3.0 |
| `wpds/tokens` | filter | 0.2.0 |
| `wpds/token_overrides` | filter | 0.2.0 |
| `wpds/component/manifest` | filter | 0.2.0 |
| `wpds/component/render` | filter | 0.2.0 |
| `wpds/variant/classes` | filter | 0.2.0 |
| `wpds/icons` | filter | 0.2.1 |
| `wpds/diagnostics/errors` | filter | 0.3.0 |
| `wpds/block_category` | filter | 0.3.0 |

---

## File-format contracts

These are as much a part of the API as the PHP is:

- **`component.json`** — schema 1.0, documented in
  [`COMPONENT-MANIFEST.md`](COMPONENT-MANIFEST.md).
- **`variants.json`** — documented in [`VARIANTS.md`](VARIANTS.md).
- **`tokens.json`** — documented in [`DESIGN-TOKENS.md`](DESIGN-TOKENS.md).
- **Token names** — every `--wpds-*` custom property in `build/tokens.css`. Third
  parties write CSS against these, so renaming one requires the deprecation path.
- **CSS class names** — `wpds-{component}`, `wpds-{component}--{variant}`,
  `wpds-{component}__{element}`. Themes target these.
- **The `$wpds` render context** — `manifest`, `variants`, `base`, `style`, `api`,
  available in every `render.php`.

---

## Explicitly internal

Everything below may change without notice:

- `Registry::boot()`, `register_one()`, `wire_composition()`, `make_render_callback()`
- `Component_API::normalise()`, `satisfies_framework()`, `empty_value()`
- `Token_Engine::init()`, `enqueue_tokens()`, `merge_theme_json()`, `emit_overrides()`,
  `is_primitive()`
- `Variant_System::read()`
- `Dependency_Resolver::visit()`, `record_cycle()`
- `Diagnostics::add()`, `error()`, `warn()`, `reset()`, `init()`, `render_notice()`
- `Extension_API::init()`
- `Framework::boot()`
- `wpds_boot()`, `wpds_enqueue_editor()`
- Everything in `bin/` and `tests/`
- The structure of `build/` beyond the fact that `tokens.css` and `index.js` exist

Depending on any of these is not a bug in WPDS if it breaks.
