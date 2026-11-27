import { useTranslation } from 'react-i18next';

import { RecordList } from '@/features/accounting/RecordList';
import { canReadAccounting } from '@/features/accounting/contract';
import { useSessionStore } from '@/stores/sessionStore';

export default function JournalsRoute() {
  const { t } = useTranslation();
  const permissions = useSessionStore((state) => state.active?.permissions ?? []);
  return (
    <RecordList
      title={t('accounts.journals')}
      path="/accounting/journal-entries?per_page=50"
      collection="journal_entries"
      allowed={canReadAccounting(permissions)}
      subtitle={t('accounts.confirmBody')}
    />
  );
}
