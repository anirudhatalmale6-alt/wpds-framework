# Static versus dynamic rendering

WPDS supports both, per component, and **neither is mandatory**. This page is the
decision rule and its consequences.

---

## The rule

> **Is the component's output fully determined by its saved attributes?**
>
> **Yes → static.** The block saves its own markup through `save.js`.
> **No → dynamic.** The block saves attributes only; `render.php` produces markup
> from live server state on every request.

Declared once, in the manifest:

```json
"render": "static"     // or "dynamic"
```

Declaring `"dynamic"` without a `render.php` is a registration error, caught at load
time rather than on somebody's live page.

---

## Why dynamic is not the default

The original architecture made every component dynamic, so that a design change
could never freeze into old posts. That reasoning was wrong, and it is worth saying
why plainly:

**Design does not live in markup at all.** It lives in tokens, resolved by CSS at
paint time. A static block that saves `class="wpds-card wpds-card--elevated"` and
nothing else is *already* fully re-themeable — change a token and it restyles, with
no server render involved. Making it dynamic buys nothing and costs a render on
every request.

Static blocks also carry real advantages: markup is in `post_content`, so it is
searchable, exportable, diffable, and readable if the plugin is ever deactivated.

So the rule is not "dynamic is safer". It is "dynamic when the output genuinely
depends on something the post does not contain".

---

## The shipped components

| Component | Rendering | Reason |
|---|---|---|
| **Button** | static | Text, URL, variant and size fully determine the output |
| **Card** | static | A container for inner blocks; nothing derived |
| **Service Card** | dynamic | Resolves an icon **name** to SVG from a live registry |

Ten of the fourteen shipped components are static. The full split is in
[`COMPONENTS.md`](COMPONENTS.md).

### The test that sharpens the rule

FAQ was dynamic in 0.4.0 because it resolved a decorative chevron from the icon
registry. That was wrong, and reverting it in 0.5.0 is worth recording, because the
mistake is an easy one:

> Does replacing the registry change something **the author chose**?

For Feature List, yes — the author picked that icon, per row, and it is stored in
the post. For FAQ, no: the chevron was named by a constant in the renderer, and the
same marker can be drawn in CSS. "It touches a live registry" is not sufficient on
its own; what matters is whether live state determines output the post does not
already contain.

---

## Why Service Card is dynamic

The post stores this:

```html
<!-- wp:wpds/service-card {"icon":"code","title":"Custom Development"} /-->
```

`"code"` is a *name*, not markup. At render time it is resolved against a filterable
server-side registry:

```php
$wpds_svg = \WPDS\Icons::resolve( $wpds_icon );
```

That is derivation from live server state, and it has a consequence a static block
cannot reproduce:

```php
add_filter( 'wpds/icons', function ( $icons ) {
	$icons['code'] = '<svg>…a better code icon…</svg>';
	return $icons;
} );
```

**Every existing Service Card on the site now shows the new icon.** No post opened,
nothing re-saved, no migration. Because the post stores the name and not the SVG,
the icon set is a live dependency rather than a copy frozen at save time.

`RenderTest::test_icon_is_resolved_at_render_time_from_the_registry` asserts exactly
this: render once, swap the registry through the filter, render again, and the SVG
has changed.

### Why deprecations cannot do this

Gutenberg's `deprecated` array migrates *saved* markup when a block's format
changes. It runs when the post is loaded in the editor, and the migrated markup has
to be re-saved to persist. So it can handle "the markup format changed", but not
"the SVG for this name changed" — that is not a format change, and there may be
thousands of posts nobody will ever open again.

### What it costs

**0.039 ms per card.** Fifty cards on a page cost about 2 ms — roughly 4% of the
time the stack spends producing the page at all (see
[`PERFORMANCE.md`](PERFORMANCE.md)). That is the honest price of the guarantee, and
it is why there is no fragment cache: caching would buy 2 ms in exchange for
invalidation logic and a stale-markup failure mode.

---

## Writing a dynamic component

`render.php` receives `$attributes` (already validated and coerced) and `$wpds`:

| Key | What it is |
|---|---|
| `manifest` | The normalised manifest |
| `variants` | `Variant_System`, for `classes_for()` |
| `base` | Base CSS class, e.g. `wpds-service-card` |
| `style` | Inline style for whitelisted instance overrides (often `''`) |
| `api` | `Component_API` |

```php
<?php
defined( 'ABSPATH' ) || exit;

$wpds_base    = $wpds['base'];
$wpds_classes = $wpds['variants']->classes_for( $wpds_base, $attributes['variant'] );

$wpds_attrs = array( 'class' => $wpds_classes );
if ( ! empty( $wpds['style'] ) ) {
	$wpds_attrs['style'] = $wpds['style'];
}
?>
<article <?php echo get_block_wrapper_attributes( $wpds_attrs ); ?>>
	<h3 class="<?php echo esc_attr( $wpds_base ); ?>__title">
		<?php echo esc_html( $attributes['title'] ); ?>
	</h3>
</article>
```

Rules:

1. **Escape everything.** `esc_html()`, `esc_attr()`, `esc_url()`. The only
   unescaped output in the framework is framework-owned SVG from the icon registry,
   and it is annotated as such.
2. **No design values in the markup.** No colours, radii, shadows or fonts. That is
   what makes token propagation work, and
   `RenderTest::test_rendered_markup_contains_no_design_values` asserts it.
3. **Structure becomes classes,** never inline style.
4. **Use `get_block_wrapper_attributes()`** so core's own attributes are respected.

---

## Writing a static component

`save.js` saves class names and content — nothing else:

```jsx
export default function save( { attributes } ) {
	const { text, url, variant, size } = attributes;
	const blockProps = useBlockProps.save( {
		className: `wpds-button wpds-button--${ variant } wpds-button--${ size }`,
	} );

	return (
		<a { ...blockProps } href={ url || '#' }>
			<RichText.Content value={ text } />
		</a>
	);
}
```

If you later change the saved markup, add a `deprecated` entry so existing content
keeps parsing. That is the maintenance cost of static, and it is a real one — but it
is paid only when the markup format changes, whereas a dynamic component pays its
cost on every request forever.

---

## Changing a component's strategy

Static → dynamic: existing saved markup is ignored once `render.php` takes over, so
the change is safe but the old markup lingers in `post_content` until posts are
re-saved.

Dynamic → static: **not safe without a migration.** Dynamic blocks save no markup,
so existing instances have nothing to render from. Treat it as a MAJOR change for
that component.

---

## Summary

| | Static | Dynamic |
|---|---|---|
| Markup lives in | `post_content` | generated per request |
| Re-themeable by tokens | yes | yes |
| Reflects live server state | no | yes |
| Render cost | none | ~0.04 ms per instance |
| Markup change needs | a `deprecated` entry | nothing |
| Survives deactivation | markup remains | markup disappears |

Both are first-class. Pick with the rule at the top of this page, and record the
reason in the component's docblock — the next maintainer should not have to guess.
