# Performance baselines

**Measure first. Optimise second. Never the other way round.**

This document records what WPDS actually costs today. Nothing here has been tuned
and no cache has been added. The point of a baseline is to have a number to argue
with later: when someone proposes fragment caching or CSS pruning, the question
"how much would that save?" should have an answer.

Reproduce with:

```bash
php bin/benchmark-render.php 3000      # server-side render cost, no WordPress
WP_BASE_URL=... node bin/benchmark-page.js   # page weight against a real site
```

---

## 1. Environment

| Item | Value |
|---|---|
| WordPress | 7.0.3 |
| PHP | 8.3.6 (CLI, NTS, no OPcache warm-up) |
| Theme | Twenty Twenty-Four 1.5 |
| Web server | PHP built-in dev server (`PHP_CLI_SERVER_WORKERS=8`) |
| Database | SQLite 3.45.1 |
| Browser | Chromium 143, Playwright 1.57 |
| WPDS | 0.3.0 |

The dev server and SQLite make the absolute wall-clock numbers pessimistic. They do
not affect the numbers that matter here, which are all *differences* between pages
on the same stack.

---

## 2. Server-side render cost

Framework work only — manifest validation, attribute coercion, variant resolution,
icon lookup, markup generation. No database, no HTTP, no theme.

| Measurement | Value |
|---|---|
| Registration of all 3 components (once per request) | **0.679 ms** |
| Service Card render — mean | **0.0390 ms** |
| Service Card render — median | 0.0379 ms |
| Service Card render — p95 | 0.0489 ms |
| Rendered markup per card | 713 bytes |
| Peak memory | 2.00 MB |
| Projected: 50 cards on one page | **1.95 ms** |

**Reading:** a dynamic component costs about 39 microseconds. Fifty of them cost
about two milliseconds — roughly 4% of the ~50 ms this stack spends producing the
page at all. **This is why there is no fragment cache.** A cache would add
invalidation logic, a persistent-object-cache dependency and a whole class of
stale-content bugs, to save two milliseconds. That trade is not worth making until
a component appears whose render is genuinely expensive (a remote API call, a
complex query). The decision rule in
[`STATIC-VS-DYNAMIC.md`](STATIC-VS-DYNAMIC.md) exists partly to keep it that way.

Registration cost (0.68 ms) is per-request and scales with component count, not with
page content. At roughly 0.23 ms per component, a 50-component library would spend
about 11 ms per request registering. **That is the number to watch as the library
grows** — it is the one cost that grows with the size of the design system rather
than with the size of the page. Two mitigations are already available if it becomes
real: lazy manifest loading, and a compiled manifest cache. Neither is implemented,
because at three components it would be optimising 0.68 ms.

---

## 3. Front-end page weight

Measured as a logged-out visitor. Note that Twenty Twenty-Four inlines its own
global styles into the document, so those bytes appear in `htmlKB`, not in
`cssLinkedKB`. `wpdsCssKB` counts everything WPDS contributes, linked or inlined —
it is the number this framework is answerable for.

| Page | Requests | HTML (KB) | Linked CSS (KB) | **WPDS CSS (KB)** | WPDS JS (KB) | WPDS handles loaded |
|---|---|---|---|---|---|---|
| Empty page | 7 | 82.5 | 3.2 | **3.2** | 0.0 | `wpds-tokens` |
| 1 Service Card | 8 | 86.6 | 5.2 | **7.9** | 0.0 | tokens, service-card, button |
| 3 Service Cards | 8 | 88.4 | 5.2 | **7.9** | 0.0 | tokens, service-card, button |
| 10 Service Cards | 8 | 93.6 | 5.2 | **7.9** | 0.0 | tokens, service-card, button |
| 50 Service Cards | 8 | 122.1 | 5.2 | **7.9** | 0.0 | tokens, service-card, button |
| 1 Button only | 7 | 86.2 | 3.2 | **5.3** | 0.0 | tokens, button |
| All three components | 7 | 91.2 | 3.2 | **9.2** | 0.0 | tokens, card, service-card, button |

Four things this table establishes:

1. **CSS is flat in instance count.** 1 card and 50 cards both cost 7.9 KB of WPDS
   CSS. Component CSS is per-component, not per-instance — the property that makes a
   design system cheaper than hand-built sections.
2. **CSS is proportional to component count, not library size.** A Button-only page
   loads 5.3 KB and never sees Service Card's stylesheet. A page using three of a
   fifty-component library will still load three components' CSS.
3. **Composition is visible and correct.** Every Service Card page loads
   `wpds-button-style`, because Service Card renders a `.wpds-button` internally.
   It arrives on pages with no Button block, and does not arrive on the Button-only
   page in reverse.
4. **Zero JavaScript.** WPDS ships 0.0 KB of front-end JS in every scenario. React
   is an editor-only dependency. The 64.4 KB of linked JS is WordPress core and the
   theme; WPDS adds nothing to it.

**HTTP requests:** WPDS adds at most one. WordPress inlines stylesheets below
`styles_inline_size_limit` (20 KB by default), and every WPDS stylesheet is well
under it, so most pages get WPDS CSS with no additional round trip at all. The one
extra request on Service Card pages is the concatenated component stylesheet that
tipped over the threshold.

---

## 4. Nested dependencies

`fixture/chain-top → fixture/chain-middle → fixture/chain-leaf`, where the middle
link ships no stylesheet, is covered by
`RegistryTest::test_transitive_css_survives_a_dependency_that_ships_no_stylesheet`.
Resolution is a depth-first walk with memoisation, so the cost is linear in the
number of edges and is paid once, at registration — it does not appear in the
per-render numbers above.

---

## 5. What is deliberately NOT optimised

| Opportunity | Estimated saving | Why it is not done |
|---|---|---|
| Object-cache fragment caching of dynamic renders | ~2 ms on a 50-card page | Buys 4% of render time in exchange for cache invalidation and a stale-markup failure mode. Revisit when a component does real work. |
| Pruning unused variant CSS | A few hundred bytes | Requires knowing which variants a page uses before styles are enqueued. Complexity is real; the saving is not. |
| Subsetting the token layer per page | ~1–2 KB of the 3.2 KB token file | Tokens are global by design; per-page subsetting would break the "one change, everywhere" guarantee for anything rendered later in the page. |
| Lazy manifest loading | Nothing today; ~11 ms at 50 components | Not needed at three components. This is the first thing to do if registration cost becomes visible. |

---

## 6. Regression watch

If any of these move materially, something changed:

- WPDS CSS on a Service Card page: **7.9 KB**
- WPDS front-end JS on any page: **0.0 KB**
- Service Card render: **~0.04 ms**
- Registration: **~0.23 ms per component**

The E2E suite asserts the *shape* of these (which handles load on which page, and
that no React reaches the front end). The byte counts are recorded here rather than
asserted, because a byte-exact assertion would fail on every legitimate CSS edit and
would be deleted within a month.
