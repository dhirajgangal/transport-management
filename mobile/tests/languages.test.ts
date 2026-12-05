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
