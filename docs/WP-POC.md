# Real WordPress Gutenberg POC — verification results

Environment: WordPress 6.6.2, PHP 8.3, **Twenty Twenty-Four** theme (no Kadence),
SQLite database. Plugin installed via ZIP (Plugins → Add New → Upload Plugin).

Every requested checklist item, with the evidence:

| # | Requirement | Result | Evidence |
|---|-------------|--------|----------|
| 1 | Plugin activates without errors | ✅ | `wp plugin activate wpds-framework` → success; ZIP install → "Plugin installed successfully" |
| 2 | Button appears in Gutenberg | ✅ | `wp.blocks.getBlockTypes()` → `wpds/button` |
| 3 | Card appears in Gutenberg | ✅ | `wp.blocks.getBlockTypes()` → `wpds/card` |
| 4 | Service Card appears in Gutenberg | ✅ | `wp.blocks.getBlockTypes()` → `wpds/service-card` |
| 5 | Components insert normally | ✅ | Inserted all three via inserter + data layer |
| 6 | Content fields editable | ✅ | Inspector "Content" panel: icon, button text/url; title/desc RichText (`wp-editor-service-card.png`) |
| 7 | Structure options (variant/layout/alignment) work | ✅ | Inspector "Structure" panel: 3 selects (`wp-editor-service-card.png`) |
| 8 | Design controls NOT freely editable per instance | ✅ | Inspector panels = [Service Card, Content, Structure, Advanced]. **No Color / Typography / Dimensions panels.** `supports` for color/spacing/typography = false |
| 9 | Works with a normal theme without Kadence | ✅ | Twenty Twenty-Four; no Kadence installed (`wp-before.png`) |
| 10 | Existing instances survive reloads | ✅ | After reload, all three blocks `isValid: true` (`wp-editor-after-reload.png`) |
| 11 | Global token change updates existing instances **without editing/re-saving** | ✅ | Changed `--wpds-radius-3` step (16px→4px), reloaded same page: cards 16px→4px; `post_content` md5 **identical** (`8c8f2727…`), `post_modified` unchanged (`wp-before.png` / `wp-after.png`) |
| 12 | Saved post contains data, not arbitrary design values | ✅ | Serialized: Service Card = attribute comment only; Button/Card = class-names + content, no colors/radius/shadow |
| 13 | Frontend is semantic, accessible HTML | ✅ | `<article>` + `<h3>` + `<p>` + `<a>`; icon `aria-hidden`; name→inline SVG |
| 14 | No React runtime shipped to the frontend | ✅ | Frontend scripts = core nav view + polyfill only. Zero `wp-element`/React from WPDS |
| 15 | No `!important` for the token system | ✅ | `grep -rl '!important' build/ src/components/` → none |

### Serialized post content (proof for #12)
```html
<!-- wp:wpds/service-card {"icon":"code","title":"Web Development","description":"From the editor","variant":"elevated"} /-->

<!-- wp:wpds/button {"text":"Click me"} -->
<a class="wp-block-wpds-button wpds-button wpds-button--primary wpds-button--md" href="#">Click me</a>
<!-- /wp:wpds/button -->

<!-- wp:wpds/card {"variant":"outlined"} -->
<div class="wp-block-wpds-card wpds-card wpds-card--outlined wpds-card--align-start">
  <!-- wp:paragraph --><p>Inside a WPDS card</p><!-- /wp:paragraph -->
</div>
<!-- /wp:wpds/card -->
```
Dynamic (Service Card) stores only attributes. Static (Button/Card) store class-names +
content — never design values. A token change restyles all of them via CSS.

### On-demand CSS (correction #1 verified)
A page with only Service Cards loads `tokens.css` + `wpds-service-card` style + its
variant CSS. `wpds-button` / `wpds-card` CSS are **not** loaded (blocks absent). Variant
CSS is attached to each block's own style handle, so it is per-block/on-demand.

### Install
`wpds-framework-0.2.0.zip` → WordPress → Plugins → Add New → Upload Plugin → Activate.
Requires WP 6.4+, PHP 7.4+. No build step needed (compiled `build/index.js` is included).
