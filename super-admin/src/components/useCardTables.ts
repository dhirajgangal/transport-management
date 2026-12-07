import { useEffect } from 'react'

/**
 * Labels every data cell with its column name, which the phone card layout shows, and states the
 * table roles explicitly, because a table restyled to blocks otherwise loses them for screen readers.
 * The card's title stays unlabelled: the cell marked `card-title`, or else the first one.
 */
function label(table: HTMLTableElement) {
  table.setAttribute('role', 'table')
  const names = [...table.querySelectorAll('thead tr:last-child th')].map((th) => th.textContent?.trim() ?? '')
  for (const group of table.querySelectorAll('thead, tbody, tfoot')) group.setAttribute('role', 'rowgroup')
  for (const row of table.rows) {
    row.setAttribute('role', 'row')
    const marked = [...row.cells].findIndex((cell) => cell.classList.contains('card-title'))
    const title = Math.max(marked, 0)
    ;[...row.cells].forEach((cell, index) => {
      if (cell.tagName === 'TH') {
        cell.setAttribute('role', row.parentElement?.tagName === 'THEAD' ? 'columnheader' : 'rowheader')
        return
      }
      cell.setAttribute('role', 'cell')
      const name = names[index]
      if (index !== title && name && cell.colSpan === 1 && !cell.classList.contains('actions')) cell.dataset.label = name
      else delete cell.dataset.label
    })
  }
}

export function useCardTables() {
  useEffect(() => {
    const run = () => document.querySelectorAll<HTMLTableElement>('table.data-table').forEach(label)
    run()
    const observer = new MutationObserver(run)
    observer.observe(document.body, { childList: true, subtree: true, characterData: true })
    return () => observer.disconnect()
  }, [])
}
