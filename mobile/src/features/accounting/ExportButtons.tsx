import { View } from 'react-native';
import { useTranslation } from 'react-i18next';
import { useMutation } from '@tanstack/react-query';

import { InfoNote } from '@/components/InfoNote';
import { useFeatures } from '@/features/subscription/useFeatures';
import { shouldEndSession } from '@/api/errors';
import { api } from '@/api/runtime';
import { AppButton } from '@/components/AppButton';
import { AppText } from '@/components/AppText';
import { recordOf } from '@/features/accounting/accountingApi';
import { sharePrivateFile } from '@/features/documents/privateFile';
import { readClassified } from '@/features/operations/operationsApi';
import { newIdempotencyKey } from '@/session/operationIntent';
import { usePermissions } from '@/session/usePermissions';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { useTheme } from '@/theme/ThemeProvider';
import { space } from '@/theme/tokens';

export type StatementExport = 'party_ledger' | 'pump_ledger' | 'payment_account_statement' | 'fastag_statement' | 'capital_statement' | 'partner_current_statement' | 'distribution_run' | 'driver_ledger' | `table_${string}`;

/** Asks the server for an Excel or PDF file and opens the share sheet. Nothing is posted. */
export function ExportButtons({ type, id, from, to, filters }: { type: StatementExport; id?: number; from: string; to: string; filters?: Record<string, string> }) {
  const { t } = useTranslation();
  const { colors } = useTheme();
  const locale = usePreferenceStore((state) => state.locale);
  const permissions = usePermissions();
  const features = useFeatures();
  const run = useMutation({
    mutationFn: async (format: 'xlsx' | 'pdf') => {
      const response = await api.request<Record<string, unknown>>({
        method: 'POST', path: '/report-exports',
        body: { report_type: type, format, locale, ...(id === undefined ? {} : { scope_id: id }), ...(filters && Object.keys(filters).length > 0 ? { filters } : {}), idempotency_key: newIdempotencyKey(), ...(from ? { from_date: from } : {}), ...(to ? { to_date: to } : {}) },
      });
      const exportId = Number(recordOf(response.data.report_export)?.id);
      await sharePrivateFile(exportId, `/report-exports/${exportId}/download`, format);
    },
  });
  if (!permissions.some((name) => ['reports.export', 'reports.profit.read', 'accounting.manage'].includes(name))) return null;
  if (!features.has('exports')) return <InfoNote text={t('subscription.featureOff')} />;
  const failure = readClassified(run.error);
  return (
    <View style={{ gap: space.sm }}>
      <View style={{ flexDirection: 'row', gap: space.md }}>
        {(['xlsx', 'pdf'] as const).map((format) => (
          <View key={format} style={{ flex: 1 }}>
            <AppButton label={t(format === 'xlsx' ? 'ledger.excel' : 'ledger.pdf')} variant="secondary" loading={run.isPending && run.variables === format} disabled={run.isPending} onPress={() => run.mutate(format)} />
          </View>
        ))}
      </View>
      {run.error && !(failure && shouldEndSession(failure)) ? <AppText accessibilityLiveRegion="polite" style={{ color: colors.error }}>{failure?.message || t('ledger.exportFailed')}</AppText> : null}
    </View>
  );
}
