import type { TFunction } from 'i18next';

import type { Fact } from '@/components/FactRows';
import type { LocaleCode } from '@/i18n/resources';
import type { FieldDef, MasterDefinition } from '@/features/masters/catalog';
import { asRecord } from '@/features/masters/contract';
import type { NamedOption } from '@/features/masters/masterApi';
import { valueLabel } from '@/features/shared/labels';
import { parseDateValue } from '@/utils/dates';
import { formatBusinessDate, formatInr } from '@/utils/money';

const MONEY = /(_amount|_balance|_limit|_rate)$/;

export function isDateField(key: string): boolean {
  return key.endsWith('_on') || key.endsWith('_date');
}

/** A stored `YYYY-MM-DD` or timestamp as the reader's date. Anything else is shown as sent. */
export function readableDate(value: string, locale: LocaleCode): string {
  if (parseDateValue(value) || /^\d{4}-\d{2}-\d{2}T/.test(value)) {
    return formatBusinessDate(value, locale);
  }
  return value;
}

/** The name behind a stored id: from the record when it carries it, else from the dropdown list. */
function referenceName(row: Record<string, unknown>, field: FieldDef, options: Record<string, NamedOption[]> | undefined): string {
  const nested = asRecord(row[field.key.replace(/_id$/, '')]);
  const name = nested?.name ?? nested?.registration_number;
  if (typeof name === 'string' && name !== '') {
    return name;
  }
  const choice = field.optionsFrom ? options?.[field.optionsFrom]?.find((item) => item.id === Number(row[field.key])) : undefined;
  return choice?.label ?? '';
}

/** Every stored field a role may see, worded for people. The name in the header is not repeated. */
export function recordFacts(
  definition: MasterDefinition,
  row: Record<string, unknown>,
  input: { role: string; locale: LocaleCode; t: TFunction; options?: Record<string, NamedOption[]> },
): Fact[] {
  const { role, locale, t, options } = input;
  const heading = definition.title(row);
  return definition.fields.flatMap((field) => {
    if ((field.restricted && role === 'driver') || field.key === definition.statusField) {
      return [];
    }
    const raw = row[field.key];
    if (raw === null || raw === undefined || raw === '') {
      return [];
    }
    const text = String(raw);
    if (text === heading) {
      return [];
    }
    const option = field.options?.find((item) => item.value === text);
    const value = option
      ? t(option.labelKey)
      : field.optionsFrom
        ? referenceName(row, field, options) || text
        : MONEY.test(field.key)
          ? formatInr(text)
          : isDateField(field.key)
            ? readableDate(text, locale)
            : field.key === 'fuel_type' || field.key === 'capacity_unit'
              ? valueLabel(t, text)
              : text;
    return [{ label: t(field.labelKey), value }];
  });
}
