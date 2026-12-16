export type DzikirPeriod = 'pagi' | 'petang';

export type IbadahBasePath = '/ibadah' | '/admin/ibadah';

export interface PrayerCity {
  id: string;
  lokasi: string;
}

export interface DailyPrayerSchedule {
  dateKey: string;
  tanggalLabel: string;
  imsak: string;
  subuh: string;
  terbit: string;
  dhuha: string;
  dzuhur: string;
  ashar: string;
  maghrib: string;
  isya: string;
}

export interface NextPrayerInfo {
  name: string;
  time: string;
  remainingMinutes: number;
  countdownLabel: string;
  isTomorrow: boolean;
}

export interface DzikirItem {
  id: number;
  title: string;
  titlePetang?: string;
  shortTitle: string;
  shortTitlePetang?: string;
  category: string;
  periodScope: 'both' | 'pagi' | 'petang';
  targetCount: number;
  arabicPagi: string;
  arabicPetang?: string;
  latinPagi: string;
  latinPetang?: string;
  translationPagi: string;
  translationPetang?: string;
  reference: string;
  virtue: string;
  countNote?: string;
  countNotePetang?: string;
}

export interface SurahSummary {
  nomor: number;
  nama: string;
  namaLatin: string;
  jumlahAyat: number;
  tempatTurun: string;
  arti: string;
  deskripsi: string;
}

export interface AyahItem {
  nomorAyat: number;
  teksArab: string;
  teksLatin: string;
  teksIndonesia: string;
}

export interface SurahDetail {
  summary: SurahSummary;
  ayat: AyahItem[];
  nextSurahNomor: number | null;
  nextSurahNamaLatin: string | null;
  prevSurahNomor: number | null;
  prevSurahNamaLatin: string | null;
}

export interface QuranLastRead {
  surahNomor: number;
  surahNamaLatin: string;
  surahNamaArab: string;
  ayahNomor: number;
  updatedAt: string;
}

export interface QuranBookmark {
  key: string;
  surahNomor: number;
  surahNamaLatin: string;
  ayahNomor: number;
  teksArab: string;
  teksIndonesia: string;
  createdAt: string;
}

export interface QuranDisplaySettings {
  arabicSize: number;
  showLatin: boolean;
  showTranslation: boolean;
  showTajwid: boolean;
}

export interface DzikirCountEntry {
  itemId: number;
  count: number;
}
