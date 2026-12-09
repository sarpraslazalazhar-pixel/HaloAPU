import type { FormField } from '@/types';

export interface DateFieldBounds {
  minDate?: string;
  maxDate?: string;
  minDateLabel?: string;
  maxDateLabel?: string;
}

export type DateFieldRangeMode = 'submission_month' | 'future_only' | 'unrestricted';

type DateFieldRule = Pick<FormField, 'tipe_field' | 'restrict_to_submission_month' | 'allow_past_dates'>;

type DateValueInput = string | number | boolean | string[] | File | File[] | null | undefined;

const INDONESIAN_SHORT_MONTHS = [
  'Jan',
  'Feb',
  'Mar',
  'Apr',
  'Mei',
  'Jun',
  'Jul',
  'Agu',
  'Sep',
  'Okt',
  'Nov',
  'Des',
];

const APP_TIMEZONE = 'Asia/Jakarta';

interface ParsedCalendarDay {
  year: number;
  month: number;
  day: number;
}

function extractJakartaCalendarDay(date: Date): ParsedCalendarDay {
  try {
    const parts = new Intl.DateTimeFormat('en-CA', {
      timeZone: APP_TIMEZONE,
      year: 'numeric',
      month: '2-digit',
      day: '2-digit',
    }).formatToParts(date);

    const yearPart = parts.find((part) => part.type === 'year')?.value;
    const monthPart = parts.find((part) => part.type === 'month')?.value;
    const dayPart = parts.find((part) => part.type === 'day')?.value;

    if (yearPart && monthPart && dayPart) {
      return {
        year: Number(yearPart),
        month: Number(monthPart) - 1,
        day: Number(dayPart),
      };
    }
  } catch {
    // Fallback to device local clock if Intl timezone data is unavailable.
  }

  return {
    year: date.getFullYear(),
    month: date.getMonth(),
    day: date.getDate(),
  };
}

function parseReferenceDay(referenceDate?: string | null): ParsedCalendarDay {
  const trimmed = referenceDate ? referenceDate.trim() : '';

  if (trimmed !== '') {
    const ymdMatch = /^(\d{4})-(\d{2})-(\d{2})$/.exec(trimmed);

    if (ymdMatch) {
      return {
        year: Number(ymdMatch[1]),
        month: Number(ymdMatch[2]) - 1,
        day: Number(ymdMatch[3]),
      };
    }

    const parsed = new Date(trimmed);

    if (!Number.isNaN(parsed.getTime())) {
      return extractJakartaCalendarDay(parsed);
    }
  }

  return extractJakartaCalendarDay(new Date());
}

function formatYmd(year: number, monthIndex: number, day: number): string {
  return `${year}-${String(monthIndex + 1).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
}

function formatIndonesianDate(year: number, monthIndex: number, day: number): string {
  const monthLabel = INDONESIAN_SHORT_MONTHS[monthIndex] ?? '';

  return `${String(day).padStart(2, '0')} ${monthLabel} ${year}`;
}

function isValidCalendarDate(year: number, monthIndex: number, day: number): boolean {
  if (monthIndex < 0 || monthIndex > 11 || day < 1 || day > 31) {
    return false;
  }

  const candidate = new Date(year, monthIndex, day);

  return (
    candidate.getFullYear() === year &&
    candidate.getMonth() === monthIndex &&
    candidate.getDate() === day
  );
}

export function parseStrictDateInput(raw: string): string | null {
  const trimmed = raw.trim();
  const ymd = /^(\d{4})-(\d{2})-(\d{2})$/.exec(trimmed);

  if (ymd) {
    const year = Number(ymd[1]);
    const month = Number(ymd[2]) - 1;
    const day = Number(ymd[3]);

    return isValidCalendarDate(year, month, day) ? formatYmd(year, month, day) : null;
  }

  const dmySlash = /^(\d{2})\/(\d{2})\/(\d{4})$/.exec(trimmed);

  if (dmySlash) {
    const day = Number(dmySlash[1]);
    const month = Number(dmySlash[2]) - 1;
    const year = Number(dmySlash[3]);

    return isValidCalendarDate(year, month, day) ? formatYmd(year, month, day) : null;
  }

  const dmyDash = /^(\d{2})-(\d{2})-(\d{4})$/.exec(trimmed);

  if (dmyDash) {
    const day = Number(dmyDash[1]);
    const month = Number(dmyDash[2]) - 1;
    const year = Number(dmyDash[3]);

    return isValidCalendarDate(year, month, day) ? formatYmd(year, month, day) : null;
  }

  return null;
}

export function isDateFieldPastAllowed(
  field: Pick<FormField, 'tipe_field' | 'allow_past_dates'>,
): boolean {
  return field.tipe_field === 'tanggal' && field.allow_past_dates === true;
}

export function isDateFieldRestrictedToSubmissionMonth(
  field: DateFieldRule,
): boolean {
  return field.tipe_field === 'tanggal'
    && !isDateFieldPastAllowed(field)
    && field.restrict_to_submission_month !== false;
}

export function getDateFieldRangeMode(field: DateFieldRule): DateFieldRangeMode {
  if (isDateFieldPastAllowed(field)) {
    return 'unrestricted';
  }

  return isDateFieldRestrictedToSubmissionMonth(field) ? 'submission_month' : 'future_only';
}

export function getDateFieldBounds(
  field: DateFieldRule,
  referenceDate?: string | null,
): DateFieldBounds {
  if (isDateFieldPastAllowed(field)) {
    return {};
  }

  const { year, month, day } = parseReferenceDay(referenceDate);
  const minDate = formatYmd(year, month, day);
  const minDateLabel = formatIndonesianDate(year, month, day);

  if (!isDateFieldRestrictedToSubmissionMonth(field)) {
    return {
      minDate,
      minDateLabel,
    };
  }

  const lastDayOfMonth = new Date(year, month + 1, 0).getDate();

  return {
    minDate,
    maxDate: formatYmd(year, month, lastDayOfMonth),
    minDateLabel,
    maxDateLabel: formatIndonesianDate(year, month, lastDayOfMonth),
  };
}

export function validateDateFieldValue(
  field: Pick<FormField, 'label' | 'tipe_field' | 'restrict_to_submission_month' | 'allow_past_dates'>,
  value: DateValueInput,
  referenceDate?: string | null,
  isEdit = false,
): string | null {
  if (field.tipe_field !== 'tanggal') {
    return null;
  }

  if (value === null || value === undefined || value === '') {
    return null;
  }

  if (Array.isArray(value) || value instanceof File || value === true || value === false) {
    return `Format tanggal pada field "${field.label}" tidak valid.`;
  }

  const raw = String(value).trim();

  if (raw === '') {
    return null;
  }

  const normalized = parseStrictDateInput(raw);

  if (!normalized) {
    return `Format tanggal pada field "${field.label}" tidak valid.`;
  }

  const bounds = getDateFieldBounds(field, referenceDate);

  if (bounds.minDate && normalized < bounds.minDate) {
    return isEdit
      ? `Tanggal pada field "${field.label}" tidak boleh sebelum tanggal pengajuan tiket (${bounds.minDateLabel}).`
      : `Tanggal pada field "${field.label}" tidak boleh sebelum hari ini (${bounds.minDateLabel}).`;
  }

  if (bounds.maxDate && normalized > bounds.maxDate) {
    return `Tanggal pada field "${field.label}" tidak boleh melewati akhir bulan pengajuan (${bounds.maxDateLabel}).`;
  }

  return null;
}
