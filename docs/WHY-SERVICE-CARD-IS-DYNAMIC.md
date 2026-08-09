# Why Service Card is dynamic (and Button and Card are not)

Dynamic rendering is **not** a blanket rule in WPDS. It is a decision each component makes
against a written test, recorded in `ARCHITECTURE.md` §3. This document states the concrete
requirement that puts Service Card on the dynamic side in the *actual implementation*.

## The decision rule

Render a component with PHP (`render.php`) **only if** its final markup depends on state
that lives outside the post — a server-side registry, an option, a query, a capability, a
translation, or anything an administrator can change after the post was saved.

If the markup is fully determined by the attributes the author typed, it is static
(`save.js`), and a `deprecated` entry handles any future markup change.

## Button and Card: static

Their markup is a pure function of their attributes. A `primary`/`md` Button is
`<a class="wpds-button wpds-button--primary wpds-button--md">`, forever. Design changes
arrive through tokens and variant classes, which are CSS — the saved HTML never needs to
change. Nothing here justifies paying PHP render cost on every request.

## Service Card: dynamic, because of the icon registry

The post stores the icon as a **name**:

```html
<!-- wp:wpds/service-card {"icon":"code","title":"Web Development", … } /-->
```

The SVG is resolved at **render time** from a central, filterable registry:

```php
// src/core/class-icons.php
public static function registry() {
    $icons = array( 'star' => '<svg …>', 'code' => '<svg …>', /* … */ );
    return apply_filters( 'wpds/icons', $icons );   // Extension API
}
```

```php
// src/components/service-card/render.php
$wpds_svg = \WPDS\Icons::resolve( $wpds_icon );
```

This buys three things a static block cannot have:

1. **A site owner can swap the entire icon set** — replace the outline pack with a solid
   pack via one `wpds/icons` filter in a child theme — and every Service Card on the site
   changes on the next page view. No posts are edited, opened, or re-saved.
2. **A third party can add icons** without touching WPDS or the content. Register a name in
   the filter; every post already referencing that name starts rendering it.
3. **A bad SVG path can be corrected once.** A static block would have frozen the broken
   path into every post that used it at save time.

## Why deprecations are not an answer here

Gutenberg `deprecated` entries can migrate an **attribute schema** and re-serialise markup
when a post is opened and re-saved in the editor. They cannot re-derive markup from a live
server-side registry on each view, and they only run for posts someone actually opens.
The requirement above is "changes an administrator makes today must apply to content saved
last year, without anyone opening it". That is a render-time concern by definition.

## Cost, and what we do about it

Dynamic rendering costs a PHP callback per instance per request, and the block is not part
of the cached serialized HTML. In exchange:

- The render callback does no database work — it is an array lookup plus `sprintf`-style
  output.
- Page caching (any standard full-page cache) still applies normally; the callback runs on
  cache misses only.
- No fragment/object caching is implemented in v0.2.x, deliberately. Per the agreed
  baseline-first policy, that only gets added if a benchmark shows it is needed.

## In one line

Service Card is dynamic because its icon is **stored as a name and resolved from a live,
filterable server registry**, so the icon set stays editable for the whole site after
publishing. Everything else about the component would have been happy as static.
