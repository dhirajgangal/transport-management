import { MasterList } from '@/features/masters/MasterList';
import { vehicleMaster } from '@/features/masters/catalog';

export default function VehiclesRoute() {
  return (
    <MasterList
      definition={vehicleMaster}
      detailHref={(id) => `/(app)/vehicles/${id}`}
      createHref="/(app)/vehicles/new"
    />
  );
}
