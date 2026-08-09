# Icons

WPDS ships a small icon registry: a filterable map of **name → inline SVG**, resolved
on the server at render time.

The design goal is narrow and specific: a component stores an icon *name*, never
icon markup, so the icon set stays a live dependency rather than a copy frozen into
every post.

---

## Using an icon

Set an icon name on a component (Service Card has an `icon` content field). At
render time:

```php
$svg = \WPDS\Icons::resolve( $name );   // inline SVG, or null
```

Unknown names fall back to the raw value, escaped — so an emoji still works:

```php
if ( null !== $svg ) {
	echo $svg; // framework-owned, trusted
} else {
	echo esc_html( $name );
}
```

Built-in names: `star`, `code`, `rocket`, `palette`, `settings`, `check`, `shield`.

```php
\WPDS\Icons::names();            // [ 'star', 'code', … ]
\WPDS\Icons::exists( 'rocket' ); // true
```

---

## Adding or replacing icons

```php
add_filter( 'wpds/icons', function ( $icons ) {
	$icons['sparkle'] = '<svg viewBox="0 0 24 24" width="1em" height="1em" '
		. 'fill="none" stroke="currentColor" stroke-width="2" '
		. 'stroke-linecap="round" stroke-linejoin="round">'
		. '<path d="M12 2l2 7 7 2-7 2-2 7-2-7-7-2 7-2z"/></svg>';

	// Replacing an existing name updates every instance already published.
	$icons['code'] = '<svg viewBox="0 0 24 24" …>…</svg>';

	return $icons;
} );
```

Two properties worth stating explicitly:

**One filter covers both sides.** The registry is printed to the editor as
`window.wpdsIcons`, so an icon added here appears in the editor canvas *and* on the
front end with no second registration step. This was not true in 0.2.0 — the editor
printed the icon name as text while the front end rendered SVG — and fixing it by
sharing one source of truth is why there is only one filter.

**Replacing an icon updates existing content.** Because the post stores the name, a
new SVG reaches every published instance with nothing re-saved. This is the concrete
reason Service Card is a dynamic component; see
[`STATIC-VS-DYNAMIC.md`](STATIC-VS-DYNAMIC.md).

---

## Writing a good icon

`RenderTest::test_built_in_icons_are_tokenisable` enforces the first three on the
built-in set:

1. **Start with `<svg`** — the value is markup, not a URL or a name.
2. **Include a `viewBox`** — without it the icon cannot scale to
   `--wpds-icon-size`.
3. **Use `currentColor`, never a hard-coded colour.** A hex value in an icon is a
   design value that no token can reach, which defeats the point.
4. **Size in `em`** (`width="1em" height="1em"`) so the icon follows the font size
   its container sets from a token.
5. **No `<script>`, no external references, no `<image>`.**

```html
<svg viewBox="0 0 24 24" width="1em" height="1em"
     fill="none" stroke="currentColor" stroke-width="2"
     stroke-linecap="round" stroke-linejoin="round">
  <polyline points="20 6 9 17 4 12"/>
</svg>
```

---

## Security

SVG from the registry is printed **unescaped**, because escaping it would render it
as visible text. That is safe under one condition, which the framework maintains and
you must too:

**Registry values are framework-owned constants. They are never built from user
input.** The user attribute selects *which key to look up*; it never becomes markup.
A name that is not in the registry is escaped as text.

If you add icons from a filter, the same rule applies: hard-code the SVG. Never
interpolate a request parameter, post meta, or an uploaded file into an icon string.

---

## Accessibility

Icons in WPDS components are decorative and are hidden from assistive technology:

```html
<span class="wpds-service-card__icon" aria-hidden="true"><svg …></svg></span>
```

The heading carries the meaning. `accessibility.spec.js` asserts both that the icon
is `aria-hidden` and that it contributes no accessible name.

If you build a component where an icon carries meaning on its own — an icon-only
button, say — do not copy this pattern. Give the control a visible or
screen-reader-only label instead; an `aria-hidden` icon with no other label is an
unlabelled control.

---

## Styling

The icon container is styled from tokens:

```css
.wpds-service-card__icon {
	width: var(--wpds-icon-size);
	height: var(--wpds-icon-size);
	font-size: calc( var(--wpds-icon-size) * 0.55 );
	border-radius: var(--wpds-radius-button);
	background: color-mix( in srgb, var(--wpds-color-primary) 12%, transparent );
	color: var(--wpds-color-primary);
}
```

Because the SVG uses `currentColor` and `em` units, `--wpds-color-primary` and
`--wpds-icon-size` control it entirely — one token change restyles every icon on the
site.
