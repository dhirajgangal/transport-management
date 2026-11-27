import { MasterForm } from '@/features/masters/MasterForm';
import { vehicleMaster } from '@/features/masters/catalog';

export default function NewVehicleRoute() {
  return <MasterForm definition={vehicleMaster} id={null} />;
}
