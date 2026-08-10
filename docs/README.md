# WPDS documentation

A third-party developer should be able to build a component against WPDS without
asking us a question. If something here fails that test, it is a documentation bug —
please report it.

---

## Start here

| Document | What it covers |
|---|---|
| [Getting Started](GETTING-STARTED.md) | Install, and the five-minute demonstration of the core idea |
| [Stability](STABILITY.md) | What is stable, what is still growing, and the evidence |
| [Architecture](../ARCHITECTURE.md) | The full specification: core subsystems, contracts, decisions |
| [Components](COMPONENTS.md) | All 14 components, their options and the composition graph |

## Building components

| Document | What it covers |
|---|---|
| [Creating a Component](CREATING-A-COMPONENT.md) | Step-by-step walkthrough, and the checklist |
| [Component Manifest](COMPONENT-MANIFEST.md) | Every `component.json` field and validation rule |
| [Variants](VARIANTS.md) | Named token overrides, and why they may do nothing else |
| [Composition](COMPOSITION.md) | `uses`, transitive dependency resolution, cycles |
| [Static vs Dynamic](STATIC-VS-DYNAMIC.md) | The decision rule, and why Service Card is dynamic |
| [Icons](ICONS.md) | The registry, adding icons, security, accessibility |

## The design system

| Document | What it covers |
|---|---|
| [Design Tokens](DESIGN-TOKENS.md) | The cascade, naming conventions, overrides, deprecation |
| [CSS Loading](CSS-LOADING.md) | What actually loads on a page, measured |

## Extending and depending on WPDS

| Document | What it covers |
|---|---|
| [Build a Third-Party Component](THIRD-PARTY-COMPONENT.md) | The full walkthrough, from a clean checkout to an installable plugin |
| [Extension API](EXTENSION-API.md) | Everything you can do from outside the plugin |
| [Hooks](HOOKS.md) | All ten public hooks, with arguments, timing and examples |
| [Public API](PUBLIC-API.md) | What is stable, and what is explicitly internal |
| [Versioning](VERSIONING.md) | SemVer policy, deprecation policy, upgrade paths |

## Quality

| Document | What it covers |
|---|---|
| [Testing](TESTING.md) | Both suites, what each covers, how to write a test |
| [Performance](PERFORMANCE.md) | Measured baselines, and what is deliberately not optimised |
| [Contributing](../CONTRIBUTING.md) | Setup, standards, scope, pull requests |

## Verification records

| Document | What it covers |
|---|---|
| [Stabilisation Report](STABILIZATION-REPORT.md) | The 0.3.0 verification run: gates, results, defects fixed |
| [Verification Report](VERIFICATION-REPORT.md) | The 0.2.1 acceptance run in a real WordPress |
| [WordPress POC](WP-POC.md) | The original 15-item checklist and its evidence |
| [Cascade Test](CASCADE-TEST.md) | Two-theme precedence test with no `!important` |
| [Why Service Card is Dynamic](WHY-SERVICE-CARD-IS-DYNAMIC.md) | The long-form rationale |

---

## The one-paragraph version

Components declare a contract in `component.json`, split into **Content**,
**Structure**, **Design** and **Behavior**. Content and structure are per-instance
and become block attributes; design is global and comes from tokens, so a component
instance never stores a colour or a dimension. Design tokens cascade
primitive → semantic → component → variant → (opt-in) instance, each level pointing
at the one above with `var()`, which is what makes a single token change restyle
every instance on every page with nothing re-saved. Components may render each other
by declaring `uses`, and the framework resolves that graph transitively to load the
right CSS on the right pages and nothing more.
