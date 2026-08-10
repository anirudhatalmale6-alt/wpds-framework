# Changelog

All notable changes to WPDS are documented here. Format: Keep a Changelog; SemVer.

## [0.5.0] — 2026-08-10 — Third-party extension validation

The milestone that answers one question: **can a developer who did not build WPDS
add a component without touching WPDS?** Yes — and building the proof found five
genuine defects in the framework, all listed under *Fixed*.

The proof is [`examples/acme-components/`](examples/acme-components/): a separate
plugin with two components (one static, one dynamic), its own tokens, its own
variants, its own inserter category, and composition against `wpds/button`. It edits
no WPDS core file. Full walkthrough:
[`docs/THIRD-PARTY-COMPONENT.md`](docs/THIRD-PARTY-COMPONENT.md).

### Added
- **`WPDS\Contract_Checker`** — the component contract as a reusable check, and
  **`bin/conformance.php`**, a runner that applies it to ANY directory:
  `php bin/conformance.php --dir=components --bootstrap=tokens.php`. Eleven rules,
  the same ones WPDS applies to itself. A third-party developer never writes a
  per-component contract test, and never edits WPDS's suite to be checked by it.
- **`tests/phpunit/GeneratorTest.php`** — the generator is now part of the developer
  API, so it is tested like one: file sets per rendering strategy, both strategies
  producing the same contract, and the property everything rests on — its output
  passes the contract checks **unmodified**.
- **`tests/e2e/third-party.spec.js`** — 13 end-to-end tests against the example
  plugin in a real WordPress, covering every acceptance criterion for the milestone.
- **CI job for third-party conformance**, so a break in the extension story fails the
  build.
- `Registry::base_class()` and `Token_Engine::added_tokens()` are public API.

### Changed
- **FAQ is now STATIC.** Re-examined under the strict decision rule at the client's
  request. Its only live dependency was a decorative chevron resolved from the icon
  registry — a fixed marker, named by a constant in the renderer, not author-chosen
  content. That does not justify a server render on every request, and the same
  marker is drawn in CSS with no registry lookup. Contrast Feature List and Pricing
  Card, where the icon name is stored **per item by the author**: replacing the
  registry there changes content people chose, which is the real justification.
  FAQ no longer composes `wpds/icon`.
- The generator's closing message now depends on where it wrote: inside the
  framework it says discovery is automatic, outside it prints the registration
  snippet, because auto-discovery does not reach a third-party plugin.

### Fixed — all five found by building and running the example, not by review
- **The base CSS class was hardcoded to `wpds-`.** A third-party component named
  `acme/callout` rendered as `.wpds-callout`: it squatted the framework's namespace,
  and would collide with any future first-party component of that slug or with a
  second vendor using it. Now derived from the vendor (`acme-callout`). First-party
  classes are unchanged, so no saved content, theme override or documented class
  name moves.
- **`wpds/tokens` emitted nothing.** The documented way to add a token changed the
  data and never reached the page, because `build/tokens.css` is generated from the
  file at build time. A third-party component reading its own token silently got no
  value at all. The engine now emits tokens added by filters, resolving
  `{group.key}` references live exactly as the build does.
- **The generator could only write inside the framework.** `--dir` was always
  resolved against the WPDS root, so it could not scaffold anybody else's plugin —
  which defeats the point of it being the documented way to build a component. It
  now accepts an absolute path.
- **The test-suite stub generated style handles in the wrong namespace.** It
  hardcoded `wpds-{slug}-style` where WordPress generates `{namespace}-{slug}-style`,
  which would have hidden the base-class defect above from the unit suite.
- **The shipped CLI tools fatalled from the plugin ZIP.** `bin/new-component.php` and
  `bin/conformance.php` required the PHPUnit bootstrap, which the ZIP does not
  contain — so the generator and the conformance runner worked in the repository and
  died for anybody who installed the plugin, which is precisely the audience this
  milestone is for. The WordPress shim now lives in `bin/wp-shim.php` and ships, and
  a CI job builds the package and runs both tools from it. Found by running the
  artefact rather than the checkout.

### Known limitations — documented, not worked around
Recorded in [`docs/THIRD-PARTY-COMPONENT.md`](docs/THIRD-PARTY-COMPONENT.md):
the framework cannot supply a third party's editor UI; third-party tokens live in
the `--wpds-` namespace; tokens need registering twice to be seen by both WordPress
and the CLI checker; the runner checks files rather than a running site; and
`providesTokens` is not validated against descendants.

## [0.4.0] — 2026-08-09 — Component library

The first library release. **The core did not change shape**: every component below
was built against the 0.3.0 contract exactly as documented, using the same manifest,
the same validation, the same composition mechanism and the same rendering rule.
That was the point of the milestone — three additive changes were needed and are
listed under *Changed*, but nothing was redesigned.

WPDS Core and its public API are now in a **stable phase**. See
[`docs/STABILITY.md`](docs/STABILITY.md).

### Added — components (11 new, 14 total)

Tier 1, primitives with no dependencies:

| Component | Rendering | Notes |
|---|---|---|
| **Container** | static | Width, rhythm and gap. Owns no look of its own. |
| **Heading** | static | Level and visual size are chosen independently. |
| **Text** | static | Size and tone as bounded choices. |
| **Icon** | dynamic | Resolves a name against the live icon registry. |
| **Badge** | static | Five status variants; one rule plus token overrides. |

Tier 2, composed from tier 1 via `uses`:

| Component | Rendering | Composes |
|---|---|---|
| **CTA** | static | Heading, Text, Button |
| **Feature List** | dynamic | Icon |
| **Hero** | static | Container, Heading, Text, Button |
| **Pricing Card** | dynamic | Badge, Feature List, Icon, Button |
| **Testimonial** | static | nothing — not every component should compose |
| **FAQ** | dynamic | Icon; native `<details>`/`<summary>`, no JavaScript |

The Hero → Container → Button and Pricing Card → Badge / Feature List / Button
chains from the brief now exist as real components rather than fixtures.

### Added — the machinery that makes component #50 the same work as #4

- **Contract conformance suite** (`tests/phpunit/ContractConformanceTest.php`).
  Parameterised over **every registered component** rather than naming any of them:
  manifest validity, identity consistency across three files, the design lock in
  both `component.json` and `block.json`, block attributes matching the compiled
  manifest, semantic-tokens-only CSS, declared tokens matching actual usage, no
  hard-coded design values, variant conformance, composition resolving, escaping in
  dynamic renderers, and rendered markup carrying no design values. **Add a
  component and it is covered the moment it exists.** No new test file, no checklist.
- **A check that would have caught the 0.2.1 defect at authoring time**: if a
  component's markup contains another component's class, it must declare that
  component in `uses`.
- **Component generator** (`bin/new-component.php`). Scaffolds the six files already
  wired to the contract. Its output passes the lint and the conformance suite
  unmodified — verified as part of the release.
- **The editor bundle discovers components** instead of importing them by hand.
  `src/index.js` never changes when a component is added, matching what
  `Registry::register_directory()` already did on the PHP side.

### Added — tokens

14 semantic tokens for the new components (status colours, a soft primary tint, the
heading type scale, icon sizes, layout widths, section rhythm, badge spacing) and
their primitives. All follow the existing naming rules; the lint enforces it.

Six icons: `chevron`, `plus`, `quote`, `zap`, `users`, plus the existing set.

### Changed — three additive contract changes, no redesign

- **`design.providesTokens`** (new, optional). Tokens a component repoints *for its
  descendants* rather than consuming itself. Hero's `contrast` variant sets
  `--wpds-color-heading` so the Heading inside it inverts; Hero's own stylesheet
  never reads it. Before this key such a token had nowhere honest to live: listing
  it in `tokens` makes the manifest claim a dependency the CSS does not have, and
  omitting it means a variant silently repoints something the manifest never
  mentions. Surfaced by building Hero, not by theorising.
- **A variant may only repoint a token the component declares** — in `tokens` or in
  `providesTokens`. A typo in a variant used to emit a custom property nothing
  reads, which looks like it works and does nothing at all.
- **Token name collisions are rejected.** A primitive and a semantic token that
  flatten to the same custom property (`primitives.width.content` and
  `semantic.width-content` both emit `--wpds-width-content`) now fail validation
  instead of letting the second declaration silently win. Found while adding the
  layout width tokens.

### Changed — other

- `RegistryTest` counts components against the filesystem rather than a literal, so
  adding a component no longer means editing a test.
- The manifest's `validate_manifest()` normalises `design` defensively, since it is
  public API and is legitimately called on a hand-built array.

### Fixed

- `bin/new-component.php` used `$title`, which collides with a WordPress global.

## [0.3.0] — 2026-08-09 — Framework stabilisation

The API-stabilisation milestone. No new components: Button, Card and Service Card
remain the whole library, because three components are enough to exercise every part
of the contract (static, dynamic, variants, content, structure, tokens, composition,
asset dependencies, server rendering, icon registry). The goal of this release is
that adding the 50th component is the same amount of work as adding the 4th.

### Added
- **Automated test suite.** 125 PHPUnit cases over WPDS Core and 27 Playwright cases
  over the Gutenberg surface, covering every item on the stabilisation checklist.
  See [`docs/TESTING.md`](docs/TESTING.md).
- **Continuous integration** (`.github/workflows/ci.yml`): PHP lint on 7.4–8.4, PHPCS,
  PHPUnit, the WPDS project lint, JS lint, build, and Playwright E2E against a real
  WordPress.
- **`WPDS\Framework`** — the public facade. Everything reachable from `wpds()` is
  stable under SemVer; everything else is marked `@internal`. See
  [`docs/PUBLIC-API.md`](docs/PUBLIC-API.md).
- **`WPDS\Dependency_Resolver`** — the composition graph, with transitive resolution,
  cycle detection, missing-dependency reporting and reverse lookup
  (`dependents_of()`, i.e. "what breaks if I change Button?").
- **`WPDS\Diagnostics`** — one error channel. Every validation failure is recorded,
  shown to administrators as an admin notice, and readable from `wpds()->diagnostics()`.
- **Strict manifest validation.** Names, versions, render strategy, content types,
  structure enums, token namespacing, override whitelisting, composition entries and
  framework-version constraints are all checked at registration time.
- **Token deprecation mechanism.** A renamed token keeps resolving through an emitted
  alias (`--wpds-old: var(--wpds-new)`) until the major release named in `removeIn`.
- **`bin/lint.php`** — the project lint that catches drift *between* files: component
  CSS reading a primitive token, a stylesheet using an undefined token, a manifest
  whose `design.tokens` disagrees with its own CSS.
- **Component `requires`** — a component can declare the framework version it needs.
- **Whitelisted instance overrides implemented end to end.** A component may expose a
  named token for per-instance override; the value is sanitised and emitted as a
  custom property on the wrapper. Nothing else can reach a design value.
- Performance baselines: [`docs/PERFORMANCE.md`](docs/PERFORMANCE.md).
- Documentation set: Getting Started, Architecture, Design Tokens, Creating a
  Component, Component Manifest, Variants, Composition, Static vs Dynamic, Icons,
  Extension API, Hooks, Public API, Versioning, Testing, Contributing, Performance.

### Changed
- **Composition wiring is now transitive, not one level deep.** `hero → container →
  button` loads Button's CSS even though Hero never names Button, and even when
  Container ships no stylesheet of its own. One-level wiring silently lost that
  chain — a generalisation of the 0.2.1 under-loading defect.
- **Invalid components no longer register.** Previously a malformed manifest was
  skipped silently; now it is refused with a message naming the problem.
- **A component may not re-open per-instance design through native block supports.**
  `supports.color`, `supports.typography` and `supports.spacing` must be false, or
  the component is rejected. Token propagation is only true if this holds.
- **Variants are validated against their manifest.** A variant offered in
  `component.json` but absent from `variants.json` (or the reverse) blocks
  registration instead of producing a control that silently does nothing.
- **Component CSS consumes semantic tokens only.** Button was reading six primitive
  tokens directly (`--wpds-space-2`, `--wpds-color-gray-100`, `--wpds-size-text-sm`,
  …), which broke the documented layering. New semantic tokens were added and the
  lint now enforces the rule.
- `design.tokens` in all three manifests now matches what the stylesheets actually
  use, and the lint keeps them in step.
- `Registry` exposes `components()`, `get()`, `resolver()` and `dependencies_of()`.

### Deprecated
- `--wpds-text-title` → `--wpds-font-size-title`
- `--wpds-text-body` → `--wpds-font-size-body`

  Both read as colour tokens next to `--wpds-color-text`. The old names still resolve
  through emitted aliases and will be removed in 1.0.0.

### Fixed
- `Token_Engine::token_version()` called `filemtime()` on `build/tokens.css` without
  checking it exists, which raised a warning on a source checkout that had not been
  built yet.
- The token build now warns when a semantic token references a primitive that does
  not exist, instead of emitting a dead `{group.key}` literal into the stylesheet.
- Site-level token overrides (`wpds/token_overrides`) sanitise their values; a value
  containing `;` could previously close the declaration and inject arbitrary CSS.
- The block category is no longer added twice if something else already registered it.

## [0.2.1] — 2026-08-09 — Real WordPress POC build
Verified end-to-end in a real WordPress install (WP 7.0.3, PHP 8.3, Twenty Twenty-Four,
no Kadence). Full evidence: [`docs/VERIFICATION-REPORT.md`](docs/VERIFICATION-REPORT.md).

### Added
- **Compiled editor bundle.** `@wordpress/scripts` build → `build/index.js` +
  `build/index.asset.php`; a single entry (`src/index.js`) registers all three components'
  editor UI. Enqueued once on `enqueue_block_editor_assets`. Installing the ZIP now needs
  **no build step**.
- **Icon registry** (`WPDS\Icons`, filter `wpds/icons`) — icon names resolve to inline SVG
  at render time. This is the concrete requirement that makes Service Card dynamic; see
  [`docs/WHY-SERVICE-CARD-IS-DYNAMIC.md`](docs/WHY-SERVICE-CARD-IS-DYNAMIC.md).
- **Component composition:** components declare `"uses": ["wpds/button"]` in
  `component.json`; the registry turns that into a real stylesheet dependency.
- Editor canvas now renders the resolved icon SVG (server registry handed to the editor as
  `window.wpdsIcons`), applies variant/alignment/layout classes, and lists the available
  icon names as field help.
- Docs: `docs/VERIFICATION-REPORT.md`, `docs/CSS-LOADING.md`,
  `docs/WHY-SERVICE-CARD-IS-DYNAMIC.md`, `docs/WP-POC.md`.

### Changed
- **CSS loading is genuinely on-demand.** Variant CSS is attached to each component's own
  block style handle via `wp_add_inline_style()` instead of being enqueued globally, so a
  page loads CSS only for the components it renders. The global
  `wp_enqueue_scripts`/`enqueue_block_assets` hooks for variant CSS were removed from the
  registry. Documented in [`docs/CSS-LOADING.md`](docs/CSS-LOADING.md), with the remaining
  optimisations (used-variant pruning, token subsetting) on the roadmap.
- `block.json` for all three components: per-block `editorScript` removed (one shared
  bundle); `supports.spacing`, `supports.color`, `supports.typography` all `false`, so no
  per-instance design panels appear in the inspector.
- `Registry::register_one()` returns registration info so style dependencies can be wired
  after every component is registered.
- Service Card `edit.js` no longer imports `@wordpress/server-side-render` (one fewer
  editor dependency).

### Fixed
- **Editor showed the icon name as text** while the frontend rendered the SVG.
- **Composed components under-loaded CSS**: a page with only Service Cards did not load
  Button CSS, so the nested call-to-action rendered unstyled. Fixed by `"uses"`.
- **Token resolver inlined literal values** (`{radius.3}` → `12px`) instead of emitting
  `var(--wpds-radius-3)`, which broke the primitive → semantic cascade chain. Semantic
  tokens now reference primitives live, so a change at any level flows down.

### Docs
- Corrected the reported test environment: the install is **WordPress 7.0.3**, not 6.6.2
  as stated in the first POC report. All checks were re-run against 7.0.3.

## [0.2.0] — Architecture v0.2.0 + first proof
### Added
- Core skeleton: Token Engine, Component Registry, Component API, Variant System,
  Extension API (`src/core/`).
- Design-token layer: `tokens/tokens.json` → `build/tokens.css` (two-tier primitives →
  semantic, pure CSS custom-property cascade) + a generated `theme.json` fragment merged as
  a *default* so the active theme always wins.
- Three components wired end to end: **Button** (static, 4 variants × 3 sizes),
  **Card** (static, InnerBlocks container, 4 variants), **Service Card** (dynamic PHP
  render, 4 variants + alignment + layout).
- Architectural Proof #1 (`demo/`): 3 Service Cards, one global token change updates all
  three, content untouched.
- Two-theme cascade/precedence test with no `!important` — `docs/CASCADE-TEST.md`.

### Changed (spec v0.1.0 → v0.2.0, from client review)
- Dynamic rendering is **no longer mandatory**; §3 now states an explicit
  dynamic-vs-static decision rule, and Button/Card are static under it.
- Per-instance controls narrowed to an explicit whitelist: Content ✓, Structure ✓,
  arbitrary Design ✗ (design overrides are opt-in per component, off by default).
- `component.json → compiler → block.json` contract documented, with the justification for
  the extra layer.
- Performance policy set to baseline-first: no object-cache fragment caching until a
  benchmark demands it.
- **Content / Structure / Design / Behavior** promoted to the four top-level keys of every
  component manifest.

## [0.1.0]
### Added
- Initial architecture specification (`ARCHITECTURE.md`).
