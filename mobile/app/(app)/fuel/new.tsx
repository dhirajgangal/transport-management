import { MasterForm } from '@/features/masters/MasterForm';
import { pumpMaster } from '@/features/masters/catalog';

export default function NewPumpRoute() {
  return <MasterForm definition={pumpMaster} id={null} />;
}
