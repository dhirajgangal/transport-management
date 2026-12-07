const zones = { en: 'en-IN', hi: 'hi-IN', gu: 'gu-IN' } as const

/** Format an API timestamp in Asia/Kolkata. Returns null when the value is missing or invalid. */
export function formatKolkata(value: string | null | undefined, locale: string): string | null {
  if (!value) return null
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return null
  const tag = locale === 'hi' || locale === 'gu' ? zones[locale] : zones.en
  return new Intl.DateTimeFormat(tag, {
    dateStyle: 'medium',
    timeStyle: 'short',
    timeZone: 'Asia/Kolkata',
  }).format(date)
}

/**
 * Format a calendar date (`YYYY-MM-DD`) without a time. The date is already a business date, so it is
 * formatted in UTC to avoid shifting it. Returns null for anything that is not a real calendar date.
 */
export function formatBusinessDate(value: string | null | undefined, locale: string): string | null {
  const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value ?? '')
  if (!match) return null
  const date = new Date(Date.UTC(Number(match[1]), Number(match[2]) - 1, Number(match[3])))
  if (date.getUTCMonth() !== Number(match[2]) - 1 || date.getUTCDate() !== Number(match[3])) return null
  const tag = locale === 'hi' || locale === 'gu' ? zones[locale] : zones.en
  return new Intl.DateTimeFormat(tag, { dateStyle: 'medium', timeZone: 'UTC' }).format(date)
}

/** The calendar day in Asia/Kolkata as YYYY-MM-DD, the form a date input uses. */
export function businessDay(value: Date): string {
  if (Number.isNaN(value.getTime())) return ''
  return new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Kolkata', year: 'numeric', month: '2-digit', day: '2-digit' }).format(value)
}
