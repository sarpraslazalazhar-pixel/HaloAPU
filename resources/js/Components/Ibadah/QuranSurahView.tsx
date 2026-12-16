import React, { useCallback, useEffect, useState } from 'react';
import { Link } from '@inertiajs/react';
import toast from 'react-hot-toast';
import {
  AlertCircle,
  ArrowLeft,
  Bookmark,
  BookOpenCheck,
  ChevronLeft,
  ChevronRight,
  Copy,
  Palette,
  RefreshCw,
  SlidersHorizontal,
} from 'lucide-react';
import type {
  AyahItem,
  IbadahBasePath,
  QuranBookmark,
  QuranDisplaySettings,
  QuranLastRead,
  SurahDetail,
} from '@/types/ibadah';
import {
  getQuranBookmarks,
  getQuranDisplaySettings,
  getQuranLastRead,
  setQuranDisplaySettings,
  setQuranLastRead,
  toggleQuranBookmark,
} from '@/lib/ibadahStorage';
import { fetchSurahDetail, shouldShowHeaderBasmalah } from '@/lib/ibadahApi';
import { TajwidLegendPanel, TajwidText } from '@/Components/Ibadah/TajwidText';
import { Button } from '@/Components/ui/button';

interface QuranSurahViewProps {
  basePath: IbadahBasePath;
  nomor: number;
}

const HEADER_BASMALAH = 'بِسْمِ اللّٰهِ الرَّحْمٰنِ الرَّحِيْمِ';

function parseHashAyahNumber(): number | null {
  if (typeof window === 'undefined') {
    return null;
  }

  const match = window.location.hash.match(/^#ayat-(\d+)$/);

  if (!match) {
    return null;
  }

  const parsed = Number.parseInt(match[1], 10);

  return Number.isFinite(parsed) && parsed > 0 ? parsed : null;
}

export default function QuranSurahView({ basePath, nomor }: QuranSurahViewProps) {
  const [detail, setDetail] = useState<SurahDetail | null>(null);
  const [loading, setLoading] = useState<boolean>(true);
  const [errorMessage, setErrorMessage] = useState<string | null>(null);

  const [displaySettings, setDisplaySettings] = useState<QuranDisplaySettings>(() =>
    getQuranDisplaySettings()
  );

  const [settingsOpen, setSettingsOpen] = useState<boolean>(false);

  const [legendOpen, setLegendOpen] = useState<boolean>(false);

  const [lastRead, setLastRead] = useState<QuranLastRead | null>(() => getQuranLastRead());
  const [bookmarks, setBookmarks] = useState<QuranBookmark[]>(() => getQuranBookmarks());
  const [highlightedAyah, setHighlightedAyah] = useState<number | null>(() => parseHashAyahNumber());

  const { arabicSize, showLatin, showTranslation, showTajwid } = displaySettings;

  const updateDisplaySettings = (patch: Partial<QuranDisplaySettings>) => {
    setDisplaySettings((prev) => {
      const next: QuranDisplaySettings = {
        arabicSize: patch.arabicSize ?? prev.arabicSize,
        showLatin: patch.showLatin ?? prev.showLatin,
        showTranslation: patch.showTranslation ?? prev.showTranslation,
        showTajwid: patch.showTajwid ?? prev.showTajwid,
      };

      setQuranDisplaySettings(next);

      return next;
    });
  };

  const loadDetail = useCallback(async () => {
    setLoading(true);
    setErrorMessage(null);

    try {
      const data = await fetchSurahDetail(nomor);
      setDetail(data);
    } catch {
      setErrorMessage('Gagal memuat isi surah. Periksa koneksi internet Anda lalu coba lagi.');
    } finally {
      setLoading(false);
    }
  }, [nomor]);

  useEffect(() => {
    void loadDetail();
    setLastRead(getQuranLastRead());
    setBookmarks(getQuranBookmarks());
  }, [loadDetail]);

  useEffect(() => {
    if (!detail) {
      return;
    }

    const hashAyah = parseHashAyahNumber();

    const targetAyah =
      hashAyah ??
      (lastRead && lastRead.surahNomor === detail.summary.nomor ? lastRead.ayahNomor : null);

    if (!targetAyah) {
      return;
    }

    setHighlightedAyah(targetAyah);

    const timer = window.setTimeout(() => {
      const el = document.getElementById(`ayat-${targetAyah}`);

      if (el) {
        el.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }
    }, 150);

    return () => window.clearTimeout(timer);
  }, [detail, lastRead]);

  const handleMarkLastRead = (ayah: AyahItem) => {
    if (!detail) {
      return;
    }

    const entry: QuranLastRead = {
      surahNomor: detail.summary.nomor,
      surahNamaLatin: detail.summary.namaLatin,
      surahNamaArab: detail.summary.nama,
      ayahNomor: ayah.nomorAyat,
      updatedAt: new Date().toISOString(),
    };

    setQuranLastRead(entry);
    setLastRead(entry);
    setHighlightedAyah(ayah.nomorAyat);
    toast.success(`Ditandai terakhir dibaca: QS. ${detail.summary.namaLatin} Ayat ${ayah.nomorAyat}`);
  };

  const handleToggleBookmark = (ayah: AyahItem) => {
    if (!detail) {
      return;
    }

    const updated = toggleQuranBookmark({
      surahNomor: detail.summary.nomor,
      surahNamaLatin: detail.summary.namaLatin,
      ayahNomor: ayah.nomorAyat,
      teksArab: ayah.teksArab,
      teksIndonesia: ayah.teksIndonesia,
    });

    setBookmarks(updated);

    const key = `${detail.summary.nomor}:${ayah.nomorAyat}`;

    const isNowSaved = updated.some((b) => b.key === key);

    toast.success(
      isNowSaved
        ? `Penanda disimpan: QS. ${detail.summary.namaLatin} Ayat ${ayah.nomorAyat}`
        : `Penanda dihapus: QS. ${detail.summary.namaLatin} Ayat ${ayah.nomorAyat}`
    );
  };

  const handleCopyAyah = async (ayah: AyahItem) => {
    if (!detail) {
      return;
    }

    const parts = [
      ayah.teksArab,
      ayah.teksIndonesia,
      `(QS. ${detail.summary.namaLatin} [${detail.summary.nomor}]: ${ayah.nomorAyat})`,
    ];

    try {
      await navigator.clipboard.writeText(parts.join('\n\n'));
      toast.success(`QS. ${detail.summary.namaLatin}: ${ayah.nomorAyat} disalin.`);
    } catch {
      toast.error('Gagal menyalin ayat ke papan klip.');
    }
  };

  const bookmarkedKeys = new Set<string>();

  for (const bm of bookmarks) {
    bookmarkedKeys.add(bm.key);
  }

  return (
    <div className="space-y-6 pb-12">
      {/* Top Action Bar */}
      <div className="flex flex-wrap items-center justify-between gap-3">
        <Link
          href={`${basePath}/quran`}
          className="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs sm:text-sm font-medium text-slate-700 shadow-2xs hover:bg-slate-50 hover:text-slate-900 transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00768C]"
        >
          <ArrowLeft className="h-4 w-4" />
          <span>Daftar Surah</span>
        </Link>

        <div className="flex flex-wrap items-center gap-2">
          <button
            type="button"
            onClick={() => setLegendOpen((prev) => !prev)}
            aria-expanded={legendOpen}
            className={`inline-flex items-center gap-1.5 rounded-xl border px-3 py-2 text-xs sm:text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00768C] ${
              legendOpen
                ? 'border-[#00768C] bg-[#EAF8FB] text-[#00768C]'
                : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50'
            }`}
          >
            <Palette className="h-4 w-4" />
            <span>Panduan Tajwid</span>
          </button>

          <button
            type="button"
            onClick={() => setSettingsOpen((prev) => !prev)}
            aria-expanded={settingsOpen}
            className={`inline-flex items-center gap-1.5 rounded-xl border px-3 py-2 text-xs sm:text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00768C] ${
              settingsOpen
                ? 'border-[#00768C] bg-[#EAF8FB] text-[#00768C]'
                : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50'
            }`}
          >
            <SlidersHorizontal className="h-4 w-4" />
            <span>Aa Tampilan</span>
          </button>
        </div>
      </div>

      {/* Reading Settings */}
      {settingsOpen && (
        <div className="rounded-2xl border border-slate-200 bg-white p-4 shadow-xs space-y-4">
          <div className="flex flex-wrap items-center justify-between gap-3">
            <div>
              <p className="text-sm font-semibold text-slate-900">Ukuran Huruf Arab</p>
              <p className="text-xs text-slate-600">Font LPMQ Isep Misbah ({arabicSize}px)</p>
            </div>
            <div className="flex items-center gap-2">
              <Button
                type="button"
                variant="outline"
                size="sm"
                onClick={() => updateDisplaySettings({ arabicSize: Math.max(22, arabicSize - 2) })}
                disabled={arabicSize <= 22}
              >
                A-
              </Button>
              <span className="w-12 text-center text-xs font-semibold text-slate-700 tabular-nums">
                {arabicSize}px
              </span>
              <Button
                type="button"
                variant="outline"
                size="sm"
                onClick={() => updateDisplaySettings({ arabicSize: Math.min(36, arabicSize + 2) })}
                disabled={arabicSize >= 36}
              >
                A+
              </Button>
            </div>
          </div>

          <div className="flex flex-wrap gap-2 border-t border-slate-100 pt-3">
            <button
              type="button"
              onClick={() => updateDisplaySettings({ showTajwid: !showTajwid })}
              className={`rounded-full border px-3 py-1.5 text-xs font-semibold transition-colors ${
                showTajwid ? 'border-[#00768C] bg-[#EAF8FB] text-[#00768C]' : 'border-slate-200 bg-slate-50 text-slate-600'
              }`}
            >
              {showTajwid ? '✓ Warna Tajwid' : 'Warna Tajwid'}
            </button>
            <button
              type="button"
              onClick={() => updateDisplaySettings({ showLatin: !showLatin })}
              className={`rounded-full border px-3 py-1.5 text-xs font-semibold transition-colors ${
                showLatin ? 'border-[#00768C] bg-[#EAF8FB] text-[#00768C]' : 'border-slate-200 bg-slate-50 text-slate-600'
              }`}
            >
              {showLatin ? '✓ Latin' : 'Latin'}
            </button>
            <button
              type="button"
              onClick={() => updateDisplaySettings({ showTranslation: !showTranslation })}
              className={`rounded-full border px-3 py-1.5 text-xs font-semibold transition-colors ${
                showTranslation ? 'border-[#00768C] bg-[#EAF8FB] text-[#00768C]' : 'border-slate-200 bg-slate-50 text-slate-600'
              }`}
            >
              {showTranslation ? '✓ Terjemahan' : 'Terjemahan'}
            </button>
          </div>
        </div>
      )}

      {legendOpen && <TajwidLegendPanel />}

      {/* Body States */}
      {loading ? (
        <div className="space-y-4" aria-busy="true">
          <div className="h-36 animate-pulse rounded-2xl bg-slate-200" />
          {Array.from({ length: 4 }, (_, idx) => (
            <div key={idx} className="rounded-2xl border border-slate-200 bg-white p-6 space-y-4">
              <div className="h-4 w-24 animate-pulse rounded bg-slate-200" />
              <div className="h-8 w-full animate-pulse rounded bg-slate-100" />
              <div className="h-4 w-3/4 animate-pulse rounded bg-slate-100" />
            </div>
          ))}
        </div>
      ) : errorMessage || !detail ? (
        <div className="flex flex-col items-center justify-center rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-12 text-center">
          <div className="flex h-12 w-12 items-center justify-center rounded-full bg-rose-50 text-rose-600 mb-3">
            <AlertCircle className="h-6 w-6" />
          </div>
          <h2 className="text-base font-semibold text-slate-900">Surah Gagal Dimuat</h2>
          <p className="mt-1 max-w-md text-sm text-slate-600">
            {errorMessage ?? 'Data surah tidak tersedia.'}
          </p>
          <Button
            type="button"
            onClick={() => void loadDetail()}
            className="mt-4 gap-2 bg-[#00768C] hover:bg-[#005F73] text-white"
          >
            <RefreshCw className="h-4 w-4" />
            <span>Coba Lagi</span>
          </Button>
        </div>
      ) : (
        <>
          {/* Surah Banner */}
          <section className="relative overflow-hidden rounded-2xl bg-gradient-to-br from-[#005F73] via-[#00768C] to-[#0096B4] p-6 sm:p-8 text-white shadow-md text-center">
            <div className="pointer-events-none absolute -top-10 -right-10 h-40 w-40 rounded-full bg-white/10 blur-2xl" />
            <div className="pointer-events-none absolute -bottom-10 -left-10 h-36 w-36 rounded-full bg-cyan-200/15 blur-xl" />

            <div className="relative space-y-2">
              <p className="inline-flex items-center rounded-full bg-white/15 px-3 py-1 text-xs font-semibold">
                Surah ke-{detail.summary.nomor} • {detail.summary.tempatTurun} • {detail.summary.jumlahAyat} Ayat
              </p>
              <h1 className="text-2xl sm:text-3xl font-bold tracking-tight">
                {detail.summary.namaLatin}
              </h1>
              <p dir="rtl" lang="ar" className="font-quran text-3xl sm:text-4xl text-cyan-50 pt-1">
                {detail.summary.nama}
              </p>
              <p className="text-sm text-cyan-100">{detail.summary.arti}</p>

              {shouldShowHeaderBasmalah(detail.summary.nomor) && (
                <div className="mt-5 border-t border-white/20 pt-5">
                  <p dir="rtl" lang="ar" className="font-quran text-2xl sm:text-3xl text-white leading-[2.2]">
                    {HEADER_BASMALAH}
                  </p>
                </div>
              )}
            </div>
          </section>

          {/* Ayat List */}
          {detail.ayat.length === 0 ? (
            <div className="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center">
              <p className="text-sm text-slate-600">Tidak ada ayat yang tersedia.</p>
            </div>
          ) : (
            <div className="space-y-4">
              {detail.ayat.map((ayah) => {
                const bookmarkKey = `${detail.summary.nomor}:${ayah.nomorAyat}`;

                const isBookmarked = bookmarkedKeys.has(bookmarkKey);

                const isLastRead =
                  lastRead !== null &&
                  lastRead.surahNomor === detail.summary.nomor &&
                  lastRead.ayahNomor === ayah.nomorAyat;

                const isHighlighted = highlightedAyah === ayah.nomorAyat || isLastRead;

                return (
                  <article
                    key={ayah.nomorAyat}
                    id={`ayat-${ayah.nomorAyat}`}
                    className={`rounded-2xl border bg-white p-5 sm:p-6 shadow-2xs transition-colors ${
                      isHighlighted
                        ? 'border-[#00768C] bg-[#F4FBFD]/60 ring-1 ring-[#00B8D9]/30'
                        : 'border-slate-200'
                    }`}
                  >
                    <div className="flex flex-wrap items-center justify-between gap-2 pb-4 border-b border-slate-100">
                      <div className="flex items-center gap-2">
                        <span className="inline-flex h-8 min-w-8 items-center justify-center rounded-lg bg-[#EAF8FB] border border-[#CBEBF2] px-2 text-xs font-bold text-[#00768C] tabular-nums">
                          {ayah.nomorAyat}
                        </span>
                        {isLastRead && (
                          <span className="rounded-full bg-[#00768C] px-2.5 py-0.5 text-[11px] font-semibold text-white">
                            Terakhir Dibaca
                          </span>
                        )}
                      </div>

                      <div className="flex flex-wrap items-center gap-1.5">
                        <button
                          type="button"
                          onClick={() => handleMarkLastRead(ayah)}
                          className={`inline-flex items-center gap-1 rounded-lg border px-2.5 py-1.5 text-xs font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00768C] ${
                            isLastRead
                              ? 'border-[#00768C] bg-[#EAF8FB] text-[#00768C]'
                              : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50'
                          }`}
                        >
                          <BookOpenCheck className="h-3.5 w-3.5" />
                          <span>Tandai Terakhir Dibaca</span>
                        </button>

                        <button
                          type="button"
                          onClick={() => handleToggleBookmark(ayah)}
                          aria-pressed={isBookmarked}
                          className={`inline-flex items-center gap-1 rounded-lg border px-2.5 py-1.5 text-xs font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00768C] ${
                            isBookmarked
                              ? 'border-amber-300 bg-amber-50 text-amber-800'
                              : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50'
                          }`}
                        >
                          <Bookmark className={`h-3.5 w-3.5 ${isBookmarked ? 'fill-current' : ''}`} />
                          <span>Penanda</span>
                        </button>

                        <button
                          type="button"
                          onClick={() => void handleCopyAyah(ayah)}
                          className="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50 transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00768C]"
                        >
                          <Copy className="h-3.5 w-3.5" />
                          <span>Salin Ayat</span>
                        </button>
                      </div>
                    </div>

                    <p
                      dir="rtl"
                      lang="ar"
                      className="mt-5 font-quran text-right text-slate-900 leading-[2.35]"
                      style={{ fontSize: `${arabicSize}px` }}
                    >
                      <TajwidText text={ayah.teksArab} enabled={showTajwid} />
                    </p>

                    {showLatin && ayah.teksLatin && (
                      <p className="mt-4 text-sm italic leading-relaxed text-[#005F73]">
                        {ayah.teksLatin}
                      </p>
                    )}

                    {showTranslation && ayah.teksIndonesia && (
                      <p className="mt-3 text-sm sm:text-base leading-relaxed text-slate-700">
                        {ayah.teksIndonesia}
                      </p>
                    )}
                  </article>
                );
              })}
            </div>
          )}

          {/* Prev / Next Surah Navigation */}
          <div className="flex flex-wrap items-center justify-between gap-3 pt-2">
            {detail.prevSurahNomor ? (
              <Link
                href={`${basePath}/quran/${detail.prevSurahNomor}`}
                className="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 shadow-2xs hover:border-[#00768C]/50 hover:text-[#00768C] transition-colors"
              >
                <ChevronLeft className="h-4 w-4" />
                <span>Surah Sebelumnya: {detail.prevSurahNamaLatin ?? `#${detail.prevSurahNomor}`}</span>
              </Link>
            ) : (
              <div />
            )}

            {detail.nextSurahNomor ? (
              <Link
                href={`${basePath}/quran/${detail.nextSurahNomor}`}
                className="inline-flex items-center gap-2 rounded-xl border border-[#CBEBF2] bg-[#EAF8FB] px-4 py-2.5 text-sm font-semibold text-[#00768C] shadow-2xs hover:bg-[#DCF4F9] transition-colors"
              >
                <span>Surah Berikutnya: {detail.nextSurahNamaLatin ?? `#${detail.nextSurahNomor}`}</span>
                <ChevronRight className="h-4 w-4" />
              </Link>
            ) : (
              <div />
            )}
          </div>
        </>
      )}
    </div>
  );
}
