export const WEEKDAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

export const MONTHS = [
  'January', 'February', 'March', 'April', 'May', 'June',
  'July', 'August', 'September', 'October', 'November', 'December',
];

export function pad2(value: number): string {
  return String(value).padStart(2, '0');
}

export function toISO(date: Date): string {
  return `${date.getFullYear()}-${pad2(date.getMonth() + 1)}-${pad2(date.getDate())}`;
}

/** Parse YYYY-MM-DD as a local date at noon (avoids time zone shifts). */
export function parseISO(iso: string): Date {
  const [year, month, day] = iso.split('-').map(Number);
  return new Date(year, (month || 1) - 1, day || 1, 12, 0, 0, 0);
}

export function todayISO(): string {
  return toISO(new Date());
}

export function addDays(iso: string, days: number): string {
  const date = parseISO(iso);
  date.setDate(date.getDate() + days);
  return toISO(date);
}

export function isValidISO(value: string): boolean {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) {
    return false;
  }

  return toISO(parseISO(value)) === value;
}

export function weekdayName(iso: string): string {
  return WEEKDAYS[parseISO(iso).getDay()];
}

/** "Friday, 25 December 2026" */
export function formatLong(iso: string): string {
  const date = parseISO(iso);
  return `${WEEKDAYS[date.getDay()]}, ${date.getDate()} ${MONTHS[date.getMonth()]} ${date.getFullYear()}`;
}

/** "25 December 2026" */
export function formatDayMonth(iso: string): string {
  const date = parseISO(iso);
  return `${date.getDate()} ${MONTHS[date.getMonth()]} ${date.getFullYear()}`;
}

/** "25 Dec" */
export function formatShort(iso: string): string {
  const date = parseISO(iso);
  return `${date.getDate()} ${MONTHS[date.getMonth()].slice(0, 3)}`;
}

export type CalendarCell = { iso: string | null; day: number | null };

/** Weeks start on Monday. */
export function monthMatrix(year: number, month: number): CalendarCell[] {
  const first = new Date(year, month - 1, 1, 12);
  const daysInMonth = new Date(year, month, 0, 12).getDate();
  const lead = (first.getDay() + 6) % 7;
  const cells: CalendarCell[] = [];

  for (let i = 0; i < lead; i++) {
    cells.push({ iso: null, day: null });
  }

  for (let day = 1; day <= daysInMonth; day++) {
    cells.push({ iso: `${year}-${pad2(month)}-${pad2(day)}`, day });
  }

  while (cells.length % 7 !== 0) {
    cells.push({ iso: null, day: null });
  }

  return cells;
}

export function monthYearLabel(monthYear: string): { month: string; year: string } {
  const match = /^([A-Za-z]{3})(\d{4})$/.exec(monthYear);

  if (!match) {
    return { month: monthYear, year: '' };
  }

  const index = ['JAN', 'FEB', 'MAR', 'APR', 'MAY', 'JUN', 'JUL', 'AUG', 'SEP', 'OCT', 'NOV', 'DEC'].indexOf(
    match[1].toUpperCase(),
  );

  return { month: index >= 0 ? MONTHS[index] : match[1], year: match[2] };
}

export function fileSize(bytes: number): string {
  if (bytes >= 1024 * 1024) {
    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
  }

  return `${Math.max(1, Math.round(bytes / 1024))} KB`;
}
