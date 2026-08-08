# Changelog

All notable changes to WPDS are documented here. Format: Keep a Changelog; SemVer.

## [0.2.0] — Unreleased
### Added
- Core skeleton: Token Engine, Component Registry, Component API, Variant System,
  Extension API (`src/core/`).
- Design-token layer: `tokens/tokens.json` → `build/tokens.css` (live custom-property
  cascade; semantic tokens alias primitives via `var()`) + generated `theme.json` fragment.
- Three components wired end-to-end:
  - **Button** (static) — 4 variants, 3 sizes.
  - **Card** (static, InnerBlocks container) — 4 variants.
  - **Service Card** (dynamic, PHP `render.php`) — 4 variants, alignment + layout.
- Architectural Proof #1 (`demo/`): 3 Service Cards, one global-token change updates all,
  content unchanged. Captured screenshots.
- Cascade/precedence test across two themes with no `!important` (`docs/CASCADE-TEST.md`).
- Spec updated to **v0.2.0** with the dynamic-vs-static decision rule, per-instance
  control whitelist, `component.json → block.json` compiler contract, baseline-first
  performance policy, and the Content/Structure/Design/Behavior separation.

### Notes
- Editor `edit.js`/`save.js` sources are included; the compiled `build/` block bundles
  (via `@wordpress/scripts`) land in the next milestone.

## [0.1.0]
### Added
- Initial architecture specification.
