export type DecimalString = string;

export function formatInr(amount: DecimalString | null): string {
  if (amount === null || amount.trim() === '') {
    return '—';
  }
  const trimmed = amount.trim();
  if (!/^-?\d+(\.\d+)?$/.test(trimmed)) {
    return trimmed;
  }
  const negative = trimmed.startsWith('-');
  const unsigned = negative ? trimmed.slice(1) : trimmed;
  const [whole, fraction] = unsigned.split('.');
  const grouped = groupIndian(whole);
  const suffix = fraction !== undefined ? `.${fraction}` : '';
  return `${negative ? '-' : ''}₹${grouped}${suffix}`;
}

function groupIndian(whole: string): string {
  if (whole.length <= 3) {
    return whole;
  }
  const last3 = whole.slice(-3);
  let rest = whole.slice(0, -3);
  const parts: string[] = [];
  while (rest.length > 2) {
    parts.unshift(rest.slice(-2));
    rest = rest.slice(0, -2);
  }
  if (rest.length > 0) {
    parts.unshift(rest);
  }
  return `${parts.join(',')},${last3}`;
}

export function formatBusinessDate(iso: string | null, locale: 'en' | 'hi' | 'gu'): string {
  if (!iso) {
    return '—';
  }
  const date = new Date(iso);
  if (Number.isNaN(date.getTime())) {
    return iso;
  }
  const intlLocale = locale === 'hi' ? 'hi-IN' : locale === 'gu' ? 'gu-IN' : 'en-IN';
  return new Intl.DateTimeFormat(intlLocale, {
    dateStyle: 'medium',
    timeZone: 'Asia/Kolkata',
  }).format(date);
}

/** Litres (to 3 places) × rate (to 2 places) in rupees, without floating point. The server decides the saved figure. */
export function multiplyAmount(quantity: string, rate: string): string | null {
  const scaled = (value: string, places: number): bigint | null => {
    const match = /^(\d+)(?:\.(\d*))?$/.exec(value.trim());
    if (!match || (match[2] ?? '').length > places) {
      return null;
    }
    return BigInt(match[1] + (match[2] ?? '').padEnd(places, '0'));
  };
  const left = scaled(quantity, 3);
  const right = scaled(rate, 2);
  if (left === null || right === null) {
    return null;
  }
  const paise = (left * right + BigInt(500)) / BigInt(1000);
  const digits = paise.toString().padStart(3, '0');
  return `${digits.slice(0, -2)}.${digits.slice(-2)}`;
}

/**
 * Litres (3 decimals) for a bill total at a rate. Litres are stored to 3 decimals and the amount is
 * litres × rate rounded to paise, so the nearest litres whose amount comes closest to the bill is used.
 */
export function litresForAmount(total: string, rate: string): string | null {
  const paise = (value: string): bigint | null => {
    const match = /^(\d+)(?:\.(\d{0,2}))?$/.exec(value.trim());
    return match ? BigInt(match[1] + (match[2] ?? '').padEnd(2, '0')) : null;
  };
  const bill = paise(total);
  const perLitre = paise(rate);
  if (bill === null || perLitre === null || perLitre === BigInt(0) || bill === BigInt(0)) {
    return null;
  }
  const floor = (bill * BigInt(1000)) / perLitre;
  const asText = (milli: bigint) => {
    const digits = milli.toString().padStart(4, '0');
    return `${digits.slice(0, -3)}.${digits.slice(-3)}`;
  };
  const gap = (milli: bigint) => {
    const amount = multiplyAmount(asText(milli), rate);
    const diff = amount === null ? null : (paise(amount) ?? BigInt(0)) - bill;
    return diff === null ? null : diff < BigInt(0) ? -diff : diff;
  };
  const candidates = [floor, floor + BigInt(1)].filter((milli) => milli > BigInt(0));
  let best: bigint | null = null;
  for (const milli of candidates) {
    const distance = gap(milli);
    if (distance !== null && (best === null || distance < (gap(best) ?? distance + BigInt(1)))) best = milli;
  }
  return best === null ? null : asText(best);
}
