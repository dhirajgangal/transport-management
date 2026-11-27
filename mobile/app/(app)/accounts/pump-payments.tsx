import { useTranslation } from 'react-i18next';

import { RecordList } from '@/features/accounting/RecordList';
import { canManagePumpLedger, canReadAccounting } from '@/features/accounting/contract';
import { useSessionStore } from '@/stores/sessionStore';

export default function PumpPaymentsRoute() {
  const { t } = useTranslation();
  const permissions = useSessionStore((state) => state.active?.permissions ?? []);
  return (
    <RecordList
      title={t('accounts.pumpPayments')}
      path="/accounting/pump-payments"
      collection="pump_payments"
      allowed={canReadAccounting(permissions)}
      moneyKey="amount"
      createHref={canManagePumpLedger(permissions) ? '/(app)/accounts/entry?kind=payment' : undefined}
    />
  );
}
