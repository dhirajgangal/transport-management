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
import { DateField } from '@/components/DateField';
import { InfoNote } from '@/components/InfoNote';
import { MoreSection } from '@/components/MoreSection';
import { AppLoginFields } from '@/features/team/AppLogin';
import { hasOwnerLogin, OwnerAccessFields, ownerAccessOf, ownerSavedKey } from '@/features/team/OwnerAccess';
import { pinPairProblem, pinProblem } from '@/features/auth/pin';
import { SelectInput } from '@/components/SelectInput';
import { StepFooter, StepProgress, useSteps } from '@/components/Steps';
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
import { useSessionStore } from '@/stores/sessionStore';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { layout } from '@/theme/tokens';
import { problemText } from '@/features/shared/problem';

export function MasterForm({ definition, id }: { definition: MasterDefinition; id: number | null }) {
  const mode = id === null ? 'create' : 'edit';
  const { t } = useTranslation();
  const router = useRouter();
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
  // A driver's app login is set on the same form, with the driver's own mobile number (UAT-014).
  const loginOffered = definition.kind === 'drivers' && role !== 'driver';
  const hasLogin = existing.data?.has_pin === true;
  const [login, setLogin] = useState({ on: false, pin: '', again: '' });
  // A partner's owner login uses the mobile and email on this form (UAT-015). Only owners may give it.
  const ownerLogin = definition.kind === 'partners' && permissions.includes('company.team.manage');
  const linked = hasOwnerLogin(ownerAccessOf(existing.data));
  const hasPin = useSessionStore((state) => state.hasPin);
  const [owner, setOwner] = useState({ on: false, pin: '' });
  const guard = useUnsavedGuard(draft !== null || login.on || owner.on);
  const stored = existing.data ? initialValues(existing.data, fields) : {};
  const values = draft ?? stored;
  const sendOnce = useSendOnce();
  // Fields that do not apply to the current choices are neither shown nor sent.
  const shown = fields.filter((field) => !field.showWhen || values[field.showWhen.key] === field.showWhen.value);
  const pages = (definition.steps ?? [])
    .map((page) => ({ titleKey: page.titleKey, fields: shown.filter((field) => page.keys.includes(field.key)) }))
    .filter((page) => page.fields.length > 0);
  const steps = useSteps(Math.max(pages.length, 1));
  const visible = pages[steps.step]?.fields ?? shown;
  // Optional fields of a short form wait under "More details"; it opens by itself when one of them is refused.
  const folded = new Set(pages.length > 1 ? [] : definition.more ?? []);
  const primary = visible.filter((field) => !folded.has(field.key));
  const extra = visible.filter((field) => folded.has(field.key));
  const stepOf = (key: string) => Math.max(pages.findIndex((page) => page.fields.some((field) => field.key === key)), 0);

  const mutation = useMutation({
    mutationFn: (body: Record<string, string | null>) => submitMaster(definition, mode, id, body),
    onSuccess: async (response) => {
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'masters', definition.kind) });
      if (owner.on) await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'team') });
      if (id !== null) {
        await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'master', definition.kind, id) });
      }
      showSuccess(t(owner.on ? ownerSavedKey((response as { data?: { setup_email_sent?: boolean } } | undefined)?.data?.setup_email_sent) : 'common.saved'));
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
      setLocalError(problemText({ message: error.message, fieldErrors: error.fieldErrors ?? {} }, Object.fromEntries(definition.fields.map((field) => [field.key, t(field.labelKey)]))));
      const first = Object.keys(next)[0];
      if (first) steps.goTo(stepOf(first));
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

  /** Marks the first problem among these fields, and opens its step. */
  const check = (checked: FieldDef[]) => {
    const missing = checked.find((field) => field.required && (values[field.key] ?? '').trim() === '');
    const invalid = missing
      ? { field: missing, message: 'validation.required' }
      : checked.flatMap((field) => {
          const message = fieldFormatError(field.key, values[field.key] ?? '');
          return message ? [{ field, message }] : [];
        })[0];
    if (!invalid) {
      setFieldErrors({});
      setLocalError(null);
      return true;
    }
    setFieldErrors({ [invalid.field.key]: t(invalid.message) });
    // The field may be off screen, so the footer names it too.
    setLocalError(`${t(invalid.field.labelKey)}: ${t(invalid.message)}`);
    steps.goTo(stepOf(invalid.field.key));
    return false;
  };
  const submit = () => {
    if (masterMutationBlocked(online)) {
      setLocalError(t('masters.offline'));
      return;
    }
    if (!check(shown)) return;
    const loginProblem = login.on ? pinPairProblem(login.pin, login.again) : null;
    if (loginProblem) {
      setFieldErrors({ pin: t(loginProblem) });
      setLocalError(t(loginProblem));
      steps.goTo(stepOf('mobile'));
      return;
    }
    if (owner.on) {
      const missing = (['mobile', 'email'] as const).find((key) => (values[key] ?? '').trim() === '');
      const problem = missing ? 'access.needsContact' : hasPin ? pinProblem(owner.pin) : null;
      if (problem) {
        setFieldErrors({ [missing ?? 'current_pin']: t(problem) });
        setLocalError(t(problem));
        steps.goTo(stepOf(missing ?? 'email'));
        return;
      }
    }
    const hidden = new Set(fields.filter((field) => !shown.includes(field)).map((field) => field.key));
    const kept = Object.fromEntries(Object.entries(values).filter(([key]) => !hidden.has(key)));
    const body: Record<string, string | null> = mode === 'edit' ? editPayload(kept, stored, shown) : compactPayload(kept);
    if (login.on) Object.assign(body, { pin: login.pin, pin_confirmation: login.again });
    if (owner.on) Object.assign(body, { enable_owner_login: '1', ...(hasPin ? { current_pin: owner.pin } : {}) });
    sendOnce((done) => mutation.mutate(body, { onSettled: done }));
  };
  const input = (field: FieldDef) => (
    <FieldInput
      key={field.key}
      field={field}
      value={values[field.key] ?? ''}
      error={fieldErrors[field.key]}
      choices={field.optionsFrom ? options.data?.[field.optionsFrom] ?? [] : []}
      clearable={!field.required && !(field.keep && stored[field.key])}
      onChange={(next) => {
        setDraft({ ...values, [field.key]: next });
        // Its refusal was about the old value, and so was the footer line naming it.
        if (field.key in fieldErrors) setLocalError(null);
        setFieldErrors((current) => (field.key in current ? Object.fromEntries(Object.entries(current).filter(([key]) => key !== field.key)) : current));
      }}
    />
  );
  // The rest is optional once every required field has a value.
  const canSaveNow = !steps.last && shown.every((field) => !field.required || (values[field.key] ?? '').trim() !== '');

  return (
    <AppScreen
      scroll
      header={header}
      footer={
        <>
          {canSaveNow ? <AppButton label={t('steps.saveNow')} variant="ghost" loading={mutation.isPending} onPress={submit} /> : null}
          <StepFooter steps={steps} submitLabel={t('masters.save')} onSubmit={submit} onNext={() => check(visible)} loading={mutation.isPending} message={localError ?? undefined} />
        </>
      }
    >
        {pages.length > 1 ? <StepProgress step={steps.step} titles={pages.map((page) => t(page.titleKey))} /> : null}
        <AppCard style={{ gap: layout.stackGap }}>
          {primary.map(input)}
        </AppCard>
        {extra.length > 0 ? (
          <MoreSection
            label={t('entry.moreDetails')}
            forceOpen={extra.some((field) => field.key in fieldErrors)}
            summary={extra.filter((field) => (values[field.key] ?? '').trim() !== '').map((field) => t(field.labelKey)).join(' · ')}
          >
            {extra.map(input)}
          </MoreSection>
        ) : null}
        {loginOffered && visible.some((field) => field.key === 'mobile') ? (
          hasLogin ? <InfoNote text={t('login.editHasLogin')} /> : (
            <AppLoginFields
              on={login.on}
              onToggle={(on) => { setLogin({ on, pin: '', again: '' }); setFieldErrors(({ pin: _pin, ...rest }) => rest); setLocalError(null); }}
              pin={login.pin}
              confirm={login.again}
              onPin={(pin) => setLogin((current) => ({ ...current, pin }))}
              onConfirm={(again) => setLogin((current) => ({ ...current, again }))}
              mobile={values.mobile ?? ''}
              error={fieldErrors.pin ?? fieldErrors.pin_confirmation}
            />
          )
        ) : null}
        {ownerLogin && visible.some((field) => field.key === 'email') ? (
          linked ? <InfoNote text={t('access.identity')} /> : (
            <OwnerAccessFields
              on={owner.on}
              onToggle={(on) => { setOwner({ on, pin: '' }); setFieldErrors(({ current_pin: _pin, ...rest }) => rest); setLocalError(null); }}
              pin={owner.pin}
              onPin={(pin) => setOwner((current) => ({ ...current, pin }))}
              askPin={hasPin}
              error={fieldErrors.current_pin}
            />
          )
        ) : null}
        {definition.kind === 'drivers' && visible.some((field) => field.key === 'compensation_type') ? <InfoNote text={t('masters.compensationNote')} /> : null}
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
