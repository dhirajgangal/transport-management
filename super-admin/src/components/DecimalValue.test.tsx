import { render, screen } from '@testing-library/react'
import { describe, expect, it } from 'vitest'
import { DecimalValue } from '@/components/DecimalValue'
import { FeatureAvailability } from '@/components/FeatureAvailability'

describe('display components', () => {
  it('shows unknown instead of zero', () => {
    render(<DecimalValue value={null} currency="INR" />)
    expect(screen.getByTestId('unknown-value')).toHaveTextContent('Unknown')
    expect(screen.queryByText('0')).not.toBeInTheDocument()
  })

  it('shows the decimal string', () => {
    render(<DecimalValue value="2500.00" currency="INR" />)
    expect(screen.getByTestId('decimal-value')).toHaveTextContent('INR 2500.00')
  })

  it('labels synthetic separately from live', () => {
    render(<FeatureAvailability kind="synthetic" />)
    expect(screen.getByText('Synthetic test')).toBeInTheDocument()
  })
})
