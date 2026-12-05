import { useTranslation } from 'react-i18next';

import { RecordList } from '@/features/accounting/RecordList';
import { hasPermission } from '@/features/accounting/contract';
import { usePermissions } from '@/session/usePermissions';

export default function CashCreditRoute() {
  const { t } = useTranslation();
  const permissions = usePermissions();
  return (
    <RecordList
      title={t('accounts.cashCredit')}
      path="/accounting/cash-credit-facilities"
      collection="cash_credit_facilities"
      allowed={hasPermission(permissions, 'cash_credit.read', 'cash_credit.manage')}
      detailHref={(id) => `/(app)/accounts/cash-credit/${id}`}
      moneyKey="outstanding_utilized"
      subtitle={t('accounts.interestBlocked')}
      createHref={permissions.includes('cash_credit.manage') ? '/(app)/accounts/entry?kind=cash-credit' : undefined}
    />
  );
}
