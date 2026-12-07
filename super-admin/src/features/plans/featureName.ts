import type { TFunction } from 'i18next'
import { en } from '@/i18n/locales/en'

const standard: Record<string, string> = en.featureNames

/**
 * The display name of a catalogue feature. A standard name is translated; a name an administrator
 * changed is shown as saved. The feature code is never altered.
 */
export function featureName(t: TFunction, feature: { code: string; name: string }): string {
  const key = feature.code.replaceAll('.', '_')
  return standard[key] === feature.name ? t(`featureNames.${key}`) : feature.name
}

export function featureGroupName(t: TFunction, group: string): string {
  return t(`featureGroups.${group}`, { defaultValue: group })
}
