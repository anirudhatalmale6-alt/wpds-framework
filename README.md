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
**v0.2.1 — verified in a real WordPress install.**

- Full spec: [`ARCHITECTURE.md`](ARCHITECTURE.md) (v0.2.0 — dynamic-vs-static decision
  rule, per-instance control whitelist, `component.json → block.json` compiler,
  Content/Structure/Design/Behavior separation, baseline-first performance).
- Core: Token Engine, Registry, Component API, Variant System, Extension API (`src/core/`).
- Components: **Button** (static), **Card** (static), **Service Card** (dynamic) — each with variants.
- **Verification report** (WP 7.0.3 / PHP 8.3 / Twenty Twenty-Four / no Kadence, 15/15 pass):
  [`docs/VERIFICATION-REPORT.md`](docs/VERIFICATION-REPORT.md) · checklist evidence in
  [`docs/WP-POC.md`](docs/WP-POC.md).
- **CSS loading strategy** (what actually loads, measured): [`docs/CSS-LOADING.md`](docs/CSS-LOADING.md).
- **Why Service Card is dynamic**: [`docs/WHY-SERVICE-CARD-IS-DYNAMIC.md`](docs/WHY-SERVICE-CARD-IS-DYNAMIC.md).
- **Live proof:** open `demo/index.html` — 3 Service Cards, change one global token,
  all update, content unchanged. Screenshots in [`demo/`](demo/).
- Cascade/precedence across two themes with no `!important`: [`docs/CASCADE-TEST.md`](docs/CASCADE-TEST.md).

## Install

**From the ZIP (no build step needed):**
WordPress → Plugins → Add New → Upload Plugin → choose `wpds-framework-0.2.1.zip` →
Install Now → Activate. Requires WordPress 6.4+ and PHP 7.4+.

**From source:**

```bash
git clone https://github.com/anirudhatalmale6-alt/wpds-framework.git
cd wpds-framework
npm install
npm run build                 # editor bundle (wp-scripts CLEANS build/, so run it first)
php bin/tokens-build.php      # tokens.json -> build/tokens.css + theme.json fragment
php bin/demo-build.php         # demo assets
```

Then symlink or copy the folder into `wp-content/plugins/` and activate.

### Try the token propagation
Move the sliders in `demo/index.html`: change `--wpds-radius-card` once and all three
cards update; the titles/descriptions/buttons never change. That's the framework's core
guarantee — design is global, content is per-instance.

## License
GPL-2.0-or-later.
