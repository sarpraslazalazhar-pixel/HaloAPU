import { z } from 'zod';

import type {
  DailyPrayerSchedule,
  DzikirCountEntry,
  DzikirPeriod,
  PrayerCity,
  QuranBookmark,
  QuranDisplaySettings,
  QuranLastRead,
  SurahDetail,
  SurahSummary,
} from '@/types/ibadah';

export const DEFAULT_PRAYER_CITY: PrayerCity = {
  id: '1301',
  lokasi: 'KOTA JAKARTA',
};

export const DEFAULT_QURAN_DISPLAY_SETTINGS: QuranDisplaySettings = {
  arabicSize: 28,
  showLatin: true,
  showTranslation: true,
  showTajwid: true,
};

export const MAX_CACHED_SURAHS = 15;

const STORAGE_KEYS = {
  selectedCity: 'haloapu.ibadah.selectedCity',
  monthlySchedulePrefix: 'haloapu.ibadah.prayerSchedule.',
  dzikirCountsPrefix: 'haloapu.ibadah.dzikirCounts.',
  quranSurahList: 'haloapu.ibadah.quran.surahList',
  quranSurahDetailPrefix: 'haloapu.ibadah.quran.surah.',
  quranSurahIndex: 'haloapu.ibadah.quran.surahIndex',
  quranLastRead: 'haloapu.ibadah.quran.lastRead',
  quranBookmarks: 'haloapu.ibadah.quran.bookmarks',
  quranDisplaySettings: 'haloapu.ibadah.quran.displaySettings',
} as const;

const MAX_CACHED_MONTHS = 2;

const prayerCitySchema = z.object({
  id: z.string().min(1),
  lokasi: z.string().min(1),
});

const dailyPrayerScheduleSchema = z.object({
  dateKey: z.string().min(1),
  tanggalLabel: z.string(),
  imsak: z.string(),
  subuh: z.string(),
  terbit: z.string(),
  dhuha: z.string(),
  dzuhur: z.string(),
  ashar: z.string(),
  maghrib: z.string(),
  isya: z.string(),
});

const monthlyScheduleEnvelopeSchema = z.object({
  cachedAt: z.number(),
  schedules: z.array(dailyPrayerScheduleSchema),
});

const dzikirCountEntrySchema = z.object({
  itemId: z.number(),
  count: z.number(),
});

const dzikirCountsEnvelopeSchema = z.object({
  dateKey: z.string().min(1),
  entries: z.array(dzikirCountEntrySchema),
});

const surahSummarySchema = z.object({
  nomor: z.number(),
  nama: z.string(),
  namaLatin: z.string(),
  jumlahAyat: z.number(),
  tempatTurun: z.string(),
  arti: z.string(),
  deskripsi: z.string(),
});

const ayahItemSchema = z.object({
  nomorAyat: z.number(),
  teksArab: z.string(),
  teksLatin: z.string(),
  teksIndonesia: z.string(),
});

const surahDetailSchema = z.object({
  summary: surahSummarySchema,
  ayat: z.array(ayahItemSchema),
  nextSurahNomor: z.number().nullable(),
  nextSurahNamaLatin: z.string().nullable(),
  prevSurahNomor: z.number().nullable(),
  prevSurahNamaLatin: z.string().nullable(),
});

const quranLastReadSchema = z.object({
  surahNomor: z.number(),
  surahNamaLatin: z.string(),
  surahNamaArab: z.string(),
  ayahNomor: z.number(),
  updatedAt: z.string(),
});

const quranBookmarkSchema = z.object({
  key: z.string(),
  surahNomor: z.number(),
  surahNamaLatin: z.string(),
  ayahNomor: z.number(),
  teksArab: z.string(),
  teksIndonesia: z.string(),
  createdAt: z.string(),
});

const quranDisplaySettingsSchema = z.object({
  arabicSize: z.number().min(22).max(36),
  showLatin: z.boolean(),
  showTranslation: z.boolean(),
  showTajwid: z.boolean(),
});

export interface QuranCacheStats {
  count: number;
  approxBytes: number;
}

const surahIndexSchema = z.array(z.number());

function getLocalStorage(): Storage | null {
  if (typeof window === 'undefined') {
    return null;
  }

  try {
    return window.localStorage;
  } catch {
    return null;
  }
}

function readRawItem(key: string): string | null {
  const storage = getLocalStorage();

  if (storage === null) {
    return null;
  }

  try {
    return storage.getItem(key);
  } catch {
    return null;
  }
}

function writeRawItem(key: string, value: string): boolean {
  const storage = getLocalStorage();

  if (storage === null) {
    return false;
  }

  try {
    storage.setItem(key, value);

    return true;
  } catch {
    return false;
  }
}

function removeRawItem(key: string): void {
  const storage = getLocalStorage();

  if (storage === null) {
    return;
  }

  try {
    storage.removeItem(key);
  } catch {
    // Ignore storage removal errors in restricted environments.
  }
}

function listStorageKeysWithPrefix(prefix: string): string[] {
  const storage = getLocalStorage();

  if (storage === null) {
    return [];
  }

  const keys: string[] = [];

  try {
    for (let index = 0; index < storage.length; index += 1) {
      const key = storage.key(index);

      if (key !== null && key.startsWith(prefix)) {
        keys.push(key);
      }
    }
  } catch {
    return [];
  }

  return keys;
}

function getTodayDateKey(dateKey?: string): string {
  if (dateKey !== undefined && dateKey.trim() !== '') {
    return dateKey.trim();
  }

  const now = new Date();

  try {
    const parts = new Intl.DateTimeFormat('en-CA', {
      timeZone: 'Asia/Jakarta',
      year: 'numeric',
      month: '2-digit',
      day: '2-digit',
    }).formatToParts(now);

    const year = parts.find((part) => part.type === 'year')?.value;
    const month = parts.find((part) => part.type === 'month')?.value;
    const day = parts.find((part) => part.type === 'day')?.value;

    if (year && month && day) {
      return `${year}-${month}-${day}`;
    }
  } catch {
    // Fallback to device local date if Intl timezone data is unavailable.
  }

  const year = now.getFullYear();
  const month = String(now.getMonth() + 1).padStart(2, '0');
  const day = String(now.getDate()).padStart(2, '0');

  return `${year}-${month}-${day}`;
}

function buildMonthlyScheduleKey(cityId: string, year: number, month: number): string {
  return `${STORAGE_KEYS.monthlySchedulePrefix}${cityId}.${year}-${String(month).padStart(2, '0')}`;
}

function pruneOldMonthlySchedules(keepLimit: number): void {
  const keys = listStorageKeysWithPrefix(STORAGE_KEYS.monthlySchedulePrefix);

  if (keys.length <= keepLimit) {
    return;
  }

  const entries: Array<{ key: string; cachedAt: number }> = [];

  for (const key of keys) {
    const raw = readRawItem(key);

    if (raw === null) {
      removeRawItem(key);
      continue;
    }

    try {
      const parsed = monthlyScheduleEnvelopeSchema.safeParse(JSON.parse(raw));

      if (parsed.success) {
        entries.push({ key, cachedAt: parsed.data.cachedAt });
      } else {
        removeRawItem(key);
      }
    } catch {
      removeRawItem(key);
    }
  }

  entries.sort((left, right) => right.cachedAt - left.cachedAt);

  for (let index = keepLimit; index < entries.length; index += 1) {
    const entry = entries[index];

    if (entry !== undefined) {
      removeRawItem(entry.key);
    }
  }
}

function buildDzikirPeriodPrefix(period: DzikirPeriod): string {
  return `${STORAGE_KEYS.dzikirCountsPrefix}${period}.`;
}

function pruneStaleDzikirCounts(period: DzikirPeriod, activeDateKey: string): void {
  const prefix = buildDzikirPeriodPrefix(period);
  const activeKey = `${prefix}${activeDateKey}`;
  const keys = listStorageKeysWithPrefix(prefix);

  for (const key of keys) {
    if (key !== activeKey) {
      removeRawItem(key);
    }
  }
}

function readSurahIndex(): number[] {
  const raw = readRawItem(STORAGE_KEYS.quranSurahIndex);

  if (raw === null) {
    return [];
  }

  try {
    const parsed = surahIndexSchema.safeParse(JSON.parse(raw));

    return parsed.success ? parsed.data : [];
  } catch {
    return [];
  }
}

function writeSurahIndex(indexList: number[]): void {
  writeRawItem(STORAGE_KEYS.quranSurahIndex, JSON.stringify(indexList));
}

function touchSurahInIndex(nomor: number): void {
  const current = readSurahIndex();
  const next: number[] = [nomor];

  for (const item of current) {
    if (item !== nomor) {
      next.push(item);
    }
  }

  while (next.length > MAX_CACHED_SURAHS) {
    const evicted = next.pop();

    if (evicted !== undefined) {
      removeRawItem(`${STORAGE_KEYS.quranSurahDetailPrefix}${evicted}`);
    }
  }

  writeSurahIndex(next);
}

export function getSelectedCity(): PrayerCity {
  const raw = readRawItem(STORAGE_KEYS.selectedCity);

  if (raw === null) {
    return DEFAULT_PRAYER_CITY;
  }

  try {
    const parsed = prayerCitySchema.safeParse(JSON.parse(raw));

    return parsed.success ? parsed.data : DEFAULT_PRAYER_CITY;
  } catch {
    return DEFAULT_PRAYER_CITY;
  }
}

export function setSelectedCity(city: PrayerCity): void {
  writeRawItem(STORAGE_KEYS.selectedCity, JSON.stringify(city));
}

export function getCachedMonthlySchedule(
  cityId: string,
  year: number,
  month: number,
): DailyPrayerSchedule[] | null {
  const key = buildMonthlyScheduleKey(cityId, year, month);
  const raw = readRawItem(key);

  if (raw === null) {
    return null;
  }

  try {
    const parsed = monthlyScheduleEnvelopeSchema.safeParse(JSON.parse(raw));

    return parsed.success ? parsed.data.schedules : null;
  } catch {
    return null;
  }
}

export function getCachedScheduleForDate(
  cityId: string,
  date: Date,
): DailyPrayerSchedule | null {
  const year = date.getFullYear();

  const month = date.getMonth() + 1;

  const day = date.getDate();

  const targetDateKey = `${year}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`;

  const monthly = getCachedMonthlySchedule(cityId, year, month);

  if (monthly === null) {
    return null;
  }

  for (const schedule of monthly) {
    if (schedule.dateKey === targetDateKey) {
      return schedule;
    }
  }

  return null;
}

export function setCachedMonthlySchedule(
  cityId: string,
  year: number,
  month: number,
  schedules: DailyPrayerSchedule[],
): void {
  const key = buildMonthlyScheduleKey(cityId, year, month);

  const payload = JSON.stringify({
    cachedAt: Date.now(),
    schedules,
  });

  if (!writeRawItem(key, payload)) {
    pruneOldMonthlySchedules(1);
    writeRawItem(key, payload);
  }

  pruneOldMonthlySchedules(MAX_CACHED_MONTHS);
}

export function loadDailyDzikirCounts(period: DzikirPeriod, dateKey?: string): DzikirCountEntry[] {
  const activeDateKey = getTodayDateKey(dateKey);
  pruneStaleDzikirCounts(period, activeDateKey);

  const activeKey = `${buildDzikirPeriodPrefix(period)}${activeDateKey}`;
  const raw = readRawItem(activeKey);

  if (raw === null) {
    return [];
  }

  try {
    const parsed = dzikirCountsEnvelopeSchema.safeParse(JSON.parse(raw));

    if (!parsed.success || parsed.data.dateKey !== activeDateKey) {
      removeRawItem(activeKey);

      return [];
    }

    return parsed.data.entries;
  } catch {
    removeRawItem(activeKey);

    return [];
  }
}

export function saveDailyDzikirCounts(
  period: DzikirPeriod,
  entries: DzikirCountEntry[],
  dateKey?: string,
): void {
  const activeDateKey = getTodayDateKey(dateKey);
  pruneStaleDzikirCounts(period, activeDateKey);

  const activeKey = `${buildDzikirPeriodPrefix(period)}${activeDateKey}`;

  writeRawItem(
    activeKey,
    JSON.stringify({
      dateKey: activeDateKey,
      entries,
    }),
  );
}

export function getCachedSurahList(): SurahSummary[] | null {
  const raw = readRawItem(STORAGE_KEYS.quranSurahList);

  if (raw === null) {
    return null;
  }

  try {
    const parsed = z.array(surahSummarySchema).safeParse(JSON.parse(raw));

    return parsed.success ? parsed.data : null;
  } catch {
    return null;
  }
}

export function setCachedSurahList(list: SurahSummary[]): void {
  writeRawItem(STORAGE_KEYS.quranSurahList, JSON.stringify(list));
}

export function getCachedSurahDetail(nomor: number): SurahDetail | null {
  const key = `${STORAGE_KEYS.quranSurahDetailPrefix}${nomor}`;
  const raw = readRawItem(key);

  if (raw === null) {
    return null;
  }

  try {
    const parsed = surahDetailSchema.safeParse(JSON.parse(raw));

    if (!parsed.success) {
      removeRawItem(key);

      return null;
    }

    touchSurahInIndex(nomor);

    return parsed.data;
  } catch {
    removeRawItem(key);

    return null;
  }
}

export function setCachedSurahDetail(detail: SurahDetail): void {
  const nomor = detail.summary.nomor;
  const key = `${STORAGE_KEYS.quranSurahDetailPrefix}${nomor}`;
  const serialized = JSON.stringify(detail);

  if (!writeRawItem(key, serialized)) {
    const current = readSurahIndex();
    const oldest = current.pop();

    if (oldest !== undefined) {
      removeRawItem(`${STORAGE_KEYS.quranSurahDetailPrefix}${oldest}`);
      writeSurahIndex(current);
    }

    writeRawItem(key, serialized);
  }

  touchSurahInIndex(nomor);
}

export function getQuranCacheStats(): QuranCacheStats {
  const keys = listStorageKeysWithPrefix(STORAGE_KEYS.quranSurahDetailPrefix);
  let count = 0;
  let approxBytes = 0;

  for (const key of keys) {
    const raw = readRawItem(key);

    if (raw !== null) {
      count += 1;
      approxBytes += raw.length * 2;
    }
  }

  return { count, approxBytes };
}

export function clearQuranSurahCache(): void {
  const keys = listStorageKeysWithPrefix(STORAGE_KEYS.quranSurahDetailPrefix);

  for (const key of keys) {
    removeRawItem(key);
  }

  removeRawItem(STORAGE_KEYS.quranSurahIndex);
}

export function getQuranLastRead(): QuranLastRead | null {
  const raw = readRawItem(STORAGE_KEYS.quranLastRead);

  if (raw === null) {
    return null;
  }

  try {
    const parsed = quranLastReadSchema.safeParse(JSON.parse(raw));

    return parsed.success ? parsed.data : null;
  } catch {
    return null;
  }
}

export function setQuranLastRead(lastRead: QuranLastRead): void {
  writeRawItem(STORAGE_KEYS.quranLastRead, JSON.stringify(lastRead));
}

export function getQuranBookmarks(): QuranBookmark[] {
  const raw = readRawItem(STORAGE_KEYS.quranBookmarks);

  if (raw === null) {
    return [];
  }

  try {
    const parsed = z.array(quranBookmarkSchema).safeParse(JSON.parse(raw));

    return parsed.success ? parsed.data : [];
  } catch {
    return [];
  }
}

export function toggleQuranBookmark(input: {
  surahNomor: number;
  surahNamaLatin: string;
  ayahNomor: number;
  teksArab: string;
  teksIndonesia: string;
}): QuranBookmark[] {
  const targetKey = `${input.surahNomor}:${input.ayahNomor}`;
  const current = getQuranBookmarks();
  const next: QuranBookmark[] = [];
  let removed = false;

  for (const item of current) {
    if (item.key === targetKey) {
      removed = true;
    } else {
      next.push(item);
    }
  }

  if (!removed) {
    next.unshift({
      key: targetKey,
      surahNomor: input.surahNomor,
      surahNamaLatin: input.surahNamaLatin,
      ayahNomor: input.ayahNomor,
      teksArab: input.teksArab,
      teksIndonesia: input.teksIndonesia,
      createdAt: new Date().toISOString(),
    });
  }

  writeRawItem(STORAGE_KEYS.quranBookmarks, JSON.stringify(next));

  return next;
}

export function getQuranDisplaySettings(): QuranDisplaySettings {
  const raw = readRawItem(STORAGE_KEYS.quranDisplaySettings);

  if (raw === null) {
    return DEFAULT_QURAN_DISPLAY_SETTINGS;
  }

  try {
    const parsed = quranDisplaySettingsSchema.safeParse(JSON.parse(raw));

    return parsed.success ? parsed.data : DEFAULT_QURAN_DISPLAY_SETTINGS;
  } catch {
    return DEFAULT_QURAN_DISPLAY_SETTINGS;
  }
}

export function setQuranDisplaySettings(settings: QuranDisplaySettings): void {
  const clampedSize = Math.min(36, Math.max(22, Math.round(settings.arabicSize)));

  writeRawItem(
    STORAGE_KEYS.quranDisplaySettings,
    JSON.stringify({
      arabicSize: clampedSize,
      showLatin: settings.showLatin,
      showTranslation: settings.showTranslation,
      showTajwid: settings.showTajwid,
    }),
  );
}
