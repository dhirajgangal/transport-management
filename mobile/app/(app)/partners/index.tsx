import { MasterList } from '@/features/masters/MasterList';
import { partnerMaster } from '@/features/masters/catalog';

export default function PartnersRoute() {
  return <MasterList definition={partnerMaster} detailHref={(id) => `/(app)/partners/${id}`} createHref="/(app)/partners/new" />;
}
