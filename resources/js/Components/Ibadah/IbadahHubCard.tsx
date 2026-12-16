import React, { useCallback, useEffect, useState } from 'react';
import { Link } from '@inertiajs/react';
import { ChevronRight, RefreshCw } from 'lucide-react';
import type { DailyPrayerSchedule, IbadahBasePath, NextPrayerInfo, PrayerCity } from '@/types/ibadah';
import { getSelectedCity } from '@/lib/ibadahStorage';
import { computeNextPrayer, fetchScheduleForDate, formatDisplayCityName, resolveDzikirPeriodForSchedule } from '@/lib/ibadahApi';

interface IbadahHubCardProps {
  basePath: IbadahBasePath;
}

function MosqueClockIcon() {
  return (
    <svg viewBox="0 0 28 28" fill="none" className="h-6 w-6" aria-hidden="true">
      <path
        d="M14 3.5C11.2 6 9.5 8.3 9.5 10.6V12.5H18.5V10.6C18.5 8.3 16.8 6 14 3.5Z"
        fill="#00768C"
        fillOpacity="0.16"
        stroke="#00768C"
        strokeWidth="1.6"
        strokeLinejoin="round"
      />
      <path d="M14 2V3.5" stroke="#00768C" strokeWidth="1.6" strokeLinecap="round" />
      <path
        d="M5.5 12.5H22.5V23.5H5.5V12.5Z"
        fill="#ffffff"
        stroke="#00768C"
        strokeWidth="1.6"
        strokeLinejoin="round"
      />
      <circle cx="14" cy="18" r="3.4" fill="#EAF8FB" stroke="#00768C" strokeWidth="1.5" />
      <path d="M14 16.4V18.1L15.2 19" stroke="#00768C" strokeWidth="1.4" strokeLinecap="round" strokeLinejoin="round" />
    </svg>
  );
}

function TasbihSunMoonIcon() {
  return (
    <svg viewBox="0 0 28 28" fill="none" className="h-6 w-6" aria-hidden="true">
      <circle cx="10.5" cy="10" r="3.5" fill="#F59E0B" fillOpacity="0.25" stroke="#B45309" strokeWidth="1.5" />
      <path
        d="M19.2 6.8C17.8 7.1 16.8 8.3 16.8 9.8C16.8 11.5 18.2 12.9 19.9 12.9C20.7 12.9 21.4 12.6 22 12.1C21.5 13.7 20 14.8 18.2 14.8C16 14.8 14.2 13 14.2 10.8C14.2 8.7 15.8 7 17.8 6.7C18.3 6.6 18.8 6.7 19.2 6.8Z"
        fill="#D97706"
        fillOpacity="0.22"
        stroke="#B45309"
        strokeWidth="1.4"
        strokeLinejoin="round"
      />
      <path
        d="M7.5 19.5C9.5 22.3 18.5 22.3 20.5 19.5"
        stroke="#B45309"
        strokeWidth="1.5"
        strokeLinecap="round"
      />
      <circle cx="9" cy="20.4" r="1.4" fill="#B45309" />
      <circle cx="14" cy="21.5" r="1.6" fill="#D97706" />
      <circle cx="19" cy="20.4" r="1.4" fill="#B45309" />
    </svg>
  );
}

function MushafRehalIcon() {
  return (
    <svg viewBox="0 0 28 28" fill="none" className="h-6 w-6" aria-hidden="true">
      <path
        d="M4.5 8.2C7.8 7 11.2 7.5 14 9.5C16.8 7.5 20.2 7 23.5 8.2V18.8C20.2 17.6 16.8 18.1 14 20.1C11.2 18.1 7.8 17.6 4.5 18.8V8.2Z"
        fill="#059669"
        fillOpacity="0.14"
        stroke="#047857"
        strokeWidth="1.6"
        strokeLinejoin="round"
      />
      <path d="M14 9.5V20.1" stroke="#047857" strokeWidth="1.5" strokeLinecap="round" />
      <path d="M7.2 11.4H11.4M7.2 14.2H11.4M16.6 11.4H20.8M16.6 14.2H20.8" stroke="#047857" strokeWidth="1.3" strokeLinecap="round" />
      <path d="M8.5 23.5L14 20.5L19.5 23.5" stroke="#047857" strokeWidth="1.6" strokeLinecap="round" strokeLinejoin="round" />
    </svg>
  );
}

export default function IbadahHubCard({ basePath }: IbadahHubCardProps) {
  const [city, setCity] = useState<PrayerCity>(() => getSelectedCity());
  const [todaySchedule, setTodaySchedule] = useState<DailyPrayerSchedule | null>(null);
  const [tomorrowSchedule, setTomorrowSchedule] = useState<DailyPrayerSchedule | null>(null);
  const [now, setNow] = useState<Date>(() => new Date());
  const [loading, setLoading] = useState<boolean>(true);
  const [hasError, setHasError] = useState<boolean>(false);

  const loadSchedules = useCallback(async () => {
    const activeCity = getSelectedCity();
    setCity(activeCity);
    setHasError(false);

    try {
      const current = new Date();
      const nextDay = new Date(current);
      nextDay.setDate(current.getDate() + 1);

      const [todayResult, tomorrowResult] = await Promise.all([
        fetchScheduleForDate(activeCity.id, current),
        fetchScheduleForDate(activeCity.id, nextDay),
      ]);

      setTodaySchedule(todayResult);
      setTomorrowSchedule(tomorrowResult);
      setNow(new Date());

      if (!todayResult) {
        setHasError(true);
      }
    } catch {
      setHasError(true);
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    void loadSchedules();

    const tickInterval = window.setInterval(() => {
      if (!document.hidden) {
        setNow(new Date());
      }
    }, 60000);

    const handleVisibility = () => {
      if (!document.hidden) {
        setNow(new Date());
        void loadSchedules();
      }
    };

    document.addEventListener('visibilitychange', handleVisibility);

    return () => {
      window.clearInterval(tickInterval);
      document.removeEventListener('visibilitychange', handleVisibility);
    };
  }, [loadSchedules]);

  const nextPrayer: NextPrayerInfo | null = todaySchedule
    ? computeNextPrayer(todaySchedule, now, tomorrowSchedule)
    : null;

  const cityDisplay = formatDisplayCityName(city.lokasi);

  const autoDzikirPeriod = resolveDzikirPeriodForSchedule(now, todaySchedule);

  return (
    <section
      aria-label="Pusat Ibadah Harian"
      className="rounded-2xl border border-slate-200/90 bg-white shadow-xs overflow-hidden"
    >
      {/* Top Prayer Summary Bar */}
      <div className="flex flex-wrap items-center justify-between gap-3 px-4 py-3.5 sm:px-5 bg-gradient-to-r from-[#F4FBFD] via-white to-white">
        <div className="flex items-center gap-3 min-w-0">
          <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-[#CBEBF2] bg-[#EAF8FB]">
            <MosqueClockIcon />
          </div>

          <div className="min-w-0">
            {loading ? (
              <div className="space-y-1.5" aria-busy="true" aria-label="Memuat jadwal shalat">
                <div className="h-4 w-40 animate-pulse rounded bg-slate-200" />
                <div className="h-3 w-28 animate-pulse rounded bg-slate-100" />
              </div>
            ) : nextPrayer ? (
              <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
                <span className="text-sm sm:text-base font-semibold text-slate-900">
                  {nextPrayer.name} • {nextPrayer.time}
                </span>
                <span className="inline-flex items-center rounded-full bg-[#E0F4FE] px-2.5 py-0.5 text-xs font-semibold text-[#00768C]">
                  {nextPrayer.countdownLabel}
                </span>
                <span className="text-xs font-medium text-slate-600">
                  • {cityDisplay}
                </span>
              </div>
            ) : (
              <div className="flex flex-wrap items-center gap-2">
                <span className="text-sm font-semibold text-slate-800">
                  Jadwal Shalat • {cityDisplay}
                </span>
                {hasError && (
                  <button
                    type="button"
                    onClick={() => {
                      setLoading(true);
                      void loadSchedules();
                    }}
                    className="inline-flex items-center gap-1 rounded-full border border-slate-200 bg-white px-2.5 py-0.5 text-xs font-medium text-slate-700 hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00768C]"
                  >
                    <RefreshCw className="h-3 w-3" />
                    Muat ulang
                  </button>
                )}
              </div>
            )}
          </div>
        </div>

        <Link
          href={`${basePath}/shalat`}
          className="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs sm:text-sm font-semibold text-[#00768C] hover:bg-[#EAF8FB] hover:text-[#005F73] transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00768C] shrink-0"
        >
          <span>Jadwal Lengkap</span>
          <ChevronRight className="h-4 w-4" aria-hidden="true" />
        </Link>
      </div>

      {/* Subtle Divider */}
      <div className="border-t border-slate-100" />

      {/* Bottom 3 Responsive Action Tiles */}
      <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 p-4 sm:px-5">
        <Link
          href={`${basePath}/shalat`}
          className="group flex items-center gap-3 rounded-xl border border-[#CBEBF2] bg-[#EAF8FB] px-3.5 py-3 transition-all duration-200 hover:-translate-y-0.5 hover:shadow-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00768C]"
        >
          <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-white/90 border border-[#CBEBF2] shadow-2xs transition-transform duration-200 group-hover:scale-105">
            <MosqueClockIcon />
          </div>
          <div className="min-w-0 flex-1">
            <p className="text-sm font-semibold text-slate-900 truncate">Jadwal Shalat</p>
            <p className="text-xs text-slate-700 truncate">Waktu shalat Kemenag RI</p>
          </div>
          <ChevronRight className="h-4 w-4 shrink-0 text-[#00768C] opacity-70 transition-transform duration-200 group-hover:translate-x-0.5" aria-hidden="true" />
        </Link>

        <Link
          href={`${basePath}/dzikir`}
          className="group flex items-center gap-3 rounded-xl border border-[#FDE68A] bg-[#FFF9EB] px-3.5 py-3 transition-all duration-200 hover:-translate-y-0.5 hover:shadow-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-600"
        >
          <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-white/90 border border-[#FDE68A] shadow-2xs transition-transform duration-200 group-hover:scale-105">
            <TasbihSunMoonIcon />
          </div>
          <div className="min-w-0 flex-1">
            <p className="text-sm font-semibold text-slate-900 truncate">Dzikir Pagi &amp; Petang</p>
            <p className="text-xs text-slate-700 truncate">
              {todaySchedule
                ? autoDzikirPeriod === 'pagi'
                  ? `Waktu Pagi (Subuh ${todaySchedule.subuh})`
                  : `Waktu Petang (Ashar ${todaySchedule.ashar})`
                : 'Susunan Ust. Yazid Jawas'}
            </p>
          </div>
          <ChevronRight className="h-4 w-4 shrink-0 text-amber-700 opacity-70 transition-transform duration-200 group-hover:translate-x-0.5" aria-hidden="true" />
        </Link>

        <Link
          href={`${basePath}/quran`}
          className="group flex items-center gap-3 rounded-xl border border-[#A7F3D0] bg-[#ECFDF5] px-3.5 py-3 transition-all duration-200 hover:-translate-y-0.5 hover:shadow-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-700"
        >
          <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-white/90 border border-[#A7F3D0] shadow-2xs transition-transform duration-200 group-hover:scale-105">
            <MushafRehalIcon />
          </div>
          <div className="min-w-0 flex-1">
            <p className="text-sm font-semibold text-slate-900 truncate">Al-Qur&apos;an</p>
            <p className="text-xs text-slate-700 truncate">114 Surah &amp; penanda ayat</p>
          </div>
          <ChevronRight className="h-4 w-4 shrink-0 text-emerald-700 opacity-70 transition-transform duration-200 group-hover:translate-x-0.5" aria-hidden="true" />
        </Link>
      </div>
    </section>
  );
}
