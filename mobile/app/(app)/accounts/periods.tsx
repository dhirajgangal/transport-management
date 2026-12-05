import { useTranslation } from 'react-i18next';

import { RecordList } from '@/features/accounting/RecordList';
import { canReadAccounting } from '@/features/accounting/contract';
import { usePermissions } from '@/session/usePermissions';

export default function PeriodsRoute() {
  const { t } = useTranslation();
  const permissions = usePermissions();
  return <RecordList title={t('accounts.periods')} path="/accounting/periods" collection="periods" allowed={canReadAccounting(permissions)} />;
}
