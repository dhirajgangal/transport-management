import { useTranslation } from 'react-i18next';

import { RecordList } from '@/features/accounting/RecordList';
import { canReadAccounting } from '@/features/accounting/contract';
import { useSessionStore } from '@/stores/sessionStore';

export default function PeriodsRoute() {
  const { t } = useTranslation();
  const permissions = useSessionStore((state) => state.active?.permissions ?? []);
  return <RecordList title={t('accounts.periods')} path="/accounting/periods" collection="periods" allowed={canReadAccounting(permissions)} />;
}
