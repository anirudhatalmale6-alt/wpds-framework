# WPDS — WordPress Design System Framework

A token-driven **component framework for native Gutenberg**. Author reusable
components where **content is per-instance** and **design is per-component** — change
a design token once and it propagates to every instance on every page, with no post
edited and nothing re-saved.

- 🧩 A real component architecture — registry, component API, extension API — not a block pack
- 🎨 Hierarchical design tokens on the CSS cascade, aliasing `theme.json` and Global Styles
- 🧱 Variants as token overrides of the same component, never separate blocks
- 🔗 Composition: components declare `uses`, and the framework resolves assets transitively
- 🔀 Static *or* dynamic rendering per component, by an explicit decision rule
- ⚡ Zero React on the front end; PHP render plus on-demand token CSS
- 🧪 125 unit tests + 27 end-to-end tests, and CI on every push
- ♿ WCAG 2.1 AA target, verified with axe-core · 🔒 WordPress security practices
- 🆓 GPL-2.0-or-later, SemVer, a documented public API and deprecation policy
- 🚫 No theme dependency

## Status

**v0.3.0 — framework stabilisation.** The core contract is locked and covered by
tests; the component library comes next.

- **Documentation index:** [`docs/`](docs/README.md)
- **Start here:** [Getting Started](docs/GETTING-STARTED.md) · [Architecture](ARCHITECTURE.md)
- **Build something:** [Creating a Component](docs/CREATING-A-COMPONENT.md) · [Component Manifest](docs/COMPONENT-MANIFEST.md)
- **Depend on it:** [Public API](docs/PUBLIC-API.md) · [Versioning](docs/VERSIONING.md) · [Hooks](docs/HOOKS.md)
- **Evidence:** [Stabilisation Report](docs/STABILIZATION-REPORT.md) · [Testing](docs/TESTING.md) · [Performance](docs/PERFORMANCE.md) · [CSS Loading](docs/CSS-LOADING.md)

### Components

Three, deliberately. Between them they exercise static rendering, dynamic rendering,
variants, content, structure, tokens, composition, asset dependencies and the icon
registry — the entire contract, with nothing redundant.

| Component | Rendering | Demonstrates |
|---|---|---|
| **Button** | static | Variants, structure options, being composed into others |
| **Card** | static | `InnerBlocks` container, variant token overrides |
| **Service Card** | dynamic | Server-side render, icon registry, composition (`uses: wpds/button`) |

## Install

**From the ZIP** (no build step): WordPress → Plugins → Add New → Upload Plugin →
`wpds-framework-0.3.0.zip` → Install Now → Activate. Requires WordPress 6.4+ and
PHP 7.4+.

**From source:**

```bash
git clone https://github.com/anirudhatalmale6-alt/wpds-framework.git
cd wpds-framework
composer install
npm install
npm run build:all      # editor bundle, then the generated token CSS
```

> `wp-scripts build` **cleans** `build/`, so the generators must run after it.
> `npm run build:all` does the whole sequence — use it rather than `npm run build`.

## The core idea, in one example

Publish a page with three Service Cards. Then, without opening the editor:

```php
add_filter( 'wpds/token_overrides', function ( $overrides ) {
	$overrides['radius-card'] = '2px';
	return $overrides;
} );
```

Reload. All three cards restyle. `post_content` and `post_modified` are byte-identical.

That is asserted on a real WordPress by
`tests/e2e/tokens.spec.js::one token change restyles every instance without touching the post`.

## Checks

```bash
php bin/lint-php.php     # syntax, every PHP file
php bin/lint.php         # tokens, manifests, variants, CSS consistency
./vendor/bin/phpcs       # WordPress Coding Standards
./vendor/bin/phpunit     # 125 unit tests
npm run lint:js
npx playwright test      # 27 end-to-end tests, needs a running WordPress
```

CI runs all of it on every push, plus a PHP 7.4–8.4 syntax matrix and a staleness
check on the generated token CSS.

## Contributing

See [`CONTRIBUTING.md`](CONTRIBUTING.md). Note the scope rule: **new components are
not being accepted yet.** The library grows once the core contract has settled; until
then the most valuable contributions are tests, documentation and core fixes.

## Licence

GPL-2.0-or-later.
