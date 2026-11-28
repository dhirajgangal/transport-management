/** A short "Browser · System" label from a user agent, or null when neither is recognised. */
export function deviceName(userAgent: string | null): string | null {
  if (!userAgent) return null
  const match = (table: [RegExp, string][]) => table.find(([pattern]) => pattern.test(userAgent))?.[1]
  // Order matters: Edge and Chrome both mention Safari; Android and iOS mention Linux and Mac OS X.
  const browser = match([[/Edg(e|A|iOS)?\//, 'Edge'], [/Firefox\/|FxiOS\//, 'Firefox'], [/Chrome\/|CriOS\//, 'Chrome'], [/Safari\//, 'Safari']])
  const system = match([[/Windows/, 'Windows'], [/Android/, 'Android'], [/iPhone|iPad/, 'iOS'], [/Mac OS X|Macintosh/, 'macOS'], [/Linux/, 'Linux']])
  const parts = [browser, system].filter(Boolean)
  return parts.length ? parts.join(' · ') : null
}
