import { useState } from 'react';
import { View } from 'react-native';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';

import type { ClassifiedError } from '@/api/errors';
import { api } from '@/api/runtime';
import { saasApi, type TicketDetail } from '@/api/saas';
import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppInput } from '@/components/AppInput';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { EmptyState } from '@/components/EmptyState';
import { ErrorState } from '@/components/ErrorState';
import { ListGroup, ListItem } from '@/components/ListItem';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { SectionHeader } from '@/components/SectionHeader';
import { SelectInput } from '@/components/SelectInput';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { StatusBadge } from '@/components/StatusBadge';
import { showSuccess } from '@/components/Toast';
import { useSendOnce } from '@/features/shared/useSendOnce';
import { statusTone, valueLabel } from '@/features/shared/labels';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { tenantKey } from '@/session/identityBoundary';
import { useOperationRequest } from '@/session/useOperationRequest';
import { useTenantScope } from '@/session/useTenantScope';
import { useTheme } from '@/theme/ThemeProvider';
import { space } from '@/theme/tokens';
import { formatBusinessDate } from '@/utils/money';

/** Sends one support message; a retry of the same words reuses its key, so it is stored once. */
function useSupportSend() {
  const client = useQueryClient();
  const once = useSendOnce();
  const [submit, reset] = useOperationRequest();
  const [busy, setBusy] = useState(false);
  const [problem, setProblem] = useState<string | null>(null);
  const send = (path: string, body: Record<string, unknown>, done: () => void) =>
    once((release) => {
      setBusy(true);
      setProblem(null);
      void submit({ path, method: 'POST', body })
        .then(async () => {
          reset();
          done();
          await client.invalidateQueries();
        })
        .catch((error: ClassifiedError) => setProblem(error.message))
        .finally(() => {
          setBusy(false);
          release();
        });
    });
  return { send, busy, problem };
}

export function TicketListScreen({ subject: initial = '' }: { subject?: string }) {
  const { t } = useTranslation();
  const { colors } = useTheme();
  const router = useRouter();
  const locale = usePreferenceStore((state) => state.locale);
  const { userId, companyId, role, authenticated } = useTenantScope();
  const allowed = authenticated && role !== 'driver';
  const tickets = useQuery({ queryKey: tenantKey({ userId, companyId }, 'support-tickets'), enabled: allowed, queryFn: () => saasApi.tickets(api) });
  const [open, setOpen] = useState(initial !== '');
  const [subject, setSubject] = useState(initial.slice(0, 160));
  const [body, setBody] = useState('');
  const [priority, setPriority] = useState('normal');
  const [missing, setMissing] = useState(false);
  const { send, busy, problem } = useSupportSend();

  const raise = () => {
    const incomplete = subject.trim() === '' || body.trim() === '';
    setMissing(incomplete);
    if (incomplete) return;
    send('/support/tickets', { subject: subject.trim(), body: body.trim(), priority }, () => {
      showSuccess(t('saas.ticketSent'));
      setOpen(false);
      setSubject('');
      setBody('');
    });
  };

  return (
    <AppScreen art="support" scroll header={{ title: t('saas.support'), subtitle: t('saas.supportSubtitle'), icon: 'support' }}>
      {!allowed ? <PermissionDeniedState /> : null}
      {allowed && !open ? <AppButton label={t('saas.newTicket')} onPress={() => setOpen(true)} /> : null}
      {allowed && open ? (
        <AppCard style={{ gap: space.md }}>
          <AppInput required label={t('saas.subject')} value={subject} onChangeText={setSubject} maxLength={160} error={missing && !subject.trim() ? t('validation.required') : undefined} />
          <AppInput required label={t('saas.message')} value={body} onChangeText={setBody} maxLength={2000} multiline error={missing && !body.trim() ? t('validation.required') : undefined} />
          <SelectInput label={t('saas.priority')} value={priority} onChange={setPriority} clearable={false} options={['low', 'normal', 'high'].map((id) => ({ id, label: valueLabel(t, id) }))} />
          {problem ? <AppText style={{ color: colors.error }}>{problem}</AppText> : null}
          <AppButton label={t('saas.send')} loading={busy} onPress={raise} />
          <AppButton label={t('common.cancel')} variant="secondary" onPress={() => setOpen(false)} />
        </AppCard>
      ) : null}
      {allowed ? <SectionHeader title={t('saas.history')} /> : null}
      {allowed && tickets.isLoading ? <SkeletonLoader rows={3} /> : null}
      {allowed && tickets.isError ? <ErrorState onRetry={() => void tickets.refetch()} /> : null}
      {!tickets.isError && tickets.data?.length === 0 ? <EmptyState icon="support" title={t('saas.noTicketsTitle')} body={t('saas.noTicketsBody')} /> : null}
      {tickets.data?.length ? (
        <ListGroup>
          {tickets.data.map((ticket) => (
            <ListItem
              key={ticket.id}
              icon="support"
              title={ticket.subject}
              subtitle={`${ticket.number} · ${formatBusinessDate(ticket.updated_at, locale)}`}
              right={<StatusBadge label={valueLabel(t, ticket.status)} tone={statusTone(ticket.status)} />}
              onPress={() => router.push(`/(app)/support/${ticket.id}`)}
            />
          ))}
        </ListGroup>
      ) : null}
    </AppScreen>
  );
}

export function TicketScreen({ id }: { id: string }) {
  const { t } = useTranslation();
  const { userId, companyId, role, authenticated } = useTenantScope();
  const allowed = authenticated && role !== 'driver';
  const ticket = useQuery({ queryKey: tenantKey({ userId, companyId }, 'support-ticket', id), enabled: allowed, queryFn: () => saasApi.ticket(api, id) });

  return (
    <AppScreen scroll header={{ title: ticket.data?.number ?? t('saas.support'), subtitle: ticket.data?.subject, icon: 'support' }}>
      {!allowed ? <PermissionDeniedState /> : null}
      {allowed && ticket.isLoading ? <SkeletonLoader variant="detail" rows={2} /> : null}
      {allowed && ticket.isError ? <ErrorState onRetry={() => void ticket.refetch()} /> : null}
      {ticket.data ? <Thread ticket={ticket.data} /> : null}
    </AppScreen>
  );
}

function Thread({ ticket }: { ticket: TicketDetail }) {
  const { t } = useTranslation();
  const { colors } = useTheme();
  const locale = usePreferenceStore((state) => state.locale);
  const [body, setBody] = useState('');
  const { send, busy, problem } = useSupportSend();
  return (
    <View style={{ gap: space.md }}>
      <StatusBadge label={valueLabel(t, ticket.status)} tone={statusTone(ticket.status)} />
      {ticket.messages.map((message) => (
        <AppCard key={message.id} style={{ gap: space.xs, backgroundColor: message.author_side === 'platform' ? colors.soft : colors.card }}>
          <AppText variant="caption" muted>
            {message.author_side === 'platform' ? t('saas.supportTeam') : (message.author_name ?? '')} · {formatBusinessDate(message.created_at, locale)}
          </AppText>
          <AppText>{message.body}</AppText>
        </AppCard>
      ))}
      {ticket.resolution ? <AppText muted>{t('saas.resolution')}: {ticket.resolution}</AppText> : null}
      <AppCard style={{ gap: space.md }}>
        <AppInput label={t('saas.reply')} helper={ticket.status === 'resolved' ? t('saas.replyReopens') : undefined} value={body} onChangeText={setBody} maxLength={2000} multiline />
        {problem ? <AppText style={{ color: colors.error }}>{problem}</AppText> : null}
        <AppButton label={t('saas.send')} loading={busy} disabled={body.trim() === ''} onPress={() => send(`/support/tickets/${ticket.id}/replies`, { body: body.trim() }, () => { setBody(''); showSuccess(t('saas.replySent')); })} />
      </AppCard>
    </View>
  );
}
