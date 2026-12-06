import { useUnsavedGuard } from '@/navigation/useUnsavedGuard';
import { showSuccess } from '@/components/Toast';
import { AppButton } from '@/components/AppButton';
import { AppScreen } from '@/components/AppScreen';
import { useState } from 'react';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import type { ClassifiedError } from '@/api/errors';
import { AppCard } from '@/components/AppCard';
import { AppInput } from '@/components/AppInput';
import { AppText } from '@/components/AppText';
import { DateField } from '@/components/DateField';
import { InfoNote } from '@/components/InfoNote';
import { SelectInput } from '@/components/SelectInput';
import { ErrorState } from '@/components/ErrorState';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { SubscriptionBlockedState } from '@/components/SubscriptionBlockedState';
import type { FieldDef, MasterDefinition } from '@/features/masters/catalog';
import { visibleFields } from '@/features/masters/catalog';
import { canManageMasters, compactPayload, editPayload, fieldFormatError, masterMutationBlocked, roleMayOpenMaster } from '@/features/masters/contract';
import { loadDropdowns, loadMasterRecord, submitMaster } from '@/features/masters/masterApi';
import { isDateField } from '@/features/masters/presentation';
import { useSendOnce } from '@/features/shared/useSendOnce';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { useTheme } from '@/theme/ThemeProvider';
import { layout } from '@/theme/tokens';

export function MasterForm({ definition, id }: { definition: MasterDefinition; id: number | null }) {
  const mode = id === null ? 'create' : 'edit';
  const { t } = useTranslation();
  const router = useRouter();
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
  const guard = useUnsavedGuard(draft !== null);
  const stored = existing.data ? initialValues(existing.data, fields) : {};
  const values = draft ?? stored;
  const sendOnce = useSendOnce();

  const mutation = useMutation({
    mutationFn: (body: Record<string, string | null>) => submitMaster(definition, mode, id, body),
    onSuccess: async () => {
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'masters', definition.kind) });
      if (id !== null) {
        await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'master', definition.kind, id) });
      }
      showSuccess(t('common.saved'));
      guard.leave(() => router.back());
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

  const header = {
    title: mode === 'create' ? t(definition.formTitleKey) : t('masters.edit'),
    subtitle: t(definition.subtitleKey),
    fallback: '/(app)/home' as const,
    icon: definition.icon,
  };
  if (!roleMayOpenMaster(role, definition.kind) || !manage) {
    return (
      <AppScreen header={header}>
        <PermissionDeniedState onBack={() => router.back()} />
      </AppScreen>
    );
  }
  if (id !== null && existing.isLoading) {
    return <AppScreen header={header}><SkeletonLoader variant="form" /></AppScreen>;
  }
  if (id !== null && existing.isError) {
    return <AppScreen header={header}><ErrorState onRetry={() => void existing.refetch()} /></AppScreen>;
  }

  const failure = mutation.error as ClassifiedError | null;

  return (
    <AppScreen
      scroll
      header={header}
      footer={
        <>
          {localError ? <AppText accessibilityLiveRegion="polite" style={{ color: colors.error }}>{localError}</AppText> : null}
          <AppButton
            label={t('masters.save')}
            trailing="›"
            loading={mutation.isPending}
            onPress={() => {
                if (masterMutationBlocked(online)) {
                  setLocalError(t('masters.offline'));
                  return;
                }
                const missing = fields.find((field) => field.required && (values[field.key] ?? '').trim() === '');
                if (missing) {
                  setFieldErrors({ [missing.key]: t('validation.required') });
                  // The field may be off screen, so the footer names it too.
                  setLocalError(`${t(missing.labelKey)}: ${t('validation.required')}`);
                  return;
                }
                const invalid = fields.flatMap((field) => {
                  const message = fieldFormatError(field.key, values[field.key] ?? '');
                  return message ? [{ field, message }] : [];
                })[0];
                if (invalid) {
                  setFieldErrors({ [invalid.field.key]: t(invalid.message) });
                  setLocalError(`${t(invalid.field.labelKey)}: ${t(invalid.message)}`);
                  return;
                }
                setFieldErrors({});
                setLocalError(null);
                const body = mode === 'edit' ? editPayload(values, stored, fields) : compactPayload(values);
                sendOnce((done) => mutation.mutate(body, { onSettled: done }));
              }}
          />
        </>
      }
    >
        <AppCard style={{ gap: layout.stackGap }}>
          {fields.map((field) => (
            <FieldInput
              key={field.key}
              field={field}
              value={values[field.key] ?? ''}
              error={fieldErrors[field.key]}
              choices={field.optionsFrom ? options.data?.[field.optionsFrom] ?? [] : []}
              clearable={!field.required && !(field.keep && stored[field.key])}
              onChange={(next) => {
                setDraft({ ...values, [field.key]: next });
                // Its refusal was about the old value.
                setFieldErrors((current) => (field.key in current ? Object.fromEntries(Object.entries(current).filter(([key]) => key !== field.key)) : current));
              }}
            />
          ))}
        </AppCard>
        {definition.kind === 'partners' ? <InfoNote text={t('masters.partnerLogin')} /> : null}
        {definition.kind === 'drivers' ? <InfoNote text={t('masters.compensationNote')} /> : null}
        {failure?.kind === 'subscription' ? <SubscriptionBlockedState code={failure.code} /> : null}
      {guard.dialog}
    </AppScreen>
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
  clearable,
  onChange,
}: {
  field: FieldDef;
  value: string;
  error?: string;
  choices: { id: number; label: string }[];
  clearable: boolean;
  onChange: (value: string) => void;
}) {
  const { t } = useTranslation();
  const label = t(field.labelKey);
  if (field.options || field.optionsFrom) {
    const options = field.options
      ? field.options.map((option) => ({ id: option.value, label: t(option.labelKey) }))
      : choices.map((choice) => ({ id: String(choice.id), label: choice.label }));
    return <SelectInput required={field.required} label={label} value={value} error={error} clearable={clearable} searchable={Boolean(field.optionsFrom)} options={options} onChange={onChange} />;
  }
  if (isDateField(field.key)) {
    return <DateField required={field.required} label={label} value={value} error={error} clearable={clearable} onChange={onChange} />;
  }
  return (
    <AppInput
      required={field.required}
      label={label}
      value={value}
      error={error}
      onChangeText={onChange}
      keyboardType={field.decimal ? 'decimal-pad' : keyboardFor(field.key)}
      autoCapitalize={field.key === 'email' ? 'none' : field.key === 'registration_number' || field.key === 'gstin' ? 'characters' : undefined}
    />
  );
}

function keyboardFor(key: string): 'default' | 'phone-pad' | 'email-address' | 'number-pad' {
  if (key === 'mobile') return 'phone-pad';
  if (key === 'email') return 'email-address';
  if (key.endsWith('_mobile')) return 'phone-pad';
  return key === 'pin_code' || key === 'payment_terms_days' || key === 'manufacturing_year' ? 'number-pad' : 'default';
}
