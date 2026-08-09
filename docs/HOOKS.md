# Hooks and filters

Ten public hooks, all namespaced under `wpds/`. They are the whole extension surface:
anything you can do to WPDS from outside, you do through one of these.

The canonical list lives in `WPDS\Extension_API::hooks()`, and
`PublicApiTest::test_every_advertised_hook_is_actually_fired` asserts that every hook
advertised there is genuinely fired somewhere in the source. A documented hook that
nothing fires is worse than an undocumented one.

> **On the naming.** WPDS uses `wpds/component/render` rather than
> `wpds_component_render`. The slash gives the surface a hierarchy — `wpds/component/*`
> is visibly one family — which matters once there are dozens of them. WordPress
> Coding Standards prefer underscores; that sniff is disabled with this reason
> recorded in `.phpcs.xml.dist`.

---

## Actions

### `wpds/register`
**Since 0.2.0** · `do_action( 'wpds/register', WPDS\Registry $registry )`

The supported way to add a component from outside the plugin. Fires during `init`,
before registration runs.

```php
add_action( 'wpds/register', function ( $registry ) {
	$registry->register_directory( __DIR__ . '/components' );
	// or a single one:
	$registry->register_component( __DIR__ . '/components/pricing-card' );
} );
```

`wpds_register_component( $dir )` is a convenience wrapper around this.

Third-party components go through exactly the same validation and wiring as
first-party ones — there is no privileged path.

### `wpds/booted`
**Since 0.3.0** · `do_action( 'wpds/booted', WPDS\Framework $framework )`

Fires once every component is registered and composition is wired. The right place
to inspect the finished state.

```php
add_action( 'wpds/booted', function ( $wpds ) {
	if ( ! WPDS\Diagnostics::has_errors() ) {
		return;
	}
	foreach ( $wpds->diagnostics() as $problem ) {
		error_log( "WPDS {$problem['level']} — {$problem['source']}: {$problem['message']}" );
	}
} );
```

---

## Filters

### `wpds/tokens`
**Since 0.2.0** · `apply_filters( 'wpds/tokens', array $data )`

Filters the decoded `tokens.json` before use.

```php
add_filter( 'wpds/tokens', function ( $data ) {
	$data['semantic']['color-brand'] = '{color.blue-700}';
	return $data;
} );
```

`tokens.json` is compiled to CSS at build time, so a filter alone changes the data
without changing the generated stylesheet. To emit a value at runtime, pair it with
`wpds/token_overrides`.

### `wpds/token_overrides`
**Since 0.2.0** · `apply_filters( 'wpds/token_overrides', array $overrides, array $ctx )`

Site-level token overrides, emitted as one inline `:root` block. Names omit the
`--wpds-` prefix.

```php
add_filter( 'wpds/token_overrides', function ( $overrides ) {
	$overrides['color-primary'] = '#7c3aed';
	$overrides['radius-card']   = '2px';
	return $overrides;
} );
```

Values are sanitised by `Component_API::safe_css_value()`. An unsafe value is
dropped, not escaped, and a warning is recorded — so a value that could close the
declaration and inject arbitrary CSS never reaches the page.

### `wpds/component/manifest`
**Since 0.2.0** · `apply_filters( 'wpds/component/manifest', array $manifest, string $name )`

Adjust a manifest at load time. Fires **after** validation, so a filter can add
fields without having to satisfy the validator.

```php
add_filter( 'wpds/component/manifest', function ( $manifest, $name ) {
	if ( 'wpds/service-card' === $name ) {
		$manifest['structure']['layout']['options'][] = 'stacked';
	}
	return $manifest;
}, 10, 2 );
```

Adding a structure option here means adding the matching variant CSS too — the
manifest is filtered, but the stylesheet is not.

### `wpds/component/render`
**Since 0.2.0** · `apply_filters( 'wpds/component/render', string $html, string $name, array $attributes )`

Post-process a dynamic component's HTML.

```php
add_filter( 'wpds/component/render', function ( $html, $name, $attrs ) {
	if ( 'wpds/service-card' === $name && ! empty( $attrs['title'] ) ) {
		$html .= '<!-- rendered by WPDS -->';
	}
	return $html;
}, 10, 3 );
```

Static components do not fire this — they have no server render. Use
`render_block` if you need to touch a static component's output.

### `wpds/variant/classes`
**Since 0.2.0** · `apply_filters( 'wpds/variant/classes', string[] $classes, string $base, string $variant )`

Filters the resolved class list for an instance.

```php
add_filter( 'wpds/variant/classes', function ( $classes, $base ) {
	if ( 'wpds-service-card' === $base ) {
		$classes[] = 'my-theme-card';
	}
	return $classes;
}, 10, 2 );
```

Every class is passed through `sanitize_html_class()` afterwards, so a hostile value
cannot escape the attribute.

### `wpds/icons`
**Since 0.2.1** · `apply_filters( 'wpds/icons', array $icons )`

Add or replace icons. Applies to the front end **and the editor at once** — the
registry is printed to the editor as `window.wpdsIcons`, so there is no second
place to register.

```php
add_filter( 'wpds/icons', function ( $icons ) {
	$icons['sparkle'] = '<svg viewBox="0 0 24 24" width="1em" height="1em" '
		. 'fill="none" stroke="currentColor" stroke-width="2">'
		. '<path d="M12 2l2 7 7 2-7 2-2 7-2-7-7-2 7-2z"/></svg>';
	return $icons;
} );
```

Because Service Card resolves the icon name at **render** time, replacing an icon
here changes every existing instance with no post edited and nothing re-saved. Keep
icons `currentColor` and give them a `viewBox` so tokens can control them —
`RenderTest::test_built_in_icons_are_tokenisable` asserts both for the built-in set.

SVG strings here are trusted and printed unescaped. Never build one from user input.

### `wpds/diagnostics/errors`
**Since 0.3.0** · `apply_filters( 'wpds/diagnostics/errors', array $items, string|null $level )`

Filters recorded diagnostics — useful for routing them to your own logger or
suppressing a known-acceptable warning.

### `wpds/block_category`
**Since 0.3.0** · `apply_filters( 'wpds/block_category', array $category )`

Changes the inserter category WPDS components are grouped under.

```php
add_filter( 'wpds/block_category', function ( $category ) {
	$category['title'] = __( 'Acme Design System', 'acme' );
	return $category;
} );
```

---

## Timing

```
plugins_loaded
   └── your add_action( 'wpds/register', … ) must be registered by here
init (priority 10)
   ├── Diagnostics::init()
   ├── Token_Engine::init()          → wpds/tokens on first read
   ├── Extension_API::init()         → wpds/block_category
   ├── register_directory( src/components )
   ├── do_action( 'wpds/register' )  ← your components
   ├── Registry::boot()              → wpds/component/manifest per component
   └── do_action( 'wpds/booted' )
wp_enqueue_scripts
   └── wpds/token_overrides
render
   ├── wpds/icons
   ├── wpds/variant/classes
   └── wpds/component/render
```

Register your `wpds/register` handler on `plugins_loaded` or earlier. Hooking it
after `init` priority 10 is too late, and the framework will not tell you — it will
simply never see your component.
