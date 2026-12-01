# TransportPro mobile — premium design system proposal

29 November 2026. Approved with the audit recommendations; implemented for the pilot, which awaits approval. **Where the pilot differs, section 10 applies.** It extends `docs/DESIGN_SYSTEM_V2_1.md` for `mobile/`; it does not replace it, and it does not change the Super Admin freeze in `docs/UI_DESIGN_FREEZE.md`.

## 1 · How the original design is preserved

1. **V2.1 decides structure.** Section order, header, cards, lists, footers, tabs, palette and icon style come from the matching light and dark PNG and `styles.css`.
2. **The earliest concept board supplies atmosphere**, if you approve D1: sky-to-white gradients, the highway truck artwork, a sparkline hero. It does not change screen structure.
3. **Enhancement is a layer, not a redraw.** Glass and motion are applied to surfaces that already exist in the reference.
4. **No invented content.** Where the API has no figure, the layout keeps its slot and says it is unavailable. No sample amounts, vehicle photos, charts or tracking.
5. **Differences are written down** per screen: reference, implementation shot, side-by-side, corrected, intentionally different, status.
6. **Approval is needed** for any change to layout, branding or navigation. Each known one is listed as a decision in `UI_PROGRESS.md`.
7. Kits stay read-only. Only required runtime assets are copied.

## 2 · Direction: the road at the top, calm paper below

One memorable element: the dashboard hero — the kit's deep-blue gradient, the highway truck artwork, and one frosted panel carrying the most important real figure. Everything below it is quiet: white or navy cards, grouped rows, clear numbers. Tables, forms, ledgers and confirmations are always solid.

```
┌ header (solid, or frosted on iOS) ──────────────┐
│ [truck] Hello, name              [context]      │
├─────────────────────────────────────────────────┤
│ ▓▓ hero: gradient + truck art ▓▓▓▓▓▓▓▓▓▓▓▓▓▓▓ │
│ ▓▓ ┌ frosted panel: label · figure ┐ ▓▓▓▓▓▓▓▓ │
├─────────────────────────────────────────────────┤
│ [ vehicles ] [ running trips ]                  │
│ [ result   ] [ outstanding   ]                  │
│ Quick entry   (trip)(diesel)(expense)(receipt)  │
│ Today's work  grouped rows                      │
├ tab bar (frosted where supported) ──────────────┤
```

Text is left aligned. Amounts in lists are right aligned with tabular figures.

## 3 · Colour tokens

Existing values stay. Additions come from the kit stylesheet.

| Token | Light | Dark | Note |
|-------|-------|------|------|
| `background` | `#F1F7FD` | `#101E34` | existing |
| `card` | `#FFFFFF` | `#172C46` | existing |
| `soft` | `#E5EFFC` | `#233F60` | existing |
| `line` | `#DCE6F1` | `#304761` | existing |
| `text` | `#10263E` | `#F0F6FF` | existing |
| `muted` | `#50677E` | `#A9BED7` | existing |
| `primary` (fills) | `#1264E8` | `#1264E8` | existing; white text 5.23:1 |
| `primaryText` (text, icons) | `#1158C4` | `#83C7FF` | existing token, must be used (V-01) |
| `accent` | `#38BDF8` | `#38BDF8` | decoration only; never behind white text |
| `success` | `#047857` | `#67E8B4` | light changes from `#059669` for badge contrast; brand `#059669` stays for icons and fills |
| `warning` | `#9A5A00` | `#F9C46B` | existing |
| `error` | `#DC2626` | `#FF9B9B` | existing |
| `hero` | `#0C439C → #1264E8 → #087EAF` | same | new; white 9.14 → 4.55:1 |
| `onHeroMuted` | `#E3F2FF` | `#E3F2FF` | new |
| `scrim` | `rgba(16,30,52,0.45)` | `rgba(4,10,20,0.60)` | new |

No hex literal outside `theme/tokens.ts` (at least 14 exist in components today).

## 4 · Glass

| Token | Light | Dark |
|-------|-------|------|
| `glass.fill` over canvas | white 72% | `#172C46` 72% |
| `glass.fill` over hero or imagery | white 86% | `#172C46` 82% |
| `glass.fallback` | white 96% | `#172C46` 98% |
| `glass.border` | white 65% | `#83C7FF` 18% |
| `glass.highlight` (1 px top) | white 80% | white 8% |
| `blur.bar` / `blur.sheet` | 40 / 60 | 40 / 60 |

Computed worst cases: light 72% over `#0C439C` gives muted text only 3.55:1, so the hero fill is 86% (4.61). Dark 72% over `#1264E8` keeps muted at 5.74.

| Surface | Glass | Fallback |
|---------|-------|----------|
| Dashboard hero panel, financial summary cards | yes | solid 96% |
| Quick-action tiles | translucent fill, **no blur** | solid |
| Bottom navigation, selected headers | yes | solid 96% |
| Floating button (only if D2 approved) | tint and shadow | solid |
| Dialogs and sheets | solid body; frosted or dimmed scrim | dimmed scrim |
| Lists, ledger rows, forms, inputs, money confirmation | **never** | — |

Performance rules: at most two blur views on screen; none inside list rows; Android below API 31, reduce-transparency, battery saver or a low-end device get the solid fallback; render the blur view after scrolling content; use `overflow: 'hidden'` for rounded corners. Blur ships behind one `GlassCard` / `GlassSurface` component so it can be turned off in one place.

## 5 · Typography

Families stay: Inter, Noto Sans Gujarati, Noto Sans Devanagari. Weights 400, 600, 700.

| Role | Kit px | App today | Proposed size / line | Weight |
|------|-------:|----------:|----------------------|--------|
| `display` hero amount | 29 | 32 | 30 / 38 | 700 |
| `title` header | 19 | 22, 28 | 20 / 28 | 700 |
| `heading` section | 14 | 18, 20 | 16 / 24 | 600 |
| `value` metric | 17 | 22 | 20 / 28, tabular | 700 |
| `body` | 12.7–13 | 14 | 15 / 22 | 400 |
| `label` | 11 | 14 | 13 / 19 | 600 |
| `caption` | 10.5–11 | 12–13 | 12 / 18 | 400 |
| `button` | 14 | 14 | 15 / 22 | 600 |
| `tab` | 10 | 11 | 11 / 16 | 600 |
| `input` | 13 | 16 system font | 16 / 22, app font | 400 |

The kit's 10–11 px text is too small for drivers and Indic scripts, so sizes are deliberately 1–2 above it (D3). Hindi and Gujarati use line height ×1.1, confirmed on device in UI-11. Font scaling stays on; titles wrap to two lines; amounts never truncate. Any cap on tab-label scaling needs approval.

## 6 · Space, shape, elevation, icons

| Group | Tokens |
|-------|--------|
| Space | 4, 8, 12, 16, 20, 24. Screen padding 16; card padding 14; stack gap 12 |
| Radius | input 12, tile 14, button 14, card 19, hero 20, sheet 24, pill 999 |
| Elevation | `e0` line · `e1` card `0 5 16 rgba(15,49,83,.03)` · `e2` hero `0 7 20 rgba(18,100,232,.16)` · `e3` sheet. Dark relies on line and surface, not shadow |
| Size | touch 48 (driver primary 52), header 56 + safe area, button 50, field 48, icon tile 40, avatar 72 |
| Icons | 18 / 20 / 22 line-fill SVG for navigation and forms; kit 3D WebP at 32–40 for dashboard modules and quick actions |
| Opacity | pressed 0.92, disabled 0.5 |
| Motion | see `ANIMATION_GUIDELINES.md` |

## 7 · Components

Extend existing files; do not create parallel ones.

| Requested name | Today | Plan | Used first in |
|----------------|-------|------|---------------|
| `AppHeader` | `AppHeader`, 4 inline back headers, a separate Home header | extend; remove copies | pilot |
| `ScreenContainer` | `AppScreen` (14 users) | extend `AppScreen`: safe area, status bar, fixed header, footer, banner, keyboard | pilot |
| `GlassCard` | `AppCard` | `variant="glass"` | dashboard |
| `AnimatedPressable` | none | new | everywhere |
| Primary / Secondary / Icon buttons | `AppButton`, `IconButton` | add `danger`, `ghost`, `loading`; icon instead of glyph | pilot |
| `FormInput` | `AppInput`, `PasswordInput` | app font, helper, suffix; fix Show alignment | login |
| `SelectInput` | `ChoiceChips` walls | new sheet with search; chips stay for 2–4 options | create trip |
| `DateField` | text input | new (D5); sends the same `YYYY-MM-DD` | create trip |
| `SearchBar` | inside `MasterList` | extract; only where the API searches | masters |
| `FilterBar` | `ChoiceChips`, inline | segmented, horizontally scrollable | trips |
| `StatusBadge` | exists | translated labels, success/warning/error tones | trips |
| `StatisticCard` | `StatTile` in dashboard | extract | dashboard |
| `FinancialSummaryCard` | `IncomeCard`, `VehicleHero` | one component | dashboard |
| `ListItem` / group | `ModuleCard`, list rows | one row and grouped card | trips, profile |
| `EmptyState`, `ErrorState` | exist | icon card, action, stays inside container | pilot |
| `LoadingSkeleton` | `SkeletonLoader` unused | shape variants; use it | lists |
| `ConfirmationDialog` | exists | summary rows, verb label, danger tone, busy state | trip detail |
| `BottomSheet` | none | new; Android back closes it | create trip |
| `FAB` | none | only if D2 approved | — |
| `BottomNavigation` | `BottomTabBar` | animated indicator, frosted fill | pilot |
| `Toast` | none | new; polite screen-reader announcement | save flows |
| `AnimatedCounter` | none | counts only, never money | dashboard |

## 8 · AppHeader contract

| Prop | Behaviour |
|------|-----------|
| `title`, `subtitle` | up to 2 lines; subtitle carries company or vehicle context |
| `back` | automatic: shown on every nested, detail, form, settings and secondary screen; never on Home, Vehicles, Trips, Accounts, More |
| `actions` | at most two icons plus overflow: search, filter, add, notification. An action appears only if it works |
| `variant` | solid (default) or glass |

Back resolution: pop the current stack; if there is no history, go to the screen's declared parent, not blindly to Home. Header back, Android back and the iOS gesture share one path. A dirty form asks before leaving and disables the gesture. Session expiry, logout and company switch bypass the guard and reset every stack, so no earlier user's or company's screen can be returned to. An accessible label names the action in the active language.

## 9 · Writing

Say what happens: "Cancel trip", "Save diesel entry", then "Diesel entry saved". Errors say what to do next. Remove implementation words from screens. Keep every accounting caveat that affects a decision, in plain words.

## 10 · As built in the pilot

- Tokens are in `mobile/src/theme/tokens.ts` and `motion.ts`.
- Android cards use native elevation, not `boxShadow`: shadows on every card caused dropped frames.
- Frosting: dashboard hero panel (both platforms) and the tab bar (iOS). Headers, quick actions, dialogs and sheets are solid.
- Short Hindi or Gujarati labels that size to their content need `numberOfLines={1}` or a stretched width. Do not set `textBreakStrategy="simple"`: it cuts conjuncts.
- Component names in code: `AppScreen` (screen container), `ListGroup` / `ListItem` / `GroupedRow`, `FilterBar`, `SelectInput`, `DateField`, `BottomSheet`, `FactRows`, `StatisticCard`, `FinancialSummaryCard`, `GlassSurface`, `ConfirmationDialog`, `Toast`, `useUnsavedGuard`. `ChoiceChips` remains on screens not yet redesigned.
- Rollout additions: `SearchField`, `InfoNote`, `StateCard`. `FinancialSummaryCard` frosts its figure only when it carries artwork; without artwork the text sits on the gradient.
- Do not put an `AppButton` in a list row's trailing slot: it collapses. Use a text row action.
- List title, subtitle and detail may wrap to three lines.
- Stored type and state codes are shown through `valueLabel`.
