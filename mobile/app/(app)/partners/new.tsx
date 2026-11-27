import { MasterForm } from '@/features/masters/MasterForm';
import { partnerMaster } from '@/features/masters/catalog';

export default function NewPartnerRoute() {
  return <MasterForm definition={partnerMaster} id={null} />;
}
