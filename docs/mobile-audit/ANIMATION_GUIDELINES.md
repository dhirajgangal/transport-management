# Motion and haptics guidelines

29 November 2026. Built for the pilot: press spring and ripple, tab indicator, native stack transitions, sheet and toast entry, skeleton pulse, one-time count-up for counts, and the haptic map. Not built: staggered arrival, success check drawing, expanding sections. Reduced motion is read through Reanimated's `useReducedMotion`; there is no separate `useMotion` helper. Values are not yet tuned on a physical device.

## Principles

Motion answers an action or shows what changed. Money and safety come first: calm, short, and never in the way.

## Safety rules (release blockers)

1. `onPress` fires immediately. No request waits for an animation to start or finish.
2. Existing duplicate protection is untouched: `useOperationRequest`, `runGuardedMutation`, disabled-while-pending, the saved-transfer check / resend / discard flow.
3. A button that submits shows busy and stays disabled until the server answers.
4. Success animation and haptic only after the server acknowledges. No optimistic financial success. No automatic retry.
5. An unknown outcome is shown as unknown, never as success or failure.
6. Remounting for a transition must not refire a query or mutation. Check request counts before and after.
7. Animate `transform` and `opacity` only. No layout shift.
8. No endless motion except a loader or skeleton; stop it when the screen loses focus or the app is in the background.
9. No streaks, confetti, countdown pressure or pulsing upgrade prompts.

## Tokens (`theme/motion.ts`)

| Token | Value |
|-------|-------|
| `duration.fast / base / slow` | 120 / 200 / 300 ms (kit range 150–300) |
| `easing.standard` | cubic-bezier(0.2, 0, 0, 1) |
| `spring.press` | damping 18, stiffness 320, mass 0.6 |
| `spring.indicator` | damping 20, stiffness 260 |
| `spring.sheet` | damping 24, stiffness 240 |
| `scale.pressButton / pressCard` | 0.97 / 0.985 |
| Overshoot limit | 3% |
| Stagger | 30 ms, first 5 rows, first load only |

## Catalogue

| Interaction | Motion | Reduced motion | Limit | Phase |
|-------------|--------|----------------|-------|-------|
| Button, card press | spring scale, Android ripple | opacity only | all pressables | 05 |
| Soft bounce | on release of primary action and tab icon | none | never on text or amounts | 05 |
| Tab indicator | spring slide and tint | instant | — | 05 |
| Screen change | native stack slide; tabs cross-fade `fast` | fade or none | no custom shared elements | 05 |
| Content arrival | fade with 8 dp rise `base` | none | first load only, not on refetch | 05 |
| Counts (vehicles, trips) | count up once, ≤ 600 ms | show value | **not for money**; amounts fade in | 07 |
| Progress | width via transform | instant | only real server progress | 08 |
| Skeleton | opacity pulse 900 ms | static | matches final layout | 06 |
| Success | check draws once, toast | static check | after acknowledgement | 06 |
| Expand section | height with reanimated layout, `base` | instant | one at a time | 07 |
| Bottom sheet | spring up, scrim fade; back closes | fade | no drag-dismiss on dirty form | 06 |
| Pull to refresh | platform control | platform | ignore while fetching | 06 |
| Empty state | single fade | none | no loop | 06 |
| Floating button | press scale; hide on scroll | none | only if D2 | — |
| Error | field message fades in; no screen shake | same | — | 06 |

Reduced motion: read `useReducedMotion()` from Reanimated and Android's animator duration scale; one `useMotion()` helper returns the right preset so screens never branch themselves.

## Haptics

| Event | Feedback | Android |
|-------|----------|---------|
| Tab, segment, selector | selection | `performAndroidHapticsAsync` |
| Server-confirmed save | success | confirm |
| Rejected save or validation block | error | reject |
| Opening a destructive confirmation | light warning | — |
| Scrolling, typing, loading, navigation back | none | — |

Respect the system setting; failure to vibrate is silent. Confirm Expo Go support on a device before relying on it.

## Shared utilities

`theme/motion.ts` (tokens), `motion/useMotion.ts` (reduced-motion aware presets), `motion/haptics.ts`, `components/AnimatedPressable.tsx`, `components/SuccessMark.tsx`. No screen defines its own spring.

## Checks for each animated screen

Reduced motion on and off · request count unchanged · double and triple tap on submit sends once · hardware back during a transition · low-end Android frame times against the baseline in `UI_AUDIT.md` §8.
