# Changelog

All notable changes to WPDS are documented here. Format: Keep a Changelog; SemVer.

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
