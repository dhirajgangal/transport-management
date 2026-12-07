/** Storage sizes for display. Below a tenth of a GB the exact byte count is kept. */
export function formatBytes(bytes: number) {
  const gb = bytes / 1073741824
  return gb >= 0.1 ? `${Number(gb.toFixed(1))} GB` : `${bytes} B`
}
