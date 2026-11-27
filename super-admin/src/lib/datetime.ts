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
