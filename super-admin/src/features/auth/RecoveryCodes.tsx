import { useTranslation } from 'react-i18next'
import { Button } from '@/components/ui'

/** The only place recovery codes appear. They are held in component state and cannot be fetched again. */
export function RecoveryCodes({ codes, onDone }: { codes: string[]; onDone: () => void }) {
  const { t } = useTranslation()
  return (
    <div data-testid="recovery-codes">
      <h2 className="mt-4 text-lg font-semibold">{t('security.codesTitle')}</h2>
      <p className="mt-1 text-sm text-[var(--muted)]">{t('security.codesHelp')}</p>
      <ul className="mt-4 grid grid-cols-1 gap-2 rounded-[12px] border border-[var(--line)] bg-[var(--surface)] p-4 font-mono text-sm sm:grid-cols-2">
        {codes.map((code) => <li key={code}>{code}</li>)}
      </ul>
      <Button type="button" className="mt-4" onClick={onDone}>{t('security.codesSaved')}</Button>
    </div>
  )
}
