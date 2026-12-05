import { useTranslation } from 'react-i18next';

import { RecordList } from '@/features/accounting/RecordList';
import { hasPermission } from '@/features/accounting/contract';
import { usePermissions } from '@/session/usePermissions';

export default function LoansRoute() {
  const { t } = useTranslation();
  const permissions = usePermissions();
  return (
    <RecordList
      title={t('accounts.loans')}
      path="/accounting/vehicle-loans"
      collection="vehicle_loans"
      allowed={hasPermission(permissions, 'loans.read', 'loans.manage')}
      detailHref={(id) => `/(app)/accounts/loans/${id}`}
      moneyKey="outstanding_principal"
      subtitle={t('accounts.loanNote')}
      createHref={permissions.includes('loans.manage') ? '/(app)/accounts/entry?kind=loan' : undefined}
    />
  );
}
