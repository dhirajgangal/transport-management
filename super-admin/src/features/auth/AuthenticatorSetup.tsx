import { useMemo, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Button, TextField } from '@/components/ui'
import { encodeQr } from '@/lib/qr'

/** QR code drawn in the browser, with the same key for manual entry. The secret goes nowhere else. */
export function AuthenticatorSetup({ secret, uri }: { secret: string; uri: string }) {
  const { t } = useTranslation()
  const [copied, setCopied] = useState<'done' | 'failed' | null>(null)
  const { size, path } = useMemo(() => {
    const modules = encodeQr(uri)
    // Four light modules of quiet zone on every side.
    return {
      size: modules.length + 8,
      path: modules.flatMap((row, y) => row.map((dark, x) => (dark ? `M${x + 4} ${y + 4}h1v1h-1z` : ''))).join(''),
    }
  }, [uri])
  const copy = async () => {
    try {
      await navigator.clipboard.writeText(secret)
      setCopied('done')
    } catch {
      setCopied('failed')
    }
  }

  return (
    <div className="mt-4">
      <p className="text-sm">{t('security.scan')}</p>
      <svg role="img" aria-label={t('security.qrLabel')} data-testid="authenticator-qr" viewBox={`0 0 ${size} ${size}`} shapeRendering="crispEdges" className="mt-2 h-48 w-48 rounded-[8px] bg-white">
        <rect width={size} height={size} fill="#fff" />
        <path d={path} fill="#000" />
      </svg>
      <p className="mt-3 text-sm">{t('security.manual')}</p>
      <p data-testid="manual-key" className="mt-1 font-mono text-sm break-all">{secret.match(/.{1,4}/g)?.join(' ')}</p>
      <div className="mt-2 flex items-center gap-3">
        <Button type="button" tone="ghost" className="border border-[var(--line)]" onClick={() => void copy()}>{t('security.copyKey')}</Button>
        <span role="status" className="text-sm text-[var(--muted)]">{copied === 'done' ? t('security.copied') : copied === 'failed' ? t('security.copyFailed') : ''}</span>
      </div>
    </div>
  )
}

/** Accepts exactly six digits; spaces from a paste are dropped. */
export function TotpField({ label, value, onChange }: { label: string; value: string; onChange: (value: string) => void }) {
  return (
    <label className="mt-4 block text-sm font-medium">
      {label}
      <TextField className="mt-2 py-3 tracking-[0.4em]" inputMode="numeric" autoComplete="one-time-code" pattern="[0-9]{6}" placeholder="000000" value={value} onChange={(event) => onChange(event.target.value.replace(/\D/g, '').slice(0, 6))} />
    </label>
  )
}
