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
- 🧪 323 unit tests + end-to-end tests, and CI on every push
- ♿ WCAG 2.1 AA target, verified with axe-core · 🔒 WordPress security practices
- 🆓 GPL-2.0-or-later, SemVer, a documented public API and deprecation policy
- 🚫 No theme dependency

## Status

**v0.5.0 — third-party extension validation.** WPDS Core and its public API are in a
[stable phase](docs/STABILITY.md).

14 first-party components, plus a working [example plugin](examples/acme-components/)
proving a developer who did not build WPDS can add components **without editing
WPDS core** — with the framework's own contract rules checking their work. Full
walkthrough: [Build a Third-Party Component](docs/THIRD-PARTY-COMPONENT.md).

- **Documentation index:** [`docs/`](docs/README.md)
- **Start here:** [Getting Started](docs/GETTING-STARTED.md) · [Stability](docs/STABILITY.md) · [Architecture](ARCHITECTURE.md)
- **The library:** [Components](docs/COMPONENTS.md)
- **Extend it:** [Build a Third-Party Component](docs/THIRD-PARTY-COMPONENT.md)
- **Build something:** [Creating a Component](docs/CREATING-A-COMPONENT.md) · [Component Manifest](docs/COMPONENT-MANIFEST.md)
- **Depend on it:** [Public API](docs/PUBLIC-API.md) · [Versioning](docs/VERSIONING.md) · [Hooks](docs/HOOKS.md)
- **Evidence:** [Stabilisation Report](docs/STABILIZATION-REPORT.md) · [Testing](docs/TESTING.md) · [Performance](docs/PERFORMANCE.md) · [CSS Loading](docs/CSS-LOADING.md)

### Components

**Primitives:** Container, Heading, Text, Icon, Badge, Button, Card
**Composed:** CTA, Feature List, Hero, Pricing Card, Service Card, Testimonial, FAQ

Nine are static and five are dynamic, by one rule applied per component. Full
reference, options and the composition graph: [Components](docs/COMPONENTS.md).

## Install

**From the ZIP** (no build step): WordPress → Plugins → Add New → Upload Plugin →
`wpds-framework-0.5.0.zip` → Install Now → Activate. Requires WordPress 6.4+ and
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
./vendor/bin/phpunit     # unit suite, incl. the contract conformance suite
php bin/conformance.php  # the contract, over any directory of components
npm run lint:js
npx playwright test      # 27 end-to-end tests, needs a running WordPress
```

CI runs all of it on every push, plus a PHP 7.4–8.4 syntax matrix and a staleness
check on the generated token CSS.

## Adding a component

```bash
php bin/new-component.php wpds/steps --uses=wpds/icon
```

The generator writes the six files already wired to the contract. There is no
registration step — both the PHP registry and the editor bundle discover
`src/components` — and the conformance suite covers your component the moment the
files exist.

## Contributing

See [`CONTRIBUTING.md`](CONTRIBUTING.md).

## Licence

GPL-2.0-or-later.
