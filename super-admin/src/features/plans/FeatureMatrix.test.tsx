import { render, screen } from '@testing-library/react'
import { describe, expect, it } from 'vitest'
import type { SaasFeature } from '@/api/types'
import { FeatureMatrix } from '@/features/plans/FeatureMatrix'

const rows: SaasFeature[] = [
  { code: 'vehicles.manage', name: 'Vehicles', availability: 'available', is_active: true, operational: true },
  { code: 'fastag.auto_sync', name: 'Live auto sync', availability: 'planned', is_active: true, operational: false },
  { code: 'fastag.sync.synthetic', name: 'Synthetic sync', availability: 'available', is_active: true, operational: true },
]

describe('FeatureMatrix', () => {
  it('disables planned and synthetic controls', () => {
    render(<FeatureMatrix features={rows} selected={[]} onToggle={() => undefined} />)
    expect(screen.getByRole('checkbox', { name: /Vehicles/ })).toBeEnabled()
    expect(screen.getByRole('checkbox', { name: /Live auto sync/ })).toBeDisabled()
    expect(screen.getByRole('checkbox', { name: /Synthetic sync/ })).toBeDisabled()
    expect(screen.getByText('Test-only. It is not listed as a customer benefit.')).toBeInTheDocument()
  })
})
