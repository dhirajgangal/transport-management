import { mobileOk, pinDigits, pinPairProblem } from '@/features/auth/pin';

describe('6-digit PIN entry', () => {
  it('asks for six digits and the same digits twice', () => {
    expect(pinPairProblem('', '')).toBe('login.pinSix');
    expect(pinPairProblem('4826', '4826')).toBe('login.pinSix');
    expect(pinPairProblem('48261a', '48261a')).toBe('login.pinSix');
    expect(pinPairProblem('482615', '482616')).toBe('login.mismatch');
    expect(pinPairProblem('482615', '482615')).toBeNull();
  });

  it('keeps digits only and never more than six', () => {
    expect(pinDigits('48-26 15999')).toBe('482615');
    expect(pinDigits('abc')).toBe('');
  });

  it('accepts a mobile number however it is usually typed', () => {
    for (const mobile of ['9812345670', '+91 98123 45670', '09812345670']) expect(mobileOk(mobile)).toBe(true);
    for (const mobile of ['', '12345', 'owner@example.test']) expect(mobileOk(mobile)).toBe(false);
  });
});
