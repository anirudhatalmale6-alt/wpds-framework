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

**The core is in a stable phase; the library is open.** See
[`docs/STABILITY.md`](docs/STABILITY.md).

New components are welcome. Start with the generator:

```bash
php bin/new-component.php wpds/steps --uses=wpds/icon
```

Before proposing one, two questions worth answering in the pull request:

1. **What does it demonstrate that the existing fourteen do not?** A component that
   only recombines mechanisms already covered adds maintenance for nothing.
2. **Should it compose, or stand alone?** Testimonial composes nothing on purpose.
   Composition is for markup you would otherwise duplicate, not a goal in itself.

Changes to the CORE are held to a higher bar, because the contract is stable and
fourteen components depend on it. A core change should be additive, and should be
motivated by a real component that could not be built without it — the way
`design.providesTokens` came out of building Hero, not out of a design session.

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
