# The component library

Fourteen components. Every one is built against the same contract: a
`component.json` manifest, a `block.json`, a stylesheet reading semantic tokens
only, a `variants.json`, an `edit.js`, and either a `save.js` or a `render.php`.

No component has a special case in the framework. The conformance suite checks all
fourteen with the same tests, and would check the fiftieth with the same tests.

---

## Primitives

Components with no dependencies. Everything else is built from these.

### Container
Layout only: width, vertical rhythm, and the gap between children. **Static.**

Owns no look of its own — no background, no border, no shadow. A container that also
had a look would force everything inside it to fight that look.

| Structure | Options |
|---|---|
| `width` | `content`, `wide`, `full` |
| `align` | `start`, `center`, `end` |

### Heading
A heading whose **semantic level and visual size are chosen independently**.
**Static.**

Document outline is an accessibility concern; visual weight is a design one. Tying
them together forces authors to break one to get the other — which is how pages end
up with three `<h1>`s or a section that starts at `<h4>`.

| Structure | Options |
|---|---|
| `level` | `h1`–`h6` (document outline) |
| `size` | `display`, `heading`, `subheading`, `title` (visual weight) |
| `align` | `start`, `center`, `end` |
| `variant` | `default`, `muted`, `accent` |

### Text
A paragraph with bounded size and tone. **Static.**

| Structure | Options |
|---|---|
| `size` | `sm`, `body`, `lg` |
| `align` | `start`, `center`, `end` |
| `variant` | `default`, `muted`, `lead` |

### Icon
An icon resolved from the registry **at render time**. **Dynamic.**

The post stores a name, not an SVG. Replace an icon through the `wpds/icons` filter
and every instance on the site updates with nothing re-saved.

An icon with a `label` gets `role="img"` and an accessible name; without one it is
`aria-hidden`. An unlabelled `img` role would announce itself as an image with
nothing to say.

| Structure | Options |
|---|---|
| `size` | `sm`, `md`, `lg` |
| `variant` | `default` (bare), `soft`, `solid` |

### Badge
A small status label. **Static.**

Worth reading as an example of how cheap a component gets when variants do the work:
one CSS rule reading two tokens, and five variants that repoint exactly those two.

| Structure | Options |
|---|---|
| `variant` | `default`, `primary`, `success`, `warning`, `danger` |

### Button
A token-driven button. **Static.** The most-composed component in the library — CTA,
Hero, Pricing Card and Service Card all render one.

| Structure | Options |
|---|---|
| `variant` | `primary`, `secondary`, `outline`, `ghost` |
| `size` | `sm`, `md`, `lg` |

### Card
A container for inner blocks, with a surface. **Static.**

---

## Composed

### CTA → Heading, Text, Button
A call-to-action panel. **Static.**

Its stylesheet describes the panel and nothing else. It never restyles the components
inside it: overriding their look here would fork them, and the point of composition
is that a change to Button reaches every place a button appears.

| Structure | Options |
|---|---|
| `align` | `start`, `center` |
| `layout` | `stacked`, `inline` |
| `variant` | `default`, `primary`, `minimal` |

### Feature List → Icon
A list of features, each with an icon. **Dynamic** — each row stores an icon name.

Rows live in one `items` array attribute rather than as inner blocks, because the
list is one unit of content to an author, and it lets the renderer resolve every
icon in a single pass.

| Structure | Options |
|---|---|
| `columns` | `1`, `2`, `3` (single column below 40em regardless) |
| `variant` | `default`, `compact` |

### Hero → Container, Heading, Text, Button
A page-opening section. **Static.** The exact chain from the brief.

Its `contrast` variant is the reason `design.providesTokens` exists: it repoints
`--wpds-color-heading` so the Heading inside it inverts, a token Hero's own
stylesheet never reads.

| Structure | Options |
|---|---|
| `width` | `content`, `wide`, `full` |
| `align` | `start`, `center` |
| `variant` | `default`, `surface`, `contrast` |

### Pricing Card → Badge, Feature List, Icon, Button
The deepest composition in the library. **Dynamic** — feature rows store icon names.

| Structure | Options |
|---|---|
| `align` | `start`, `center` |
| `variant` | `default`, `featured`, `minimal` |

### Service Card → Button
Icon, title, description and a call to action. **Dynamic.** The original proof that
composition needed to exist at all.

### Testimonial
A quotation with attribution, in `figure` / `blockquote` / `figcaption`. **Static**,
and **composes nothing** — deliberately.

Not every component should compose. Reaching for Icon or Badge here would add a
dependency to buy nothing. Composition is for markup you would otherwise duplicate.

| Structure | Options |
|---|---|
| `align` | `start`, `center` |
| `variant` | `default`, `elevated`, `minimal` |

### FAQ
Questions and answers on native `<details>`/`<summary>`. **Static**, and composes
nothing.

It was dynamic in 0.4.0 — for a decorative chevron resolved from the icon registry.
Re-examined under the strict rule, that did not hold: the chevron is fixed chrome
named by a constant in the renderer, not content an author chose, and the same
marker is drawn in CSS with no registry lookup. Paying a server render on every
request for it failed the rule's spirit. Contrast Feature List and Pricing Card,
where the icon name is stored **per item by the author**.

Native disclosure is keyboard accessible, announced correctly by screen readers,
works before any script runs, and keeps the zero-front-end-JavaScript property. A
hand-rolled accordion would need ARIA, focus management and a script to do worse.

| Structure | Options |
|---|---|
| `variant` | `default`, `bordered` |

---

## The composition graph

```
Button ← Service Card
       ← CTA          → Heading, Text
       ← Hero         → Container, Heading, Text
       ← Pricing Card → Badge, Feature List, Icon

Icon   ← Feature List
       ← Pricing Card
```

Third-party components join the same graph. `acme/callout` in the example plugin
declares `"uses": ["wpds/button"]`, and the framework wires its stylesheet exactly
as it does for a first-party component.

Ask the framework directly:

```php
wpds()->dependencies_of( 'wpds/pricing-card' );
// [ 'wpds/badge', 'wpds/icon', 'wpds/feature-list', 'wpds/button' ]

wpds()->registry()->resolver()->dependents_of( 'wpds/button' );
// [ 'wpds/cta', 'wpds/hero', 'wpds/pricing-card', 'wpds/service-card' ]
```

The second is the one to run before changing Button.

---

## Static or dynamic

| Dynamic | Why |
|---|---|
| Icon, Feature List, Pricing Card, Service Card | All resolve icon **names**, chosen by the author and stored in the post, against the live registry at render time |

| Static | Why |
|---|---|
| Button, Card, Container, Heading, Text, Badge, CTA, Hero, Testimonial, FAQ | Output is fully determined by saved attributes |

One rule, applied per component: *is the output fully determined by its saved
attributes?* Ten of fourteen are.

The test of the rule is whether replacing the registry would change something the
**author chose**. For Feature List it would: they picked that icon per row. For FAQ
it would not: the chevron is chrome. See
[`STATIC-VS-DYNAMIC.md`](STATIC-VS-DYNAMIC.md).

---

## Adding the fifteenth

```bash
php bin/new-component.php wpds/steps --uses=wpds/icon
```

Then fill in the content fields, the markup and the CSS. There is no registration
step: both the PHP registry and the editor bundle discover `src/components`.

The conformance suite covers your component the moment the files exist. See
[`CREATING-A-COMPONENT.md`](CREATING-A-COMPONENT.md).
