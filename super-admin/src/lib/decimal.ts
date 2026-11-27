/** Display a decimal string exactly. Never coerce null or "" to 0. */
export function decimalText(value: string | null | undefined): { known: boolean; text: string } {
  if (value === null || value === undefined || value.trim() === '') {
    return { known: false, text: '' }
  }
  return { known: true, text: value }
}
