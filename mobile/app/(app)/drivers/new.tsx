import { MasterForm } from '@/features/masters/MasterForm';
import { driverMaster } from '@/features/masters/catalog';

export default function NewDriverRoute() {
  return <MasterForm definition={driverMaster} id={null} />;
}
