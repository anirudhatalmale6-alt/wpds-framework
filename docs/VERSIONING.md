# Versioning and backwards compatibility

WPDS is meant to be built on. A third-party developer needs to know which parts of
it will still be there next year, and what happens when something has to change.

Three things are versioned independently:

| What | Where | Example |
|---|---|---|
| **Framework** | plugin header + `WPDS_VERSION` | `0.3.0` |
| **Component** | `component.json` → `version` | `1.0.0` |
| **Tokens** | `tokens/tokens.json` → `version` | `0.3.0` |

All three follow [Semantic Versioning](https://semver.org/). The framework version,
`package.json` and the token version are asserted to agree in
`PublicApiTest::test_versions_are_consistent_across_the_project` — three files is
three chances to ship a mismatch, so a test holds them together.

---

## What SemVer covers

**MAJOR** — a change that can break a working integration:

- removing or renaming anything in [`PUBLIC-API.md`](PUBLIC-API.md);
- changing a public method's required arguments or return type;
- removing a hook, or changing what it is passed;
- removing a deprecated token alias;
- changing the block attribute name a whitelisted override compiles to;
- a manifest rule that invalidates a previously valid `component.json`.

**MINOR** — additive and backwards compatible:

- new components, tokens, variants, hooks, public methods;
- new optional manifest fields;
- new optional parameters with defaults;
- deprecating something (deprecation is not removal).

**PATCH** — bug fixes and internal changes with no contract change.

### Pre-1.0

WPDS is at `0.x`. Under SemVer, `0.y.z` may break in a minor release, and 0.3.0 did:
manifest validation became strict, so a component that previously registered with a
malformed manifest now does not. That is the point of a stabilisation phase, and the
right time to do it is now rather than at component fifty.

**From 1.0.0 the rules above are binding.** The public API is deliberately small
precisely because everything in it has to be supported indefinitely.

---

## Public versus internal

Only what [`PUBLIC-API.md`](PUBLIC-API.md) lists is covered. Anything marked
`@internal` may change in any release, including a patch.

The bias is deliberate: **easier to promote later than to retract.** If something is
useful but has not yet been proven by three different components, it stays internal.

`PublicApiTest` asserts every documented method exists, is public, and keeps its
required-argument count — so removing or narrowing one fails CI and forces a
deliberate decision rather than an accidental break.

---

## Deprecation policy

Nothing is removed without a deprecation period first.

1. **Announce** — record the deprecation, name the replacement, name the release
   that removes it.
2. **Keep it working** — the old name keeps functioning for the entire period.
3. **Remove** — only in the named MAJOR release.

Minimum period: **one minor release, and never inside a patch.**

### Tokens

Recorded in `tokens.json`:

```json
"deprecated": {
  "text-title": {
    "replacement": "font-size-title",
    "since": "0.3.0",
    "removeIn": "1.0.0",
    "reason": "Read as a colour token next to --wpds-color-text."
  }
}
```

The build emits a live alias, so CSS written against the old name keeps working —
and keeps tracking the new value:

```css
--wpds-text-title: var(--wpds-font-size-title); /* deprecated since 0.3.0, removed in 1.0.0 */
```

`bin/lint.php` fails if first-party CSS still uses a deprecated name, so the
framework migrates itself immediately while everyone else has until the removal
release.

Currently deprecated:

| Token | Replacement | Since | Removed in |
|---|---|---|---|
| `--wpds-text-title` | `--wpds-font-size-title` | 0.3.0 | 1.0.0 |
| `--wpds-text-body` | `--wpds-font-size-body` | 0.3.0 | 1.0.0 |

### Hooks and methods

A deprecated hook keeps firing alongside its replacement for the whole period. A
deprecated method keeps its signature and delegates. Both are annotated
`@deprecated <version> Use <replacement> instead.` and listed in the changelog.

### Components

Component versions are independent of the framework. A component's own MAJOR bump
signals a change to its attributes or markup contract. WordPress `deprecated` entries
handle markup changes for static blocks so existing content keeps parsing.

---

## Declaring compatibility

A component states what it needs:

```json
"requires": { "wpds": ">=0.3.0" }
```

Accepts `>=`, `>`, `<=`, `<`, `=` or a bare version (treated as a minimum). If the
running framework does not satisfy it, the component **does not register** and says
so:

```
acme/pricing-card — Requires WPDS >=0.4.0 but this is WPDS 0.3.0.
```

Failing to register with an explanation is much better than registering and then
calling a method that does not exist yet.

Recommendation: pin the minimum version you actually use, not the newest. `>=0.3.0`
because you rely on `uses`, not `>=0.3.0` because that happened to be current.

---

## Upgrade path

| From | To | What to check |
|---|---|---|
| 0.2.x | 0.3.0 | Manifest validation is now strict. Run `php bin/lint.php` — malformed manifests that previously registered silently will now be reported. `supports.color/typography/spacing` must be false. `variants.json` keys must match `structure.variant` options. Component CSS must not read primitive tokens. |
| 0.3.0 | 1.0.0 (planned) | Deprecated token aliases are removed. Migrate `--wpds-text-*` to `--wpds-font-size-*`. |

Every release documents its changes in [`CHANGELOG.md`](../CHANGELOG.md), following
Keep a Changelog, with a **Deprecated** section whenever something is announced.

---

## Release checklist

1. All suites green: `phpcs`, `phpunit`, `bin/lint.php`, `bin/lint-php.php`,
   `lint:js`, `playwright test`.
2. Version bumped in the plugin header, `WPDS_VERSION`, `package.json` and
   `tokens/tokens.json` (a test enforces agreement).
3. `CHANGELOG.md` updated, including **Deprecated** if anything was announced.
4. `npm run build:all` run, and the generated output committed (CI fails if
   `build/tokens.css` is stale).
5. Public API changes reflected in `docs/PUBLIC-API.md` and `PublicApiTest`.
6. Tagged `vX.Y.Z`.
