/** Every new PIN has six digits. */
export const PIN_LENGTH = 6;

export const pinDigits = (text: string): string => text.replace(/\D/g, '').slice(0, PIN_LENGTH);

export const pinProblem = (pin: string): 'login.pinSix' | null => (/^\d{6}$/.test(pin) ? null : 'login.pinSix');

/** A PIN typed twice: the second time must match. Nothing is checked against a stored PIN, which is never readable. */
export function pinPairProblem(pin: string, confirm: string): 'login.pinSix' | 'login.mismatch' | null {
  return pinProblem(pin) ?? (pin === confirm ? null : 'login.mismatch');
}

/** An Indian mobile number as it is usually typed: 10 digits, with or without +91 or 0. */
export function mobileOk(mobile: string): boolean {
  let digits = mobile.replace(/\D/g, '');
  if (digits.length === 12 && digits.startsWith('91')) digits = digits.slice(2);
  if (digits.length === 11 && digits.startsWith('0')) digits = digits.slice(1);
  return digits.length === 10;
}
