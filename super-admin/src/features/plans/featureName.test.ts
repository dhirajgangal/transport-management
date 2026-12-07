import { afterAll, expect, it } from 'vitest'
import { featureGroupName, featureName } from '@/features/plans/featureName'
import { i18n } from '@/i18n'

afterAll(async () => { await i18n.changeLanguage('en') })

it('translates a standard feature name and keeps a renamed one as saved', async () => {
  await i18n.changeLanguage('gu')
  const t = i18n.t.bind(i18n)
  expect(featureName(t, { code: 'vehicles.manage', name: 'Vehicles' })).toBe('વાહનો')
  expect(featureName(t, { code: 'vehicles.manage', name: 'Our trucks' })).toBe('Our trucks')
  expect(featureName(t, { code: 'brand.new', name: 'Brand new' })).toBe('Brand new')
  expect(featureGroupName(t, 'fleet')).toBe('વાહનો')
  expect(featureGroupName(t, 'unlisted')).toBe('unlisted')
})
