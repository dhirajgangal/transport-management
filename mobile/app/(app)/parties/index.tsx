import { MasterList } from '@/features/masters/MasterList';
import { partyMaster } from '@/features/masters/catalog';

export default function PartiesRoute() {
  return <MasterList definition={partyMaster} detailHref={(id) => `/(app)/parties/${id}`} createHref="/(app)/parties/new" />;
}
