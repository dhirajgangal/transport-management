import { useTranslation } from 'react-i18next';

import { RecordList } from '@/features/accounting/RecordList';
import { hasPermission } from '@/features/accounting/contract';
import { useSessionStore } from '@/stores/sessionStore';

export default function AcquisitionsRoute() {
  const { t } = useTranslation();
  const permissions = useSessionStore((state) => state.active?.permissions ?? []);
  return (
    <RecordList
      title={t('accounts.acquisitions')}
      path="/accounting/vehicle-acquisitions"
      collection="vehicle_acquisitions"
      allowed={hasPermission(permissions, 'capital.read', 'capital.manage', 'accounting.read')}
      moneyKey="investment_basis_amount"
      subtitle={t('accounts.capitalizeBlocked')}
    />
  );
}
