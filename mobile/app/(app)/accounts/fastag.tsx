import { useTranslation } from 'react-i18next';

import { RecordList } from '@/features/accounting/RecordList';
import { hasPermission, liveProviderEnabled } from '@/features/accounting/contract';
import { useSessionStore } from '@/stores/sessionStore';

export default function FastagRoute() {
  const { t } = useTranslation();
  const permissions = useSessionStore((state) => state.active?.permissions ?? []);
  return (
    <RecordList
      title={t('accounts.fastag')}
      path="/accounting/fastag-accounts"
      collection="fastag_accounts"
      allowed={hasPermission(permissions, 'fastag.read', 'fastag.manage')}
      subtitle={liveProviderEnabled() ? '' : t('accounts.liveFastagOff')}
      detailHref={(id) => `/(app)/accounts/statement/fastag/${id}`}
      createHref={permissions.includes('fastag.manage') ? '/(app)/accounts/entry?kind=fastag' : undefined}
    />
  );
}
