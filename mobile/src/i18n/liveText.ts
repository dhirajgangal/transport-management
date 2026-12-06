import { resources, type LocaleCode } from '@/i18n/resources';
import { usePreferenceStore } from '@/stores/preferenceStore';

/**
 * Forms keep their message as text. This finds the string it came from, so a message already on screen
 * changes with the app language. Text that is not one of ours, or was built with a value, is left alone.
 */
type Tree = { [key: string]: string | Tree };

const languages = Object.keys(resources) as LocaleCode[];
const treeOf = (locale: LocaleCode) => resources[locale] as unknown as Tree;
let index: Map<string, string[]> | null = null;

function build(): Map<string, string[]> {
  const found = new Map<string, string[]>();
  const walk = (tree: Tree, path: string[], locale: LocaleCode) => {
    for (const [key, value] of Object.entries(tree)) {
      if (typeof value !== 'string') walk(value, [...path, key], locale);
      else if (!value.includes('{{') && !found.has(value)) found.set(value, [...path, key]);
    }
  };
  // Messages are looked up first, so a sentence shared with a label keeps its message wording.
  for (const first of ['validation', 'apiError']) {
    for (const locale of languages) walk((treeOf(locale)[first] ?? {}) as Tree, [first], locale);
  }
  for (const locale of languages) walk(treeOf(locale), [], locale);
  return found;
}

export function liveText(text: string, locale: LocaleCode): string {
  index ??= build();
  const path = index.get(text);
  if (!path) return text;
  const value = path.reduce<string | Tree | undefined>((node, key) => (typeof node === 'object' ? node[key] : undefined), treeOf(locale));
  return typeof value === 'string' ? value : text;
}

export function useLiveText(): (text: string) => string {
  const locale = usePreferenceStore((state) => state.locale);
  return (text) => liveText(text, locale);
}

export const requiredText = (locale: LocaleCode): string => (treeOf(locale).validation as Tree).required as string;

/** The short form under one field; the whole sentence stays with the button. */
export const fieldRequiredText = (locale: LocaleCode): string => (treeOf(locale).validation as Tree).requiredField as string;

export const isRequiredText = (text: string | null): boolean => languages.some((locale) => requiredText(locale) === text);
