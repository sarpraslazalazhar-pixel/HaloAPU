import type { DailyPrayerSchedule, DzikirPeriod } from '../types/ibadah.ts';

export function parseTimeMinutes(timeStr: string): number | null {
  const match = /^(\d{1,2}):(\d{2})/.exec(timeStr.trim());

  if (!match) {
    return null;
  }

  const hours = Number(match[1]);

  const minutes = Number(match[2]);

  if (
    Number.isNaN(hours) ||
    Number.isNaN(minutes) ||
    hours < 0 ||
    hours > 23 ||
    minutes < 0 ||
    minutes > 59
  ) {
    return null;
  }

  return hours * 60 + minutes;
}

/**
 * Menentukan periode Dzikir Pagi vs Petang berdasarkan waktu Subuh & Ashar
 * pada jadwal shalat hari ini (fallback 04:00-15:00 bila jadwal belum tersedia).
 */
export function resolveDzikirPeriodForSchedule(
  now: Date,
  schedule?: DailyPrayerSchedule | null,
): DzikirPeriod {
  const nowMinutes = now.getHours() * 60 + now.getMinutes();

  if (schedule !== undefined && schedule !== null) {
    const subuhMinutes = parseTimeMinutes(schedule.subuh);

    const asharMinutes = parseTimeMinutes(schedule.ashar);

    if (subuhMinutes !== null && asharMinutes !== null && asharMinutes > subuhMinutes) {
      return nowMinutes >= subuhMinutes && nowMinutes < asharMinutes ? 'pagi' : 'petang';
    }
  }

  const hour = now.getHours();

  return hour >= 4 && hour < 15 ? 'pagi' : 'petang';
}
