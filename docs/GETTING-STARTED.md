# Getting started

WPDS is a component framework for native Gutenberg. **Content is per-instance,
design is per-component** — change a design token once and every instance on every
page updates, with no post edited and nothing re-saved.

---

## Install

**From the ZIP** (no build step):

WordPress → Plugins → Add New → Upload Plugin → `wpds-framework-0.3.0.zip` →
Install Now → Activate.

Requires WordPress 6.4+ and PHP 7.4+. No theme dependency.

**From source:**

```bash
git clone https://github.com/anirudhatalmale6-alt/wpds-framework.git
cd wpds-framework
composer install
npm install
npm run build:all      # editor bundle, then the generated token CSS
```

Then symlink or copy the folder into `wp-content/plugins/` and activate.

> `wp-scripts build` **cleans** `build/`, so the token and demo generators must run
> after it. `npm run build:all` does the whole sequence; use it rather than
> `npm run build` alone.

---

## Five minutes

### 1. Add a component

Add a **Service Card** from the inserter (under *WPDS Components*). Fill in the
title, description, icon name and button.

Look at the inspector: **Content** and **Structure**, and nothing else. There is no
Color panel, no Typography panel, no Dimensions panel. That absence is the framework
working — see step 3.

### 2. Look at what was saved

Tools → the code editor (`⌥⌘M`). The saved block is data:

```html
<!-- wp:wpds/service-card {"icon":"code","title":"Custom Development",
     "description":"Bespoke builds.","buttonText":"Learn More"} /-->
```

No colours. No pixel values. No shadows. That is why a token change can restyle
content published a year ago.

### 3. Change a token

Add this to a plugin or your theme's `functions.php`:

```php
add_filter( 'wpds/token_overrides', function ( $overrides ) {
	$overrides['radius-card']   = '2px';
	$overrides['color-primary'] = '#7c3aed';
	return $overrides;
} );
```

Reload the page you already published. Every card is now square-cornered and purple.
You did not open the editor, and `post_modified` did not change.

That is the whole idea. Everything else is machinery for keeping it true as the
library grows.

---

## The three shipped components

| Component | Rendering | Why |
|---|---|---|
| **Button** | static | Output is fully determined by its saved attributes |
| **Card** | static | Container for inner blocks; same reasoning |
| **Service Card** | dynamic | Resolves an icon *name* to SVG from a live server registry |

Three is deliberate. They cover static and dynamic rendering, variants, content,
structure, tokens, composition, asset dependencies and the icon registry — the whole
contract, with nothing redundant. The library grows only once the contract is
stable.

---

## Where to go next

| You want to… | Read |
|---|---|
| Understand the design | [`ARCHITECTURE.md`](../ARCHITECTURE.md) |
| Build a component | [`CREATING-A-COMPONENT.md`](CREATING-A-COMPONENT.md) |
| Know every manifest field | [`COMPONENT-MANIFEST.md`](COMPONENT-MANIFEST.md) |
| Re-theme the system | [`DESIGN-TOKENS.md`](DESIGN-TOKENS.md) |
| Add a variant | [`VARIANTS.md`](VARIANTS.md) |
| Compose components | [`COMPOSITION.md`](COMPOSITION.md) |
| Choose static or dynamic | [`STATIC-VS-DYNAMIC.md`](STATIC-VS-DYNAMIC.md) |
| Extend without forking | [`EXTENSION-API.md`](EXTENSION-API.md) · [`HOOKS.md`](HOOKS.md) |
| Know what is stable | [`PUBLIC-API.md`](PUBLIC-API.md) · [`VERSIONING.md`](VERSIONING.md) |
| Run or write tests | [`TESTING.md`](TESTING.md) |
| See the numbers | [`PERFORMANCE.md`](PERFORMANCE.md) |

---

## When something does not work

WPDS never fails silently. A component that does not appear did not register, and
the reason is recorded:

```php
foreach ( wpds()->diagnostics() as $problem ) {
	error_log( "{$problem['source']}: {$problem['message']}" );
}
```

Administrators also see an admin notice. Before deploying, run the same checks CI
runs:

```bash
php bin/lint.php
./vendor/bin/phpunit
```
