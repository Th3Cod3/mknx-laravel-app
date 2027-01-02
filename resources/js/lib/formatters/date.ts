type DateFormatOptions = Pick<Intl.DateTimeFormatOptions, 'timeZone'> & {
  locale?: Intl.LocalesArgument;
};

export function formatDate(
  value: Date | string | null | undefined,
  format: 'date' | 'datetime' = 'date',
  { locale = 'en-GB', timeZone }: DateFormatOptions = {}
): string | null {
  if (!value) {
    return null;
  }

  const dateOnly = typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value);
  const date = typeof value === 'string' ? new Date(value) : value;

  if (Number.isNaN(date.getTime()) || (dateOnly && date.toISOString().slice(0, 10) !== value)) {
    return null;
  }

  // Calendar dates are not instants and must not shift across time zones.
  const options: Intl.DateTimeFormatOptions = {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    timeZone: dateOnly ? 'UTC' : timeZone,
  };

  if (format === 'datetime') {
    return date.toLocaleString(locale, { ...options, hour: '2-digit', minute: '2-digit' });
  }

  return date.toLocaleDateString(locale, options);
}
