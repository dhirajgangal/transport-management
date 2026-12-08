const DIGITS = '૦૧૨૩૪૫૬૭૮૯०१२३४५६७८९';

/**
 * Reads a number the way people type it: "23,100", "1,23,456.50", "₹ 23100" or in Gujarati or Hindi
 * digits. The same rule as the server's. Anything unclear is returned unchanged, to be refused.
 */
export function typedNumber(typed: string): string {
  let value = typed.replace(/[૦-૯०-९]/g, (digit) => String(DIGITS.indexOf(digit) % 10)).replace(/[\s₹]+/g, '');
  if (/^(\d{1,2}(,\d{2})*,\d{3}|\d{1,3}(,\d{3})+)(\.\d*)?$/.test(value)) value = value.replace(/,/g, '');
  value = value.replace(/\.+$/, '');
  return /^-?\d+(\.\d+)?$/.test(value) ? value : typed;
}

/** Whether a typed amount is one the server accepts (up to two decimals). */
export const isAmount = (typed: string): boolean => /^-?\d{1,12}(\.\d{1,2})?$/.test(typedNumber(typed.trim()));
