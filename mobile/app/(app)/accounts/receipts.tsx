import { useTranslation } from 'react-i18next';

import { RecordList } from '@/features/accounting/RecordList';
import { canManagePartyLedger, canReadAccounting } from '@/features/accounting/contract';
import { useSessionStore } from '@/stores/sessionStore';

export default function ReceiptsRoute() {
  const { t } = useTranslation();
  const permissions = useSessionStore((state) => state.active?.permissions ?? []);
  return (
    <RecordList
      title={t('accounts.receipts')}
      path="/accounting/party-receipts"
      collection="party_receipts"
      allowed={canReadAccounting(permissions)}
      moneyKey="amount"
      createHref={canManagePartyLedger(permissions) ? '/(app)/accounts/entry?kind=receipt' : undefined}
    />
  );
}
