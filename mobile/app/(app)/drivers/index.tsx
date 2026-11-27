import { MasterList } from '@/features/masters/MasterList';
import { driverMaster } from '@/features/masters/catalog';

export default function DriversRoute() {
  return <MasterList definition={driverMaster} detailHref={(id) => `/(app)/drivers/${id}`} createHref="/(app)/drivers/new" />;
}
