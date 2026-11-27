import { MasterList } from '@/features/masters/MasterList';
import { pumpMaster } from '@/features/masters/catalog';

export default function PumpsRoute() {
  return <MasterList definition={pumpMaster} detailHref={(id) => `/(app)/fuel/${id}`} createHref="/(app)/fuel/new" />;
}
