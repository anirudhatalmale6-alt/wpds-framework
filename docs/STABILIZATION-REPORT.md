# WPDS 0.3.0 — Framework stabilisation report

**Objective:** make WPDS Core stable enough that adding the 50th component is almost
the same development process as adding the 4th.

**Scope rule honoured:** no new components. Button, Card and Service Card remain the
entire library.

**Verdict:** all twelve stabilisation objectives are met. 125 unit tests and 27
end-to-end tests pass, the whole suite runs in CI on every push, and the release was
re-verified against the ZIP-installed plugin rather than the development copy.

---

## 1. Environment

| Item | Value |
|---|---|
| WordPress | **7.0.3** |
| PHP | **8.3.6** (CLI, NTS) — plugin declares `Requires PHP: 7.4` |
| Database | SQLite 3.45.1 (`sqlite-database-integration` + `db.php` drop-in) |
| Active theme | **Twenty Twenty-Four 1.5** — no Kadence anywhere in the install |
| Other active plugins | `sqlite-database-integration` only |
| Browser | Chromium 143, Playwright 1.57.0, viewport 1280×720 |
| Node / npm | 22.23.1 / 10.9.8 |
| PHPUnit / PHPCS | 9.6.35 / WPCS 3.x |
| Build under test | `wpds-framework-0.3.0.zip`, 143 KB, 78 files |

---

## 2. Results

| Gate | Result |
|---|---|
| `php bin/lint-php.php` | **PASS** — 27 files, 0 errors |
| `php bin/lint.php` (WPDS project lint) | **PASS** — 51 checks |
| `./vendor/bin/phpcs` | **PASS** — 0 errors, 0 warnings |
| `./vendor/bin/phpunit` | **PASS** — 125 tests, 422 assertions, 0.02 s |
| `npm run lint:js` | **PASS** — 0 problems |
| `npm run build:all` | **PASS** — editor bundle 7.1 KB, token CSS regenerated |
| `npx playwright test` | **PASS** — 27 tests, 1.5 min, against the ZIP-installed plugin |

`src/` and `wpds-framework.php` are held to the full WordPress Coding Standard with
no path exemptions and report zero errors *and* zero warnings. `tests/` and `bin/`
have a short, documented exemption list in `.phpcs.xml.dist` for sniffs that encode
WordPress runtime conventions and do not apply to tooling.

---

## 3. The twelve objectives

| # | Objective | Status | Evidence |
|---|---|---|---|
| 1 | Stabilise the core architecture | **Done** | Eight subsystems behind `WPDS\Framework`; `ARCHITECTURE.md` §1 |
| 2 | Stabilise the component contract | **Done** | Strict validation in `Component_API`; `COMPONENT-MANIFEST.md`; 17 tests |
| 3 | Stabilise the design-token system | **Done** | Naming, inheritance, override and BC rules in `DESIGN-TOKENS.md`; deprecation implemented |
| 4 | Stabilise component composition | **Done** | `Dependency_Resolver`; transitive wiring; cycle + missing detection; 10 tests |
| 5 | Static vs dynamic | **Kept** | Decision rule unchanged; Button/Card static, Service Card dynamic; `STATIC-VS-DYNAMIC.md` |
| 6 | Automated testing | **Done** | All 16 named areas covered; mapping table in `TESTING.md` |
| 7 | CI/CD | **Done** | `.github/workflows/ci.yml` — 6 job groups + gate |
| 8 | Public API documentation | **Done** | `PUBLIC-API.md`; everything else `@internal`; `PublicApiTest` enforces it |
| 9 | Versioning and BC | **Done** | `VERSIONING.md`; three versions; deprecation mechanism live |
| 10 | Performance | **Measured** | `PERFORMANCE.md`; nothing tuned, nothing cached |
| 11 | Documentation | **Done** | 16 documents; index at `docs/README.md` |
| 12 | Controlled scope | **Held** | Still three components |

### Test coverage against the checklist

Every area named in the brief maps to named tests:

| Area | Where |
|---|---|
| Token resolution | `TokenEngineTest` |
| Primitive → semantic inheritance | `TokenEngineTest::test_no_semantic_token_inlines_a_primitive_value` |
| Component registration | `RegistryTest`, `editor.spec.js` |
| Manifest validation | `ManifestValidationTest` (17 cases) |
| Variant resolution | `VariantSystemTest` (10 cases) |
| Component dependencies | `DependencyResolverTest` (10 cases), `RegistryTest`, `frontend.spec.js` |
| Static rendering | `RegistryTest::test_only_dynamic_components_get_a_render_callback` |
| Dynamic rendering | `RenderTest` (13 cases) |
| Icon registry | `RenderTest`, `editor.spec.js` |
| Gutenberg insertion | `editor.spec.js` |
| Attribute persistence | `editor.spec.js` |
| Token propagation | `tokens.spec.js` |
| CSS loading | `frontend.spec.js` |
| No unwanted design attributes | `editor.spec.js`, `RenderTest` |
| Frontend rendering | `frontend.spec.js` (10 cases) |
| Accessibility | `accessibility.spec.js` (5 cases, axe-core) |

---

## 4. What changed in the core, and why

### Composition is now transitive
Direct-edge wiring loses the chain when an intermediate component ships no
stylesheet (`hero → container → button`). The resolver now computes the transitive
closure and wires every dependency with a handle. A fixture reproducing that exact
three-link chain guards it.

### Invalid components no longer register
Previously a malformed manifest was skipped silently. Now it is refused with a
message naming the problem, surfaced as an admin notice and through
`wpds()->diagnostics()`. A design system that silently accepts a broken component
fails much later and much further from the cause.

### The design lock is enforced, not just documented
`supports.color`, `supports.typography` and `supports.spacing` must be false or the
component is rejected. Without this rule, token propagation is a promise the
framework cannot keep — one component re-opening native design supports would write
resolved values into `post_content`.

### Variant drift blocks registration
A variant offered in `component.json` but missing from `variants.json` (or the
reverse) is now an error. This drift is invisible until someone notices a control
that does nothing.

### Component CSS consumes semantic tokens only
**Button was reading six primitive tokens directly** (`--wpds-space-2`,
`--wpds-color-gray-100`, `--wpds-size-text-sm`, …) while its own docblock claimed
otherwise. New semantic tokens were added, the CSS was migrated, and `bin/lint.php`
now enforces the rule. Comments do not hold a rule in place; a failing build does.

### Two tokens were renamed, compatibly
`--wpds-text-title` → `--wpds-font-size-title` and `--wpds-text-body` →
`--wpds-font-size-body`. Both read as colour tokens next to `--wpds-color-text`. The
old names still resolve through emitted aliases until 1.0.0 — verified on a live page
by `tokens.spec.js::deprecated token names still resolve`.

### Four defects fixed
1. `Token_Engine::token_version()` called `filemtime()` on a file it had not checked
   existed — a warning on an unbuilt checkout.
2. The token build silently emitted a dead `{group.key}` literal when a semantic
   token referenced a non-existent primitive. It now warns, and validation rejects it.
3. `wpds/token_overrides` did not sanitise values; a value containing `;` could close
   the declaration and inject arbitrary CSS.
4. The block category could be registered twice if something else added it first.

### Packaging fixed
The first 0.3.0 archive had no single top-level directory, so WordPress installed it
into a folder named after the ZIP. Found by installing the artefact rather than
assuming it was fine. The released ZIP roots everything under `wpds-framework/`.

---

## 5. Baselines (measured, not tuned)

| Measurement | Value |
|---|---|
| Dynamic render, per instance | 0.039 ms |
| 50 cards on one page | ~2 ms |
| Registration, per component | ~0.23 ms |
| WPDS CSS, empty page | 3.2 KB (tokens only) |
| WPDS CSS, 1 *or* 50 Service Cards | 7.9 KB — flat in instance count |
| WPDS CSS, Button-only page | 5.3 KB, no Service Card CSS |
| WPDS front-end JavaScript | **0.0 KB** on every page |
| Extra HTTP requests | 0–1 |

Nothing is cached and nothing is tuned. Full numbers, and the conditions under which
each optimisation becomes worth doing, in [`PERFORMANCE.md`](PERFORMANCE.md).

---

## 6. Known limitations

1. **No admin UI for tokens.** Changing a token means editing `tokens.json` and
   rebuilding, or using the `wpds/token_overrides` filter. Theme-side overrides via
   `theme.json` need no rebuild.
2. **No object-cache fragment caching.** Deliberate — see §5. Two milliseconds is not
   worth an invalidation strategy.
3. **Registration cost grows with library size** (~0.23 ms per component, ~11 ms at
   fifty). Not a problem at three, and the first thing to address when it becomes one.
4. **The WP-CLI commands specified in v0.2.0 do not exist.** `bin/tokens-build.php`
   and `bin/lint.php` cover the same ground from the command line.
5. **The Pattern Library is removed from the specification.** It was described but
   never built; it returns when there is code behind it.
6. **E2E runs on Chromium only.** Firefox and WebKit are a straightforward addition
   to the CI matrix when it is worth the runtime.
7. **SQLite, not MySQL,** in this verification environment — this machine has no
   MySQL root access. WPDS performs no database queries of its own, so no result
   above is affected.

---

## 7. Next phase

The core contract is locked and covered. The component library phase can now use the
same contract for Hero, CTA, Pricing Card and the rest — each one a manifest, a
stylesheet, a variants file and an edit component, with the framework handling
registration, validation, asset loading and composition.
