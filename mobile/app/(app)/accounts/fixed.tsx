import { useTranslation } from 'react-i18next';

import { RecordList } from '@/features/accounting/RecordList';
import { fixedExpensePostingOffered } from '@/features/accounting/contract';
import { useSessionStore } from '@/stores/sessionStore';

export default function FixedExpensesRoute() {
  const { t } = useTranslation();
  const permissions = useSessionStore((state) => state.active?.permissions ?? []);
  return (
    <RecordList
      title={t('accounts.fixedExpenses')}
      path="/accounting/vehicle-fixed-expenses?status=draft"
      collection="vehicle_fixed_expenses"
      allowed={permissions.includes('expenses.post')}
      moneyKey="amount"
      subtitle={fixedExpensePostingOffered() ? '' : t('accounts.fixedNotPosted')}
      createHref={permissions.includes('expenses.enter') || permissions.includes('accounting.manage') ? '/(app)/accounts/entry?kind=fixed' : undefined}
    />
  );
}
