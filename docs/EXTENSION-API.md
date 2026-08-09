# Extension API

Everything WPDS can be extended with, from outside the plugin, without forking it.

The rule the framework holds itself to: **first-party components have no privileged
path.** Button, Card and Service Card register through exactly the same API, the same
validation and the same wiring your components use. If something is awkward for you,
it is awkward for us too, which is the only reliable way to keep an extension API
honest.

---

## 1. Add a component

```php
add_action( 'plugins_loaded', function () {
	if ( function_exists( 'wpds_register_component' ) ) {
		wpds_register_component( __DIR__ . '/components/pricing-card' );
	}
} );
```

or a whole directory:

```php
add_action( 'wpds/register', function ( $registry ) {
	$registry->register_directory( __DIR__ . '/components' );
} );
```

Register on `plugins_loaded` or earlier — `wpds/register` fires during `init` at
priority 10, and a handler added after that will simply never run.

Full walkthrough: [`CREATING-A-COMPONENT.md`](CREATING-A-COMPONENT.md).

---

## 2. Add or override tokens

Add token *definitions*:

```php
add_filter( 'wpds/tokens', function ( $data ) {
	$data['semantic']['color-brand'] = '{color.blue-700}';
	return $data;
} );
```

Set token *values* at the site level:

```php
add_filter( 'wpds/token_overrides', function ( $overrides ) {
	$overrides['color-primary'] = '#7c3aed';
	$overrides['radius-card']   = '2px';
	return $overrides;
} );
```

`tokens.json` is compiled to CSS at build time, so the first filter changes the data
and the second emits a value at runtime. For a brand-new token you usually want
both.

Values are sanitised; anything that could close the declaration is dropped and a
warning recorded. See [`DESIGN-TOKENS.md`](DESIGN-TOKENS.md).

---

## 3. Add or replace icons

```php
add_filter( 'wpds/icons', function ( $icons ) {
	$icons['sparkle'] = '<svg viewBox="0 0 24 24" …>…</svg>';
	return $icons;
} );
```

Applies to the editor and the front end at once, and replacing an existing name
updates every published instance. See [`ICONS.md`](ICONS.md).

---

## 4. Adjust another component's manifest

```php
add_filter( 'wpds/component/manifest', function ( $manifest, $name ) {
	if ( 'wpds/service-card' === $name ) {
		$manifest['structure']['layout']['options'][] = 'stacked';
	}
	return $manifest;
}, 10, 2 );
```

Fires after validation, so a filter can add fields without satisfying the validator.
Adding a structure option means adding matching CSS too — the manifest is filtered,
the stylesheet is not.

---

## 5. Post-process rendered HTML

```php
add_filter( 'wpds/component/render', function ( $html, $name, $attrs ) {
	if ( 'wpds/service-card' === $name ) {
		$html = str_replace( '<article', '<article data-analytics="service-card"', $html );
	}
	return $html;
}, 10, 3 );
```

Dynamic components only. For static components, use core's `render_block`.

---

## 6. Add classes to an instance

```php
add_filter( 'wpds/variant/classes', function ( $classes, $base ) {
	if ( 'wpds-service-card' === $base ) {
		$classes[] = 'my-theme-card';
	}
	return $classes;
}, 10, 2 );
```

Every class is sanitised afterwards.

---

## 7. Inspect the framework

```php
add_action( 'wpds/booted', function ( $wpds ) {
	$wpds->version();                                    // '0.3.0'
	$wpds->components();                                 // every registered component
	$wpds->component( 'wpds/button' );                   // one registration record
	$wpds->dependencies_of( 'wpds/service-card' );       // [ 'wpds/button' ]
	$wpds->registry()->resolver()->dependents_of( 'wpds/button' );
	$wpds->diagnostics();                                // anything that went wrong
} );
```

`dependents_of()` answers "what breaks if I change this component?" — the question
worth asking before touching a widely-composed primitive.

---

## 8. Route diagnostics

```php
add_action( 'wpds/booted', function ( $wpds ) {
	foreach ( $wpds->diagnostics() as $problem ) {
		if ( 'error' === $problem['level'] ) {
			error_log( "WPDS: {$problem['source']} — {$problem['message']}" );
		}
	}
} );
```

---

## 9. Rename the inserter category

```php
add_filter( 'wpds/block_category', function ( $category ) {
	$category['title'] = __( 'Acme Design System', 'acme' );
	return $category;
} );
```

---

## What you should not do

| Instead of… | Do this |
|---|---|
| Editing `src/components/*` in the plugin | Ship your own component directory |
| Editing `tokens/tokens.json` | `wpds/tokens` + `wpds/token_overrides` |
| Overriding component CSS with `!important` | Override the token the CSS reads |
| Calling an `@internal` method | Ask for it to be promoted, with the use case |
| Reading `build/` file layout | Use the API; `build/` is internal beyond `tokens.css` and `index.js` |

The `!important` row matters most. WPDS never emits `!important` precisely so that
themes and plugins can win on ordinary cascade. Overriding a component's *rules*
couples you to its internal selectors; overriding the *token* it reads is stable
across every future version of that component.

---

## Reference

- Every hook, with arguments, timing and examples: [`HOOKS.md`](HOOKS.md)
- What is stable and what is internal: [`PUBLIC-API.md`](PUBLIC-API.md)
- Compatibility and deprecation policy: [`VERSIONING.md`](VERSIONING.md)
