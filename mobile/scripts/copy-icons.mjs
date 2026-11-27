import fs from 'node:fs';
import path from 'node:path';

const dir = path.resolve('../TransportPro_Mobile_UI_V2_1/assets/icons/svg');
const names = [
  'home',
  'vehicles',
  'trip',
  'reports',
  'settings',
  'driver',
  'diesel',
  'expense',
  'party-ledger',
  'fuel-pump',
  'analytics',
  'truck',
  'subscription',
  'search',
  'filter',
  'document',
  'partner',
  'profile',
  'maintenance',
  'route',
  'capital',
  'edit',
  'add',
  'wallet',
  'map',
  'language',
  'dark-mode',
  'lock',
  'shield',
  'notifications',
  'support',
  'offline',
];
const icons = {};
for (const name of names) {
  const raw = fs.readFileSync(path.join(dir, `${name}.svg`), 'utf8');
  const view = raw.match(/viewBox="([^"]+)"/)[1];
  const d = raw.match(/d="([^"]+)"/)[1];
  icons[name] = { view, d };
}
const body = `export const kitIcons = ${JSON.stringify(icons, null, 2)} as const;\n\nexport type KitIconName = keyof typeof kitIcons;\n`;
fs.writeFileSync(path.resolve('src/components/kitIcons.ts'), body);
