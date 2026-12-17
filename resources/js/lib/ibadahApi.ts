import { z } from 'zod';

import {
  getCachedMonthlySchedule,
  getCachedSurahDetail,
  getCachedSurahList,
  setCachedMonthlySchedule,
  setCachedSurahDetail,
  setCachedSurahList,
} from '@/lib/ibadahStorage';
import type {
  AyahItem,
  DailyPrayerSchedule,
  NextPrayerInfo,
  PrayerCity,
  SurahDetail,
  SurahSummary,
} from '@/types/ibadah';
import { parseTimeMinutes, resolveDzikirPeriodForSchedule } from '@/lib/ibadahPeriod';
import {
  matchPrayerCityFromHints,
  parseBigDataCloudReverseGeocode,
  parseNominatimReverseGeocode,
} from '@/lib/ibadahLocation';
import type { ReverseGeocodeResult } from '@/lib/ibadahLocation';

export { resolveDzikirPeriodForSchedule };

const MYQURAN_BASE_URL = 'https://api.myquran.com/v2/sholat';

const EQURAN_BASE_URL = 'https://equran.id/api/v2';

const BIGDATACLOUD_REVERSE_URL = 'https://api.bigdatacloud.net/data/reverse-geocode-client';

const NOMINATIM_REVERSE_URL = 'https://nominatim.openstreetmap.org/reverse';

export const FALLBACK_POPULAR_CITIES: readonly PrayerCity[] = [
  { id: '1301', lokasi: 'KOTA JAKARTA' },
  { id: '1302', lokasi: 'KAB. KEPULAUAN SERIBU' },
  { id: '1219', lokasi: 'KOTA BANDUNG' },
  { id: '1201', lokasi: 'KAB. BANDUNG' },
  { id: '1638', lokasi: 'KOTA SURABAYA' },
  { id: '1433', lokasi: 'KOTA SEMARANG' },
  { id: '1505', lokasi: 'KOTA YOGYAKARTA' },
  { id: '1504', lokasi: 'KAB. SLEMAN' },
  { id: '0228', lokasi: 'KOTA MEDAN' },
  { id: '2622', lokasi: 'KOTA MAKASSAR' },
  { id: '1709', lokasi: 'KOTA DENPASAR' },
  { id: '0816', lokasi: 'KOTA PALEMBANG' },
  { id: '1221', lokasi: 'KOTA BEKASI' },
  { id: '1203', lokasi: 'KAB. BEKASI' },
  { id: '1222', lokasi: 'KOTA BOGOR' },
  { id: '1204', lokasi: 'KAB. BOGOR' },
  { id: '1225', lokasi: 'KOTA DEPOK' },
  { id: '1107', lokasi: 'KOTA TANGERANG' },
  { id: '1104', lokasi: 'KAB. TANGERANG' },
  { id: '1108', lokasi: 'KOTA TANGERANG SELATAN' },
  { id: '1634', lokasi: 'KOTA MALANG' },
  { id: '1434', lokasi: 'KOTA SURAKARTA' },
  { id: '2308', lokasi: 'KOTA BALIKPAPAN' },
  { id: '2310', lokasi: 'KOTA SAMARINDA' },
  { id: '2113', lokasi: 'KOTA BANJARMASIN' },
  { id: '0119', lokasi: 'KOTA BANDA ACEH' },
  { id: '0314', lokasi: 'KOTA PADANG' },
  { id: '0412', lokasi: 'KOTA PEKANBARU' },
  { id: '1014', lokasi: 'KOTA BANDAR LAMPUNG' },
  { id: '1810', lokasi: 'KOTA MATARAM' },
  { id: '2914', lokasi: 'KOTA MANADO' },
];

const HIJRI_MONTH_NAMES: readonly string[] = [
  'Muharram',
  'Safar',
  "Rabi'ul Awal",
  "Rabi'ul Akhir",
  'Jumadil Awal',
  'Jumadil Akhir',
  'Rajab',
  "Sya'ban",
  'Ramadhan',
  'Syawal',
  'Dzulqaidah',
  'Dzulhijjah',
];

const myQuranCitySchema = z.object({
  id: z.union([z.string(), z.number()]),
  lokasi: z.string(),
});

const myQuranCitiesResponseSchema = z.object({
  status: z.boolean(),
  data: z.array(myQuranCitySchema),
});

const myQuranScheduleRowSchema = z.object({
  tanggal: z.string(),
  imsak: z.string(),
  subuh: z.string(),
  terbit: z.string(),
  dhuha: z.string(),
  dzuhur: z.string(),
  ashar: z.string(),
  maghrib: z.string(),
  isya: z.string(),
  date: z.string().optional(),
});

const myQuranMonthlyResponseSchema = z.object({
  status: z.boolean(),
  data: z.object({
    jadwal: z.array(myQuranScheduleRowSchema),
  }),
});

const equranSurahSummarySchema = z.object({
  nomor: z.number(),
  nama: z.string(),
  namaLatin: z.string(),
  jumlahAyat: z.number(),
  tempatTurun: z.string(),
  arti: z.string(),
  deskripsi: z.string(),
});

const equranSurahListResponseSchema = z.object({
  code: z.number(),
  data: z.array(equranSurahSummarySchema),
});

const equranAyahSchema = z.object({
  nomorAyat: z.number(),
  teksArab: z.string(),
  teksLatin: z.string(),
  teksIndonesia: z.string(),
});

const equranAdjacentSurahSchema = z.union([
  z.object({
    nomor: z.number(),
    namaLatin: z.string(),
  }),
  z.literal(false),
  z.null(),
]);

const equranSurahDetailResponseSchema = z.object({
  code: z.number(),
  data: equranSurahSummarySchema.extend({
    ayat: z.array(equranAyahSchema),
    suratSelanjutnya: equranAdjacentSurahSchema.optional(),
    suratSebelumnya: equranAdjacentSurahSchema.optional(),
  }),
});

let cachedCitiesMemory: PrayerCity[] | null = null;

function filterCities(cities: readonly PrayerCity[], query?: string): PrayerCity[] {
  const normalized = query?.trim().toLowerCase() ?? '';

  if (normalized === '') {
    return [...cities];
  }

  const matched: PrayerCity[] = [];

  for (const city of cities) {
    if (city.lokasi.toLowerCase().includes(normalized) || city.id.toLowerCase().includes(normalized)) {
      matched.push(city);
    }
  }

  return matched;
}

function parseMinutesFromTime(timeStr: string): number | null {
  return parseTimeMinutes(timeStr);
}

function formatCountdownLabel(remainingMinutes: number): string {
  if (remainingMinutes <= 0) {
    return 'Sebentar lagi';
  }

  if (remainingMinutes < 60) {
    return `${remainingMinutes} menit lagi`;
  }

  const hours = Math.floor(remainingMinutes / 60);
  const minutes = remainingMinutes % 60;

  if (minutes === 0) {
    return `${hours} jam lagi`;
  }

  return `${hours} jam ${minutes} menit lagi`;
}

function extractDateKeyFromRow(
  rowDate: string | undefined,
  rowTanggal: string,
  year: number,
  month: number,
  fallbackDayIndex: number,
): string {
  if (rowDate !== undefined && /^\d{4}-\d{2}-\d{2}$/.test(rowDate.trim())) {
    return rowDate.trim();
  }

  const dmyMatch = /(\d{2})\/(\d{2})\/(\d{4})/.exec(rowTanggal);

  if (dmyMatch) {
    return `${dmyMatch[3]}-${dmyMatch[2]}-${dmyMatch[1]}`;
  }

  const monthPadded = String(month).padStart(2, '0');
  const dayPadded = String(fallbackDayIndex + 1).padStart(2, '0');

  return `${year}-${monthPadded}-${dayPadded}`;
}

export function computeNextPrayer(
  today: DailyPrayerSchedule,
  now: Date,
  tomorrow?: DailyPrayerSchedule | null,
): NextPrayerInfo {
  const candidates: Array<{ name: string; time: string }> = [
    { name: 'Subuh', time: today.subuh },
    { name: 'Dzuhur', time: today.dzuhur },
    { name: 'Ashar', time: today.ashar },
    { name: 'Maghrib', time: today.maghrib },
    { name: 'Isya', time: today.isya },
  ];

  const nowTotalSeconds = now.getHours() * 3600 + now.getMinutes() * 60 + now.getSeconds();

  for (const candidate of candidates) {
    const minutesOfDay = parseMinutesFromTime(candidate.time);

    if (minutesOfDay === null) {
      continue;
    }

    const targetTotalSeconds = minutesOfDay * 60;

    if (targetTotalSeconds > nowTotalSeconds) {
      const remainingMinutes = Math.max(1, Math.ceil((targetTotalSeconds - nowTotalSeconds) / 60));

      return {
        name: candidate.name,
        time: candidate.time,
        remainingMinutes,
        countdownLabel: formatCountdownLabel(remainingMinutes),
        isTomorrow: false,
      };
    }
  }

  const nextSubuhTime = tomorrow?.subuh ?? today.subuh;
  const tomorrowSubuhMinutes = parseMinutesFromTime(nextSubuhTime) ?? 4 * 60 + 30;
  const secondsUntilMidnight = 24 * 3600 - nowTotalSeconds;
  const remainingMinutes = Math.max(1, Math.ceil((secondsUntilMidnight + tomorrowSubuhMinutes * 60) / 60));

  return {
    name: 'Subuh',
    time: nextSubuhTime,
    remainingMinutes,
    countdownLabel: formatCountdownLabel(remainingMinutes),
    isTomorrow: true,
  };
}

export function formatDisplayCityName(lokasi: string): string {
  const trimmed = lokasi.trim();

  if (trimmed === '') {
    return 'Kota Jakarta';
  }

  const words = trimmed.split(/\s+/);
  const formatted: string[] = [];

  for (const word of words) {
    const upper = word.toUpperCase();

    if (upper === 'DKI' || upper === 'DIY') {
      formatted.push(upper);
      continue;
    }

    formatted.push(upper.charAt(0) + upper.slice(1).toLowerCase());
  }

  return formatted.join(' ');
}

export function formatHijriDate(date: Date): string {
  const year = date.getFullYear();
  const month = date.getMonth() + 1;
  const day = date.getDate();

  const a = Math.floor((14 - month) / 12);
  const y = year + 4800 - a;
  const m = month + 12 * a - 3;

  const julianDay =
    day +
    Math.floor((153 * m + 2) / 5) +
    365 * y +
    Math.floor(y / 4) -
    Math.floor(y / 100) +
    Math.floor(y / 400) -
    32045;

  const l = julianDay - 1948440 + 10632;
  const n = Math.floor((l - 1) / 10631);
  const l2 = l - 10631 * n + 354;

  const j =
    Math.floor((10985 - l2) / 5316) * Math.floor((50 * l2) / 17719) +
    Math.floor(l2 / 5670) * Math.floor((43 * l2) / 15238);

  const l3 =
    l2 -
    Math.floor((30 - j) / 15) * Math.floor((17719 * j) / 50) -
    Math.floor(j / 16) * Math.floor((15238 * j) / 43) +
    29;

  const hijriMonth = Math.floor((24 * l3) / 709);
  const hijriDay = l3 - Math.floor((709 * hijriMonth) / 24);
  const hijriYear = 30 * n + j - 30;
  const monthName = HIJRI_MONTH_NAMES[hijriMonth - 1] ?? '';

  return `${hijriDay} ${monthName} ${hijriYear} H`;
}

export function shouldShowHeaderBasmalah(surahNomor: number): boolean {
  return surahNomor !== 1 && surahNomor !== 9;
}

export async function fetchPrayerCities(query?: string): Promise<PrayerCity[]> {
  if (cachedCitiesMemory !== null) {
    return filterCities(cachedCitiesMemory, query);
  }

  try {
    const response = await fetch(`${MYQURAN_BASE_URL}/kota/semua`);

    if (!response.ok) {
      return filterCities(FALLBACK_POPULAR_CITIES, query);
    }

    const parsed = myQuranCitiesResponseSchema.safeParse(await response.json());

    if (!parsed.success || !parsed.data.status || parsed.data.data.length === 0) {
      return filterCities(FALLBACK_POPULAR_CITIES, query);
    }

    const cities: PrayerCity[] = [];

    for (const item of parsed.data.data) {
      cities.push({
        id: String(item.id),
        lokasi: item.lokasi,
      });
    }

    cachedCitiesMemory = cities;

    return filterCities(cities, query);
  } catch {
    return filterCities(FALLBACK_POPULAR_CITIES, query);
  }
}

export async function fetchMonthlyPrayerSchedule(
  cityId: string,
  year: number,
  month: number,
): Promise<DailyPrayerSchedule[]> {
  const cached = getCachedMonthlySchedule(cityId, year, month);

  if (cached !== null && cached.length > 0) {
    return cached;
  }

  const monthPadded = String(month).padStart(2, '0');
  const response = await fetch(`${MYQURAN_BASE_URL}/jadwal/${encodeURIComponent(cityId)}/${year}/${monthPadded}`);

  if (!response.ok) {
    throw new Error(`Gagal memuat jadwal shalat (${response.status}).`);
  }

  const parsed = myQuranMonthlyResponseSchema.safeParse(await response.json());

  if (!parsed.success || !parsed.data.status) {
    throw new Error('Format respons jadwal shalat tidak valid.');
  }

  const schedules: DailyPrayerSchedule[] = [];

  for (let index = 0; index < parsed.data.data.jadwal.length; index += 1) {
    const row = parsed.data.data.jadwal[index];

    if (row === undefined) {
      continue;
    }

    schedules.push({
      dateKey: extractDateKeyFromRow(row.date, row.tanggal, year, month, index),
      tanggalLabel: row.tanggal,
      imsak: row.imsak,
      subuh: row.subuh,
      terbit: row.terbit,
      dhuha: row.dhuha,
      dzuhur: row.dzuhur,
      ashar: row.ashar,
      maghrib: row.maghrib,
      isya: row.isya,
    });
  }

  setCachedMonthlySchedule(cityId, year, month, schedules);

  return schedules;
}

export async function fetchScheduleForDate(
  cityId: string,
  date: Date,
): Promise<DailyPrayerSchedule | null> {
  const year = date.getFullYear();
  const month = date.getMonth() + 1;
  const day = date.getDate();
  const targetDateKey = `${year}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`;

  try {
    const schedules = await fetchMonthlyPrayerSchedule(cityId, year, month);

    for (const schedule of schedules) {
      if (schedule.dateKey === targetDateKey) {
        return schedule;
      }
    }

    return null;
  } catch {
    return null;
  }
}

export async function fetchSurahList(): Promise<SurahSummary[]> {
  const cached = getCachedSurahList();

  if (cached !== null && cached.length > 0) {
    return cached;
  }

  const response = await fetch(`${EQURAN_BASE_URL}/surat`);

  if (!response.ok) {
    throw new Error(`Gagal memuat daftar surah (${response.status}).`);
  }

  const parsed = equranSurahListResponseSchema.safeParse(await response.json());

  if (!parsed.success || parsed.data.code !== 200) {
    throw new Error('Format respons daftar surah tidak valid.');
  }

  const summaries: SurahSummary[] = [];

  for (const item of parsed.data.data) {
    summaries.push({
      nomor: item.nomor,
      nama: item.nama,
      namaLatin: item.namaLatin,
      jumlahAyat: item.jumlahAyat,
      tempatTurun: item.tempatTurun,
      arti: item.arti,
      deskripsi: item.deskripsi,
    });
  }

  setCachedSurahList(summaries);

  return summaries;
}

export async function fetchSurahDetail(nomor: number): Promise<SurahDetail> {
  const cached = getCachedSurahDetail(nomor);

  if (cached !== null) {
    return cached;
  }

  const response = await fetch(`${EQURAN_BASE_URL}/surat/${nomor}`);

  if (!response.ok) {
    throw new Error(`Gagal memuat surah ke-${nomor} (${response.status}).`);
  }

  const parsed = equranSurahDetailResponseSchema.safeParse(await response.json());

  if (!parsed.success || parsed.data.code !== 200) {
    throw new Error(`Format respons surah ke-${nomor} tidak valid.`);
  }

  const raw = parsed.data.data;
  const ayat: AyahItem[] = [];

  for (const item of raw.ayat) {
    ayat.push({
      nomorAyat: item.nomorAyat,
      teksArab: item.teksArab,
      teksLatin: item.teksLatin,
      teksIndonesia: item.teksIndonesia,
    });
  }

  const nextSurah =
    raw.suratSelanjutnya !== undefined && raw.suratSelanjutnya !== null && raw.suratSelanjutnya !== false
      ? raw.suratSelanjutnya
      : null;

  const prevSurah =
    raw.suratSebelumnya !== undefined && raw.suratSebelumnya !== null && raw.suratSebelumnya !== false
      ? raw.suratSebelumnya
      : null;

  const detail: SurahDetail = {
    summary: {
      nomor: raw.nomor,
      nama: raw.nama,
      namaLatin: raw.namaLatin,
      jumlahAyat: raw.jumlahAyat,
      tempatTurun: raw.tempatTurun,
      arti: raw.arti,
      deskripsi: raw.deskripsi,
    },
    ayat,
    nextSurahNomor: nextSurah ? nextSurah.nomor : null,
    nextSurahNamaLatin: nextSurah ? nextSurah.namaLatin : null,
    prevSurahNomor: prevSurah ? prevSurah.nomor : null,
    prevSurahNamaLatin: prevSurah ? prevSurah.namaLatin : null,
  };

  setCachedSurahDetail(detail);

  return detail;
}

const bigDataCloudAdminSchema = z.object({
  name: z.string().optional(),
  description: z.string().optional(),
  adminLevel: z.number().optional(),
});

const bigDataCloudResponseSchema = z.object({
  countryCode: z.string().optional(),
  city: z.string().optional(),
  locality: z.string().optional(),
  principalSubdivision: z.string().optional(),
  localityInfo: z
    .object({
      administrative: z.array(bigDataCloudAdminSchema).optional(),
    })
    .optional(),
});

const nominatimResponseSchema = z.object({
  address: z
    .object({
      country_code: z.string().optional(),
      city: z.string().optional(),
      county: z.string().optional(),
      municipality: z.string().optional(),
      state_district: z.string().optional(),
      town: z.string().optional(),
      suburb: z.string().optional(),
      state: z.string().optional(),
    })
    .optional(),
});

export interface PrayerGpsSuccess {
  ok: true;
  city: PrayerCity;
  detectedArea: string | null;
}

export interface PrayerGpsFailure {
  ok: false;
  message: string;
}

export type PrayerGpsDetectionResult = PrayerGpsSuccess | PrayerGpsFailure;

async function reverseGeocodeCoordinates(
  latitude: number,
  longitude: number,
): Promise<ReverseGeocodeResult | null> {
  try {
    const bdcUrl = `${BIGDATACLOUD_REVERSE_URL}?latitude=${encodeURIComponent(String(latitude))}&longitude=${encodeURIComponent(String(longitude))}&localityLanguage=id`;

    const response = await fetch(bdcUrl);

    if (response.ok) {
      const parsed = bigDataCloudResponseSchema.safeParse(await response.json());

      if (parsed.success) {
        const geocode = parseBigDataCloudReverseGeocode(parsed.data);

        if (geocode.hints.length > 0 || geocode.countryCode !== null) {
          return geocode;
        }
      }
    }
  } catch {
    // Fallback ke Nominatim bila BigDataCloud tidak terjangkau.
  }

  try {
    const nomUrl = `${NOMINATIM_REVERSE_URL}?format=jsonv2&lat=${encodeURIComponent(String(latitude))}&lon=${encodeURIComponent(String(longitude))}&zoom=10&accept-language=id`;

    const response = await fetch(nomUrl);

    if (response.ok) {
      const parsed = nominatimResponseSchema.safeParse(await response.json());

      if (parsed.success) {
        const geocode = parseNominatimReverseGeocode(parsed.data);

        if (geocode.hints.length > 0 || geocode.countryCode !== null) {
          return geocode;
        }
      }
    }
  } catch {
    return null;
  }

  return null;
}

function requestBrowserPosition(): Promise<GeolocationPosition> {
  return new Promise((resolve, reject) => {
    navigator.geolocation.getCurrentPosition(resolve, reject, {
      enableHighAccuracy: false,
      timeout: 12000,
      maximumAge: 300000,
    });
  });
}

function mapGeolocationErrorMessage(error: GeolocationPositionError): string {
  if (error.code === error.PERMISSION_DENIED) {
    return 'Izin akses lokasi ditolak browser. Aktifkan izin lokasi untuk situs ini lalu coba lagi.';
  }

  if (error.code === error.TIMEOUT) {
    return 'Waktu deteksi lokasi GPS habis. Pastikan layanan lokasi aktif lalu coba lagi.';
  }

  return 'Lokasi perangkat belum dapat ditentukan. Periksa sinyal GPS/jaringan lalu coba lagi.';
}

/**
 * Mendeteksi koordinat GPS browser lalu mencocokkannya ke daftar kota resmi Kemenag RI.
 */
export async function detectPrayerCityByBrowserGps(): Promise<PrayerGpsDetectionResult> {
  if (!('geolocation' in navigator)) {
    return {
      ok: false,
      message: 'Browser ini tidak mendukung deteksi lokasi GPS. Silakan pilih kota manual.',
    };
  }

  let position: GeolocationPosition;

  try {
    position = await requestBrowserPosition();
  } catch (err) {
    if (err instanceof GeolocationPositionError) {
      return {
        ok: false,
        message: mapGeolocationErrorMessage(err),
      };
    }

    return {
      ok: false,
      message: 'Gagal mengakses lokasi GPS. Pastikan situs dibuka melalui HTTPS dan izin lokasi diaktifkan.',
    };
  }

  const geocode = await reverseGeocodeCoordinates(
    position.coords.latitude,
    position.coords.longitude,
  );

  if (geocode === null) {
    return {
      ok: false,
      message: 'Gagal mengenali nama kota dari GPS. Periksa koneksi internet Anda lalu coba lagi.',
    };
  }

  if (geocode.countryCode !== null && geocode.countryCode !== 'ID') {
    return {
      ok: false,
      message: 'Lokasi GPS berada di luar Indonesia. Jadwal Kemenag RI hanya mencakup wilayah Indonesia; silakan pilih kota manual.',
    };
  }

  const cities = await fetchPrayerCities();

  const matched = matchPrayerCityFromHints(cities, geocode.hints);

  if (matched === null) {
    return {
      ok: false,
      message: 'Kota dari lokasi GPS belum cocok dengan daftar Kemenag RI. Silakan pilih kota secara manual.',
    };
  }

  return {
    ok: true,
    city: matched,
    detectedArea: geocode.displayArea,
  };
}
