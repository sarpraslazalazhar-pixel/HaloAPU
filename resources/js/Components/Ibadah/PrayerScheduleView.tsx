import React, { useCallback, useEffect, useState } from 'react';
import { Link } from '@inertiajs/react';
import {
  ArrowLeft,
  Calendar,
  ChevronLeft,
  ChevronRight,
  Clock,
  Loader2,
  LocateFixed,
  MapPin,
  RefreshCw,
  Search,
  Sunrise,
  Sun,
  Sunset,
  Moon,
  AlertCircle,
  Check,
  X,
} from 'lucide-react';
import type { DailyPrayerSchedule, IbadahBasePath, NextPrayerInfo, PrayerCity } from '@/types/ibadah';
import { getSelectedCity, setSelectedCity } from '@/lib/ibadahStorage';
import {
  FALLBACK_POPULAR_CITIES,
  computeNextPrayer,
  detectPrayerCityByBrowserGps,
  fetchPrayerCities,
  fetchScheduleForDate,
  formatDisplayCityName,
  formatHijriDate,
} from '@/lib/ibadahApi';
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogDescription } from '@/Components/ui/dialog';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';

interface PrayerScheduleViewProps {
  basePath: IbadahBasePath;
}

interface PrayerCardEntry {
  key: 'imsak' | 'subuh' | 'terbit' | 'dhuha' | 'dzuhur' | 'ashar' | 'maghrib' | 'isya';
  label: string;
  time: string;
  isFardhu: boolean;
  periodTag: string;
}

interface GpsFeedbackNotice {
  kind: 'success' | 'error';
  message: string;
}

function isSameCalendarDay(a: Date, b: Date): boolean {
  return (
    a.getFullYear() === b.getFullYear() &&
    a.getMonth() === b.getMonth() &&
    a.getDate() === b.getDate()
  );
}

function buildPrayerEntries(schedule: DailyPrayerSchedule): PrayerCardEntry[] {
  return [
    { key: 'imsak', label: 'Imsak', time: schedule.imsak, isFardhu: false, periodTag: 'Sahur' },
    { key: 'subuh', label: 'Subuh', time: schedule.subuh, isFardhu: true, periodTag: 'Fajar' },
    { key: 'terbit', label: 'Terbit', time: schedule.terbit, isFardhu: false, periodTag: 'Syuruq' },
    { key: 'dhuha', label: 'Dhuha', time: schedule.dhuha, isFardhu: false, periodTag: 'Sunnah' },
    { key: 'dzuhur', label: 'Dzuhur', time: schedule.dzuhur, isFardhu: true, periodTag: 'Siang' },
    { key: 'ashar', label: 'Ashar', time: schedule.ashar, isFardhu: true, periodTag: 'Sore' },
    { key: 'maghrib', label: 'Maghrib', time: schedule.maghrib, isFardhu: true, periodTag: 'Senja' },
    { key: 'isya', label: 'Isya', time: schedule.isya, isFardhu: true, periodTag: 'Malam' },
  ];
}

function renderPrayerIcon(key: PrayerCardEntry['key'], active: boolean) {
  const colorClass = active ? 'text-white' : 'text-[#00768C]';

  if (key === 'imsak' || key === 'subuh') {
    return <Sunrise className={`h-4 w-4 ${colorClass}`} aria-hidden="true" />;
  }

  if (key === 'terbit' || key === 'dhuha' || key === 'dzuhur' || key === 'ashar') {
    return <Sun className={`h-4 w-4 ${colorClass}`} aria-hidden="true" />;
  }

  if (key === 'maghrib') {
    return <Sunset className={`h-4 w-4 ${colorClass}`} aria-hidden="true" />;
  }

  return <Moon className={`h-4 w-4 ${colorClass}`} aria-hidden="true" />;
}

export default function PrayerScheduleView({ basePath }: PrayerScheduleViewProps) {
  const dashboardHref = basePath === '/admin/ibadah' ? '/admin/dashboard' : '/dashboard';

  const [city, setCity] = useState<PrayerCity>(() => getSelectedCity());
  const [selectedDate, setSelectedDate] = useState<Date>(() => new Date());
  const [now, setNow] = useState<Date>(() => new Date());
  const [schedule, setSchedule] = useState<DailyPrayerSchedule | null>(null);
  const [todaySchedule, setTodaySchedule] = useState<DailyPrayerSchedule | null>(null);
  const [tomorrowSchedule, setTomorrowSchedule] = useState<DailyPrayerSchedule | null>(null);
  const [loading, setLoading] = useState<boolean>(true);
  const [errorMessage, setErrorMessage] = useState<string | null>(null);

  const [cityDialogOpen, setCityDialogOpen] = useState<boolean>(false);
  const [cityQuery, setCityQuery] = useState<string>('');
  const [cities, setCities] = useState<PrayerCity[]>(() => [...FALLBACK_POPULAR_CITIES]);
  const [citiesLoading, setCitiesLoading] = useState<boolean>(false);
  const [detectingGps, setDetectingGps] = useState<boolean>(false);
  const [gpsFeedback, setGpsFeedback] = useState<GpsFeedbackNotice | null>(null);

  const loadSchedule = useCallback(async (activeCity: PrayerCity, targetDate: Date) => {
    setLoading(true);
    setErrorMessage(null);

    try {
      const currentNow = new Date();
      const tomorrowDate = new Date(currentNow);
      tomorrowDate.setDate(currentNow.getDate() + 1);

      const viewingToday = isSameCalendarDay(targetDate, currentNow);

      const [targetResult, todayResult, tomorrowResult] = await Promise.all([
        fetchScheduleForDate(activeCity.id, targetDate),
        viewingToday ? Promise.resolve(null) : fetchScheduleForDate(activeCity.id, currentNow),
        fetchScheduleForDate(activeCity.id, tomorrowDate),
      ]);

      setSchedule(targetResult);
      setTodaySchedule(viewingToday ? targetResult : todayResult);
      setTomorrowSchedule(tomorrowResult);
      setNow(new Date());

      if (!targetResult) {
        setErrorMessage('Jadwal shalat untuk tanggal ini belum tersedia. Periksa koneksi internet Anda lalu coba lagi.');
      }
    } catch {
      setErrorMessage('Gagal memuat jadwal shalat dari layanan Kemenag RI.');
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    void loadSchedule(city, selectedDate);
  }, [city, selectedDate, loadSchedule]);

  useEffect(() => {
    const interval = window.setInterval(() => {
      if (!document.hidden) {
        setNow(new Date());
      }
    }, 60000);

    const handleVisibility = () => {
      if (!document.hidden) {
        setNow(new Date());
      }
    };

    document.addEventListener('visibilitychange', handleVisibility);

    return () => {
      window.clearInterval(interval);
      document.removeEventListener('visibilitychange', handleVisibility);
    };
  }, []);

  useEffect(() => {
    if (!cityDialogOpen) {
      return;
    }

    let cancelled = false;
    setCitiesLoading(true);

    const timer = window.setTimeout(async () => {
      try {
        const result = await fetchPrayerCities(cityQuery);

        if (!cancelled) {
          setCities(result);
        }
      } catch {
        if (!cancelled) {
          setCities([...FALLBACK_POPULAR_CITIES]);
        }
      } finally {
        if (!cancelled) {
          setCitiesLoading(false);
        }
      }
    }, 200);

    return () => {
      cancelled = true;
      window.clearTimeout(timer);
    };
  }, [cityDialogOpen, cityQuery]);

  const handleSelectCity = (chosen: PrayerCity) => {
    setSelectedCity(chosen);
    setCity(chosen);
    setGpsFeedback(null);
    setCityDialogOpen(false);
  };

  const handleDetectGpsLocation = async () => {
    if (detectingGps) {
      return;
    }

    setDetectingGps(true);
    setGpsFeedback(null);

    try {
      const result = await detectPrayerCityByBrowserGps();

      if (result.ok) {
        setSelectedCity(result.city);
        setCity(result.city);
        setCityDialogOpen(false);

        const detectedName = formatDisplayCityName(result.city.lokasi);

        const areaNote =
          result.detectedArea !== null &&
          !result.detectedArea.toLowerCase().includes(detectedName.toLowerCase())
            ? ` (${result.detectedArea})`
            : '';

        setGpsFeedback({
          kind: 'success',
          message: `Lokasi jadwal shalat diperbarui otomatis ke ${detectedName}${areaNote} via GPS.`,
        });
      } else {
        setGpsFeedback({
          kind: 'error',
          message: result.message,
        });
      }
    } finally {
      setDetectingGps(false);
    }
  };

  const shiftDate = (days: number) => {
    const updated = new Date(selectedDate);
    updated.setDate(selectedDate.getDate() + days);
    setSelectedDate(updated);
  };

  const resetToToday = () => {
    setSelectedDate(new Date());
  };

  const viewingToday = isSameCalendarDay(selectedDate, now);
  const cityLabel = formatDisplayCityName(city.lokasi);
  const hijriLabel = formatHijriDate(selectedDate);

  const gregorianLabel = selectedDate.toLocaleDateString('id-ID', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
  });

  const nextPrayer: NextPrayerInfo | null = todaySchedule
    ? computeNextPrayer(todaySchedule, now, tomorrowSchedule)
    : null;

  const prayerEntries = schedule ? buildPrayerEntries(schedule) : [];

  return (
    <div className="space-y-6 pb-8">
      {/* Top Bar */}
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
            <h1 className="text-xl sm:text-2xl font-bold tracking-tight text-slate-900">Jadwal Shalat</h1>
            <p className="text-xs sm:text-sm text-slate-600">Waktu ibadah harian sesuai standar Kemenag RI</p>
          </div>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          <button
            type="button"
            onClick={() => void handleDetectGpsLocation()}
            disabled={detectingGps}
            className="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs sm:text-sm font-semibold text-[#00768C] shadow-2xs hover:bg-[#EAF8FB] hover:border-[#CBEBF2] disabled:opacity-60 transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00768C]"
            title="Deteksi kota jadwal shalat otomatis dari GPS"
          >
            {detectingGps ? (
              <Loader2 className="h-4 w-4 shrink-0 animate-spin" aria-hidden="true" />
            ) : (
              <LocateFixed className="h-4 w-4 shrink-0" aria-hidden="true" />
            )}
            <span>{detectingGps ? 'Mendeteksi...' : 'Lokasi GPS'}</span>
          </button>

          <button
            type="button"
            onClick={() => setCityDialogOpen(true)}
            className="inline-flex items-center gap-2 rounded-xl border border-[#CBEBF2] bg-[#EAF8FB] px-3.5 py-2 text-xs sm:text-sm font-semibold text-[#00768C] hover:bg-[#DCF4F9] transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00768C]"
          >
            <MapPin className="h-4 w-4 shrink-0" />
            <span className="truncate max-w-[200px] sm:max-w-xs">{cityLabel}</span>
            <span className="rounded-md bg-white/80 px-1.5 py-0.5 text-[11px] font-medium text-[#005F73]">Ubah</span>
          </button>
        </div>
      </div>

      {gpsFeedback !== null && !cityDialogOpen && (
        <div
          role={gpsFeedback.kind === 'error' ? 'alert' : 'status'}
          className={`flex items-start justify-between gap-3 rounded-xl border px-3.5 py-2.5 text-xs sm:text-sm ${
            gpsFeedback.kind === 'success'
              ? 'border-[#CBEBF2] bg-[#EAF8FB] text-[#005F73]'
              : 'border-rose-200 bg-rose-50 text-rose-800'
          }`}
        >
          <div className="flex items-start gap-2">
            {gpsFeedback.kind === 'success' ? (
              <LocateFixed className="mt-0.5 h-4 w-4 shrink-0 text-[#00768C]" aria-hidden="true" />
            ) : (
              <AlertCircle className="mt-0.5 h-4 w-4 shrink-0 text-rose-600" aria-hidden="true" />
            )}
            <span className="font-medium">{gpsFeedback.message}</span>
          </div>
          <button
            type="button"
            onClick={() => setGpsFeedback(null)}
            className="rounded-md p-0.5 hover:bg-black/5 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00768C]"
            aria-label="Tutup pemberitahuan lokasi GPS"
          >
            <X className="h-4 w-4" />
          </button>
        </div>
      )}

      {/* Hero Countdown Banner */}
      <section className="relative overflow-hidden rounded-2xl bg-gradient-to-br from-[#005F73] via-[#00768C] to-[#0096B4] p-5 sm:p-7 text-white shadow-md">
        <div className="pointer-events-none absolute -top-12 -right-12 h-44 w-44 rounded-full bg-white/10 blur-2xl" />
        <div className="pointer-events-none absolute -bottom-12 -left-10 h-36 w-36 rounded-full bg-cyan-200/15 blur-xl" />

        <div className="relative flex flex-col gap-5 sm:flex-row sm:items-center sm:justify-between">
          <div className="space-y-2">
            <div className="flex flex-wrap items-center gap-2">
              <span className="inline-flex items-center gap-1.5 rounded-full bg-white/15 px-3 py-1 text-xs font-semibold backdrop-blur-xs">
                <Clock className="h-3.5 w-3.5" />
                <span>Menuju Waktu Shalat</span>
              </span>
              <span className="inline-flex items-center rounded-full border border-white/25 bg-white/10 px-2.5 py-1 text-[11px] font-medium">
                Standar Kemenag RI
              </span>
            </div>

            {nextPrayer ? (
              <div className="flex flex-wrap items-baseline gap-x-3 gap-y-1 pt-1">
                <span className="text-3xl sm:text-4xl font-bold tracking-tight">
                  {nextPrayer.name}
                </span>
                <span className="text-2xl sm:text-3xl font-semibold text-cyan-100">
                  {nextPrayer.time}
                </span>
                <span className="inline-flex items-center rounded-full bg-white px-3 py-0.5 text-xs font-bold text-[#005F73] shadow-2xs">
                  {nextPrayer.isTomorrow ? `Besok • ${nextPrayer.countdownLabel}` : nextPrayer.countdownLabel}
                </span>
              </div>
            ) : (
              <p className="text-xl sm:text-2xl font-bold pt-1">
                {loading ? 'Menghitung waktu shalat...' : `Jadwal Shalat • ${cityLabel}`}
              </p>
            )}

            <p className="text-xs sm:text-sm text-cyan-50/90">
              Lokasi aktif: <strong className="font-semibold text-white">{cityLabel}</strong>
            </p>
          </div>

          <div className="rounded-xl border border-white/20 bg-white/10 px-4 py-3 backdrop-blur-xs sm:text-right shrink-0">
            <p className="text-xs font-medium text-cyan-100">Tanggal</p>
            <p className="text-sm font-semibold text-white mt-0.5">{gregorianLabel}</p>
            <p className="text-xs font-medium text-cyan-100 mt-1">{hijriLabel}</p>
          </div>
        </div>
      </section>

      {/* Date Navigator */}
      <div className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200 bg-white p-3 shadow-2xs">
        <Button
          type="button"
          variant="outline"
          size="sm"
          onClick={() => shiftDate(-1)}
          className="gap-1.5"
        >
          <ChevronLeft className="h-4 w-4" />
          <span>Hari Sebelumnya</span>
        </Button>

        <div className="flex items-center gap-2">
          <Calendar className="h-4 w-4 text-[#00768C]" aria-hidden="true" />
          <span className="text-xs sm:text-sm font-semibold text-slate-800">{gregorianLabel}</span>
          {!viewingToday && (
            <Button
              type="button"
              variant="secondary"
              size="xs"
              onClick={resetToToday}
              className="bg-[#EAF8FB] text-[#00768C] hover:bg-[#DCF4F9]"
            >
              Hari Ini
            </Button>
          )}
        </div>

        <Button
          type="button"
          variant="outline"
          size="sm"
          onClick={() => shiftDate(1)}
          className="gap-1.5"
        >
          <span>Hari Berikutnya</span>
          <ChevronRight className="h-4 w-4" />
        </Button>
      </div>

      {/* Prayer Grid / States */}
      {loading ? (
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5" aria-busy="true">
          {Array.from({ length: 8 }, (_, idx) => (
            <div key={idx} className="rounded-2xl border border-slate-200 bg-white p-4 space-y-3">
              <div className="flex items-center justify-between">
                <div className="h-4 w-20 animate-pulse rounded bg-slate-200" />
                <div className="h-7 w-7 animate-pulse rounded-lg bg-slate-100" />
              </div>
              <div className="h-7 w-24 animate-pulse rounded bg-slate-200" />
            </div>
          ))}
        </div>
      ) : errorMessage && !schedule ? (
        <div className="flex flex-col items-center justify-center rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-12 text-center">
          <div className="flex h-12 w-12 items-center justify-center rounded-full bg-rose-50 text-rose-600 mb-3">
            <AlertCircle className="h-6 w-6" />
          </div>
          <h2 className="text-base font-semibold text-slate-900">Jadwal Tidak Dapat Dimuat</h2>
          <p className="mt-1 max-w-md text-sm text-slate-600">{errorMessage}</p>
          <Button
            type="button"
            onClick={() => void loadSchedule(city, selectedDate)}
            className="mt-4 gap-2 bg-[#00768C] hover:bg-[#005F73] text-white"
          >
            <RefreshCw className="h-4 w-4" />
            <span>Coba Lagi</span>
          </Button>
        </div>
      ) : prayerEntries.length === 0 ? (
        <div className="rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-12 text-center">
          <p className="text-sm font-medium text-slate-700">Tidak ada data waktu shalat untuk tanggal ini.</p>
        </div>
      ) : (
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
          {prayerEntries.map((entry) => {
            const isNext =
              viewingToday &&
              nextPrayer !== null &&
              !nextPrayer.isTomorrow &&
              nextPrayer.name.toLowerCase() === entry.label.toLowerCase();

            return (
              <div
                key={entry.key}
                className={`relative rounded-2xl border p-4 transition-all ${
                  isNext
                    ? 'border-[#00768C] bg-gradient-to-br from-[#00768C] to-[#0096B4] text-white shadow-md ring-2 ring-[#00B8D9]/30'
                    : 'border-slate-200 bg-white text-slate-900 shadow-2xs hover:border-[#CBEBF2]'
                }`}
              >
                <div className="flex items-start justify-between gap-2">
                  <div>
                    <div className="flex items-center gap-2">
                      <span className={`text-sm font-semibold ${isNext ? 'text-white' : 'text-slate-900'}`}>
                        {entry.label}
                      </span>
                      {isNext && (
                        <span className="inline-flex items-center rounded-full bg-white px-2 py-0.5 text-[11px] font-bold text-[#005F73]">
                          Berikutnya
                        </span>
                      )}
                    </div>
                    <p className={`text-xs mt-0.5 ${isNext ? 'text-cyan-100' : 'text-slate-500'}`}>
                      {entry.isFardhu ? `Shalat Wajib • ${entry.periodTag}` : entry.periodTag}
                    </p>
                  </div>

                  <div
                    className={`flex h-8 w-8 items-center justify-center rounded-lg ${
                      isNext ? 'bg-white/20' : 'bg-[#EAF8FB]'
                    }`}
                  >
                    {renderPrayerIcon(entry.key, isNext)}
                  </div>
                </div>

                <p className={`mt-4 text-2xl font-bold tracking-tight tabular-nums ${isNext ? 'text-white' : 'text-slate-900'}`}>
                  {entry.time}
                </p>
              </div>
            );
          })}
        </div>
      )}

      {/* Searchable City Picker Modal */}
      <Dialog open={cityDialogOpen} onOpenChange={setCityDialogOpen}>
        <DialogContent className="sm:max-w-md">
          <DialogHeader>
            <DialogTitle>Pilih Kota / Kabupaten</DialogTitle>
            <DialogDescription>
              Cari wilayah sesuai daftar resmi Kementerian Agama RI atau gunakan GPS.
            </DialogDescription>
          </DialogHeader>

          <button
            type="button"
            onClick={() => void handleDetectGpsLocation()}
            disabled={detectingGps}
            className="flex w-full items-center gap-3 rounded-xl border border-[#CBEBF2] bg-[#EAF8FB] px-3.5 py-2.5 text-left transition-colors hover:bg-[#DCF4F9] disabled:opacity-60 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00768C]"
          >
            <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-white text-[#00768C] shadow-2xs">
              {detectingGps ? (
                <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" />
              ) : (
                <LocateFixed className="h-4 w-4" aria-hidden="true" />
              )}
            </span>
            <span className="min-w-0 flex-1">
              <span className="block text-sm font-semibold text-[#005F73]">
                {detectingGps ? 'Mendeteksi lokasi GPS...' : 'Gunakan Lokasi Saat Ini (GPS)'}
              </span>
              <span className="block text-xs text-slate-600">
                Sesuaikan jadwal shalat otomatis berdasarkan lokasi Anda
              </span>
            </span>
          </button>

          {gpsFeedback !== null && gpsFeedback.kind === 'error' && (
            <div
              role="alert"
              className="flex items-start gap-2 rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-800"
            >
              <AlertCircle className="mt-0.5 h-4 w-4 shrink-0 text-rose-600" aria-hidden="true" />
              <span>{gpsFeedback.message}</span>
            </div>
          )}

          <div className="relative">
            <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
            <Input
              type="search"
              value={cityQuery}
              onChange={(e) => setCityQuery(e.target.value)}
              placeholder="Cari kota, misal: Jakarta, Bandung, Surabaya..."
              className="pl-9"
              autoFocus
            />
          </div>

          <div className="max-h-72 overflow-y-auto divide-y divide-slate-100 rounded-xl border border-slate-200">
            {citiesLoading ? (
              <div className="p-6 text-center text-sm text-slate-500">Memuat daftar kota...</div>
            ) : cities.length === 0 ? (
              <div className="p-6 text-center text-sm text-slate-500">
                Kota tidak ditemukan. Coba kata kunci lain.
              </div>
            ) : (
              cities.map((item) => {
                const selected = item.id === city.id;

                return (
                  <button
                    key={item.id}
                    type="button"
                    onClick={() => handleSelectCity(item)}
                    className={`flex w-full items-center justify-between px-3.5 py-2.5 text-left text-sm transition-colors hover:bg-[#EAF8FB]/70 focus-visible:outline-none focus-visible:bg-[#EAF8FB] ${
                      selected ? 'bg-[#EAF8FB] font-semibold text-[#00768C]' : 'text-slate-800'
                    }`}
                  >
                    <span>{formatDisplayCityName(item.lokasi)}</span>
                    {selected && <Check className="h-4 w-4 shrink-0 text-[#00768C]" />}
                  </button>
                );
              })
            )}
          </div>
        </DialogContent>
      </Dialog>
    </div>
  );
}
