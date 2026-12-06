import { useTranslation } from 'react-i18next';

import { EmptyState } from '@/components/EmptyState';

/** A search or filter matched nothing. Clearing it is open to every role: it changes no data. */
export function NoResultsState({ onClear, body }: { onClear: () => void; body?: string }) {
  const { t } = useTranslation();
  return (
    <EmptyState
      scene="search"
      title={t('states.noResultsTitle')}
      body={body ?? t('states.noResultsBody')}
      action={{ label: t('states.clearSearch'), onPress: onClear }}
    />
  );
}
