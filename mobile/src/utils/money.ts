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
