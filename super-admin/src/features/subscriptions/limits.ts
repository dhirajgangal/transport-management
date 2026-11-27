const SECRET_KEYS = /password|token|secret|cookie|session|authorization|payload|signature|credential/i

export type LimitKind = 'zero' | 'unknown' | 'unlimited' | 'within' | 'over'

export function limitKind(used: number | null | undefined, limit: number | null | undefined): LimitKind {
  if (used === null || used === undefined || Number.isNaN(used)) return 'unknown'
  if (limit === null || limit === undefined) return used === 0 ? 'zero' : 'unlimited'
  if (used > limit) return 'over'
  if (used === 0) return 'zero'
  return 'within'
}

export function limitLabel(limit: number | null | undefined, unlimited: string, unknown: string): string {
  if (limit === null || limit === undefined) return unlimited
  if (Number.isNaN(limit)) return unknown
  return String(limit)
}

export function usageWidth(used: number | null | undefined, limit: number | null | undefined): number | null {
  if (used === null || used === undefined || limit === null || limit === undefined || limit <= 0) return null
  return Math.min(100, Math.round((used / limit) * 100))
}

export function redactRecord(value: unknown): unknown {
  if (Array.isArray(value)) return value.map((item) => redactRecord(item))
  if (!value || typeof value !== 'object') return value
  const output: Record<string, unknown> = {}
  for (const [key, item] of Object.entries(value)) {
    output[key] = SECRET_KEYS.test(key) ? '[redacted]' : redactRecord(item)
  }
  return output
}

export function isSyntheticProvider(provider: string | null | undefined): boolean {
  return (provider ?? '').trim().toLowerCase() === 'test'
}
