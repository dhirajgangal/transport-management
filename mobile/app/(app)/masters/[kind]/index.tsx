import { useLocalSearchParams } from 'expo-router';

import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { MasterList } from '@/features/masters/MasterList';
import { masterByKind } from '@/features/masters/catalog';

export default function SupportingListRoute() {
  const { kind } = useLocalSearchParams<{ kind: string }>();
  const definition = masterByKind(kind ?? '');
  if (!definition) {
    return <PermissionDeniedState />;
  }
  return (
    <MasterList
      definition={definition}
      detailHref={(id) => `/(app)/masters/${kind}/${id}`}
      createHref={`/(app)/masters/${kind}/new`}
    />
  );
}
