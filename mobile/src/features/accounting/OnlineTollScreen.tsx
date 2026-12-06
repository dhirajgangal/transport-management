import { useState } from 'react';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useQuery, useQueryClient } from '@tanstack/react-query';

import { AppButton } from '@/components/AppButton';
import { AppScreen } from '@/components/AppScreen';
import { InfoNote } from '@/components/InfoNote';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { loadDropdowns } from '@/features/masters/masterApi';
import { ActionSheet, type SheetAction } from '@/features/shared/ActionSheet';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';

/** Records a toll already paid online. It does not start a payment (the bank mechanism is pending, B-20). */
export function OnlineTollScreen() {
  const { t } = useTranslation();
  const router = useRouter();
  const client = useQueryClient();
  const { userId, companyId, permissions, authenticated } = useTenantScope();
  const allowed = authenticated && ['online_toll.manage', 'fastag.manage', 'accounting.manage'].some((p) => permissions.includes(p));
  const options = useQuery({ queryKey: tenantKey({ userId, companyId }, 'masters-dropdowns'), enabled: allowed, queryFn: ({ signal }) => loadDropdowns(signal), retry: false });
  const [action, setAction] = useState<SheetAction | null>(null);
  const header = { title: t('toll.title'), subtitle: t('toll.subtitle'), icon: 'toll' as const, fallback: '/(app)/accounts' as const };
  if (!allowed) return <AppScreen header={header}><PermissionDeniedState onBack={() => router.back()} /></AppScreen>;
  const vehicles = (options.data?.vehicles ?? []).map((row) => ({ id: String(row.id), label: row.label }));
  const open = () => {
    setAction({
      title: t('toll.record'),
      path: '/accounting/online-toll-payments',
      note: t('toll.note'),
      fields: [
        { key: 'vehicle_id', label: t('ops.vehicle'), type: 'choice', options: vehicles },
        { key: 'payment_mode', label: t('toll.mode'), type: 'choice', initial: 'direct_online', options: [{ id: 'direct_online', label: t('toll.direct') }, { id: 'liability_settlement', label: t('toll.liability') }] },
        { key: 'payment_date', label: t('rep.col.date'), type: 'date', initial: new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Kolkata' }).format(new Date()) },
        { key: 'amount', label: t('ops.amount'), type: 'amount' },
        { key: 'payment_account_id', label: t('toll.account'), type: 'account' },
        { key: 'external_reference', label: t('toll.reference'), type: 'text', optional: true },
        { key: 'notes', label: t('ops.notes'), type: 'text', optional: true },
      ],
    });
  };
  return (
    <AppScreen art="fastag" scroll header={header} footer={<AppButton label={t('toll.record')} disabled={vehicles.length === 0} onPress={open} />}>
      <InfoNote text={t('toll.note')} />
      <ActionSheet
        action={action}
        onClose={() => setAction(null)}
        onDone={async () => {
          for (const name of ['payment-accounts', 'accounting-list', 'statement']) {
            await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, name) });
          }
        }}
      />
    </AppScreen>
  );
}
