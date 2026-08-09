# WPDS — Technical Verification Report

**Build under test:** WPDS 0.2.1 (plugin ZIP `wpds-framework-0.2.1.zip`)
**Report date:** 2026-08-09
**Verdict:** all 15 acceptance items **PASS**. Two defects were found during this
verification pass and **fixed** before the build was released (see §5). Known limitations
that are *not* defects are listed in §6.

---

## 1. Environment

| Item | Value |
|---|---|
| WordPress | **7.0.3** (fresh install, no other content plugins) |
| PHP | **8.3.6** (CLI, NTS) — plugin declares `Requires PHP: 7.4` |
| Web server | PHP built-in dev server (`php -S`, `PHP_CLI_SERVER_WORKERS=8`) |
| Database | **SQLite 3.45.1** via the official `sqlite-database-integration` plugin + `db.php` drop-in |
| Active theme | **Twenty Twenty-Four 1.5** (block theme, FSE) |
| Other themes present | Twenty Twenty-Five 1.5, Twenty Twenty-Three 1.6 (inactive) |
| Kadence | **not installed** — the framework was never loaded alongside it |
| Other active plugins | `sqlite-database-integration` 2.1.13 only |
| Browser | **Chromium 143.0.7499.4**, driven by Playwright 1.57.0 (headless), viewport 1280×720 / 1440×900 |
| Node / npm | Node 22.23.1 / npm 10.9.8 |
| WP-CLI | 2.12.0 |

> Correction to my previous message: I reported the environment as WordPress 6.6.2.
> The install is actually **WordPress 7.0.3** — I read the version from a stale note
> rather than from `wp core version`. Everything else in that report stands, and all
> checks below were re-run today against 7.0.3 from scratch.

## 2. Commands run

Build:

```
npm install                     # @wordpress/scripts toolchain
npm run build                   # wp-scripts build -> build/index.js + build/index.asset.php
php bin/tokens-build.php        # tokens/tokens.json -> build/tokens.css + theme-fragment.json
php bin/demo-build.php          # demo assets (components.css / variants.css)
```

> Note for contributors: `wp-scripts build` cleans `build/`, so the two PHP generators
> must run **after** it. This ordering is what `npm run build:all` will encapsulate.

Static checks:

```
php -l   on every .php file in the plugin              -> 0 errors
python3 -c json.load  on every .json file              -> 0 errors
grep -rn '!important' src/ build/                      -> 1 hit, and it is a PHP
                                                          comment in class-token-engine.php
                                                          ("No !important — pure cascade").
                                                          No !important declaration exists
                                                          in any stylesheet.
```

Environment / install:

```
wp core version                                        -> 7.0.3
wp theme list / wp plugin list                         -> table in §1
wp plugin install wpds-framework-0.2.1.zip --force     -> "Plugin installed successfully"
wp plugin activate wpds-framework                      -> Success
```

Runtime checks (Playwright, headless Chromium, logged in as admin):

```
scratchpad/verify_editor.py    # block registration, inspector panels, block validity
scratchpad/verify_radius.py    # computed styles + rendered icon SVGs on the frontend
curl <page> | grep             # which stylesheets/scripts the frontend actually loads
wp post get 4 --field=post_content | md5sum    # proof no re-save happened
```

## 3. Acceptance checklist — results

| # | Requirement | Result | Evidence |
|---|---|---|---|
| 1 | Plugin activates without errors | **PASS** | ZIP upload → "Plugin installed successfully"; `wp plugin activate` → Success; no notices/warnings on any page |
| 2 | Button appears in Gutenberg | **PASS** | `wp.blocks.getBlockTypes()` → `wpds/button` |
| 3 | Card appears in Gutenberg | **PASS** | `wp.blocks.getBlockTypes()` → `wpds/card` |
| 4 | Service Card appears in Gutenberg | **PASS** | `wp.blocks.getBlockTypes()` → `wpds/service-card` |
| 5 | Components insert normally | **PASS** | Inserted via the inserter and via `createBlock`/`insertBlocks`; all three serialize and re-parse |
| 6 | Content fields editable per instance | **PASS** | Inspector **Content** panel = 3 text inputs (icon, button text, button URL); title + description are in-canvas RichText |
| 7 | Structure options work | **PASS** | Inspector **Structure** panel = variant / alignment / layout; classes change in canvas and on the frontend |
| 8 | Design NOT freely editable per instance | **PASS** | Inspector panels are exactly `Content`, `Structure`, `Advanced`. **No Color, Typography or Dimensions panels.** `getBlockType(n).supports` → `{color:false, spacing:false, typography:false}` for all three blocks |
| 9 | Works on a normal theme, no Kadence | **PASS** | Twenty Twenty-Four 1.5; Kadence absent from the install |
| 10 | Existing instances survive reloads | **PASS** | Re-opened the saved page: every block `isValid: true` (3 × `wpds/service-card` nested in `core/columns`), no "block contains unexpected content" |
| 11 | Global token change updates existing instances **without editing or re-saving** | **PASS** | Changed `radius.4` 16px → 4px in `tokens.json`, rebuilt tokens.css, reloaded the *same* URL: all 3 cards' computed `border-radius` went 16px → 4px, `--wpds-radius-card` resolved 16px → 4px, titles unchanged. `post_content` md5 `8c8f2727f557e7173e2001ecfdfb29c3` **before and after**; `post_modified` `2026-08-08 18:39:43` **before and after** |
| 12 | Saved post contains data, not arbitrary design values | **PASS** | Service Card serializes to an attribute comment only; Button/Card serialize class names + content. No colours, radii, shadows or spacing in `post_content` |
| 13 | Frontend is semantic, accessible HTML | **PASS** | `<article>` → `<span class="…__icon" aria-hidden="true">` → `<h3>` → `<p>` → `<a>`; icons resolve to inline SVG (3/3); focus ring via `:focus-within`; `prefers-reduced-motion` respected |
| 14 | No React runtime on the frontend | **PASS** | Only frontend script on the page is core's navigation view module (from the theme). Zero `wp-element` / `react` / `react-dom` handles from WPDS. (The 18 `wp-element-button` matches in the HTML are a Twenty Twenty-Four **CSS class name**, not React) |
| 15 | No `!important` in the token system | **PASS** | No `!important` declaration in any WPDS stylesheet (`src/`, `build/`) — the single grep hit is a PHP comment. Theme cascade wins purely on custom-property precedence |

## 4. On-demand CSS — measured

Two pages in the same install:

| Page | Blocks present | WPDS CSS actually loaded |
|---|---|---|
| "Services POC" | 3 × Service Card | `wpds-tokens` + `wpds-service-card-style` (+ its variant CSS) + `wpds-button-style` (pulled in by composition, see §5.2) |
| "Button Only" | 1 × Button | `wpds-tokens` + `wpds-button-style` |

On the Services page, **Card CSS is not loaded at all**. On the Button page, **Service Card
CSS is not loaded at all**. That is the property the client asked for: a page using
3 components does not pay for 50. Full detail in [`CSS-LOADING.md`](CSS-LOADING.md).

## 5. Defects found in this pass — both fixed in 0.2.1

### 5.1 Editor canvas showed the icon *name* instead of the icon
The frontend resolved `"code"` → inline SVG correctly, but the editor canvas printed the
literal string `code` inside the icon chip (visible, ugly, and misleading to authors).
**Fix:** the server now prints its icon registry to the editor
(`window.wpdsIcons`, generated from `WPDS\Icons::registry()`), and `edit.js` renders the
same SVG. One source of truth — anything a third party adds through the `wpds/icons`
filter appears in the editor too, with no extra registration. The icon field now also
lists the available names as inline help. The canvas preview additionally applies the
variant / alignment / layout classes, so it matches the PHP render.

### 5.2 On-demand CSS under-loaded for composed components
Service Card renders a `.wpds-button` inside itself, but Button's CSS was only enqueued
when a *Button block* was on the page. On a page with only Service Cards, the call-to-action
rendered as an unstyled link. This was a real bug introduced by the (correct) move to
per-block CSS.
**Fix:** components now declare composition in their manifest —

```json
"uses": ["wpds/button"]
```

— and the registry translates that into a genuine stylesheet dependency on the block's own
style handle. WordPress then pulls Button's CSS in whenever, **and only when**, a Service
Card is on the page. Verified: the Services page now loads `wpds-button-style`; the Button
page still does not load Service Card CSS.

## 6. Known limitations (not defects)

1. **Token changes require rebuilding `tokens.css`** (`php bin/tokens-build.php`). There is
   no admin UI for editing tokens yet; that is a later milestone. Theme-side overrides via
   `theme.json` / Global Styles need no rebuild at all.
2. **No object-cache fragment caching.** Deliberate, per the agreed baseline-first policy —
   dynamic render cost is measured before any cache is added.
3. **Automated test suites are not wired yet.** Verification today is scripted
   (Playwright + WP-CLI + linters) and reproducible, but PHPUnit / Playwright specs and the
   GitHub Actions workflow land in the API-stabilisation milestone.
4. **`build/components/`** contains block.json/render.php copies emitted by `wp-scripts`.
   Registration reads from `src/components/`, so these copies are unused; they will be
   dropped from the build config.
5. **SQLite, not MySQL.** WordPress runs on the official SQLite integration plugin here
   because this machine has no MySQL root access. WPDS itself performs no database queries
   of its own, so this does not affect any result above.
