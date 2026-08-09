# Contributing to WPDS

WPDS is GPL-2.0-or-later and open to contributions. This page is what you need to
get a change merged.

---

## Setup

```bash
git clone https://github.com/anirudhatalmale6-alt/wpds-framework.git
cd wpds-framework

composer install
npm install
npm run build:all
```

`npm run build:all` runs the editor build and *then* the generators, in that order.
`wp-scripts build` cleans `build/`, so running the generators first silently loses
their output.

To develop against a real WordPress:

```bash
npx wp-env start        # http://localhost:8888, admin / password
```

---

## Before you open a pull request

Run what CI runs:

```bash
php bin/lint-php.php     # syntax, every PHP file
php bin/lint.php         # tokens, manifests, variants, CSS consistency
./vendor/bin/phpcs       # WordPress Coding Standards
./vendor/bin/phpunit     # unit suite
npm run lint:js
npx playwright test      # needs a running WordPress
```

All of it must pass. CI runs the same checks plus a PHP 7.4–8.4 syntax matrix and a
staleness check on the generated token CSS.

---

## Scope

**The component library is deliberately small.** Button, Card and Service Card
between them exercise static rendering, dynamic rendering, variants, content,
structure, tokens, composition, asset dependencies and the icon registry. Until the
core contract is settled, new components are not accepted — a fourth component that
uses only mechanisms the first three already cover adds maintenance and proves
nothing.

Preferred contributions, roughly in order:

1. Bug fixes with a failing test that the fix turns green.
2. Tests for behaviour that is currently only asserted by hand.
3. Documentation that answers a question you actually had.
4. Core improvements that make components simpler to write.
5. New components — once the library phase opens.

If you want to build components now, ship them from your own plugin. That path is
supported, documented, and identical to the one first-party components use.

---

## Standards

**PHP.** WordPress Coding Standards. `src/` and `wpds-framework.php` are held to the
full standard with no path exemptions and report zero errors and zero warnings —
please keep it that way. `tests/` and `bin/` have a small documented set of
exemptions in `.phpcs.xml.dist` for sniffs that encode WordPress *runtime*
conventions and do not apply to tooling.

**JavaScript.** `@wordpress/eslint-plugin`. `npm run lint:js -- --fix` handles
formatting.

**CSS.** Component CSS references **semantic tokens only** — never a primitive
(`--wpds-space-2`), never a raw value, never `!important`. `bin/lint.php` enforces
this. If no semantic token fits, add one; that is the correct fix.

**Comments.** Explain *why*, not *what*. The interesting comments in this codebase
record a decision and its alternative — why composition is wired transitively rather
than one level deep, why registration is three phases, why there is no fragment
cache. If a comment restates the line below it, delete it.

---

## Tests

Every behavioural change needs a test. The rule of thumb:

- **Logic** — token resolution, validation, the composition graph, rendering → a
  PHPUnit test. Fast, no WordPress needed.
- **WordPress surface** — registration, editor, persistence, asset loading,
  accessibility → a Playwright spec.

Test the guarantee, not the implementation. `tokens.spec.js` asserts that changing a
token restyles every instance while the post stays untouched — not that a particular
method was called. That test still passes if the internals are rewritten, and still
fails if the promise breaks.

Give assertions a message. `expect( handles, 'a Button-only page must not load
Service Card CSS' )` tells the next person what broke without them reading the test.

Details: [`docs/TESTING.md`](docs/TESTING.md).

---

## Changing the public API

Anything in [`docs/PUBLIC-API.md`](docs/PUBLIC-API.md) is stable under SemVer. To
change it:

1. Update `docs/PUBLIC-API.md`.
2. Update `tests/phpunit/PublicApiTest.php`.
3. Record it in `CHANGELOG.md`.
4. If something is being removed, deprecate it first — see
   [`docs/VERSIONING.md`](docs/VERSIONING.md). Nothing is removed without a
   deprecation period.

Adding to the public API is a bigger commitment than it looks: from 1.0.0 every
entry must be supported indefinitely. New surface stays `@internal` until three
different components have shown they need it. Easier to promote later than to
retract.

---

## Commits and pull requests

Present tense, imperative, explain the why:

```
Wire composition dependencies transitively

Direct-edge wiring lost the chain when an intermediate component shipped no
stylesheet of its own (hero → container → button). Resolve the transitive
closure instead, filtered to components that have a style handle.
```

A pull request should say what changed, why, how it was verified, and whether it
touches the public API.

---

## Reporting a bug

Include the WordPress version, PHP version, active theme, WPDS version, and the
output of:

```php
foreach ( wpds()->diagnostics() as $problem ) {
	error_log( "{$problem['source']}: {$problem['message']}" );
}
```

WPDS never fails silently — if a component did not register, it recorded why, and
that message is usually the whole bug report.

---

## Licence

Contributions are licensed GPL-2.0-or-later, matching the project.
