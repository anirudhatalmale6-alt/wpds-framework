# WPDS — WordPress Design System Framework
## Architecture Specification v0.1.0 (Draft for review)

A component framework and design-token system for native Gutenberg. WPDS lets
developers author reusable, token-driven components (Button, Card, Service Card,
Hero, CTA, …) where **content is per-instance** and **design is per-component**,
so a single design change propagates to every instance on every page.

This document is the agreed contract before any component code is written. Nothing
here depends on Kadence or any specific theme.

---

## 0. Design Principles (the non-negotiables)

1. **Separation of content and design.** A block stores only content/data as
   attributes. All visual design lives in the component (CSS consuming tokens) and
   is resolved at render time.
2. **Dynamic rendering.** Components are server-rendered dynamic blocks. Markup is
   regenerated on every render, so design changes are never "frozen" into old posts.
3. **Tokens are the only source of design values.** Component CSS references
   custom properties; raw values (`16px`, `#0d6efd`) never appear in component CSS.
4. **Native first.** We use WordPress/Gutenberg APIs (block.json, theme.json,
   Global Styles, Block Bindings, Interactivity API) rather than reinventing them.
5. **Framework, not a block pack.** A registry + component API + extension API let
   third parties add components without editing core.
6. **Open source from commit #1.** GPL-2.0-or-later, SemVer, docs, tests, CI,
   coding standards, contribution guide.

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
     │               │                │             │             │               │
     │ emits         │ discovers &    │ contract    │ classes +   │ composes      │ hooks/
     │ CSS vars      │ registers      │ each        │ token       │ components    │ filters for
     │ (cascade)     │ components     │ component   │ overrides   │ into sections │ 3rd parties
     ▼               ▼                ▼             ▼             ▼               ▼
        ┌───────────────────────────────────────────────────────────────────┐
        │                     Components (self-contained)                    │
        │   button/  card/  service-card/  hero/  cta/  pricing-card/ ...    │
        │   each: block.json · edit.js (React) · render.php · component.css  │
        └───────────────────────────────────────────────────────────────────┘
                                         │
                                         ▼
                              Pages / Templates / FSE
```

**Layered mental model** (matches your diagram):

```
Framework
├── Design Tokens      → CSS custom-property cascade (Token Engine)
├── Component Registry → discovery + registration of components
├── Component API      → the contract every component implements
├── Components         → dynamic blocks (content = attributes)
├── Variants           → named token/class overrides of a component
├── Patterns           → pre-composed sections built from components
└── Extension API      → hooks/filters for third-party components & tokens
```

---

## 2. Design-Token Architecture (hierarchical, cascade-based)

The key insight: **the CSS cascade already gives us a token hierarchy for free.**
We layer tokens as custom properties at descending specificity/scope so each level
can override the one above without conflicts.

```
LEVEL 1  Framework Defaults      :root  (lowest priority, shipped with WPDS)
LEVEL 2  Theme / Site Overrides  :root  via theme.json + Global Styles + filter
LEVEL 3  Component Tokens        .wpds-card          (component-scoped alias tokens)
LEVEL 4  Variant Tokens          .wpds-card--elevated (override component tokens)
LEVEL 5  Instance Content        block attributes (content only, never design*)
```
\* Instance-level design is deliberately NOT exposed by default (that's how you keep
20 cards consistent). It can be *opt-in* per component via a whitelisted attribute
that maps to a token override on that instance only — see §4.

### Token tiers (naming)
We use a 2-tier token model, an industry-standard pattern:

- **Primitive / global tokens** — raw scales, theme-agnostic:
  `--wpds-color-blue-600`, `--wpds-space-4`, `--wpds-radius-3`, `--wpds-shadow-2`.
- **Semantic / alias tokens** — intent-based, what components actually consume:
  `--wpds-color-primary`, `--wpds-color-surface`, `--wpds-space-card`,
  `--wpds-radius-card`, `--wpds-shadow-card`, `--wpds-font-heading`.

Components reference **only semantic tokens**. Semantic tokens reference primitives.
Changing a brand color = repoint one semantic token; changing the whole scale =
edit primitives. This is what makes global redesign a one-line change.

### Source of truth & generation
- `tokens/tokens.json` — the canonical, human-editable token definitions
  (primitives + semantic, plus responsive values).
- A build step (`@wpds/tokens` node script) transforms `tokens.json` into:
  - `build/tokens.css` (the `:root` custom properties, Level 1), and
  - a `theme.json` **fragment** for the values WordPress can own natively
    (palette, font sizes, spacing sizes) so they appear in the editor UI.
- At runtime the Token Engine enqueues `tokens.css` and merges any Level-2
  overrides.

### No conflict with theme.json / Global Styles
This is the part you were right to flag. Rules we follow:

1. **theme.json owns what it's good at; WPDS owns the rest.** Colors, font sizes,
   spacing presets are declared in our theme.json fragment so Gutenberg renders
   `--wp--preset--color--…` etc. Our semantic tokens **alias** those WP presets:
   `--wpds-color-primary: var(--wp--preset--color--primary, #0d6efd);`
   → If the active theme or the user's Global Styles change the preset, WPDS
   inherits it automatically. If not present, our fallback applies.
2. **We never write into the theme's theme.json.** WPDS ships its own via
   `wp_theme_json_data_theme`/`_default` filters (merged, non-destructive) so we
   don't clobber the theme and the theme can still override us (it's later in the
   merge order — theme wins, exactly as a framework should behave).
3. **Namespacing.** Every WPDS variable is `--wpds-…`; we never redefine
   `--wp--…` vars, only read them. Zero collision surface.
4. **Global Styles remain authoritative for end users.** A site owner tuning
   colors in the Site Editor changes WP presets, which flow into our aliases. WPDS
   is a consumer of Global Styles, not a competitor to it.

Result: framework defaults → theme.json/Global Styles → component → variant →
(opt-in) instance, all via one cascade, no `!important`, no fighting core.

---

## 3. Component Model & Lifecycle

Every component is a **self-contained folder**:

```
src/components/service-card/
├── block.json        # registration, attributes (CONTENT only), supports, api metadata
├── edit.js           # React — editor authoring UI (content inputs, variant picker)
├── render.php        # PHP — frontend markup (semantic, accessible, token-driven)
├── component.css     # component styles — consumes semantic tokens ONLY
├── component.json    # WPDS component manifest (API descriptor — see §5)
└── variants.json     # declarative variant definitions (see §6)
```

### Lifecycle
```
Author time (editor)                    Render time (frontend)
─────────────────────                   ──────────────────────
1. Registry registers block   ┐         5. Block parsed from post
2. edit.js renders inputs     │ React    6. render.php called with $attributes
3. Author fills CONTENT       │             + $block context
4. Attributes saved to post   ┘ (only     7. Component API resolves variant → classes
   content is serialized)                 8. Markup emitted; component.css (token-
                                             driven) styles it; enqueued on-demand
```

Design values are resolved in step 7–8 **every time**, from current tokens — never
stored in the post. That is the mechanism behind "change once, propagate everywhere."

---

## 4. Component API (public contract)

Third-party devs implement this same contract, so all components feel uniform.
A component declares its API in `component.json`:

```jsonc
{
  "$schema": "https://wpds.dev/schema/component/1.0.json",
  "name": "wpds/service-card",
  "title": "Service Card",
  "version": "1.0.0",
  "category": "wpds-cards",
  "content": {                      // per-instance, editable
    "icon":        { "type": "string", "control": "icon" },
    "title":       { "type": "string", "control": "text",     "required": true },
    "description": { "type": "string", "control": "textarea" },
    "buttonText":  { "type": "string", "control": "text" },
    "buttonUrl":   { "type": "string", "control": "url" }
  },
  "config": {                       // per-instance, design-safe choices only
    "variant":   { "type": "enum", "options": ["default","elevated","outlined","minimal"], "default": "default" },
    "alignment": { "type": "enum", "options": ["start","center","end"], "default": "start" },
    "layout":    { "type": "enum", "options": ["vertical","horizontal"], "default": "vertical" }
  },
  "tokens": [                       // semantic tokens this component consumes
    "--wpds-radius-card", "--wpds-space-card", "--wpds-shadow-card",
    "--wpds-color-surface", "--wpds-color-primary", "--wpds-font-heading"
  ],
  "instanceOverrides": [],          // opt-in whitelist of tokens editable per instance (default: none)
  "supports": { "align": ["wide","full"], "spacing": { "margin": true } },
  "a11y": { "role": "article", "headingLevel": "configurable" }
}
```

- **content** = data. **config** = design-safe structural choices (variant/layout/
  alignment) that never break consistency. **tokens** = the design surface, global.
- **instanceOverrides** is the *controlled* escape hatch: a component may whitelist
  specific tokens (e.g. accent color) to be tweakable on a single instance; empty by
  default to preserve consistency. This keeps the "20 cards stay in sync" guarantee
  while allowing intentional exceptions.

`block.json` `attributes` are generated from `content` + `config` so there's one
source of truth. The Component API layer validates instances against this manifest.

---

## 5. Variant System

Variants are **named overrides of the same component**, never separate blocks.
Declared in `variants.json`:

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

- At build, each variant compiles to a scoped class:
  `.wpds-service-card--elevated { --wpds-shadow-card: var(--wpds-shadow-3); … }`
- `render.php` adds the class from the instance's `config.variant`.
- Because variants only **repoint tokens**, they inherit every future change to the
  underlying primitives/semantics. Adding a variant = one JSON entry, zero new PHP.

---

## 6. Component Registry & Extension API

### Registry
Core scans `src/components/**` and any path registered by third parties, reads each
`block.json` + `component.json`, validates against the API schema, and registers the
dynamic block. No core file edits to add a component.

### Public registration function (for third-party plugins/themes)
```php
// In someone else's plugin:
add_action( 'wpds/register', function ( WPDS\Registry $registry ) {
    $registry->register_component( __DIR__ . '/components/testimonial-card' );
    // or register a whole directory of components:
    $registry->register_directory( __DIR__ . '/components' );
} );
```

### Extension hooks (stable, documented, versioned)
```php
apply_filters( 'wpds/tokens',            $tokens );          // add/override tokens
apply_filters( 'wpds/token_overrides',   $overrides, $ctx ); // Level-2 site overrides
apply_filters( 'wpds/component/render',   $html, $name, $attrs );
add_action(   'wpds/register',            $callback );        // register components
apply_filters( 'wpds/variant/classes',    $classes, $name, $variant );
apply_filters( 'wpds/component/manifest',  $manifest, $name ); // adjust API metadata
```

Third parties get: register components, add/override tokens, add variants, filter
render output — all without touching core, all under a documented stability policy.

---

## 7. Gutenberg Integration — React vs PHP responsibilities

Explicitly bounded so we never "rebuild React in WordPress":

| Concern                         | Owner  | Why |
|---------------------------------|--------|-----|
| Block registration              | block.json (+PHP) | Native, future-proof |
| Editor authoring UI             | **React** (`edit.js`) | Gutenberg requires it; content inputs, variant/layout pickers, InspectorControls |
| Editor preview                  | React (ServerSideRender or light JSX) | Shows a faithful preview |
| Attribute schema/validation     | PHP + block.json | One source of truth |
| **Frontend markup**             | **PHP** (`render.php`) | Server-rendered, SEO-friendly, no FE React payload |
| Frontend interactivity (hover, tabs, sliders) | CSS first; **Interactivity API** only when needed | Minimal JS, WP-native store |
| Tokens / CSS                    | Build + PHP enqueue | Cascade, on-demand loading |

**Rule of thumb:** React exists only inside the editor. The frontend ships HTML +
token CSS + (optional) tiny Interactivity API islands. No React on the frontend.

---

## 8. Dynamic Blocks — trade-offs & mitigations (the honest part)

| Area | Trade-off | Mitigation |
|------|-----------|-----------|
| **Performance** | PHP runs on each render vs static HTML | Components are lightweight; enqueue CSS per-block only when present; memoize token CSS; object-cache expensive lookups |
| **Caching** | Dynamic output must play well with page cache | Output is deterministic from attributes+tokens → fully page-cacheable. For fragment reuse, wrap costly components in a transient/object-cache keyed by attrs+token-version |
| **REST API** | Dynamic block content isn't in `content.rendered` unless rendered | Register `render_callback`; expose component data via block attributes in the REST response; provide an optional `/wpds/v1/render` endpoint for headless previews |
| **Editor performance** | ServerSideRender can be chatty | Debounce; use a lightweight JS preview for simple components, SSR only for complex ones |
| **SEO** | Must be crawlable | PHP renders full semantic HTML server-side → identical to static for crawlers; no JS hydration required |
| **FSE compatibility** | Must work in templates/template-parts | Blocks are FSE-native; tokens come from theme.json merge so they resolve inside Site Editor too |
| **Backward compatibility** | render.php changes affect all instances | That's the feature — but guarded by API versioning (§9) and deprecation policy |
| **API migration** | If a component's attributes change | Provide `block deprecations` + a migration map in `component.json`; `wpds migrate` WP-CLI command rewrites old attrs; never silently drop data |

Net: dynamic blocks are the correct choice here; the only real cost is per-render
PHP, which page/object caching neutralizes.

---

## 9. Versioning, Migration & Backward Compatibility

- **SemVer** for the framework and independently for each component
  (`component.json.version`).
- **Public API surface** (hooks, filters, `component.json` schema, token names) is
  covered by a documented stability policy; breaking changes only on majors.
- **Deprecations**: old token names kept as aliases for one major; old block
  attribute shapes handled via Gutenberg `deprecated[]` + a migration map.
- **Token versioning**: `tokens.json` carries a `version`; cache keys include it so
  a token change busts fragment caches cleanly.
- **WP-CLI**: `wp wpds migrate`, `wp wpds tokens:build`, `wp wpds doctor`.

---

## 10. Security & Accessibility

**Security**
- All output escaped in `render.php` (`esc_html`, `esc_url`, `esc_attr`,
  `wp_kses_post` for rich text). No raw attribute echoed.
- Attributes validated/sanitized against the `component.json` schema on save & render.
- No `eval`, no untrusted HTML, capability checks on any admin surface, nonces on
  any AJAX/REST write. Follows WP security best practices + automated PHPCS security
  sniffs in CI.

**Accessibility (WCAG 2.1 AA target)**
- Semantic HTML per component (`article`, `nav`, headings, `button`/`a` correctly).
- Configurable heading levels so document outline stays valid.
- Focus-visible styles from tokens; color tokens validated for contrast.
- Icons get `aria-hidden` + accessible label pattern; interactive elements keyboard
  operable; Interactivity API islands manage `aria-*`/focus.
- Reduced-motion respected via `prefers-reduced-motion` tokens.

---

## 11. Performance Strategy

- **On-demand assets:** register per-component styles via `block.json` `style`;
  WordPress only enqueues them when the block is on the page.
- **Single token layer:** one small `tokens.css` cached hard; components add only
  their own rules.
- **No FE framework:** zero React on frontend; optional Interactivity API is tiny.
- **Fragment caching** for expensive components (object cache, token-version keyed).
- **Critical CSS friendly:** token layer + component CSS are static and cacheable.
- CI performance budget check on built CSS/JS sizes.

---

## 12. Folder Structure (repository)

```
wpds-framework/
├── wpds-framework.php          # main plugin bootstrap
├── composer.json               # PHP autoload (PSR-4 WPDS\), dev deps (PHPCS, PHPUnit)
├── package.json                # @wordpress/scripts, token build
├── LICENSE                     # GPL-2.0-or-later
├── readme.txt / README.md      # WP + GitHub readme
├── CONTRIBUTING.md CODE_OF_CONDUCT.md SECURITY.md CHANGELOG.md
├── tokens/
│   ├── tokens.json             # canonical token source
│   └── theme-fragment.json     # generated theme.json fragment
├── src/
│   ├── core/                   # Registry, Token Engine, Component API, Variant, Ext API
│   │   ├── class-registry.php
│   │   ├── class-token-engine.php
│   │   ├── class-component-api.php
│   │   ├── class-variant-system.php
│   │   └── class-extension-api.php
│   ├── components/
│   │   ├── button/  card/  service-card/  ...
│   └── patterns/               # block patterns composed from components
├── build/                      # compiled blocks + tokens.css (generated)
├── bin/                        # WP-CLI commands, token build script
├── tests/
│   ├── php/                    # PHPUnit (WP test suite)
│   └── e2e/                    # Playwright editor + frontend tests
└── .github/workflows/          # CI: PHPCS, PHPUnit, JS lint, e2e, build
```

---

## 13. Open-Source Project Setup (day one)

- **License:** GPL-2.0-or-later (WP-compatible).
- **SemVer + CHANGELOG** (Keep a Changelog format).
- **Coding standards:** WordPress Coding Standards via PHPCS; ESLint/Prettier
  (@wordpress/eslint-plugin) for JS; enforced in CI.
- **Testing:** PHPUnit (PHP + render), Jest (JS units), Playwright (editor + FE e2e).
- **Docs:** `/docs` — Getting Started, Token Guide, "Build a Component" tutorial,
  Component API reference, Extension API reference, Migration guide.
- **Governance:** CONTRIBUTING, CODE_OF_CONDUCT, SECURITY policy, issue/PR templates.
- **CI/CD:** GitHub Actions matrix (PHP 7.4–8.3, WP latest & latest-1), lint, test,
  build, release.
- **Distribution:** GitHub + (later) WordPress.org plugin repo + Composer package.

---

## 14. Proposed Build Order (after this spec is approved)

1. **Core skeleton** — plugin bootstrap, Registry, Token Engine, Component API,
   Variant System, Extension API (no components yet).
2. **Token layer** — `tokens.json` → `tokens.css` + theme.json fragment, verified
   against Global Styles.
3. **Starter components** — Button, Card, Service Card (each with variants), fully
   wired end-to-end to prove the pattern.
4. **Demo** — a page composed of the three, plus a live token-change demonstration
   (radius 12→16 propagates to all instances).
5. **Docs + tests + CI** for the above.

Everything after (Hero, CTA, Pricing, Feature List, Form, Grid, Container…) is just
repeating the component recipe against the same API.

---

*WPDS — WordPress Design System. GPL-2.0-or-later. This is a draft spec for review;
nothing is built until we agree on it.*
