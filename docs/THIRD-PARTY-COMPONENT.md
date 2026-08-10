# Build a third-party component

**Can a developer who did not build WPDS add a component without touching WPDS?**

Yes. This page is the whole process, from a clean checkout to an installable plugin.
A complete working example lives in [`examples/acme-components/`](../examples/acme-components/) —
two components, one static and one dynamic, with their own tokens, their own
variants, and composition against a framework component.

**Nothing in WPDS core is edited at any point.** No registry change, no entry added
to the framework's editor bundle, no core token file touched, no change to the
conformance suite.

Where the framework got in the way, that is recorded in
[§7 Known limitations](#7-known-limitations) rather than worked around quietly.

---

## What you have to do, and what the framework does

| You | The framework |
|---|---|
| Register your component directory | Loads and validates each manifest |
| Register your own tokens (if any) | Compiles block attributes from the manifest |
| Register your own inserter category | Compiles variant CSS and attaches it per block |
| Enqueue your own editor script | Loads your CSS only on pages that use the component |
| | Resolves `uses` and wires stylesheet dependencies |
| | Enforces the design lock |
| | Runs the render callback for dynamic components |

Four things, three of which are ordinary WordPress. Everything in the right-hand
column follows from the manifest.

---

## 1. Scaffold

From anywhere:

```bash
php /path/to/wpds-framework/bin/new-component.php acme/stat \
    --dir=/path/to/my-plugin/components --title="Stat"
```

`--dir` may be absolute, so it works outside the framework. For a server-rendered
component add `--dynamic`; for one that renders another component's markup add
`--uses=wpds/button`.

The generator writes exactly the files that rendering strategy needs:

| Static | Dynamic |
|---|---|
| `component.json` | `component.json` |
| `block.json` | `block.json` |
| `component.css` | `component.css` |
| `variants.json` | `variants.json` |
| `edit.js` | `edit.js` |
| `save.js` | `render.php` |

It also tells you the registration snippet to paste into your plugin, because
auto-discovery does not reach outside the framework.

**The scaffold already satisfies the contract.** You can run the conformance check
on it before writing a line.

---

## 2. Fill in the contract

Same four categories as any WPDS component — see
[`COMPONENT-MANIFEST.md`](COMPONENT-MANIFEST.md). Nothing about the manifest differs
for a third party except the vendor prefix in the name.

```json
{
  "name": "acme/stat",
  "title": "Stat",
  "version": "1.0.0",
  "render": "static",
  "category": "acme-blocks",
  "requires": { "wpds": ">=0.5.0" },

  "content": {
    "value": { "type": "string", "control": "text", "default": "" },
    "label": { "type": "string", "control": "text", "default": "" }
  },
  "structure": {
    "align":   { "type": "enum", "options": [ "start", "center" ], "default": "center" },
    "variant": { "type": "enum", "options": [ "default", "primary", "success" ], "default": "default" }
  },
  "design": {
    "tokens": [ "--wpds-acme-stat-size", "--wpds-color-muted", "…" ],
    "providesTokens": [],
    "instanceOverrides": []
  }
}
```

Your base CSS class comes from your vendor: `acme/stat` renders as `.acme-stat`, and
its stylesheet handle is `acme-stat-style`. You are not put in the framework's
namespace.

Mirror the content and structure fields into `block.json` attributes — the
conformance check verifies they agree, in both directions.

---

## 3. Tokens

Component CSS may reference any WPDS semantic token. To add tokens of your own, use
the `wpds/tokens` filter:

```php
add_filter( 'wpds/tokens', function ( $data ) {
	$data['semantic']['acme-stat-size']  = '{size.text-3xl}';
	$data['semantic']['acme-stat-value'] = 'var(--wpds-color-text)';
	return $data;
} );
```

Two things worth knowing:

- **Values may reference WPDS primitives** with `{group.key}`, and the reference
  stays live. A site that changes `size.text-3xl` changes your component too — which
  is the point.
- **Tokens live in the `--wpds-` namespace**, prefixed with your vendor
  (`acme-stat-size`). That namespace is the one the framework manages; the vendor
  prefix is what stops two plugins colliding. See §7.

Then use them like any other token:

```css
.acme-stat__value {
	font-size: var(--wpds-acme-stat-size);
	color: var(--wpds-acme-stat-value);
}
```

Rules are the same as for first-party components: **semantic tokens only**, no
colour literals, no `!important`. The conformance check enforces all three.

---

## 4. Variants and composition

Variants work exactly as documented in [`VARIANTS.md`](VARIANTS.md) — a named set of
token overrides, no core involvement:

```json
{
  "component": "acme/stat",
  "base": ".acme-stat",
  "variants": {
    "default": {},
    "primary": { "tokens": { "--wpds-acme-stat-value": "var(--wpds-color-primary)" } },
    "success": { "tokens": { "--wpds-acme-stat-value": "var(--wpds-color-success)" } }
  }
}
```

To render a framework component inside yours, declare it:

```json
"uses": [ "wpds/button" ]
```

and emit its markup:

```php
<a class="wpds-button wpds-button--primary wpds-button--sm" href="<?php echo esc_url( $url ); ?>">
```

WPDS turns that declaration into a real stylesheet dependency, so Button's CSS
arrives on any page with your component on it — even one with no Button block. Your
plugin does nothing to make that happen. See [`COMPOSITION.md`](COMPOSITION.md).

**Do not restyle the component you composed.** Overriding `.wpds-button` in your
stylesheet forks it, and the point of composition is that a change to Button reaches
every button.

---

## 5. Register it

Four hooks, in your plugin's main file:

```php
// 1. Your components. Must run before init:10, when WPDS boots.
add_action( 'plugins_loaded', function () {
	if ( ! function_exists( 'wpds_register_component' ) ) {
		return; // WPDS is not active; do nothing rather than fatal.
	}
	wpds_register_component( __DIR__ . '/components/stat' );
	wpds_register_component( __DIR__ . '/components/callout' );
} );

// 2. Your tokens.
add_filter( 'wpds/tokens', 'acme_components_tokens' );

// 3. Your inserter category. Plain WordPress; you may use WPDS's instead.
add_filter( 'block_categories_all', function ( $categories ) {
	array_unshift( $categories, array(
		'slug'  => 'acme-blocks',
		'title' => __( 'Acme Components', 'acme-components' ),
	) );
	return $categories;
} );

// 4. Your editor script. See §6.
add_action( 'enqueue_block_editor_assets', function () {
	wp_enqueue_script(
		'acme-components-editor',
		plugin_dir_url( __FILE__ ) . 'editor.js',
		array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ),
		'1.0.0',
		true
	);
} );
```

That is the entire integration.

---

## 6. The editor script

WPDS registers your **block** server-side from the manifest — every attribute, the
design lock, the render callback. What it cannot supply is the editor UI, because
its own editor bundle only compiles what is inside the framework. So your plugin
ships its own script.

You have two options, and the framework does not care which:

**No build step.** Write plain JavaScript against `wp.element.createElement`, as
[`examples/acme-components/editor.js`](../examples/acme-components/editor.js) does.
The plugin then has no toolchain at all.

**JSX**, with `@wordpress/scripts`, exactly as WPDS does for its own components. The
generator's `edit.js` is JSX, so this is the path if you keep it as written.

Either way, two conventions:

- Panels named **Content** and **Structure**. No colour, typography or spacing
  controls — the design lock means they would do nothing anyway.
- **The canvas must match the front end.** Apply the same classes your renderer
  applies. A canvas that differs from the rendered page is a defect.

Your editor script gets `window.wpdsIcons` for free — the same registry the server
renders from — so an icon anyone adds through `wpds/icons` appears in your component
too.

---

## 7. Check it

Run the framework's own contract rules against your directory:

```bash
php /path/to/wpds-framework/bin/conformance.php \
    --dir=components \
    --bootstrap=conformance-bootstrap.php
```

```
ok    callout
ok    stat
WPDS conformance: 2 component(s) pass all 11 contract rules.
```

Eleven rules, the same ones WPDS applies to itself: manifest validity, identity
across three files, the rendering-strategy file set, the design lock, attribute
agreement, semantic-tokens-only CSS, declared tokens matching actual usage, no
design literals, variant conformance, declared composition, and escaping in dynamic
renderers.

**You never write a per-component contract test.** Add a third component and the
same command covers it.

`--bootstrap` loads a file that registers your tokens, so the checker knows they
exist. One file per plugin, written once:

```php
<?php
require_once __DIR__ . '/acme-tokens.php';
add_filter( 'wpds/tokens', 'acme_components_tokens' );
```

Exit code is non-zero on any failure, so it drops straight into CI:

```yaml
- run: php vendor/wpds/framework/bin/conformance.php --dir=components --bootstrap=conformance-bootstrap.php
```

---

## Known limitations

Recorded rather than worked around. Each one is real; none blocks building a
component.

### The framework cannot supply your editor UI
`src/index.js` discovers components with `require.context`, which is resolved at
build time and only sees the framework's own directory. Your plugin ships its own
editor script (§6).

This is arguably correct — WPDS cannot compile JavaScript it has never seen — but it
does mean the editor half is not automatic the way the PHP half is, and the
generator's `edit.js` implies a build step it does not set up for you.

### Third-party tokens live in the `--wpds-` namespace
`--acme-stat-size` is rejected; it must be `--wpds-acme-stat-size`. The token
namespace is deliberately owned by the framework so that a single `:root` layer and
one deprecation policy cover everything, but it does read oddly for a token your
plugin defines and owns.

### Your tokens need registering twice for a CLI check
Once in the plugin (for WordPress) and once in a bootstrap file (for the conformance
runner), because the runner has no WordPress to load your plugin into. The example
keeps both pointing at one shared file, so the definitions are not duplicated — but
it is still two registrations.

### The conformance runner checks files, not a running site
It does not boot WordPress, so it cannot see problems that only appear at runtime —
a component whose CSS never loads because of a typo'd handle, for instance. Cover
those with a Playwright test, as
[`tests/e2e/third-party.spec.js`](../tests/e2e/third-party.spec.js) does.

### `providesTokens` is not validated against descendants
A component may declare it repoints a token for the components inside it, but the
framework does not check that anything actually reads it. Low impact; worth knowing.

---

## What this milestone found

Building the example surfaced five genuine framework defects. All are fixed in
0.5.0, and all were found by doing the thing rather than by reasoning about it:

1. **The base CSS class was hardcoded to `wpds-`.** `acme/callout` rendered as
   `.wpds-callout` — squatting the framework's namespace, and colliding with any
   future first-party component of that slug or with a second vendor using it.
   Now derived from the vendor. First-party classes are unchanged.
2. **`wpds/tokens` emitted nothing.** The documented way to add a token changed the
   data and never reached the page, so a third-party component reading its own token
   silently got no value. The engine now emits tokens added by filters.
3. **The generator could only write inside the framework.** `--dir` was always
   resolved relative to the WPDS root, so it could not scaffold anybody else's
   plugin — which defeats the point of it being the documented way to build a
   component.
4. **The conformance rules were locked inside WPDS's test suite.** A third party had
   to copy or edit them, which means being checked by a fork of the contract rather
   than by the contract. They now live in `WPDS\Contract_Checker`, used by WPDS's
   suite, the CLI runner and anybody else's CI.
5. **Both CLI tools fatalled from the plugin ZIP.** They required the PHPUnit
   bootstrap, which the ZIP does not ship — so the generator and the conformance
   runner worked in the repository and died for anybody who installed the plugin.
   The WordPress shim now lives in `bin/wp-shim.php` and ships with the plugin, and
   CI builds the package and runs both tools from it. Found by running the artefact
   rather than the checkout — the same way the ZIP-rooting bug was found in 0.3.0.

---

## Reference

- Example plugin: [`examples/acme-components/`](../examples/acme-components/)
- Proof it works: [`tests/e2e/third-party.spec.js`](../tests/e2e/third-party.spec.js)
- The contract: [`COMPONENT-MANIFEST.md`](COMPONENT-MANIFEST.md)
- Building a component: [`CREATING-A-COMPONENT.md`](CREATING-A-COMPONENT.md)
- Public API and hooks: [`PUBLIC-API.md`](PUBLIC-API.md) · [`HOOKS.md`](HOOKS.md)
- What is stable: [`STABILITY.md`](STABILITY.md)
