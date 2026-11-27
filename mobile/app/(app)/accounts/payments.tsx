import { useTranslation } from 'react-i18next';

import { RecordList } from '@/features/accounting/RecordList';
import { canReadAccounting } from '@/features/accounting/contract';
import { useSessionStore } from '@/stores/sessionStore';

export default function PaymentAccountsRoute() {
  const { t } = useTranslation();
  const permissions = useSessionStore((state) => state.active?.permissions ?? []);
  return (
    <RecordList
      title={t('accounts.paymentAccounts')}
      path="/accounting/payment-accounts"
      collection="payment_accounts"
      allowed={canReadAccounting(permissions)}
      detailHref={(id) => `/(app)/accounts/statement/payment/${id}`}
    />
  );
}
