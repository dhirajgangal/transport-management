import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useParams } from 'react-router'
import { issueTemporaryPin, revokeMemberSessions, setMemberLogin, showMember, type Confirmation, type Member } from '@/api/members'
import { Modal } from '@/components/overlays'
import { PageHeader } from '@/components/platform'
import { useCrumbName } from '@/components/shell/crumbName'
import { Alert, Button, Card, Checkbox, DescriptionList, DescriptionRow, EmptyState, ErrorState, Field, LoadingState, StatusBadge, TextField } from '@/components/ui'
import { useSession } from '@/features/auth/session'
import { SuperAdminOnly, useErrorText } from '@/features/users/shared'
import { formatKolkata } from '@/lib/datetime'

type Action = 'pin' | 'enable' | 'disable' | 'revoke'
type Done = { action: Action; pin: string | null; expiresAt?: string; sessions: number }

export function MemberAccessPage() {
  const { t } = useTranslation()
  return <SuperAdminOnly title={t('memberAccess.title')}><MemberAccess /></SuperAdminOnly>
}

function MemberAccess() {
  const { t, i18n } = useTranslation()
  const errorText = useErrorText()
  const params = useParams()
  const companyId = Number(params.companyId)
  const membershipId = Number(params.membershipId)
  const [action, setAction] = useState<Action | null>(null)
  const [done, setDone] = useState<Done | null>(null)
  const detail = useQuery({
    queryKey: ['company-member', companyId, membershipId],
    queryFn: async ({ signal }) => (await showMember(companyId, membershipId, signal)).data,
  })
  const member = detail.data?.member
  useCrumbName(member?.name ?? undefined)

  if (detail.isLoading) return <LoadingState label={t('common.loading')} />
  if (detail.isError || !member) return <ErrorState message={errorText(detail.error)} onRetry={() => void detail.refetch()} retryLabel={t('common.retry')} />

  const when = (value: string | null | undefined) => formatKolkata(value, i18n.language) ?? t('memberAccess.never')
  const active = member.membership_status === 'active'
  const history = detail.data?.history ?? []
  const resetting = member.pin_configured || Boolean(member.temporary_pin_expires_at)

  return (
    <div className="space-y-3">
      <PageHeader
        title={member.name ?? t('memberAccess.title')}
        badge={<StatusBadge tone={member.login_enabled && active ? 'ok' : 'bad'}>{t(!active ? 'memberAccess.inactive' : member.login_enabled ? 'memberAccess.enabled' : 'memberAccess.disabled')}</StatusBadge>}
        description={t('memberAccess.subtitle')}
        actions={<Button tone="ghost" asChild><Link to={`/companies/${companyId}`}>{t('common.back')}</Link></Button>}
      />
      {done ? (
        <Alert tone="ok" testId="member-done">
          {t(`memberAccess.done.${done.action}`, { count: done.sessions })}
        </Alert>
      ) : null}
      <div className="grid items-start gap-3 lg:grid-cols-2">
        <Card title={t('memberAccess.userCard')}>
          <DescriptionList>
            <DescriptionRow label={t('memberAccess.name')}>{member.name}</DescriptionRow>
            <DescriptionRow label={t('memberAccess.mobile')}>{member.mobile ?? t('common.unknown')}</DescriptionRow>
            <DescriptionRow label={t('memberAccess.email')}>{member.email ?? t('common.unknown')}</DescriptionRow>
            <DescriptionRow label={t('memberAccess.role')}>{t(`memberAccess.roles.${member.role}`, { defaultValue: member.role })}</DescriptionRow>
            <DescriptionRow label={t('memberAccess.account')}>{t(`status.${member.account_status}`, { defaultValue: member.account_status ?? '' })}</DescriptionRow>
            {(detail.data?.memberships ?? []).map((each) => (
              <DescriptionRow key={each.company_id} label={t('memberAccess.company')}>
                {[each.company_name, t(`memberAccess.roles.${each.role}`, { defaultValue: each.role }), t(each.status !== 'active' ? 'memberAccess.inactive' : each.login_enabled ? 'memberAccess.enabled' : 'memberAccess.disabled')].join(' · ')}
              </DescriptionRow>
            ))}
          </DescriptionList>
        </Card>
        <Card title={t('memberAccess.title')} note={t('memberAccess.never_shown')}>
          <DescriptionList>
            <DescriptionRow label={t('memberAccess.pinStatus')} testId="member-pin-status">{t(member.pin_configured ? 'memberAccess.pinSet' : 'memberAccess.pinNotSet')}</DescriptionRow>
            <DescriptionRow label={t('memberAccess.pinChangedAt')}>{when(member.pin_changed_at)}</DescriptionRow>
            <DescriptionRow label={t('memberAccess.login')}>{t(member.login_enabled ? 'memberAccess.enabled' : 'memberAccess.disabled')}</DescriptionRow>
            {member.temporary_pin_expires_at ? <DescriptionRow label={t('memberAccess.temporaryUntil')}>{when(member.temporary_pin_expires_at)}</DescriptionRow> : null}
          </DescriptionList>
          <div className="mt-3 flex flex-wrap gap-2">
            <Button type="button" data-testid="member-set-pin" disabled={!active || !member.login_enabled} onClick={() => { setDone(null); setAction('pin') }}>{t(resetting ? 'memberAccess.resetPin' : 'memberAccess.setPin')}</Button>
            {member.login_enabled
              ? <Button type="button" tone="dangerOutline" data-testid="member-disable" onClick={() => { setDone(null); setAction('disable') }}>{t('memberAccess.disableLogin')}</Button>
              : <Button type="button" tone="secondary" data-testid="member-enable" onClick={() => { setDone(null); setAction('enable') }}>{t('memberAccess.enableLogin')}</Button>}
            <Button type="button" tone="secondary" data-testid="member-revoke" onClick={() => { setDone(null); setAction('revoke') }}>{t('memberAccess.revoke')}</Button>
          </div>
          {!member.login_enabled ? <p className="mt-2 text-sm text-muted">{t('memberAccess.enableFirst')}</p> : null}
        </Card>
      </div>
      <Card title={t('memberAccess.history')} note={t('memberAccess.historyNote')}>
        {history.length === 0 ? <EmptyState compact title={t('memberAccess.historyEmpty')} /> : (
          <div className="overflow-x-auto">
            <table className="data-table" data-testid="member-history">
              <thead><tr>
                <th>{t('memberAccess.when')}</th><th>{t('memberAccess.what')}</th><th>{t('memberAccess.by')}</th><th>{t('memberAccess.reason')}</th><th>{t('memberAccess.signedOut')}</th>
              </tr></thead>
              <tbody>
                {history.map((row) => (
                  <tr key={row.id}>
                    <td>{when(row.created_at)}</td>
                    <td className="font-semibold">{t(`memberAccess.actions.${(row.action ?? '').replace(/\./g, '_')}`, { defaultValue: row.action ?? '' })}</td>
                    <td>{row.actor ?? t(row.via === 'cli' ? 'memberAccess.console' : 'common.unknown')}</td>
                    <td>{row.reason ?? '—'}</td>
                    <td className="tabular-nums">{row.sessions_revoked ?? '—'}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </Card>
      {action ? (
        <ActionDialog
          key={action}
          action={action}
          member={member}
          companyId={companyId}
          minutes={detail.data?.temporary_pin_minutes ?? 30}
          resetting={resetting}
          onClose={() => setAction(null)}
          onDone={(result) => { setAction(null); setDone(result) }}
        />
      ) : null}
      {done?.pin ? (
        <Modal
          testId="temporary-pin-result"
          title={t('memberAccess.pinOnceTitle')}
          description={t('memberAccess.pinOnceBody', { mobile: member.mobile, until: when(done.expiresAt) })}
          locked
          onClose={() => setDone({ ...done, pin: null })}
          footer={<Button type="button" onClick={() => setDone({ ...done, pin: null })}>{t('memberAccess.pinNoted')}</Button>}
        >
          <p className="text-center text-3xl font-semibold tracking-[0.35em] tabular-nums" data-testid="temporary-pin">{done.pin}</p>
        </Modal>
      ) : null}
    </div>
  )
}

/** Every change asks why, who the operator is (again) and for an explicit confirmation. */
function ActionDialog({ action, member, companyId, minutes, resetting, onClose, onDone }: {
  action: Action
  member: Member
  companyId: number
  minutes: number
  resetting: boolean
  onClose: () => void
  onDone: (result: Done) => void
}) {
  const { t } = useTranslation()
  const errorText = useErrorText()
  const client = useQueryClient()
  const session = useSession()
  const withCode = Boolean(session.data?.user?.mfa_enabled)
  const [reason, setReason] = useState('')
  const [mobile, setMobile] = useState('')
  const [generate, setGenerate] = useState(true)
  const [pin, setPin] = useState('')
  const [again, setAgain] = useState('')
  const [password, setPassword] = useState('')
  const [code, setCode] = useState('')
  const [confirmed, setConfirmed] = useState(false)
  const busy = useRef(false)
  const membershipId = member.membership_id as number

  const run = useMutation({
    gcTime: 0,
    mutationFn: async (): Promise<Done> => {
      const proof: Confirmation = { reason: reason.trim(), password, confirm: true, ...(withCode ? { code: code.trim() } : {}) }
      if (action === 'pin') {
        const { data } = await issueTemporaryPin(companyId, membershipId, { ...proof, mobile: mobile.trim(), generate, ...(generate ? {} : { pin, pin_confirmation: again }) })
        return { action, pin: data.pin, expiresAt: data.expires_at, sessions: data.sessions_revoked }
      }
      const { data } = action === 'revoke'
        ? await revokeMemberSessions(companyId, membershipId, proof)
        : await setMemberLogin(companyId, membershipId, { ...proof, enabled: action === 'enable' })
      return { action, pin: null, sessions: data.sessions_revoked }
    },
    onSuccess: async (result) => {
      await client.invalidateQueries({ queryKey: ['company-member', companyId, membershipId] })
      await client.invalidateQueries({ queryKey: ['company-members', companyId] })
      onDone(result)
    },
    onSettled: () => { busy.current = false },
  })

  const typedPinOk = generate || (/^\d{6}$/.test(pin) && pin === again)
  const ready = reason.trim().length >= 5 && password !== '' && confirmed && (!withCode || code.trim().length >= 6)
    && (action !== 'pin' || (mobile.trim().length >= 10 && typedPinOk))
  const title = t(action === 'pin' ? (resetting ? 'memberAccess.resetPin' : 'memberAccess.setPin') : action === 'enable' ? 'memberAccess.enableLogin' : action === 'disable' ? 'memberAccess.disableLogin' : 'memberAccess.revoke')
  const digits = (value: string) => value.replace(/\D/g, '').slice(0, 6)

  return (
    <Modal
      testId="member-action"
      title={`${title} — ${member.name}`}
      description={t(`memberAccess.explain.${action}`, { minutes })}
      locked={run.isPending}
      onClose={onClose}
      onSubmit={(event) => {
        event.preventDefault()
        if (!ready || busy.current) return
        busy.current = true
        run.mutate()
      }}
      footer={(
        <>
          <Button type="button" tone="secondary" disabled={run.isPending} onClick={onClose}>{t('common.cancel')}</Button>
          <Button type="submit" tone={action === 'disable' || action === 'revoke' ? 'danger' : 'primary'} loading={run.isPending} disabled={!ready}>{title}</Button>
        </>
      )}
    >
      <div className="space-y-3">
        {action === 'pin' ? (
          <>
            <Field label={t('memberAccess.confirmMobile')} required help={t('memberAccess.confirmMobileHelp', { mobile: member.mobile ?? t('common.unknown') })}>
              <TextField inputMode="tel" autoComplete="off" value={mobile} onChange={(event) => setMobile(event.target.value)} />
            </Field>
            <Checkbox label={t('memberAccess.generate')} hint={t('memberAccess.generateHelp')} checked={generate} onChange={(event) => { setGenerate(event.target.checked); setPin(''); setAgain('') }} />
            {generate ? null : (
              <div className="grid gap-3 sm:grid-cols-2">
                <Field label={t('memberAccess.temporaryPin')} required>
                  <TextField type="password" inputMode="numeric" autoComplete="new-password" value={pin} onChange={(event) => setPin(digits(event.target.value))} />
                </Field>
                <Field label={t('memberAccess.temporaryPinAgain')} required error={again.length === 6 && again !== pin ? t('memberAccess.mismatch') : undefined}>
                  <TextField type="password" inputMode="numeric" autoComplete="new-password" value={again} onChange={(event) => setAgain(digits(event.target.value))} />
                </Field>
              </div>
            )}
          </>
        ) : null}
        <Field label={t('memberAccess.reason')} required help={t('memberAccess.reasonHelp')}>
          <TextField maxLength={500} value={reason} onChange={(event) => setReason(event.target.value)} />
        </Field>
        <Field label={t('security.yourPassword')} required>
          <TextField type="password" autoComplete="current-password" value={password} onChange={(event) => setPassword(event.target.value)} />
        </Field>
        {withCode ? (
          <Field label={t('memberAccess.authenticator')} required>
            <TextField inputMode="numeric" autoComplete="one-time-code" value={code} onChange={(event) => setCode(event.target.value)} />
          </Field>
        ) : null}
        <Checkbox label={t('memberAccess.confirmBox', { name: member.name })} checked={confirmed} onChange={(event) => setConfirmed(event.target.checked)} />
        {run.isError ? <Alert tone="bad">{errorText(run.error)}</Alert> : null}
      </div>
    </Modal>
  )
}
