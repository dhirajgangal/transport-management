import { RecordList } from '@/features/accounting/RecordList';
import { canReadAccounting } from '@/features/accounting/contract';
import { useSessionStore } from '@/stores/sessionStore';
import { useTranslation } from 'react-i18next';

export default function ChartRoute() {
  const { t } = useTranslation();
  const permissions = useSessionStore((state) => state.active?.permissions ?? []);
  return <RecordList title={t('accounts.chart')} path="/accounting/accounts?per_page=100" collection="accounts" allowed={canReadAccounting(permissions)} />;
}
