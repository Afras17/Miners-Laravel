# MM Miners design system

Status: **Assumed** (decided by the agent from the brief "a very modern UI, take reference from Framer and other UI/UX platforms"; owes ratification through `/architect`).
Date: 2026-12-08
Design source: no design file given, so this file is the source of truth. References: Linear, Vercel, Raycast, Framer (dark first product UI).

## Direction

Dark first, quiet and precise. Near black canvas, cool neutral grays, one indigo accent used sparingly (primary actions, focus, active nav). Depth comes from soft 1px borders, a faint inner highlight, and a subtle accent glow at the top of the page, not from heavy shadows. Light mode exists and uses the same tokens, inverted.

## Tokens

All tokens live in `resources/css/app.css` (`@theme` plus a `.dark` override). Flux reads `--color-accent*` and the `zinc` scale, so changing those restyles every Flux component.

### Color

| Token | Light | Dark | Use |
|---|---|---|---|
| `--color-canvas` | `#fbfbfc` | `#08090a` | page background |
| `--color-surface` | `#ffffff` | `#0f1012` | cards, sidebar |
| `--color-surface-raised` | `#f4f5f7` | `#16171a` | hover rows, inputs |
| `--color-line` | `rgb(15 16 18 / 0.08)` | `rgb(255 255 255 / 0.07)` | borders, dividers |
| `--color-line-strong` | `rgb(15 16 18 / 0.14)` | `rgb(255 255 255 / 0.12)` | input borders, hover borders |
| `--color-accent` | `#5b5bd6` | `#7c7cf0` | primary buttons, focus ring, active state |
| `--color-accent-foreground` | `#ffffff` | `#ffffff` | text on accent |
| `--color-glow` | `rgb(91 91 214 / 0.10)` | `rgb(124 124 240 / 0.16)` | top of page radial glow |
| success / danger | Tailwind `emerald` / `red` 400 (dark), 600 (light) | | pills, errors |

Neutral scale: the `zinc` palette is overridden with a cool, slightly blue gray (`zinc-950 #08090a` up to `zinc-50 #f8f9fa`). Body text is `zinc-900` light, `zinc-100` dark; secondary text `zinc-500` light, `zinc-400` dark (both pass 4.5:1 on their canvas).

### Type

- Sans: **Inter** 400, 500, 600 (self hosted by the Vite font plugin from Bunny at build time). Feature settings `cv11`, `ss01` on for the straight Linear style digits.
- Mono: **JetBrains Mono** 400, 500 for IP addresses, pool URLs, worker names, numbers in stat tiles.
- Scale (px / line height): 12/16 caption, 13/20 small and table, 14/20 body, 16/24 lead, 20/28 h3, 24/32 h2, 30/36 page title. Headings use weight 600 and `-0.02em` tracking. Eyebrow labels: 11px, 500, uppercase, `0.08em` tracking.

### Radius

`sm 6px` inputs and pills · `md 8px` buttons · `lg 12px` cards · `xl 16px` auth card and hero panels · `full` avatars and status dots.

### Spacing

4px base. Page gutter 24px mobile, 32px desktop. Card padding 20px (24px for forms). Section gap 32px. Inside a form, 16px between fields.

### Elevation

- `shadow-card`: `0 1px 0 0 rgb(255 255 255 / 0.04) inset, 0 1px 2px rgb(0 0 0 / 0.20)` (dark) or `0 1px 2px rgb(16 24 40 / 0.04)` (light).
- `shadow-pop`: `0 8px 30px rgb(0 0 0 / 0.35)` for dropdowns and the auth card.
- No other shadows. Borders do the work.

### Motion

150ms `ease-out` for hover color and border; 200ms for card lift. `prefers-reduced-motion` turns transforms off.

## Component rules

- **Card (`.mm-card`)**: surface background, 1px `line` border, `lg` radius, `shadow-card`. Interactive cards brighten the border to `line-strong` on hover. Optional glass variant (`.mm-glass`) adds 70% surface opacity and `backdrop-blur-xl`, only over the glow.
- **Page header**: eyebrow label, page title, one line of secondary text, optional action on the right. 32px below.
- **Stat tile**: eyebrow label, big mono number (30px, 600), one line caption. Never more than four in a row.
- **Status pill (`.mm-pill`)**: 6px dot plus 12px label, `sm` radius, tinted background at 10% of the tone. Tones: success (emerald), neutral (zinc), accent. A pill must state something the data really says (for miners: the pool transport, TLS or TCP, read from the pool URL scheme). Never invent live status.
- **Buttons**: Flux buttons. One `primary` per view; everything else `filled` or `ghost`.
- **Inputs**: Flux inputs where possible. Plain inputs (the per miner pool edit) copy the look via `.mm-input`. Focus: 2px accent ring with a 2px canvas offset, never a removed outline.
- **Tables**: inside a card, header row uses eyebrow style, rows 52px high, hover row tint `surface-raised`, mono for technical values.
- **Errors**: red 400 (dark) or 600 (light) text right under the field it belongs to, with `aria-invalid` on the field.
- **Empty state**: centered in its card, an icon in a 40px rounded square, one title line, one helper line, one action if there is one.
- **Sidebar**: surface background, `line` right border, active item gets `surface-raised` background and full contrast text. No starter kit links.
- **Auth pages**: centered `xl` card with `shadow-pop` on the glow background, logo above, title and description inside the card.

## Accessibility

- Text contrast 4.5:1 minimum, 3:1 for borders of form controls.
- Every input keeps a visible label or an `aria-label`.
- Focus is always visible (`:focus-visible` ring in accent).
- Color is never the only signal: pills carry text, errors carry text.
