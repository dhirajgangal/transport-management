import { useLocalSearchParams } from 'expo-router';

import { MasterForm } from '@/features/masters/MasterForm';
import { vehicleMaster } from '@/features/masters/catalog';

export default function EditVehicleRoute() {
  const { id } = useLocalSearchParams<{ id: string }>();
  return <MasterForm definition={{ ...vehicleMaster, formTitleKey: 'masters.editVehicle' }} id={Number(id)} />;
}
