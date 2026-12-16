import React, { useCallback, useEffect, useState } from 'react';
import { Link } from '@inertiajs/react';
import toast from 'react-hot-toast';
import {
  AlertCircle,
  ArrowLeft,
  Bookmark,
  BookOpen,
  Database,
  RefreshCw,
  Search,
  Trash2,
  ChevronRight,
} from 'lucide-react';
import type { IbadahBasePath, QuranBookmark, QuranLastRead, SurahSummary } from '@/types/ibadah';
import {
  MAX_CACHED_SURAHS,
  clearQuranSurahCache,
  getQuranBookmarks,
  getQuranCacheStats,
  getQuranDisplaySettings,
  getQuranLastRead,
  toggleQuranBookmark,
} from '@/lib/ibadahStorage';
import { fetchSurahList } from '@/lib/ibadahApi';
import { TajwidText } from '@/Components/Ibadah/TajwidText';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';

interface QuranListViewProps {
  basePath: IbadahBasePath;
}

function formatCacheMb(bytes: number): string {
  const mb = bytes / (1024 * 1024);

  return `${mb.toFixed(1)} MB`;
}

export default function QuranListView({ basePath }: QuranListViewProps) {
  const dashboardHref = basePath === '/admin/ibadah' ? '/admin/dashboard' : '/dashboard';

  const [surahs, setSurahs] = useState<SurahSummary[]>([]);
  const [loading, setLoading] = useState<boolean>(true);
  const [errorMessage, setErrorMessage] = useState<string | null>(null);
  const [query, setQuery] = useState<string>('');
  const [activeTab, setActiveTab] = useState<'surah' | 'bookmark'>('surah');

  const [lastRead, setLastRead] = useState<QuranLastRead | null>(() => getQuranLastRead());
  const [bookmarks, setBookmarks] = useState<QuranBookmark[]>(() => getQuranBookmarks());
  const [showTajwid, setShowTajwid] = useState<boolean>(() => getQuranDisplaySettings().showTajwid);

  const [cacheStats, setCacheStats] = useState<{ count: number; approxBytes: number }>(() =>
    getQuranCacheStats()
  );

  const loadSurahs = useCallback(async () => {
    setLoading(true);
    setErrorMessage(null);

    try {
      const list = await fetchSurahList();
      setSurahs(list);
      setCacheStats(getQuranCacheStats());
    } catch {
      setErrorMessage('Gagal memuat daftar surah Al-Qur\'an. Periksa koneksi internet Anda.');
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    void loadSurahs();
    setLastRead(getQuranLastRead());
    setBookmarks(getQuranBookmarks());
    setShowTajwid(getQuranDisplaySettings().showTajwid);
    setCacheStats(getQuranCacheStats());
  }, [loadSurahs]);

  const handleClearCache = () => {
    clearQuranSurahCache();
    setCacheStats(getQuranCacheStats());
    toast.success('Cache bacaan surah dibersihkan. Penanda ayat tetap aman.');
  };

  const handleRemoveBookmark = (bm: QuranBookmark) => {
    const updated = toggleQuranBookmark({
      surahNomor: bm.surahNomor,
      surahNamaLatin: bm.surahNamaLatin,
      ayahNomor: bm.ayahNomor,
      teksArab: bm.teksArab,
      teksIndonesia: bm.teksIndonesia,
    });

    setBookmarks(updated);
    toast.success(`Penanda QS. ${bm.surahNamaLatin}: ${bm.ayahNomor} dihapus.`);
  };

  const trimmedQuery = query.trim().toLowerCase();
  const filteredSurahs: SurahSummary[] = [];

  for (const s of surahs) {
    if (!trimmedQuery) {
      filteredSurahs.push(s);
      continue;
    }

    const matchName = s.namaLatin.toLowerCase().includes(trimmedQuery);
    const matchMeaning = s.arti.toLowerCase().includes(trimmedQuery);
    const matchNumber = String(s.nomor) === trimmedQuery;

    if (matchName || matchMeaning || matchNumber) {
      filteredSurahs.push(s);
    }
  }

  return (
    <div className="space-y-6 pb-10">
      {/* Header & Cache Controls */}
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="flex items-center gap-3">
          <Link
            href={dashboardHref}
            className="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs sm:text-sm font-medium text-slate-700 shadow-2xs hover:bg-slate-50 hover:text-slate-900 transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00768C]"
          >
            <ArrowLeft className="h-4 w-4" />
            <span>Kembali</span>
          </Link>

          <div>
            <h1 className="text-xl sm:text-2xl font-bold tracking-tight text-slate-900">Al-Qur&apos;an</h1>
            <p className="text-xs sm:text-sm text-slate-600">Mushaf digital 114 Surah dengan terjemahan Kemenag RI</p>
          </div>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          <span className="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700">
            <Database className="h-3.5 w-3.5 text-[#00768C]" />
            <span>
              Cache: {formatCacheMb(cacheStats.approxBytes)} ({cacheStats.count}/{MAX_CACHED_SURAHS})
            </span>
          </span>

          {cacheStats.count > 0 && (
            <Button
              type="button"
              variant="outline"
              size="sm"
              onClick={handleClearCache}
              className="gap-1.5 text-rose-700 border-rose-200 hover:bg-rose-50 hover:text-rose-800"
            >
              <Trash2 className="h-3.5 w-3.5" />
              <span>Bersihkan Cache</span>
            </Button>
          )}
        </div>
      </div>

      {/* Terakhir Dibaca Hero Card */}
      {lastRead && (
        <Link
          href={`${basePath}/quran/${lastRead.surahNomor}#ayat-${lastRead.ayahNomor}`}
          className="group block relative overflow-hidden rounded-2xl bg-gradient-to-br from-[#005F73] via-[#00768C] to-[#0096B4] p-5 text-white shadow-md transition-transform hover:-translate-y-0.5 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00768C]"
        >
          <div className="pointer-events-none absolute -top-10 -right-10 h-36 w-36 rounded-full bg-white/10 blur-xl" />
          <div className="relative flex items-center justify-between gap-4">
            <div className="space-y-1.5 min-w-0">
              <div className="inline-flex items-center gap-1.5 rounded-full bg-white/15 px-2.5 py-0.5 text-xs font-semibold">
                <BookOpen className="h-3.5 w-3.5" />
                <span>Terakhir Dibaca</span>
              </div>
              <div className="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                <h2 className="text-lg sm:text-xl font-bold">{lastRead.surahNamaLatin}</h2>
                <span className="font-quran text-xl text-cyan-100 leading-normal" dir="rtl" lang="ar">
                  {lastRead.surahNamaArab}
                </span>
              </div>
              <p className="text-xs sm:text-sm text-cyan-50">
                Lanjutkan dari Ayat {lastRead.ayahNomor}
              </p>
            </div>

            <div className="flex items-center gap-1.5 rounded-xl bg-white/15 px-3 py-2 text-xs sm:text-sm font-semibold shrink-0 group-hover:bg-white/25 transition-colors">
              <span>Lanjutkan</span>
              <ChevronRight className="h-4 w-4 transition-transform group-hover:translate-x-0.5" />
            </div>
          </div>
        </Link>
      )}

      {/* Tabs + Search */}
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div className="inline-flex rounded-xl bg-slate-100 p-1 self-start" role="tablist">
          <button
            type="button"
            role="tab"
            aria-selected={activeTab === 'surah'}
            onClick={() => setActiveTab('surah')}
            className={`rounded-lg px-3.5 py-2 text-xs sm:text-sm font-semibold transition-all ${
              activeTab === 'surah'
                ? 'bg-white text-[#00768C] shadow-xs'
                : 'text-slate-600 hover:text-slate-900'
            }`}
          >
            Daftar Surah ({surahs.length || 114})
          </button>
          <button
            type="button"
            role="tab"
            aria-selected={activeTab === 'bookmark'}
            onClick={() => setActiveTab('bookmark')}
            className={`inline-flex items-center gap-1.5 rounded-lg px-3.5 py-2 text-xs sm:text-sm font-semibold transition-all ${
              activeTab === 'bookmark'
                ? 'bg-white text-[#00768C] shadow-xs'
                : 'text-slate-600 hover:text-slate-900'
            }`}
          >
            <Bookmark className="h-3.5 w-3.5" />
            <span>Penanda Ayat ({bookmarks.length})</span>
          </button>
        </div>

        {activeTab === 'surah' && (
          <div className="relative w-full sm:w-80">
            <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
            <Input
              type="search"
              value={query}
              onChange={(e) => setQuery(e.target.value)}
              placeholder="Cari surah, arti, atau nomor (1-114)..."
              className="pl-9 bg-white"
            />
          </div>
        )}
      </div>

      {/* Content */}
      {activeTab === 'surah' ? (
        loading ? (
          <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3.5" aria-busy="true">
            {Array.from({ length: 12 }, (_, idx) => (
              <div key={idx} className="rounded-2xl border border-slate-200 bg-white p-4 space-y-2.5">
                <div className="flex items-center justify-between">
                  <div className="h-5 w-32 animate-pulse rounded bg-slate-200" />
                  <div className="h-5 w-16 animate-pulse rounded bg-slate-100" />
                </div>
                <div className="h-3.5 w-40 animate-pulse rounded bg-slate-100" />
              </div>
            ))}
          </div>
        ) : errorMessage && surahs.length === 0 ? (
          <div className="flex flex-col items-center justify-center rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-12 text-center">
            <div className="flex h-12 w-12 items-center justify-center rounded-full bg-rose-50 text-rose-600 mb-3">
              <AlertCircle className="h-6 w-6" />
            </div>
            <h2 className="text-base font-semibold text-slate-900">Daftar Surah Gagal Dimuat</h2>
            <p className="mt-1 max-w-md text-sm text-slate-600">{errorMessage}</p>
            <Button
              type="button"
              onClick={() => void loadSurahs()}
              className="mt-4 gap-2 bg-[#00768C] hover:bg-[#005F73] text-white"
            >
              <RefreshCw className="h-4 w-4" />
              <span>Coba Lagi</span>
            </Button>
          </div>
        ) : filteredSurahs.length === 0 ? (
          <div className="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center">
            <p className="text-sm font-medium text-slate-700">
              Surah tidak ditemukan untuk kata kunci &quot;{query}&quot;.
            </p>
          </div>
        ) : (
          <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3.5">
            {filteredSurahs.map((surah) => (
              <Link
                key={surah.nomor}
                href={`${basePath}/quran/${surah.nomor}`}
                className="group flex items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-2xs transition-all duration-150 hover:-translate-y-0.5 hover:border-[#00768C]/50 hover:shadow-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00768C]"
              >
                <div className="flex items-center gap-3.5 min-w-0">
                  <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-[#CBEBF2] bg-[#EAF8FB] text-xs font-bold text-[#00768C] tabular-nums group-hover:bg-[#00768C] group-hover:text-white transition-colors">
                    {surah.nomor}
                  </div>
                  <div className="min-w-0">
                    <p className="text-sm font-bold text-slate-900 truncate">{surah.namaLatin}</p>
                    <p className="text-xs text-slate-600 truncate">
                      {surah.arti} • {surah.jumlahAyat} Ayat
                    </p>
                    <p className="text-[11px] text-slate-500">{surah.tempatTurun}</p>
                  </div>
                </div>

                <span
                  dir="rtl"
                  lang="ar"
                  className="shrink-0 font-quran text-xl text-[#00768C] leading-normal"
                >
                  {surah.nama}
                </span>
              </Link>
            ))}
          </div>
        )
      ) : bookmarks.length === 0 ? (
        <div className="flex flex-col items-center justify-center rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-12 text-center">
          <div className="flex h-12 w-12 items-center justify-center rounded-2xl bg-[#EAF8FB] text-[#00768C] mb-3">
            <Bookmark className="h-6 w-6" />
          </div>
          <h2 className="text-base font-semibold text-slate-900">Belum ada penanda ayat</h2>
          <p className="mt-1 max-w-md text-sm text-slate-600">
            Buka salah satu surah lalu ketuk ikon Penanda pada ayat yang ingin Anda simpan.
          </p>
        </div>
      ) : (
        <div className="space-y-3">
          {bookmarks.map((bm) => (
            <div
              key={bm.key}
              className="rounded-2xl border border-slate-200 bg-white p-4 sm:p-5 shadow-2xs space-y-3"
            >
              <div className="flex flex-wrap items-center justify-between gap-2">
                <Link
                  href={`${basePath}/quran/${bm.surahNomor}#ayat-${bm.ayahNomor}`}
                  className="inline-flex items-center gap-2 text-sm font-bold text-[#00768C] hover:underline"
                >
                  <Bookmark className="h-4 w-4 fill-current" />
                  <span>
                    QS. {bm.surahNamaLatin}: Ayat {bm.ayahNomor}
                  </span>
                </Link>

                <div className="flex items-center gap-2">
                  <Link
                    href={`${basePath}/quran/${bm.surahNomor}#ayat-${bm.ayahNomor}`}
                    className="rounded-lg border border-[#CBEBF2] bg-[#EAF8FB] px-2.5 py-1 text-xs font-semibold text-[#00768C] hover:bg-[#DCF4F9]"
                  >
                    Buka Ayat
                  </Link>
                  <button
                    type="button"
                    onClick={() => handleRemoveBookmark(bm)}
                    aria-label={`Hapus penanda ${bm.surahNamaLatin} ayat ${bm.ayahNomor}`}
                    className="rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-medium text-slate-600 hover:bg-rose-50 hover:text-rose-700 hover:border-rose-200"
                  >
                    Hapus
                  </button>
                </div>
              </div>

              <p dir="rtl" lang="ar" className="font-quran text-xl text-right leading-[2.3] text-slate-900">
                <TajwidText text={bm.teksArab} enabled={showTajwid} />
              </p>
              <p className="text-sm text-slate-700 leading-relaxed">{bm.teksIndonesia}</p>
            </div>
          ))}
        </div>
      )}
    </div>
  );
}
