# WPDS — WordPress Design System Framework
## Architecture Specification v0.2.0

A component framework and design-token system for native Gutenberg. WPDS lets
developers author reusable, token-driven components (Button, Card, Service Card,
Hero, CTA, …) where **content is per-instance** and **design is per-component**,
so a single design-token change propagates to every instance on every page.

No dependency on Kadence or any specific theme.

> **v0.2.0 changelog (review clarifications from Srinivas):**
> 1. Dynamic rendering is **no longer mandatory** — added an explicit dynamic-vs-static
>    decision rule (§3). Token propagation works for static components too.
> 2. Per-instance controls are now an **explicit whitelist** — resolved the
>    `supports.spacing.margin` contradiction (§4).
> 3. Documented the exact **component.json → compiler → block.json → WP** relationship (§5).
> 4. Added a **two-theme cascade/precedence test plan** proving no `!important` (§2.4, §15).
> 5. Caching: **baseline-and-benchmark first**, no fragment cache in v1 unless measured (§11).
> 6. Added the **Content / Structure / Design / Behavior** four-category separation as a
>    core principle, documented per component (§0.1, §4).

---

## 0. Design Principles (the non-negotiables)

1. **Separation of content and design.** A component stores content/data as
   attributes; visual design lives in the component (CSS consuming tokens) and is
   resolved from the current token system.
2. **Tokens are the only source of design values.** Component CSS references
   semantic custom properties; raw values (`16px`, `#0d6efd`) never appear in it.
   This is what makes a global redesign a one-line change — and it is **independent
   of whether a component is dynamic or static.**
3. **Native first.** We use WordPress/Gutenberg APIs (block.json, theme.json,
   Global Styles, Interactivity API) rather than reinventing them.
4. **Framework, not a block pack.** A registry + component API + extension API let
   third parties add components without editing core.
5. **Open source from commit #1.** GPL-2.0-or-later, SemVer, docs, tests, CI.

### 0.1 The Four-Category Separation (core principle)

Every component's public surface is classified into exactly four categories. This is
documented for every component and enforced by the component manifest.

```
CONTENT     what the author types      per-instance      title, description, icon, button
STRUCTURE   design-safe arrangement    per-instance      variant, layout, alignment
DESIGN      visual values (tokens)     global*           radius, shadow, color, type, spacing
BEHAVIOR    interaction                component-defined hover, focus, motion, JS islands
```
\* DESIGN is global by default (per-component / per-variant). Per-instance design is a
controlled, explicit opt-in only (see §4). CONTENT and STRUCTURE are freely editable
per instance; DESIGN and BEHAVIOR are not, unless a component explicitly opts in.

---

## 1. System Architecture

```
                          ┌─────────────────────────────┐
                          │        WPDS Core             │
                          │  (plugin: wpds-framework)    │
                          └──────────────┬──────────────┘
                                         │ boots
     ┌───────────────┬───────────────┬───┴───────────┬───────────────┬───────────────┐
     ▼               ▼               ▼               ▼               ▼               ▼
┌──────────┐  ┌──────────────┐  ┌───────────┐  ┌──────────┐  ┌──────────┐  ┌──────────────┐
│  Token   │  │  Component   │  │ Component │  │ Variant  │  │ Pattern  │  │  Extension   │
│  Engine  │  │  Registry    │  │   API     │  │  System  │  │ Library  │  │     API      │
└────┬─────┘  └──────┬───────┘  └─────┬─────┘  └────┬─────┘  └────┬─────┘  └──────┬───────┘
     │ emits         │ discovers,     │ compiles    │ classes +   │ composes      │ hooks/
     │ CSS-var        │ compiles &     │ manifest ->  │ token        │ components     │ filters for
     │ cascade        │ registers      │ block.json  │ overrides   │ into sections │ 3rd parties
     ▼               ▼                ▼             ▼             ▼               ▼
        ┌───────────────────────────────────────────────────────────────────┐
        │                     Components (self-contained)                    │
        │   button/  card/  service-card/  hero/  cta/  pricing-card/ ...    │
        │   each: component.json → block.json · edit.js · render.php / save  │
        │                          · component.css                          │
        └───────────────────────────────────────────────────────────────────┘
                                         │
                                         ▼
                              Pages / Templates / FSE
```

Layered mental model:

```
Framework
├── Design Tokens      → CSS custom-property cascade (Token Engine)
├── Component Registry → discovery + compile + registration
├── Component API      → the contract every component implements
├── Components         → dynamic OR static blocks (content = attributes)
├── Variants           → named token/class overrides of a component
├── Patterns           → pre-composed sections built from components
└── Extension API      → hooks/filters for third-party components & tokens
```

---

## 2. Design-Token Architecture (hierarchical, cascade-based)

The CSS cascade *is* the token hierarchy: tokens are custom properties layered at
descending scope so each level overrides the one above with **no `!important`**.

```
LEVEL 1  Framework Defaults      :root  (shipped by WPDS, lowest priority)
LEVEL 2  Theme / Site Overrides  :root  via theme.json + Global Styles + filter
LEVEL 3  Component Tokens        .wpds-card            (component-scoped alias)
LEVEL 4  Variant Tokens          .wpds-card--elevated  (override component token)
LEVEL 5  Instance Content        block attributes (content/structure only — never design*)
```
\* per-instance design only via an explicit whitelist (§4).

### 2.1 Two-tier token model
- **Primitive tokens** — raw scales: `--wpds-color-blue-600`, `--wpds-space-4`,
  `--wpds-radius-3`, `--wpds-shadow-2`.
- **Semantic tokens** — intent-based, what components consume: `--wpds-color-primary`,
  `--wpds-color-surface`, `--wpds-space-card`, `--wpds-radius-card`, `--wpds-shadow-card`.

Components reference **only semantic tokens**; semantic tokens reference primitives.

### 2.2 Worked example — card radius through every level
```css
/* LEVEL 1  build/tokens.css (WPDS default) */
:root { --wpds-radius-3: 12px;
        --wpds-radius-card: var(--wpds-radius-3); }

/* LEVEL 2  site theme override (Global Styles / wpds/token_overrides filter) */
:root { --wpds-radius-3: 16px; }        /* site bumps the whole scale */

/* LEVEL 3  component.css (component-scoped) */
.wpds-card { border-radius: var(--wpds-radius-card); }

/* LEVEL 4  variants.json -> compiled class */
.wpds-card--elevated { --wpds-radius-card: var(--wpds-radius-4); }
```
No component CSS ever holds a raw value. Change L1 or L2 and it flows down everywhere.

### 2.3 Source of truth & generation
- `tokens/tokens.json` — canonical, human-editable (primitives + semantic + responsive).
- Build step → `build/tokens.css` (Level-1 `:root`) **and** a `theme.json` fragment for
  values WordPress owns natively (palette, font sizes, spacing) so they appear in the
  editor UI.
- Token Engine enqueues `tokens.css` and merges Level-2 overrides.

### 2.4 No conflict with theme.json / Global Styles (and how we prove it)
Rules:
1. **theme.json owns what it's good at; WPDS aliases it.**
   `--wpds-color-primary: var(--wp--preset--color--primary, #0d6efd);`
   If the theme or the user's Global Styles change the preset, WPDS inherits it.
2. **We never write the theme's theme.json.** WPDS ships its own fragment via
   `wp_theme_json_data_theme` / `_default` (merged, non-destructive). The theme merges
   **after** us, so the theme always wins — correct framework behavior.
3. **Namespacing.** Every WPDS var is `--wpds-…`; we only *read* `--wp--…`. Zero collision.
4. **Global Styles stay authoritative for end users.** WPDS consumes them.

**Proof (see §15):** a repeatable test across **two different themes** (e.g. Twenty
Twenty-Four and Twenty Twenty-Three) showing precedence
`Global Styles → WPDS semantic → component → variant` resolves correctly with **no
`!important` and no specificity hacks**.

---

## 3. Dynamic vs Static Components — the decision rule (v0.2.0)

Dynamic rendering is **NOT mandatory**. Token-driven design propagation works for both
static and dynamic components, because propagation is a property of the **CSS token
cascade**, not of the render path. (A static block's saved markup carries only class
names + content; the design still comes from token CSS at paint time.)

**Decision rule — a component is DYNAMIC (server-rendered `render.php`) only if it needs
one or more of:**
- Live/derived data at render time (queries, current user, dates, counts, options).
- Markup that must change when framework/component logic updates *without* re-saving posts
  (e.g. a card whose internal structure we expect to evolve).
- Server-side composition (loops over a data source, pulling from CPTs/options).
- Output that depends on context (`$block` context, template, query loop).

**Otherwise it is STATIC** (`save.js` writes semantic markup + class names; design still
flows from tokens). Static wins on raw performance (no PHP per render) and full page-cache
friendliness.

**Applying the rule to the starter set:**

| Component     | Type    | Why |
|---------------|---------|-----|
| Button        | **static**  | Pure presentational; markup is stable; design 100% via tokens. |
| Card          | **static**  | Container + slots; no server data; markup stable. |
| Service Card  | **dynamic** | **Concrete requirement:** its icon is stored as a *name* (`"code"`) and resolved to inline SVG at render time from a central, filterable icon registry (`WPDS\Icons` / `wpds/icons` filter). The post never stores the SVG — only the name — so the icon set can be corrected, restyled, or a whole icon pack swapped and **every existing card updates without editing or re-saving any post.** A static block would freeze whatever SVG existed at save time; block deprecations can migrate an *attribute schema*, but they cannot re-derive markup from a live server-side registry on each view. |

> **Why not just use deprecations for Service Card?** Deprecations migrate a block's
> *saved attributes* when the schema changes — a one-time, save-time transform. They do
> **not** give you *render-time derivation from live server state*. The Service Card's
> icon (name → current SVG from a filterable registry) is exactly render-time derivation:
> the output must reflect the *current* registry on every page view, for posts saved long
> ago, with no re-save. That is the specific capability that makes it dynamic. "Structure
> may evolve" alone would **not** justify dynamic — deprecations would cover that.

This gives us **both** render paths in the proof-of-concept, and documents exactly when to
pick which. If a *static* component's markup schema later needs to change, Gutenberg block
**deprecations** migrate old saved content — covered in §9.

> Note: static components can also be *hardened* against markup drift by keeping their
> saved HTML minimal (a wrapper + class names + content), so future design changes are
> pure CSS. That is the recommended static pattern.

---

## 4. Component API + per-instance control policy (v0.2.0)

Resolves the earlier contradiction. **The only things editable per instance are CONTENT
and STRUCTURE. DESIGN is not editable per instance unless a component explicitly
whitelists specific tokens.** We do **not** enable free-form block `supports` for
spacing/color/typography by default, because those are exactly the arbitrary design
values you want locked.

### 4.1 Per-instance permission matrix
```
CATEGORY     PROPERTY EXAMPLES                       PER-INSTANCE EDITABLE?
Content      title, description, icon, button        YES (always)
Structure    variant, layout, alignment              YES (always, but from a fixed enum)
Design       radius, shadow, color, typography,      NO  (global via tokens/variants)
             padding/margin                            └ unless listed in instanceOverrides
Behavior     hover, focus, motion, JS islands        NO  (component-defined)
```

Concretely: **`supports.spacing`, `supports.color`, `supports.typography` are OFF by
default.** The only `supports` we enable are `align` (wide/full — a layout/structure
concern, not a design-token concern) and `anchor`. Everything visual comes from tokens.

### 4.2 `component.json` — the manifest (source of truth)
```jsonc
{
  "$schema": "https://wpds.dev/schema/component/1.0.json",
  "name": "wpds/service-card",
  "title": "Service Card",
  "version": "1.0.0",
  "render": "dynamic",                 // "dynamic" | "static"  (§3 decision rule)
  "category": "wpds-cards",

  "content": {                         // CONTENT — per-instance
    "icon":        { "type": "string", "control": "icon" },
    "title":       { "type": "string", "control": "text",     "required": true },
    "description": { "type": "string", "control": "textarea" },
    "buttonText":  { "type": "string", "control": "text" },
    "buttonUrl":   { "type": "string", "control": "url" }
  },
  "structure": {                       // STRUCTURE — per-instance, fixed enums
    "variant":   { "type": "enum", "options": ["default","elevated","outlined","minimal"], "default": "default" },
    "alignment": { "type": "enum", "options": ["start","center","end"], "default": "start" },
    "layout":    { "type": "enum", "options": ["vertical","horizontal"], "default": "vertical" }
  },
  "design": {                          // DESIGN — global; the tokens this component consumes
    "tokens": [
      "--wpds-radius-card", "--wpds-space-card", "--wpds-shadow-card",
      "--wpds-color-surface", "--wpds-color-primary", "--wpds-font-heading"
    ],
    "instanceOverrides": []            // explicit opt-in whitelist; EMPTY = no per-instance design
  },
  "behavior": {                        // BEHAVIOR — component-defined
    "interactions": ["hover-lift", "focus-ring"],
    "reducedMotion": true
  },

  "supports": { "align": ["wide","full"], "anchor": true },   // NO spacing/color/typography
  "a11y": { "role": "article", "headingLevel": "configurable" }
}
```
The four top-level keys (`content` / `structure` / `design` / `behavior`) *are* the
four-category separation, machine-readable and documented per component.

---

## 5. component.json → block.json relationship (why, and the exact pipeline)

**Why component.json exists (and isn't over-abstraction):** `block.json` is WordPress's
canonical *block* metadata — it is intentionally block-centric and cannot express the
higher-level WPDS *component contract*: the four-category classification, the token
consumption list, the instance-override whitelist, variant wiring, and behavior metadata.
`component.json` is that contract. It is a **superset** whose block-relevant parts are
**compiled down** to a standard `block.json` — WordPress still sees a 100%-native
`block.json`; nothing about core block handling is replaced.

```
component.json                (WPDS component contract — the higher-level truth)
      │
      ▼
WPDS compiler / registry      (bin/compile — deterministic, run at build & on register)
      │   • content + structure  → block.json "attributes"
      │   • render:"dynamic"      → block.json omits "save", PHP render_callback used
      │   • render:"static"       → pairs with save.js
      │   • design.tokens         → kept in registry (docs + validation), NOT in block.json
      │   • behavior / a11y       → kept in registry metadata
      ▼
block.json                    (standard, native WordPress block metadata — generated)
      │
      ▼
WordPress                     (registers the block exactly as any core block)
```

- The compiler is **deterministic and inspectable**: `block.json` is a real committed
  file in each component folder (generated, but readable/diffable), so there is no hidden
  runtime magic. Devs who prefer can hand-write `block.json` and provide a minimal
  `component.json` — both are supported; **`component.json` is authoritative when present.**
- This keeps WordPress's block model canonical while giving WPDS the component-level
  contract it needs. No parallel block system, no runtime block redefinition.

---

## 6. Variant System

Variants are **named token overrides of the same component**, never separate blocks.
`variants.json`:
```jsonc
{
  "component": "wpds/service-card",
  "base": ".wpds-service-card",
  "variants": {
    "default":  {},
    "elevated": { "tokens": { "--wpds-shadow-card": "var(--wpds-shadow-3)",
                              "--wpds-radius-card": "var(--wpds-radius-4)" } },
    "outlined": { "tokens": { "--wpds-shadow-card": "none",
                              "--wpds-border-card": "1px solid var(--wpds-color-border)" } },
    "minimal":  { "tokens": { "--wpds-shadow-card": "none",
                              "--wpds-space-card": "var(--wpds-space-3)" } }
  }
}
```
Compiles to scoped classes (`.wpds-service-card--elevated { --wpds-shadow-card: … }`).
`render.php`/`save.js` adds the class from `structure.variant`. Adding a variant = one
JSON entry, zero new PHP, and it inherits all future token changes.

---

## 7. Component Registry & Extension API

Core scans `src/components/**` plus any path a third party registers, reads each
`component.json`, compiles/validates, and registers the (dynamic or static) block.

```php
// third-party plugin — no core edits:
add_action( 'wpds/register', function ( WPDS\Registry $registry ) {
    $registry->register_component( __DIR__ . '/components/testimonial-card' );
    $registry->register_directory( __DIR__ . '/components' );
} );
```
Stable, versioned hooks:
```php
apply_filters( 'wpds/tokens',            $tokens );
apply_filters( 'wpds/token_overrides',   $overrides, $ctx );   // Level-2 site overrides
apply_filters( 'wpds/component/render',   $html, $name, $attrs );
add_action(   'wpds/register',            $callback );
apply_filters( 'wpds/variant/classes',    $classes, $name, $variant );
apply_filters( 'wpds/component/manifest',  $manifest, $name );
```

---

## 8. React vs PHP responsibilities

| Concern                         | Owner  |
|---------------------------------|--------|
| Block registration              | block.json (generated) + PHP |
| Editor authoring UI             | **React** (`edit.js`) — content + structure controls |
| Editor preview                  | React (SSR for dynamic, JSX for static) |
| Attribute schema                | component.json → block.json (one source) |
| **Frontend markup (dynamic)**   | **PHP** (`render.php`) |
| **Frontend markup (static)**    | `save.js` → saved HTML (class names + content) |
| Frontend interactivity          | CSS first; **Interactivity API** only when needed |
| Tokens / CSS                    | Build + PHP enqueue (on-demand per block) |

Rule: **React only inside the editor.** Frontend ships HTML + token CSS + optional tiny
Interactivity islands. No React on the frontend.

---

## 9. Dynamic-block trade-offs & migration

| Area | Trade-off | Mitigation |
|------|-----------|-----------|
| Performance | PHP per render (dynamic only) | Prefer static per §3; lightweight render; per-block CSS |
| Caching | must be page-cache safe | Output deterministic from attrs+tokens → fully cacheable (see §11) |
| REST | dynamic content needs render | `render_callback` + attributes in REST; optional `/wpds/v1/render` |
| Editor perf | SSR can be chatty | SSR only for dynamic; JS preview for static |
| SEO | crawlable | server-rendered semantic HTML (dynamic) / saved HTML (static) |
| FSE | templates/parts | blocks are FSE-native; tokens resolve via theme.json merge |
| Migration | attribute schema changes | Gutenberg `deprecations[]` + migration map + `wp wpds migrate`; no data dropped |

---

## 10. Versioning, Migration & Backward Compatibility
- **SemVer** for framework + per-component (`component.json.version`).
- Public API (hooks, filters, manifest schema, token names) under a documented stability
  policy; breaking changes only on majors.
- Deprecations: old token names aliased one major; old attribute shapes via block
  `deprecations` + migration map.
- `tokens.json` carries a `version`; cache keys include it.
- WP-CLI: `wp wpds migrate`, `wp wpds tokens:build`, `wp wpds doctor`.

---

## 11. Performance Strategy (v0.2.0 — baseline first)

**We do NOT ship object-cache fragment caching in v1.** Order of work:
1. Build a clean baseline (static where possible per §3, on-demand per-block CSS, single
   small token layer, zero frontend React).
2. **Benchmark** — measure real render time, TTFB, CSS size, Lighthouse, with the POC
   pages (e.g. a page of 3, 20, 100 service cards).
3. **Only if** benchmarks show a real problem do we add targeted optimization (fragment
   caching keyed by attrs+token-version). Optimization is evidence-driven, not speculative.

Baseline techniques that are "free" and stay in v1: per-block asset enqueue, one cached
`tokens.css`, semantic minimal markup, no `!important`.

### 11.1 CSS loading strategy (accurate current behaviour)
```
Page contains: Hero + Service Card + CTA
        ↓
Load ONLY: tokens.css (shared, tiny)  +  service-card CSS + its variant CSS
           + hero CSS + its variants  +  cta CSS + its variants
        ↓
A page using 3 components loads CSS for 3 components — never 50.
```
- **`tokens.css`** — the shared design-token layer. One small file, loaded once site-wide,
  hard-cached. This is intentionally global (it is the design system's vocabulary).
- **Component CSS** — each component's `component.css` is registered via its `block.json`
  `style` field. WordPress enqueues a block's `style` **only when that block is present on
  the page** (core's per-block style loading). So component CSS is on-demand.
- **Variant CSS** — compiled by the Variant System and attached with `wp_add_inline_style()`
  to **that component's own block style handle** (`$block_type->style_handles[0]`). It
  therefore rides along with the component's on-demand style and loads **only when the
  component is on the page** — not globally.

- **Composition (`"uses"`, added 0.2.1)** — a component that renders another component's
  markup declares it in its manifest: `"uses": ["wpds/button"]`. The registry converts that
  into a real stylesheet dependency on the block's own style handle, so the used component's
  CSS is pulled in whenever — and only when — the using component is on the page. Without
  this, per-block loading *under*-loads: a page of Service Cards would render its nested
  `.wpds-button` unstyled. Composition is a first-class part of the component contract, not
  a per-component workaround.

> **Corrected in v0.2.0:** an earlier build enqueued all variant CSS on one global handle.
> That is fixed — variant CSS is now per-block/on-demand as described above.
> Measured evidence for both points: [`docs/CSS-LOADING.md`](docs/CSS-LOADING.md) and
> [`docs/VERIFICATION-REPORT.md`](docs/VERIFICATION-REPORT.md).

**Roadmap (later performance milestone), tracked, not blocking:**
- Critical-CSS inlining for above-the-fold components.
- Optional single concatenated+cached bundle for sites that prefer one request over many
  small per-block files (HTTP/1.1 hosts).
- Purge/tree-shake unused variant classes per page.
- Fragment/object caching for expensive dynamic components — only if §11 benchmarks warrant.

---

## 12. Security & Accessibility
**Security:** all output escaped in `render.php`/`save` (`esc_html`, `esc_url`, `esc_attr`,
`wp_kses_post`); attributes validated against `component.json`; capability checks + nonces
on any admin/REST write; PHPCS security sniffs in CI.

**Accessibility (WCAG 2.1 AA):** semantic HTML per component; configurable heading levels;
token-based focus-visible; contrast-checked color tokens; icons `aria-hidden` + labels;
keyboard-operable interactives; `prefers-reduced-motion` honored.

---

## 13. Folder Structure (repository)
```
wpds-framework/
├── wpds-framework.php
├── composer.json  package.json
├── LICENSE  README.md  readme.txt
├── CONTRIBUTING.md  CODE_OF_CONDUCT.md  SECURITY.md  CHANGELOG.md
├── tokens/ tokens.json  theme-fragment.json
├── src/
│   ├── core/ class-registry.php class-token-engine.php class-component-api.php
│   │         class-variant-system.php class-extension-api.php
│   ├── components/ button/ card/ service-card/ ...
│   └── patterns/
├── build/                      (compiled blocks + tokens.css)
├── bin/ compile  tokens-build  (WP-CLI + build scripts)
├── tests/ php/ (PHPUnit)  e2e/ (Playwright)
└── .github/workflows/          (CI)
```
Per component:
```
service-card/
├── component.json   (contract — source of truth)
├── block.json       (generated, committed, diffable)
├── edit.js          (React, editor only)
├── render.php       (dynamic)   OR   save.js (static)
├── component.css    (semantic tokens only)
└── variants.json
```

---

## 14. Open-Source Setup (day one)
GPL-2.0-or-later · SemVer + CHANGELOG · WordPress Coding Standards (PHPCS) + ESLint/Prettier ·
PHPUnit / Jest / Playwright · GitHub Actions CI (PHP 7.4–8.3, WP latest & latest-1) ·
docs (`/docs`: Getting Started, Token Guide, Build-a-Component, Component API, Extension API,
Migration) · CONTRIBUTING / CoC / SECURITY / issue+PR templates · GitHub → later WP.org + Composer.

---

## 15. Proof-of-Concept & Test Plan (what we build next)

**Deliverable A — Core skeleton:** plugin bootstrap, Registry, Token Engine, Component API,
Variant System, Extension API. No components yet.

**Deliverable B — Token layer:** `tokens.json` → `tokens.css` + theme.json fragment.

**Deliverable C — Three components (both render paths per §3):**
Button (static), Card (static), Service Card (dynamic) — each with variants, wired end-to-end.

**Deliverable D — Architectural Proof #1 (the primary demo):**
```
3 Service Cards  →  same component  →  change ONE global token  →  all 3 update
                                                                 →  content unchanged
```
Captured as before/after screenshots + the exact one-line token diff. Because design lives
only in the token cascade, the three cards' content attributes are provably untouched.

**Deliverable E — theme.json cascade test (§2.4):** run the POC under **two themes**
(Twenty Twenty-Four and Twenty Twenty-Three) and demonstrate
`Global Styles → WPDS semantic → component → variant` precedence with **no `!important`**,
documented with the computed-style values at each level.

**Deliverable F — Baseline benchmarks (§11):** render time / CSS size / Lighthouse for
pages of 3 / 20 / 100 cards, establishing the pre-optimization baseline.

---

*WPDS — WordPress Design System. GPL-2.0-or-later. Spec v0.2.0, approved direction with
the six clarifications above incorporated. Implementation begins on the §15 plan.*
