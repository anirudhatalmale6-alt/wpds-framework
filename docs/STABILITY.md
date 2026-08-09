# Stability

**WPDS Core and its public API are in a stable phase as of 0.4.0.**

The core was locked in 0.3.0 and proved in 0.4.0 by building eleven components
against it without changing its shape. This page states plainly what that means, so
that anyone deciding whether to build on WPDS can decide from facts rather than
tone.

---

## What "stable" means here

| | Status |
|---|---|
| **Core architecture** | Stable. The eight subsystems are settled. Adding components does not change this layer. |
| **Component contract** | Stable. `component.json` schema 1.0. Additive changes only. |
| **Design-token system** | Stable. Naming, inheritance, override and deprecation rules are fixed. |
| **Composition** | Stable. `uses`, resolved transitively. |
| **Public API** | Stable. Everything in [`PUBLIC-API.md`](PUBLIC-API.md), enforced by a test. |
| **Hooks** | Stable. All ten, each with a `since` version. |
| **Component library** | **Growing.** New components are additive and do not affect anything above. |

What it does **not** mean: that nothing will ever be added. It means additions are
additive, removals go through deprecation, and a component written against 0.4.0
keeps working.

---

## The evidence

The 0.4.0 release exists to test one claim: *adding the 50th component is the same
process as adding the 4th.* Eleven components were built against the 0.3.0 contract.

**Three additive changes were needed.** They are listed in full in
[`CHANGELOG.md`](../CHANGELOG.md):

1. `design.providesTokens` — for tokens a component repoints for its descendants.
2. A variant may only repoint a token the component declares.
3. Token name collisions are rejected.

All three are additive: no manifest valid under 0.3.0 becomes invalid under 0.4.0
because of them, and none changed how a component is written. They are recorded here
rather than glossed over, because "the contract did not change at all" would not
have been true, and the useful number is not zero — it is *three small additions
across eleven components, none of them structural.*

That is the honest form of the claim: the process held, and building a real library
sharpened three edges of it.

---

## Still deliberately conservative

The public API did not grow in 0.4.0. Eleven new components, a generator, a
conformance suite — and not one new public method.

That is on purpose. From 1.0.0 every entry in the public API has to be supported
indefinitely, so nothing is promoted until several components have proved it is
needed. Internals stay internal; it is much easier to promote something later than
to retract it.

If you need something that is currently `@internal`, that is worth reporting — with
the use case, so it can be judged on evidence rather than on plausibility.

---

## Still measure-first on performance

No caching, no CSS pruning, no tuning was added in 0.4.0 either. The baselines in
[`PERFORMANCE.md`](PERFORMANCE.md) are re-measured each release, and each candidate
optimisation is recorded there with its estimated saving and the condition under
which it becomes worth doing.

The number worth watching as the library grows is **registration cost**, which
scales with component count rather than page content. It is measured every release.

---

## What would change this

A **1.0.0** release, when:

- the library covers the common page-building cases;
- the public API has been exercised by a third-party component built by somebody
  who did not write the framework;
- the deprecated token aliases from 0.3.0 are removed.

Until then the version stays `0.x`, which under SemVer permits a breaking change in
a minor release. The project does not intend to use that permission, and has not
since 0.3.0 — but claiming 1.0 stability before the API has been used by anyone else
would be a marketing decision rather than an engineering one.

---

## Building on WPDS today

Reasonable to rely on:

- the `component.json` contract and every rule in
  [`COMPONENT-MANIFEST.md`](COMPONENT-MANIFEST.md);
- token names, the `--wpds-*` namespace and the deprecation policy;
- CSS class names (`wpds-{component}`, `--{variant}`, `__{element}`);
- everything in [`PUBLIC-API.md`](PUBLIC-API.md) and [`HOOKS.md`](HOOKS.md);
- the `$wpds` render context.

Not safe to rely on:

- anything marked `@internal`;
- the internal structure of `build/`;
- the exact CSS *rules* inside a component — override the **token** it reads, not
  its selectors. That is stable across every future version of that component;
  its internal markup is not.
