import { useState } from 'react';
import { View } from 'react-native';
import { useTranslation } from 'react-i18next';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { api } from '@/api/runtime';
import { AnimatedPressable } from '@/components/AnimatedPressable';
import { AppButton } from '@/components/AppButton';
import { AppInput } from '@/components/AppInput';
import { AppText } from '@/components/AppText';
import { BottomSheet } from '@/components/BottomSheet';
import { FieldLabel, FieldMessage, fieldFrame, useFieldError } from '@/components/FieldParts';
import { Glyph } from '@/components/Glyph';
import { ListGroup, ListItem } from '@/components/ListItem';
import { showInfo, showSuccess } from '@/components/Toast';
import { asRecord, collectionOf } from '@/features/masters/contract';
import { textOf } from '@/features/operations/contract';
import { readClassified } from '@/features/operations/operationsApi';
import { useTenantScope } from '@/session/useTenantScope';
import { tenantKey } from '@/session/identityBoundary';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { useRevealError } from '@/components/revealError';
import { useTheme } from '@/theme/ThemeProvider';
import { haptic } from '@/motion/haptics';
import { layout, radius, space } from '@/theme/tokens';

export type Place = { id: string; name: string; city: string; state: string; used: number };

/** The same word in the same case-blind form the server compares. */
export const squash = (value: string) => value.replace(/\s+/g, ' ').trim();
const fold = (value: string) => squash(value).toLocaleLowerCase();

/** "Name, City, State" with nothing repeated, so two places called Amreli can be told apart. */
export function placeLabel(place: Pick<Place, 'name' | 'city' | 'state'>): string {
  const parts = [place.name];
  for (const extra of [place.city, place.state]) {
    if (extra && !parts.some((part) => fold(part) === fold(extra))) parts.push(extra);
  }
  return parts.join(', ');
}

export function readPlaces(data: Record<string, unknown>): Place[] {
  return collectionOf(data, 'locations').flatMap((row) => {
    const record = asRecord(row);
    return record && typeof record.id === 'number'
      ? [{ id: String(record.id), name: textOf(record, 'name'), city: textOf(record, 'city'), state: textOf(record, 'state'), used: Number(record.usage_count ?? 0) }]
      : [];
  });
}

/** Matches the typed word against name, city and state in any script, ignoring case and spaces. */
export function matchPlaces(places: Place[], search: string): Place[] {
  const needle = fold(search);
  return needle ? places.filter((place) => fold(`${place.name} ${place.city} ${place.state}`).includes(needle)) : places;
}

const RECENT_LIMIT = 5;

/**
 * Picks a saved place. Places this company already uses come first, typing narrows the list, and an
 * authorised user can save a missing place without leaving the form. Nothing is chosen until tapped.
 */
export function LocationSelect({ label, value, onChange, error, required, disabled, fallback = [], canAdd }: {
  label: string;
  value: string;
  onChange: (id: string) => void;
  error?: string;
  required?: boolean;
  disabled?: boolean;
  /** Labels already loaded elsewhere, used until this list arrives or when it cannot load. */
  fallback?: { id: string; label: string }[];
  canAdd?: boolean;
}) {
  const { colors } = useTheme();
  const { t } = useTranslation();
  const client = useQueryClient();
  const scope = useTenantScope();
  const online = useConnectivityStore((state) => state.online);
  const shownError = useFieldError(error, required, value);
  const fieldRef = useRevealError(shownError);
  const [open, setOpen] = useState(false);
  const [search, setSearch] = useState('');
  const [adding, setAdding] = useState<{ name: string; city: string; state: string } | null>(null);
  const [problem, setProblem] = useState('');
  const key = tenantKey({ userId: scope.userId, companyId: scope.companyId }, 'locations-usage');
  const list = useQuery({
    queryKey: key,
    enabled: scope.authenticated && open,
    retry: false,
    staleTime: 30_000,
    queryFn: async ({ signal }) => readPlaces((await api.request<Record<string, unknown>>({ method: 'GET', path: '/locations?sort=usage&status=active&per_page=100', signal })).data),
  });
  const places = list.data ?? [];
  const chosen = places.find((place) => place.id === value);
  const text = chosen ? placeLabel(chosen) : fallback.find((option) => option.id === value)?.label ?? (value ? value : t('common.choose'));
  const matches = matchPlaces(places, search);
  const recent = search.trim() ? [] : matches.filter((place) => place.used > 0).slice(0, RECENT_LIMIT);
  const rest = matches.filter((place) => !recent.includes(place));
  const typed = squash(search);
  const exact = typed !== '' && places.some((place) => fold(place.name) === fold(typed));
  const close = () => {
    setOpen(false);
    setSearch('');
    setAdding(null);
    setProblem('');
  };
  const choose = (id: string) => {
    haptic('selection');
    onChange(id);
    close();
  };
  const save = useMutation({
    mutationFn: async (draft: { name: string; city: string; state: string }) => {
      const body = { name: squash(draft.name), ...(squash(draft.city) ? { city: squash(draft.city) } : {}), ...(squash(draft.state) ? { state: squash(draft.state) } : {}) };
      try {
        const response = await api.request<Record<string, unknown>>({ method: 'POST', path: '/locations', body });
        return { id: String(asRecord(response.data.location)?.id ?? ''), existing: false };
      } catch (failure) {
        if (readClassified(failure)?.code !== 'duplicate_location') throw failure;
        // Already saved under the same name, city and state: use that one rather than a copy.
        const found = readPlaces((await api.request<Record<string, unknown>>({ method: 'GET', path: `/locations?sort=usage&per_page=100&search=${encodeURIComponent(body.name)}` })).data)
          .find((place) => fold(place.name) === fold(body.name) && fold(place.city) === fold(body.city ?? '') && fold(place.state) === fold(body.state ?? ''));
        if (!found) throw failure;
        return { id: found.id, existing: true };
      }
    },
    onSuccess: async ({ id, existing }) => {
      await Promise.all([
        client.invalidateQueries({ queryKey: key }),
        client.invalidateQueries({ queryKey: tenantKey({ userId: scope.userId, companyId: scope.companyId }, 'masters-dropdowns') }),
      ]);
      (existing ? showInfo : showSuccess)(t(existing ? 'place.alreadySaved' : 'place.added'));
      choose(id);
    },
    onError: (failure) => setProblem(readClassified(failure)?.message ?? t('error.body')),
  });
  const row = (place: Place) => (
    <ListItem key={place.id} title={placeLabel(place)} selected={place.id === value} onPress={() => choose(place.id)} />
  );
  return (
    <View ref={fieldRef} collapsable={false} style={{ gap: layout.labelGap }}>
      <FieldLabel label={label} required={required} />
      <AnimatedPressable
        scale="card"
        disabled={disabled}
        accessibilityRole="button"
        accessibilityLabel={`${label}: ${text}`}
        onPress={() => setOpen(true)}
        style={{ minHeight: layout.fieldHeight, flexDirection: 'row', alignItems: 'center', gap: space.sm, paddingHorizontal: space.md, paddingVertical: space.sm, borderRadius: radius.input, ...fieldFrame(colors, { error: shownError, disabled }) }}
      >
        <AppText muted={!value} style={{ flex: 1 }}>{text}</AppText>
        <Glyph name="down" size={16} color={colors.muted} />
      </AnimatedPressable>
      <FieldMessage error={shownError} />
      <BottomSheet
        visible={open}
        title={adding ? t('place.addTitle') : label}
        onClose={close}
        header={adding ? undefined : <AppInput label={t('masters.search')} value={search} onChangeText={setSearch} autoCorrect={false} />}
      >
        {adding ? (
          <View style={{ gap: space.md }}>
            <AppInput required label={t('place.name')} value={adding.name} onChangeText={(name) => setAdding({ ...adding, name })} />
            <AppInput label={t('place.city')} value={adding.city} onChangeText={(city) => setAdding({ ...adding, city })} />
            <AppInput label={t('place.state')} value={adding.state} onChangeText={(state) => setAdding({ ...adding, state })} />
            <AppText variant="caption" muted>{t('place.addNote')}</AppText>
            {problem ? <AppText accessibilityLiveRegion="polite" style={{ color: colors.error }}>{problem}</AppText> : null}
            <AppButton label={t('place.save')} loading={save.isPending} disabled={!squash(adding.name) || save.isPending} onPress={() => { setProblem(''); save.mutate(adding); }} />
            <AppButton label={t('common.cancel')} variant="secondary" disabled={save.isPending} onPress={() => setAdding(null)} />
          </View>
        ) : (
          <>
            {list.isLoading ? <AppText muted>{t('common.loading')}</AppText> : null}
            {list.isError ? <AppText muted>{t('place.offline')}</AppText> : null}
            {canAdd && online && typed !== '' && !exact ? (
              <ListGroup>
                <ListItem title={t('place.addNamed', { name: typed })} selected={false} onPress={() => setAdding({ name: typed, city: '', state: '' })} />
              </ListGroup>
            ) : null}
            {recent.length > 0 ? (
              <>
                <AppText weight="semibold" muted>{t('place.recent')}</AppText>
                <ListGroup>{recent.map(row)}</ListGroup>
              </>
            ) : null}
            {rest.length > 0 ? (
              <>
                {recent.length > 0 ? <AppText weight="semibold" muted>{t('place.all')}</AppText> : null}
                <ListGroup>
                  {value ? <ListItem key="clear" title={t('common.clearChoice')} selected={false} onPress={() => choose('')} /> : null}
                  {rest.map(row)}
                </ListGroup>
              </>
            ) : null}
            {!list.isLoading && !list.isError && matches.length === 0 ? <AppText muted>{places.length === 0 && !search ? t('place.none') : t('common.noMatch')}</AppText> : null}
          </>
        )}
      </BottomSheet>
    </View>
  );
}
