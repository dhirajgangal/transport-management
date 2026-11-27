import { useState } from 'react';
import { Pressable, ScrollView, View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import type { ClassifiedError } from '@/api/errors';
import { AppInput } from '@/components/AppInput';
import { AppText } from '@/components/AppText';
import { ErrorState } from '@/components/ErrorState';
import { KitIcon } from '@/components/KitIcon';
import { LoadingState } from '@/components/LoadingState';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { SubscriptionBlockedState } from '@/components/SubscriptionBlockedState';
import type { FieldDef, MasterDefinition } from '@/features/masters/catalog';
import { visibleFields } from '@/features/masters/catalog';
import { canManageMasters, compactPayload, masterMutationBlocked, roleMayOpenMaster } from '@/features/masters/contract';
import { loadDropdowns, loadMasterRecord, submitMaster } from '@/features/masters/masterApi';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { useTheme } from '@/theme/ThemeProvider';
import { radius, touchTarget } from '@/theme/tokens';

export function MasterForm({ definition, id }: { definition: MasterDefinition; id: number | null }) {
  const mode = id === null ? 'create' : 'edit';
  const { t } = useTranslation();
  const router = useRouter();
  const insets = useSafeAreaInsets();
  const { colors } = useTheme();
  const client = useQueryClient();
  const { userId, companyId, role, permissions, authenticated } = useTenantScope();
  const online = useConnectivityStore((state) => state.online);
  const manage = authenticated && canManageMasters(role, permissions);
  const fields = visibleFields(definition, mode, role);
  const needsOptions = fields.some((field) => field.optionsFrom);
  const options = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'masters-dropdowns'),
    enabled: manage && needsOptions,
    queryFn: ({ signal }) => loadDropdowns(signal),
    retry: false,
  });
  const existing = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'master', definition.kind, id),
    enabled: manage && id !== null,
    queryFn: ({ signal }) => loadMasterRecord(definition, id ?? 0, role, signal),
    retry: false,
  });
  const [draft, setDraft] = useState<Record<string, string> | null>(null);
  const [localError, setLocalError] = useState<string | null>(null);
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});
  const values = draft ?? (existing.data ? initialValues(existing.data, fields) : {});

  const mutation = useMutation({
    mutationFn: (body: Record<string, string>) => submitMaster(definition, mode, id, body),
    onSuccess: async () => {
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'masters', definition.kind) });
      if (id !== null) {
        await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'master', definition.kind, id) });
      }
      router.back();
    },
    onError: (error: ClassifiedError) => {
      const next: Record<string, string> = {};
      for (const [key, messages] of Object.entries(error.fieldErrors ?? {})) {
        const message = messages[0];
        if (message) {
          next[key] = message;
        }
      }
      setFieldErrors(next);
      setLocalError(error.message);
    },
  });

  if (!roleMayOpenMaster(role, definition.kind) || !manage) {
    return (
      <View style={{ flex: 1, backgroundColor: colors.background, padding: 18, paddingTop: insets.top + 12 }}>
        <PermissionDeniedState onBack={() => router.back()} />
      </View>
    );
  }
  if (id !== null && existing.isLoading) {
    return <LoadingState />;
  }
  if (id !== null && existing.isError) {
    return <ErrorState onRetry={() => void existing.refetch()} />;
  }

  const failure = mutation.error as ClassifiedError | null;

  return (
    <View style={{ flex: 1, backgroundColor: colors.background }}>
      <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ paddingBottom: 24 + insets.bottom, gap: 16 }}>
        <View style={{ backgroundColor: colors.card, paddingTop: insets.top + 8, paddingHorizontal: 18, paddingBottom: 16, flexDirection: 'row', alignItems: 'center', gap: 12 }}>
          <Pressable accessibilityRole="button" accessibilityLabel={t('common.back')} onPress={() => router.back()} style={{ width: 48, height: 48, borderRadius: 16, backgroundColor: colors.soft, alignItems: 'center', justifyContent: 'center' }}>
            <AppText weight="bold" style={{ color: colors.primary, fontSize: 20 }}>{'‹'}</AppText>
          </Pressable>
          <View style={{ flex: 1, minWidth: 0 }}>
            <AppText weight="bold" numberOfLines={1} style={{ fontSize: 22 }}>
              {mode === 'create' ? t(definition.formTitleKey) : t('masters.edit')}
            </AppText>
            <AppText muted numberOfLines={1}>{t(definition.subtitleKey)}</AppText>
          </View>
          <View style={{ width: 48, height: 48, borderRadius: 16, backgroundColor: colors.soft, alignItems: 'center', justifyContent: 'center' }}>
            <KitIcon name={definition.icon} size={22} color={colors.primary} />
          </View>
        </View>
        <View style={{ marginHorizontal: 18, backgroundColor: colors.card, borderRadius: radius.card, borderWidth: 1, borderColor: colors.line, padding: 16, gap: 14 }}>
          {fields.map((field) => (
            <FieldInput
              key={field.key}
              field={field}
              value={values[field.key] ?? ''}
              error={fieldErrors[field.key]}
              choices={field.optionsFrom ? options.data?.[field.optionsFrom] ?? [] : []}
              onChange={(next) => setDraft({ ...values, [field.key]: next })}
            />
          ))}
        </View>
        {definition.kind === 'partners' ? <AppText muted style={{ paddingHorizontal: 18 }}>{t('masters.partnerLogin')}</AppText> : null}
        {definition.kind === 'drivers' ? <AppText muted style={{ paddingHorizontal: 18 }}>{t('masters.compensationNote')}</AppText> : null}
        {localError ? <AppText style={{ color: colors.error, paddingHorizontal: 18 }}>{localError}</AppText> : null}
        {failure?.kind === 'subscription' ? <View style={{ paddingHorizontal: 18 }}><SubscriptionBlockedState /></View> : null}
      </ScrollView>
      <View style={{ paddingHorizontal: 18, paddingBottom: Math.max(insets.bottom, 12) }}>
        <Pressable
          accessibilityRole="button"
          disabled={mutation.isPending}
          onPress={() => {
            if (masterMutationBlocked(online)) {
              setLocalError(t('masters.offline'));
              return;
            }
            const missing = fields.find((field) => field.required && (values[field.key] ?? '').trim() === '');
            if (missing) {
              setFieldErrors({ [missing.key]: t('validation.required') });
              return;
            }
            setFieldErrors({});
            setLocalError(null);
            mutation.mutate(compactPayload(values));
          }}
          style={{ minHeight: touchTarget, borderRadius: radius.button, backgroundColor: colors.primary, opacity: mutation.isPending ? 0.5 : 1, alignItems: 'center', justifyContent: 'center', flexDirection: 'row', gap: 8 }}
        >
          <AppText weight="semibold" style={{ color: '#FFFFFF', fontSize: 16 }}>{t('masters.save')}</AppText>
          <AppText style={{ color: '#FFFFFF' }}>{'›'}</AppText>
        </Pressable>
      </View>
    </View>
  );
}

function initialValues(record: Record<string, unknown>, fields: FieldDef[]): Record<string, string> {
  const values: Record<string, string> = {};
  for (const field of fields) {
    const value = record[field.key];
    values[field.key] = typeof value === 'string' || typeof value === 'number' ? String(value) : '';
  }
  return values;
}

function FieldInput({
  field,
  value,
  error,
  choices,
  onChange,
}: {
  field: FieldDef;
  value: string;
  error?: string;
  choices: { id: number; label: string }[];
  onChange: (value: string) => void;
}) {
  const { t } = useTranslation();
  const { colors } = useTheme();
  const options = field.options ?? choices.map((choice) => ({ value: String(choice.id), labelKey: choice.label }));
  if (field.options || field.optionsFrom) {
    return (
      <View style={{ gap: 8 }}>
        <AppText weight="semibold">{t(field.labelKey)}</AppText>
        <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
          {options.map((option) => {
            const selected = value === option.value;
            const label = field.options ? t(option.labelKey) : option.labelKey;
            return (
              <Pressable key={option.value} accessibilityRole="button" accessibilityState={{ selected }} onPress={() => onChange(selected ? '' : option.value)} style={{ minHeight: touchTarget, paddingHorizontal: 14, borderRadius: 12, alignItems: 'center', justifyContent: 'center', backgroundColor: selected ? colors.primary : colors.soft }}>
                <AppText weight="semibold" style={{ color: selected ? '#FFFFFF' : colors.text }}>{label}</AppText>
              </Pressable>
            );
          })}
        </View>
        {choices.length === 0 && field.optionsFrom ? <AppText muted>{t('masters.notLoaded')}</AppText> : null}
        {error ? <AppText style={{ color: colors.error }}>{error}</AppText> : null}
      </View>
    );
  }
  return (
    <AppInput
      label={t(field.labelKey)}
      value={value}
      error={error}
      onChangeText={onChange}
      keyboardType={field.decimal ? 'decimal-pad' : 'default'}
      placeholder={field.key.endsWith('_on') || field.key.endsWith('_date') || field.key === 'joined_on' || field.key === 'effective_at' ? t('masters.dateHint') : undefined}
    />
  );
}
