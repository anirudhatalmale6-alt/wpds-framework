# Creating a component

The goal of the stabilisation work is that this page does not get longer as the
library grows: adding the 50th component should be the same process as adding the
4th. Everything below applies equally to a first-party component and to one shipped
by your own plugin.

We will build `acme/callout` — a static component with two variants that renders a
`wpds/button` inside itself, so it exercises content, structure, tokens, variants
and composition.

---

## 0. Start with the generator

```bash
php bin/new-component.php acme/callout --uses=wpds/button
```

It writes all six files already wired to the contract — a valid manifest, a
`block.json` whose attributes match it, the design lock set, a CSS skeleton using
semantic tokens, and an editor UI with Content and Structure panels. **The output
passes the lint and the conformance suite unmodified**, so what is left is the part
that is genuinely specific to your component: its content fields, its markup and its
CSS.

Add `--dynamic` for a server-rendered component. Everything below explains what the
generator produced and what to change.

## 1. Files

A component is a directory. Nothing else registers it — no core edit, no include
list, and no entry to add to the editor bundle: both the PHP registry and
`src/index.js` discover `src/components`.

```
acme-callout/
├── component.json     the manifest: the contract
├── block.json         the compiled WordPress block descriptor
├── component.css      styles, semantic tokens only
├── variants.json      named token overrides
├── edit.js            editor UI (React)
└── save.js            saved markup   (static only; dynamic uses render.php)
```

---

## 2. `component.json`

```json
{
  "name": "acme/callout",
  "title": "Callout",
  "version": "1.0.0",
  "render": "static",
  "category": "wpds-cards",

  "requires": { "wpds": ">=0.3.0" },
  "uses": [ "wpds/button" ],

  "content": {
    "heading":    { "type": "string", "control": "text",     "default": "" },
    "body":       { "type": "string", "control": "textarea", "default": "" },
    "buttonText": { "type": "string", "control": "text",     "default": "Learn more" },
    "buttonUrl":  { "type": "string", "control": "url",      "default": "#" }
  },

  "structure": {
    "variant": { "type": "enum", "options": [ "default", "urgent" ], "default": "default" }
  },

  "design": {
    "tokens": [
      "--wpds-color-surface",
      "--wpds-color-text",
      "--wpds-radius-card",
      "--wpds-space-card",
      "--wpds-space-stack"
    ],
    "instanceOverrides": []
  },

  "behavior": { "interactions": [], "reducedMotion": true },
  "supports": { "anchor": true }
}
```

Full field reference: [`COMPONENT-MANIFEST.md`](COMPONENT-MANIFEST.md).

**`design.tokens` must list exactly what your CSS uses** — no more, no less.
`bin/lint.php` checks both directions.

---

## 3. `block.json`

```json
{
  "$schema": "https://schemas.wp.org/trunk/block.json",
  "apiVersion": 3,
  "name": "acme/callout",
  "title": "Callout",
  "category": "wpds-cards",
  "textdomain": "wpds",
  "attributes": {
    "heading":    { "type": "string", "default": "" },
    "body":       { "type": "string", "default": "" },
    "buttonText": { "type": "string", "default": "Learn more" },
    "buttonUrl":  { "type": "string", "default": "#" },
    "variant":    { "type": "string", "default": "default" }
  },
  "supports": {
    "anchor": true,
    "html": false,
    "color": false,
    "spacing": false,
    "typography": false
  },
  "style": "file:./component.css"
}
```

Two things matter here:

- **`style` is what makes on-demand CSS work.** WordPress enqueues this handle only
  when the block is on the page, and it is the handle WPDS attaches your variant CSS
  and composition dependencies to. A component with no `style` gets no CSS loading
  and no dependency wiring.
- **The three design supports must be false.** The framework refuses to register a
  component that re-opens per-instance design; see the manifest reference for why.

> **Why two files?** `component.json` is the design-system contract — categories,
> tokens, variants, composition. `block.json` is WordPress's file format. The
> compiler derives block attributes from the manifest, so the manifest stays the
> single source of truth even though WordPress needs its own descriptor.

---

## 4. `component.css`

```css
.acme-callout {
	display: flex;
	flex-direction: column;
	gap: var(--wpds-space-stack);
	background: var(--wpds-color-surface);
	color: var(--wpds-color-text);
	border-radius: var(--wpds-radius-card);
	padding: var(--wpds-space-card);
}
```

Rules:

1. **Semantic tokens only.** Never `var(--wpds-space-2)` — that is a primitive. If
   no semantic token fits, add one; that is the correct fix and it takes a minute.
2. **No raw design values.** No hex colours, no pixel radii, no shadows. Anything
   hard-coded here cannot be re-themed.
3. **No `!important`.** The theme must be able to win.
4. **Layout is fine.** `display`, `flex-direction`, `gap` structure — those are not
   design decisions a token should own.

---

## 5. `variants.json`

```json
{
  "component": "acme/callout",
  "base": ".acme-callout",
  "variants": {
    "default": {},
    "urgent": {
      "tokens": {
        "--wpds-color-surface": "var(--wpds-color-primary)",
        "--wpds-color-text": "var(--wpds-color-on-primary)"
      }
    }
  }
}
```

A variant may **only repoint tokens**. It cannot add declarations or new selectors —
that restriction is what makes a variant cheap and keeps it inheriting every future
change to the component's CSS.

The variant keys and the `structure.variant` options must match exactly. Drift in
either direction blocks registration, because a variant an author can pick but that
has no CSS is worse than no variant at all. See [`VARIANTS.md`](VARIANTS.md).

---

## 6. `edit.js`

```jsx
import { __ } from '@wordpress/i18n';
import { useBlockProps, InspectorControls, RichText } from '@wordpress/block-editor';
import { PanelBody, TextControl, SelectControl } from '@wordpress/components';

export default function Edit( { attributes, setAttributes } ) {
	const { heading, body, buttonText, buttonUrl, variant } = attributes;
	const blockProps = useBlockProps( {
		className: `acme-callout acme-callout--${ variant }`,
	} );

	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Content', 'wpds' ) }>
					<TextControl
						label={ __( 'Button text', 'wpds' ) }
						value={ buttonText }
						onChange={ ( value ) => setAttributes( { buttonText: value } ) }
					/>
					<TextControl
						label={ __( 'Button URL', 'wpds' ) }
						value={ buttonUrl }
						onChange={ ( value ) => setAttributes( { buttonUrl: value } ) }
					/>
				</PanelBody>
				<PanelBody title={ __( 'Structure', 'wpds' ) }>
					<SelectControl
						label={ __( 'Variant', 'wpds' ) }
						value={ variant }
						options={ [
							{ label: 'Default', value: 'default' },
							{ label: 'Urgent', value: 'urgent' },
						] }
						onChange={ ( value ) => setAttributes( { variant: value } ) }
					/>
				</PanelBody>
			</InspectorControls>

			<div { ...blockProps }>
				<RichText
					tagName="h3"
					value={ heading }
					onChange={ ( value ) => setAttributes( { heading: value } ) }
					placeholder={ __( 'Heading…', 'wpds' ) }
				/>
				<RichText
					tagName="p"
					value={ body }
					onChange={ ( value ) => setAttributes( { body: value } ) }
					placeholder={ __( 'Body…', 'wpds' ) }
				/>
				<a className="wpds-button wpds-button--primary" href={ buttonUrl }>
					{ buttonText }
				</a>
			</div>
		</>
	);
}
```

Two conventions:

- **Panels are named `Content` and `Structure`,** matching the manifest categories.
  The E2E suite asserts no `Color`, `Typography` or `Dimensions` panel appears.
- **The canvas should look like the front end.** Apply the same classes the renderer
  applies. Divergence here is a real defect class — 0.2.1 shipped an editor that
  printed the icon *name* as text while the front end rendered the SVG.

---

## 7. `save.js` (static) or `render.php` (dynamic)

Static — saves markup, no design values:

```jsx
import { useBlockProps, RichText } from '@wordpress/block-editor';

export default function save( { attributes } ) {
	const { heading, body, buttonText, buttonUrl, variant } = attributes;
	const blockProps = useBlockProps.save( {
		className: `acme-callout acme-callout--${ variant }`,
	} );

	return (
		<div { ...blockProps }>
			<RichText.Content tagName="h3" value={ heading } />
			<RichText.Content tagName="p" value={ body } />
			<a className="wpds-button wpds-button--primary" href={ buttonUrl }>
				{ buttonText }
			</a>
		</div>
	);
}
```

Dynamic — see [`STATIC-VS-DYNAMIC.md`](STATIC-VS-DYNAMIC.md) for when you need this
and what `$wpds` gives you.

---

## 8. Register it

From your own plugin:

```php
add_action( 'plugins_loaded', function () {
	if ( function_exists( 'wpds_register_component' ) ) {
		wpds_register_component( __DIR__ . '/components/acme-callout' );
	}
} );
```

or, for a whole directory:

```php
add_action( 'wpds/register', function ( $registry ) {
	$registry->register_directory( __DIR__ . '/components' );
} );
```

First-party components in `src/components/` are discovered automatically. Both paths
run through identical validation and wiring.

---

## 9. Check it

Your component is covered by the **conformance suite** the moment its files exist —
it is parameterised over every registered component, so there is no per-component
test to write for the contract-level guarantees. Write tests for your component's own
behaviour; the contract checks itself.

```bash
php bin/lint.php        # manifest, tokens, variants, CSS/manifest agreement
./vendor/bin/phpcs      # WordPress coding standards
./vendor/bin/phpunit    # framework behaviour
npm run lint:js
npx playwright test     # against a real WordPress
```

If your component did not appear, the reason is waiting for you:

```php
foreach ( wpds()->diagnostics() as $problem ) {
	error_log( "{$problem['source']}: {$problem['message']}" );
}
```

Administrators also see it as an admin notice. WPDS never fails silently — a
component either registers correctly or tells you why it did not.

---

## Checklist

- [ ] `component.json` validates (`php bin/lint.php`)
- [ ] `design.tokens` matches what `component.css` actually uses
- [ ] Component CSS references **semantic** tokens only
- [ ] No hex colours, pixel values, shadows or `!important` in the CSS
- [ ] `block.json` has `style` and all three design supports false
- [ ] `variants.json` keys match `structure.variant` options exactly
- [ ] Anything rendered from another component is declared in `uses`
- [ ] Editor canvas matches the rendered output
- [ ] `render.php` escapes every attribute it prints
- [ ] Tests added, all suites green
