import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useQueryClient } from '@tanstack/react-query';

import { importFastagStatement, statementImportScope } from '@/features/accounting/guardedActions';
import { useMutationGuard } from '@/session/useMutationGuard';
import { AppButton } from '@/components/AppButton';
import { AppText } from '@/components/AppText';
import { RecordList } from '@/features/accounting/RecordList';
import { hasPermission, liveProviderEnabled } from '@/features/accounting/contract';
import { mutationRefusedOffline } from '@/features/operations/contract';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { useSessionStore } from '@/stores/sessionStore';
import { useTheme } from '@/theme/ThemeProvider';

export default function FastagImportsRoute() {
  const { t } = useTranslation();
  const { colors } = useTheme();
  const client = useQueryClient();
  const { userId, companyId } = useTenantScope();
  const online = useConnectivityStore((state) => state.online);
  const permissions = useSessionStore((state) => state.active?.permissions ?? []);
  const [notice, setNotice] = useState('');
  const guard = useMutationGuard(statementImportScope, t('error.body'));
  return (
    <RecordList
        title={t('accounts.imports')}
        path="/accounting/fastag/statement-imports"
        collection="statement_imports"
        allowed={hasPermission(permissions, 'fastag.import')}
        subtitle={liveProviderEnabled() ? '' : t('accounts.importNote')}
      footer={permissions.includes('fastag.import') ? (
        <>
          {guard.error || notice ? <AppText style={{ color: colors.error }}>{guard.error ?? notice}</AppText> : null}
          <AppButton label={t(guard.submitting ? 'common.loading' : 'accounts.uploadStatement')} disabled={guard.submitting} accessibilityState={{ busy: guard.submitting }} onPress={() => { void upload(); }} />
        </>
      ) : undefined}
    />
  );

  async function upload(): Promise<void> {
    if (mutationRefusedOffline(online)) {
      setNotice(t('ops.offline'));
      return;
    }
    if (!permissions.includes('fastag.import')) return;
    await guard.submit((assertCurrent) => {
      setNotice('');
      return importFastagStatement(assertCurrent);
    }, (uploaded) => {
      if (uploaded) void client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'accounting-list') });
    });
  }
}
