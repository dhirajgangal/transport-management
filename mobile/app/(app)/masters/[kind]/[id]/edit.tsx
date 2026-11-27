import { useLocalSearchParams } from 'expo-router';

import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { MasterForm } from '@/features/masters/MasterForm';
import { masterByKind } from '@/features/masters/catalog';

export default function SupportingEditRoute() {
  const { kind, id } = useLocalSearchParams<{ kind: string; id: string }>();
  const definition = masterByKind(kind ?? '');
  if (!definition) {
    return <PermissionDeniedState />;
  }
  return <MasterForm definition={definition} id={Number(id)} />;
}
