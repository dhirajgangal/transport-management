import { MasterForm } from '@/features/masters/MasterForm';
import { partyMaster } from '@/features/masters/catalog';

export default function NewPartyRoute() {
  return <MasterForm definition={partyMaster} id={null} />;
}
