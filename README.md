# WPDS — WordPress Design System Framework

A token-driven **component framework for native Gutenberg**. Author reusable
components (Button, Card, Service Card, Hero, CTA, …) where **content is
per-instance** and **design is per-component** — change a design token once and it
propagates to every instance on every page.

- 🧩 Real component architecture (registry + component API + extension API), not a block pack
- 🎨 Hierarchical design tokens on the CSS cascade, aliasing theme.json / Global Styles (no conflicts)
- 🔁 Dynamic (server-rendered) blocks → design changes never freeze into old posts
- 🧱 Variants as token overrides of the same component (not separate blocks)
- ⚡ Zero React on the frontend; PHP render + on-demand token CSS
- ♿ WCAG 2.1 AA target · 🔒 WP security best practices · 🧪 CI + tests
- 🆓 GPL-2.0-or-later, SemVer, docs, extension hooks — open source from day one
- 🚫 No Kadence (or any theme) dependency

## Status
**v0.1.0 — architecture draft.** See [`ARCHITECTURE.md`](ARCHITECTURE.md) for the full
specification (system architecture, token model, component API, variants, registry,
Gutenberg/React-vs-PHP boundaries, dynamic-block trade-offs, versioning/migration,
security & accessibility, performance, folder structure, open-source setup).

## License
GPL-2.0-or-later.
