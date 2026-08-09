# Changelog

All notable changes to WPDS are documented here. Format: Keep a Changelog; SemVer.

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
