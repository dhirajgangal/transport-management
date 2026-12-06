/** Motion tokens. See docs/mobile-audit/ANIMATION_GUIDELINES.md. */
export const duration = { fast: 120, base: 200, slow: 300 } as const;

export const spring = {
  press: { damping: 18, stiffness: 320, mass: 0.6 },
  indicator: { damping: 20, stiffness: 260 },
  sheet: { damping: 24, stiffness: 240 },
  /** A mark that has just appeared: one small overshoot. */
  pop: { damping: 12, stiffness: 260 },
} as const;

export const pressScale = { button: 0.97, card: 0.985 } as const;

export const pressedOpacity = 0.92;

export const staggerMs = 30;

export const toastMs = 3200;
