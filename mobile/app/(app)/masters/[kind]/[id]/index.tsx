import { useLocalSearchParams } from 'expo-router';

import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { MasterDetail } from '@/features/masters/MasterDetail';
import { masterByKind } from '@/features/masters/catalog';

export default function SupportingDetailRoute() {
  const { kind, id } = useLocalSearchParams<{ kind: string; id: string }>();
  const definition = masterByKind(kind ?? '');
  if (!definition) {
    return <PermissionDeniedState />;
  }
  return <MasterDetail definition={definition} id={Number(id)} editHref={`/(app)/masters/${kind}/${id}/edit`} />;
}
