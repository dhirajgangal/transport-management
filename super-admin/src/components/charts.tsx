import { useState, type ReactNode } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { cn } from '@/lib/cn'

/** `value` sets geometry only. `text` is the exact figure shown to the reader. */
export type Point = { key: string; label: string; value: number; text?: string }

const shown = (point: Point) => point.text ?? String(point.value)

/** The next round number above the data, so gridlines read cleanly. */
function ceiling(values: number[]): number {
  const max = Math.max(...values, 0)
  if (max <= 4) return 4
  const step = 10 ** Math.floor(Math.log10(max))
  return ([1, 2, 4, 5, 10].find((factor) => factor * step >= max) ?? 10) * step
}

export function compactRupees(value: number): string {
  if (value >= 1e7) return `₹${Number((value / 1e7).toFixed(1))}Cr`
  if (value >= 1e5) return `₹${Number((value / 1e5).toFixed(1))}L`
  if (value >= 1e3) return `₹${Number((value / 1e3).toFixed(1))}K`
  return `₹${value}`
}

/**
 * Gridlines, an axis, one hover column per point with its tooltip, and the same figures as a list
 * for screen readers.
 */
function Plot({ points, top, tick, testId, label, active, onActive, children }: {
  points: Point[]
  top: number
  tick: (value: number) => string
  testId?: string
  label: string
  active: number | null
  onActive: (index: number | null) => void
  children: ReactNode
}) {
  const hovered = active === null ? undefined : points[active]
  return (
    <figure data-testid={testId} className="m-0">
      <div className="flex gap-2">
        <div aria-hidden="true" className="flex h-44 w-10 shrink-0 flex-col justify-between text-right text-2xs text-muted tabular-nums">
          {[top, top / 2, 0].map((value) => <span key={value} className="leading-none">{tick(value)}</span>)}
        </div>
        <div className="relative h-44 min-w-0 flex-1" onMouseLeave={() => onActive(null)}>
          <div aria-hidden="true" className="absolute inset-0 flex flex-col justify-between">
            <span className="border-t border-line" /><span className="border-t border-line" /><span className="border-t border-line-strong" />
          </div>
          {children}
          <div className="absolute inset-0 flex">
            {points.map((point, index) => (
              <button
                key={point.key}
                type="button"
                aria-label={`${point.label}: ${shown(point)}`}
                onMouseEnter={() => onActive(index)}
                onFocus={() => onActive(index)}
                onBlur={() => onActive(null)}
                className="h-full min-w-0 flex-1 cursor-default"
              />
            ))}
          </div>
          {hovered ? (
            <div
              role="tooltip"
              className="pointer-events-none absolute -top-2 z-(--z-popover) -translate-x-1/2 -translate-y-full rounded-control border border-line bg-surface px-2.5 py-1.5 text-center whitespace-nowrap shadow-overlay"
              style={{ left: `${Math.min(85, Math.max(15, ((active! + 0.5) / points.length) * 100))}%` }}
            >
              <p className="text-sm font-semibold tabular-nums">{shown(hovered)}</p>
              <p className="text-2xs text-muted">{hovered.label}</p>
            </div>
          ) : null}
        </div>
      </div>
      <div aria-hidden="true" className="mt-1.5 flex pl-12">
        {points.map((point) => <span key={point.key} className="min-w-0 flex-1 truncate text-center text-2xs text-muted">{point.label}</span>)}
      </div>
      <figcaption className="sr-only">
        {label}
        <ul>{points.map((point) => <li key={point.key}>{`${point.label}: ${shown(point)}`}</li>)}</ul>
      </figcaption>
    </figure>
  )
}

/** Amounts per period. */
export function ColumnChart({ points, tick = String, testId, label }: { points: Point[]; tick?: (value: number) => string; testId?: string; label: string }) {
  const [active, setActive] = useState<number | null>(null)
  const top = ceiling(points.map((point) => point.value))
  return (
    <Plot points={points} top={top} tick={tick} testId={testId} label={label} active={active} onActive={setActive}>
      <div aria-hidden="true" className="absolute inset-0 flex items-end">
        {points.map((point, index) => (
          <div key={point.key} className="flex h-full min-w-0 flex-1 items-end justify-center px-1">
            <div
              className={cn('w-full max-w-7 rounded-t-[4px] bg-primary transition-opacity dark:bg-accent', active !== null && active !== index && 'opacity-45')}
              style={{ height: point.value > 0 ? `${Math.max(2, (point.value / top) * 100)}%` : '2px' }}
            />
          </div>
        ))}
      </div>
    </Plot>
  )
}

/** A count that changes over time. */
export function AreaChart({ points, testId, label }: { points: Point[]; testId?: string; label: string }) {
  const [active, setActive] = useState<number | null>(null)
  const top = ceiling(points.map((point) => point.value))
  const x = (index: number) => ((index + 0.5) / points.length) * 100
  const y = (value: number) => 100 - (value / top) * 100
  const line = points.map((point, index) => `${index === 0 ? 'M' : 'L'}${x(index)} ${y(point.value)}`).join(' ')
  const marked = active ?? points.length - 1
  const mark = points[marked]
  return (
    <Plot points={points} top={top} tick={String} testId={testId} label={label} active={active} onActive={setActive}>
      <svg aria-hidden="true" viewBox="0 0 100 100" preserveAspectRatio="none" className="absolute inset-0 size-full overflow-visible text-primary dark:text-accent">
        <path d={`${line} L${x(points.length - 1)} 100 L${x(0)} 100 Z`} className="fill-current opacity-10" />
        <path d={line} fill="none" stroke="currentColor" strokeWidth="2" strokeLinejoin="round" vectorEffect="non-scaling-stroke" />
      </svg>
      {mark ? <span aria-hidden="true" className="absolute size-2.5 -translate-x-1/2 -translate-y-1/2 rounded-full bg-primary ring-2 ring-surface dark:bg-accent" style={{ left: `${x(marked)}%`, top: `${y(mark.value)}%` }} /> : null}
    </Plot>
  )
}

/** Categories compared by size: names and exact figures beside each bar. */
export function RankedBars({ points, testId }: { points: Point[]; testId?: string }) {
  const max = Math.max(...points.map((point) => point.value), 1)
  return (
    <ul className="space-y-3" data-testid={testId}>
      {points.map((point) => (
        <li key={point.key} title={`${point.label}: ${shown(point)}`}>
          <div className="mb-1 flex items-baseline justify-between gap-3 text-sm">
            <span className="min-w-0 truncate font-medium">{point.label}</span>
            <span className="shrink-0 font-semibold tabular-nums">{shown(point)}</span>
          </div>
          <div aria-hidden="true" className="h-2 overflow-hidden rounded-full bg-hover">
            <div className="h-full rounded-full bg-primary dark:bg-accent" style={{ width: `${Math.max(2, (point.value / max) * 100)}%` }} />
          </div>
        </li>
      ))}
    </ul>
  )
}

export type Share = { key: string; label: string; value: number; color: string; to?: string }

/** The parts of a whole as a ring, with a legend that reads without colour. */
export function DonutChart({ parts, total, totalLabel, testId, emptyText }: { parts: Share[]; total: number; totalLabel: string; testId?: string; emptyText: string }) {
  const { i18n } = useTranslation()
  const [active, setActive] = useState<string | null>(null)
  if (total === 0) return <p className="py-6 text-sm text-muted">{emptyText}</p>
  const percent = new Intl.NumberFormat(i18n.language, { style: 'percent', maximumFractionDigits: 0 })
  const visible = parts.filter((part) => part.value > 0)
  const gap = visible.length > 1 ? 0.8 : 0
  let before = 0
  const arcs = visible.map((part) => {
    const size = (part.value / total) * 100
    const arc = { ...part, size, start: before }
    before += size
    return arc
  })
  const focus = visible.find((part) => part.key === active)
  return (
    <div data-testid={testId} className="flex flex-col items-center gap-4 sm:flex-row">
      <div className="relative size-40 shrink-0">
        <svg aria-hidden="true" viewBox="0 0 42 42" className="size-full -rotate-90">
          {arcs.map((arc) => (
            <circle
              key={arc.key}
              cx="21" cy="21" r="15.915" fill="none" stroke="currentColor" strokeWidth="5"
              strokeDasharray={`${Math.max(arc.size - gap, 0.5)} ${100 - Math.max(arc.size - gap, 0.5)}`}
              strokeDashoffset={-arc.start}
              onMouseEnter={() => setActive(arc.key)}
              onMouseLeave={() => setActive(null)}
              className={cn('transition-opacity', arc.color, active && active !== arc.key && 'opacity-35')}
            />
          ))}
        </svg>
        <div className="pointer-events-none absolute inset-0 grid place-content-center px-9 text-center">
          <p className="text-metric font-bold tabular-nums">{focus?.value ?? total}</p>
          <p className="text-2xs leading-tight text-muted">{focus?.label ?? totalLabel}</p>
        </div>
      </div>
      <ul className="w-full min-w-0 flex-1 text-xs">
        {parts.map((part) => {
          const row = (
            <>
              <svg aria-hidden="true" viewBox="0 0 8 8" className={cn('size-2 shrink-0', part.color)}><rect width="8" height="8" rx="2" fill="currentColor" /></svg>
              <span className="min-w-0 flex-1 truncate">{part.label}</span>
              <span className="font-semibold tabular-nums">{part.value}</span>
              <span className="w-9 text-right text-muted tabular-nums">{percent.format(part.value / total)}</span>
            </>
          )
          const hover = { onMouseEnter: () => setActive(part.value > 0 ? part.key : null), onMouseLeave: () => setActive(null) }
          return (
            <li key={part.key} {...hover}>
              {part.to
                ? <Link to={part.to} className="flex items-center gap-2 rounded-[6px] px-1.5 py-1 hover:bg-hover">{row}</Link>
                : <span className="flex items-center gap-2 rounded-[6px] px-1.5 py-1 hover:bg-hover">{row}</span>}
            </li>
          )
        })}
      </ul>
    </div>
  )
}
