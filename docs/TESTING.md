# Testing

Before 0.3.0, WPDS was verified by hand: run the checklist, read the output, write
it up. That found real defects, but it does not scale and it does not stop a
regression six months later. This release converts all of it into automated tests.

Two suites, deliberately split:

| Suite | What it covers | Needs | Runtime |
|---|---|---|---|
| **PHPUnit** (`tests/phpunit`) | WPDS Core: tokens, manifests, registry, variants, composition, rendering, public API | Nothing — PHP only | ~0.02 s |
| **Playwright** (`tests/e2e`) | The WordPress surface: registration, editor, persistence, asset loading, accessibility | A running WordPress | ~90 s |

The split is not arbitrary. Core logic touches a small, well-understood set of
WordPress functions, so stubbing them makes the suite run in a blink with no install
step — which is what makes it realistic to run on every save. Everything the stubs
*cannot* faithfully model — real block registration, the editor, enqueue ordering on
a rendered page — is covered by the E2E suite against a real WordPress. Neither
suite is a substitute for the other, and nothing important is covered by only the
stubs.

---

## Running

```bash
composer install
npm install
php bin/tokens-build.php        # the unit suite reads build/tokens.css

./vendor/bin/phpunit            # 125 tests
./vendor/bin/phpcs              # WordPress Coding Standards
php bin/lint.php                # WPDS project lint (51 checks)
php bin/lint-php.php            # syntax, every PHP file
npm run lint:js

# E2E — against any WordPress with the plugin active
WP_BASE_URL=http://localhost:8888 \
WP_USER=admin WP_PASSWORD=password \
npx playwright test
```

For E2E, `.wp-env.json` will start a suitable WordPress:

```bash
npx wp-env start
npx playwright test
```

The E2E suite needs `tests/e2e/mu-plugins` mapped into `wp-content/mu-plugins`
(`.wp-env.json` does this). That helper exposes an admin-only endpoint the token
tests use to drive the documented `wpds/token_overrides` filter. It is test-only and
is not in the plugin ZIP.

---

## Coverage against the stabilisation checklist

| Requirement | Where |
|---|---|
| Token resolution | `TokenEngineTest::test_generated_css_keeps_the_primitive_reference_live` |
| Primitive → semantic inheritance | `TokenEngineTest::test_no_semantic_token_inlines_a_primitive_value` |
| Component registration | `RegistryTest::test_registers_the_shipped_components`, `editor.spec.js` |
| Manifest validation | `ManifestValidationTest` (17 cases) |
| Variant resolution | `VariantSystemTest` (10 cases) |
| Component dependencies | `DependencyResolverTest` (10 cases), `RegistryTest`, `frontend.spec.js` |
| Static rendering | `RegistryTest::test_only_dynamic_components_get_a_render_callback` |
| Dynamic rendering | `RenderTest` (13 cases) |
| Icon registry | `RenderTest::test_icon_is_resolved_at_render_time_from_the_registry`, `editor.spec.js` |
| Gutenberg insertion | `editor.spec.js` |
| Attribute persistence | `editor.spec.js::content and structure persist across a save and reload` |
| Token propagation | `tokens.spec.js::one token change restyles every instance without touching the post` |
| CSS loading | `frontend.spec.js::a page loads CSS only for the components it renders` |
| No unwanted design attributes | `editor.spec.js::design is NOT editable per instance`, `RenderTest::test_rendered_markup_contains_no_design_values` |
| Frontend rendering | `frontend.spec.js` (10 cases) |
| Accessibility | `accessibility.spec.js` (5 cases, axe-core) |

---

## Tests worth knowing about

**`tokens.spec.js` — the framework's central promise, on a real page.** Publishes
three cards, records their computed radius and rendered markup, changes one token at
the site level, reloads the *same* URL, and asserts every instance restyled while
`post_content` and `post_modified` stayed byte-identical. If this ever fails, the
framework does not do the thing it exists to do.

**`RegistryTest::test_transitive_css_survives_a_dependency_that_ships_no_stylesheet`
— the regression guard for the 0.2.1 defect, generalised.** A three-link chain whose
middle component ships no CSS. Direct-edge wiring silently loses the leaf's
stylesheet here; transitive wiring does not.

**`RenderTest::test_rendered_markup_contains_no_design_values`** — asserts on the
markup itself that no colour, dimension, shadow or font declaration reaches the
output. This is what makes a token change able to restyle old content.

**`PublicApiTest`** — asserts every documented public method exists with its
documented required-argument count, that every advertised hook is genuinely fired,
and that the four places the version appears agree. It exists to make a promise
expensive to break.

**`frontend.spec.js::the framework emits no !important`** — walks the real CSSOM and
inspects only WPDS's own stylesheets. Core and the theme use `!important` heavily in
their preset utilities; holding them to our rule would make the gate depend on which
theme is installed.

---

## Fixtures

`tests/fixtures/components/` holds deliberately broken components — invalid names,
structure defaults outside their own options, dynamic without a renderer, circular
composition, variants that disagree with their manifest, unsafe variant values. The
suite asserts each is rejected **with a useful message**.

Two fixtures prove mechanisms the shipped components do not use:

- `overrides/` — whitelisted per-instance token overrides, end to end.
- `chain-top / chain-middle / chain-leaf` — transitive composition through a
  component with no stylesheet.

Both are test fixtures rather than library components on purpose: the mechanism gets
proved without expanding the component library, which this phase deliberately does
not do.

---

## Continuous integration

`.github/workflows/ci.yml` runs on every push and pull request:

| Job | What it does |
|---|---|
| `php-lint` | Syntax on PHP 7.4, 8.0, 8.1, 8.2, 8.3, 8.4 — every version the plugin claims to support |
| `phpcs` | WordPress Coding Standards |
| `phpunit` | Unit suite on PHP 7.4 and 8.3 |
| `wpds-lint` | Token, manifest, variant and CSS consistency |
| `js` | ESLint, editor build, and a check that `build/tokens.css` is not stale |
| `e2e` | Playwright against a real WordPress via `wp-env`, plus an error-log check |
| `ci` | Gate job; fails if any of the above failed |

The stale-build check deserves a note. `build/tokens.css` is committed so the ZIP
installs without a build step, which means it can drift from `tokens.json`. When it
does, token changes silently "do nothing". CI rebuilds and diffs, turning a
confusing runtime symptom into a build failure.

---

## Writing a test

PHP — extend the shared base, which resets hook, style and block state between cases:

```php
namespace WPDS\Tests;

/**
 * Test case.
 *
 * @covers \WPDS\Registry
 */
class MyTest extends TestCase {

	/**
	 * What this proves.
	 *
	 * @return void
	 */
	public function test_something() {
		$registry = new \WPDS\Registry( new \WPDS\Component_API(), new \WPDS\Variant_System() );
		$registry->register_component( $this->fixture( 'valid-basic' ) );
		$registry->boot();

		$this->assertArrayHasKey( 'fixture/basic', $registry->components() );
		// Assert against readable messages, not JSON:
		$this->assertStringContainsString( 'expected text', $this->diagnostics() );
	}
}
```

E2E — use the helpers; they create content through the editor's own data layer, so
every spec exercises the same insertion and save path an author would:

```js
const { publishPageWithBlocks, rawHtml, wpdsStyleHandles } = require( './helpers' );

test( 'my scenario', async ( { page } ) => {
	const { link } = await publishPageWithBlocks( page, 'Title', [
		[ 'wpds/service-card', { title: 'Hello' } ],
	] );

	await page.goto( link );
	await expect( page.locator( '.wpds-service-card' ) ).toBeVisible();
} );
```

Two conventions, both learned the hard way:

- **Give every assertion a message.** `expect( handles, 'a Button-only page must not
  load Service Card CSS' ).not.toContain( … )` tells the next person what broke
  without them reading the test.
- **Test the guarantee, not the implementation.** Assert that a token change
  restyles every instance — not that a particular method was called.
