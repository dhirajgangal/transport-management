import { useTranslation } from 'react-i18next';

import { RecordList } from '@/features/accounting/RecordList';
import { canReadAccounting } from '@/features/accounting/contract';
import { usePermissions } from '@/session/usePermissions';

export default function JournalsRoute() {
  const { t } = useTranslation();
  const permissions = usePermissions();
  return (
    <RecordList
      title={t('accounts.journals')}
      path="/accounting/journal-entries?per_page=50"
      collection="journal_entries"
      allowed={canReadAccounting(permissions)}
    />
  );
}
