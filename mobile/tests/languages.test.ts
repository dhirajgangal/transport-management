/// <reference types="jest" />
/** Structure of the three translation sets. It cannot judge whether the wording is good. */
import { resources } from '@/i18n/resources';

type Tree = { [key: string]: string | Tree };

function flat(tree: Tree, prefix = ''): [string, string][] {
  return Object.entries(tree).flatMap(([key, value]) =>
    typeof value === 'string' ? [[prefix + key, value] as [string, string]] : flat(value, `${prefix}${key}.`));
}

const english = new Map(flat(resources.en as unknown as Tree));
const placeholders = (text: string) => (text.match(/\{\{\w+\}\}/g) ?? []).sort().join();
// Brand names, standard codes and formats that are written the same way in every language.
const LATIN = new Set(['brand', 'welcome.title', 'language.subtitle', 'language.english', 'masters.gstin', 'masters.dateHint', 'ops.dateHint', 'accounts.groupFastag', 'values.puc', 'values.cng']);

describe.each([['hi', resources.hi, /[ऀ-ॿ]/], ['gu', resources.gu, /[઀-૿]/]] as const)('%s wording', (_locale, tree, script) => {
  const entries = new Map(flat(tree as unknown as Tree));

  it('has every key with the same placeholders', () => {
    expect([...entries.keys()].sort()).toEqual([...english.keys()].sort());
    const wrong = [...entries].filter(([key, text]) => placeholders(text) !== placeholders(english.get(key) ?? ''));
    expect(wrong).toEqual([]);
  });

  it('is written in its own script apart from names, codes and formats', () => {
    const untranslated = [...entries].filter(([key, text]) => !LATIN.has(key) && /[A-Za-z]{3}/.test(text) && !script.test(text));
    expect(untranslated).toEqual([]);
  });
});

describe('keys used by the screens', () => {
  // Every quoted 'section.key' whose section is a translation section; keys built at run time are not seen.
  // Node's file functions, typed here because the app's types leave Node out.
  type Fs = { readdirSync: (dir: string) => string[]; readFileSync: (file: string, encoding: 'utf8') => string; statSync: (path: string) => { isDirectory: () => boolean } };
  const { readdirSync, readFileSync, statSync } = jest.requireActual<Fs>('fs');
  const { join } = jest.requireActual<{ join: (...parts: string[]) => string }>('path');
  const root = join(String(expect.getState().testPath), '..', '..');
  const files = (dir: string): string[] => readdirSync(dir).flatMap((name) => {
    const path = join(dir, name);
    return statSync(path).isDirectory() ? files(path) : /\.tsx?$/.test(name) ? [path] : [];
  });

  it('exist in English, so no screen shows a raw key', () => {
    const missing = new Set<string>();
    // Permission, feature and entry-type codes share the dotted form but are not text.
    const codes = /\.(read|manage|import|reconcile|pay|create|transfer|party|pump|multi_provider|statement_import|synthetic|offline)$/;
    const sections = new Set([...english.keys()].map((key) => key.split('.')[0]));
    const known = (key: string) => english.has(key) || [...english.keys()].some((item) => item.startsWith(`${key}_`) || item.startsWith(`${key}.`));
    const sources = [...files(join(root, 'src')), ...files(join(root, 'app'))];
    expect(sources.length).toBeGreaterThan(100);
    for (const file of sources) {
      for (const match of readFileSync(file, 'utf8').matchAll(/'([a-zA-Z]+(?:\.[a-zA-Z0-9_]+)+)'/g)) {
        if (sections.has(match[1].split('.')[0]) && !codes.test(match[1]) && !known(match[1])) missing.add(match[1]);
      }
    }
    expect([...missing].sort()).toEqual([]);
  });
});
