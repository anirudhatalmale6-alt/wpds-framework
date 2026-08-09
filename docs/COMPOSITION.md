# Component composition

Real components are built from other components. A Hero contains a Heading and a
Button; a Pricing Card contains a Badge, a Feature List and a Button. WPDS makes
that relationship explicit, and then makes the framework responsible for its
consequences.

```
Service Card                 Hero                    Pricing Card
     ↓ uses                    ↓ uses                     ↓ uses
   Button                  Container                    Badge
                               ↓ uses                 Feature List
                            Button                       Button
```

---

## Declaring it

One key in `component.json`:

```json
"uses": [ "wpds/button" ]
```

That is the entire author-facing surface. The framework does the rest:

1. Builds a dependency graph across every registered component.
2. Resolves the **transitive** closure for each one.
3. Turns it into real WordPress stylesheet dependencies, so a used component's CSS
   arrives whenever — and only when — the using component is on the page.
4. Reports cycles and unresolvable names as errors.

---

## Why this exists

WPDS loads component CSS **on demand**: a page with three components loads three
components' stylesheets, not fifty. That property is what keeps a large library
cheap, and it is measured in [`PERFORMANCE.md`](PERFORMANCE.md).

But on-demand loading has an obvious hole. Service Card renders a `.wpds-button`
inside itself. Button's CSS was enqueued only when a **Button block** was on the
page. So a page containing nothing but Service Cards loaded no Button CSS, and every
call-to-action rendered as a plain underlined link.

That was a real defect, found by re-verification rather than by review. `uses` is the
fix, and it is a framework-level fix rather than a per-component workaround: any
component that renders another component's markup declares it once, and the loading
follows.

---

## Why transitive, not direct

The first implementation wired direct edges only. That is not enough:

```
hero  →  container  →  button
         (no CSS of its own)
```

Container is a pure layout wrapper with no stylesheet. Wiring direct edges means
Hero depends on Container's style handle — which does not exist — and Button's CSS
never loads. The chain breaks silently at exactly the kind of component a library
accumulates.

WPDS therefore wires the **transitive closure**, filtered to components that actually
have a handle. `RegistryTest::test_transitive_css_survives_a_dependency_that_ships_no_stylesheet`
uses precisely this three-link fixture as a permanent guard.

---

## What you get

```php
wpds()->dependencies_of( 'wpds/service-card' );
// [ 'wpds/button' ]

$resolver = wpds()->registry()->resolver();

$resolver->resolve( 'wpds/hero' );        // transitive, dependency-first
$resolver->order();                        // topological order of the whole library
$resolver->dependents_of( 'wpds/button' ); // "what breaks if I change Button?"
$resolver->cycles();                       // detected cycles
$resolver->missing();                      // uses entries naming nothing registered
```

`dependents_of()` is the one worth knowing about. Before touching a widely-composed
primitive like Button, it answers the question you should be asking:

```php
wpds()->registry()->resolver()->dependents_of( 'wpds/button' );
// [ 'wpds/container', 'wpds/hero', 'wpds/pricing-card' ]
```

---

## Rules the framework enforces

| Rule | What happens if you break it |
|---|---|
| Every `uses` entry must name a registered component | Error naming the component and the missing dependency |
| A component may not list itself | Rejected at validation |
| The graph must be acyclic | Cycle reported with the full path; the components in it are not wired |
| Entries must be valid component names | Rejected at validation |

A cycle (`a → b → a`) is a design error, and WordPress's dependency system would
drop such a chain silently. WPDS reports it instead:

```
wpds/a — Circular composition detected: wpds/a → wpds/b → wpds/a.
Break the cycle — a component cannot transitively render itself.
```

Cycles are reported once each, not once per entry point, and duplicated `uses`
entries collapse.

---

## What composition does NOT do

`uses` wires **assets**. It does not:

- render the used component for you — your `render.php` or `save.js` still emits the
  markup, as `.wpds-button` in Service Card's case;
- create an editor relationship — use `InnerBlocks` for author-editable nesting;
- share attributes or state between components.

It is a declaration of "my markup depends on this component's CSS existing", which
is exactly the thing the framework can then be responsible for.

---

## Composing an editable child instead

If the author should be able to edit the nested component, use `InnerBlocks` and do
**not** declare `uses` — WordPress already loads the child block's CSS because the
child block is genuinely on the page. `wpds/card` works this way; `wpds/service-card`
renders its button itself, so it declares `uses`.

The distinction is simple: **is the nested thing a block in `post_content`, or markup
your component emits?** Blocks look after themselves. Markup you emit is yours to
declare.
