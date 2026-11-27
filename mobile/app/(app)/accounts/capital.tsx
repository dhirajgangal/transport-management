import { useTranslation } from 'react-i18next';

import { RecordList } from '@/features/accounting/RecordList';
import { distributionPostingOffered, hasPermission } from '@/features/accounting/contract';
import { useSessionStore } from '@/stores/sessionStore';

export default function CapitalRoute() {
  const { t } = useTranslation();
  const permissions = useSessionStore((state) => state.active?.permissions ?? []);
  return (
    <RecordList
      title={t('accounts.capital')}
      path="/accounting/partner-capital-accounts"
      collection="partner_capital_accounts"
      allowed={hasPermission(permissions, 'capital.read', 'capital.manage')}
      moneyKey="opening_balance"
      subtitle={distributionPostingOffered() ? '' : t('accounts.distributionBlocked')}
      detailHref={(id) => `/(app)/accounts/statement/capital/${id}`}
      createHref={permissions.includes('capital.manage') ? '/(app)/accounts/entry?kind=capital' : undefined}
    />
  );
}
