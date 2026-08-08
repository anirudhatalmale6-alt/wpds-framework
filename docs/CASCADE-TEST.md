# Cascade & Precedence Test (Deliverable E)

Proves that WPDS **consumes** WordPress's native design system rather than competing
with it, and that the whole token hierarchy resolves through the plain CSS cascade —
**no `!important`, no specificity hacks.**

## Method
The WPDS semantic tokens alias the WordPress presets with a fallback, e.g.:
```css
--wpds-color-primary: var(--wp--preset--color--primary, var(--wpds-color-blue-600));
```
A theme's Global Styles emit `--wp--preset--color--primary` in a stylesheet. We render
the identical Service Card markup under two different theme presets and read the
**computed** button background.

## Evidence (headless Chromium, computed values)

| Level | Source | `--wp--preset--color--primary` | Resulting WPDS primary button |
|-------|--------|-------------------------------|-------------------------------|
| L1 | WPDS framework default | (unset) | `rgb(37, 99, 235)` = `#2563eb` (fallback) |
| L2 | Theme A Global Styles | `#e11d48` (rose) | `rgb(225, 29, 72)` — **inherited the theme** |
| L2 | Theme B Global Styles | `#059669` (emerald) | `rgb(5, 150, 105)` — **inherited the theme** |
| L4 | Variant `elevated` over L3 component | — | card radius `12px → 16px` via token repoint only |

`grep -rl '!important' build/ src/components/` → **NONE**.

## Conclusion
- `Global Styles → WPDS semantic → component → variant` precedence is honored purely by
  the cascade.
- If the theme/user sets a preset, WPDS inherits it; if not, the framework fallback
  applies. WPDS never overrides the theme (our theme.json fragment merges as *default*
  data, so the active theme still wins).
- Reproduce: `python3 tests/e2e/cascade.py` (or see `bin/` demo scripts).

> Full in-editor verification under Twenty Twenty-Four and Twenty Twenty-Three ships with
> the editor-build milestone (compiled `edit.js`); the cascade math proven here is
> theme-independent and identical in-WP because it is the same CSS custom-property chain.
