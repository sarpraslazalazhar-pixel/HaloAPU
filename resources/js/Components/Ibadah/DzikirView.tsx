import React, { useCallback, useEffect, useRef, useState } from 'react';
import { Link } from '@inertiajs/react';
import {
  ArrowLeft,
  BookOpen,
  Check,
  ChevronLeft,
  ChevronRight,
  Hand,
  RotateCcw,
  SkipForward,
  SlidersHorizontal,
  Sparkles,
  Sun,
  Moon,
  Volume2,
  VolumeX,
} from 'lucide-react';
import type {
  DailyPrayerSchedule,
  DzikirCountEntry,
  DzikirItem,
  DzikirPeriod,
  IbadahBasePath,
} from '@/types/ibadah';
import { getDzikirItemsForPeriod, getDzikirTextForPeriod, isDzikirMilestone } from '@/data/dzikirYazidJawas';
import {
  getCachedScheduleForDate,
  getSelectedCity,
  loadDailyDzikirCounts,
  saveDailyDzikirCounts,
} from '@/lib/ibadahStorage';
import { fetchScheduleForDate, resolveDzikirPeriodForSchedule } from '@/lib/ibadahApi';
import { Button } from '@/Components/ui/button';

interface DzikirViewProps {
  basePath: IbadahBasePath;
}

const BEAD_OFFSETS = [-3, -2, -1, 0, 1, 2, 3];

function entriesToMap(entries: DzikirCountEntry[]): Map<number, number> {
  const map = new Map<number, number>();

  for (const entry of entries) {
    map.set(entry.itemId, entry.count);
  }

  return map;
}

function mapToEntries(map: Map<number, number>): DzikirCountEntry[] {
  const entries: DzikirCountEntry[] = [];

  for (const [itemId, count] of map.entries()) {
    if (count > 0) {
      entries.push({ itemId, count });
    }
  }

  return entries;
}

interface InitialPrayerResolution {
  period: DzikirPeriod;
  schedule: DailyPrayerSchedule | null;
}

function resolveInitialPrayerPeriod(): InitialPrayerResolution {
  const now = new Date();

  const city = getSelectedCity();

  const cachedSchedule = getCachedScheduleForDate(city.id, now);

  return {
    period: resolveDzikirPeriodForSchedule(now, cachedSchedule),
    schedule: cachedSchedule,
  };
}

export default function DzikirView({ basePath }: DzikirViewProps) {
  const dashboardHref = basePath === '/admin/ibadah' ? '/admin/dashboard' : '/dashboard';

  const [initialResolved] = useState<InitialPrayerResolution>(() => resolveInitialPrayerPeriod());

  const [period, setPeriod] = useState<DzikirPeriod>(() => initialResolved.period);

  const [todaySchedule, setTodaySchedule] = useState<DailyPrayerSchedule | null>(
    () => initialResolved.schedule
  );

  const [countsMap, setCountsMap] = useState<Map<number, number>>(() =>
    entriesToMap(loadDailyDzikirCounts(initialResolved.period))
  );

  const manualPeriodRef = useRef<boolean>(false);

  const [activeIndex, setActiveIndex] = useState<number>(0);

  const [arabicSize, setArabicSize] = useState<number>(28);
  const [showLatin, setShowLatin] = useState<boolean>(true);
  const [showTranslation, setShowTranslation] = useState<boolean>(true);
  const [showDalil, setShowDalil] = useState<boolean>(true);
  const [settingsOpen, setSettingsOpen] = useState<boolean>(false);

  const [autoAdvance, setAutoAdvance] = useState<boolean>(true);
  const [hapticsEnabled, setHapticsEnabled] = useState<boolean>(true);
  const [pulseActive, setPulseActive] = useState<boolean>(false);
  const [milestoneBanner, setMilestoneBanner] = useState<string | null>(null);

  const saveTimerRef = useRef<number | null>(null);

  const autoNextTimerRef = useRef<number | null>(null);

  const pulseTimerRef = useRef<number | null>(null);

  const milestoneTimerRef = useRef<number | null>(null);

  const chipRefs = useRef<Array<HTMLButtonElement | null>>([]);

  const items: DzikirItem[] = getDzikirItemsForPeriod(period);

  const pagiItemsCount = getDzikirItemsForPeriod('pagi').length;

  const petangItemsCount = getDzikirItemsForPeriod('petang').length;

  const safeIndex = items.length > 0 ? Math.min(activeIndex, items.length - 1) : 0;

  const activeItem: DzikirItem | null = items[safeIndex] ?? null;

  useEffect(() => {
    const activeChip = chipRefs.current[safeIndex];

    if (activeChip) {
      activeChip.scrollIntoView({
        behavior: 'smooth',
        inline: 'center',
        block: 'nearest',
      });
    }
  }, [safeIndex, period]);

  const scheduleSave = useCallback((targetPeriod: DzikirPeriod, nextMap: Map<number, number>) => {
    if (saveTimerRef.current !== null) {
      window.clearTimeout(saveTimerRef.current);
    }

    saveTimerRef.current = window.setTimeout(() => {
      saveDailyDzikirCounts(targetPeriod, mapToEntries(nextMap));
      saveTimerRef.current = null;
    }, 350);
  }, []);

  const flushTimers = useCallback(() => {
    if (autoNextTimerRef.current !== null) {
      window.clearTimeout(autoNextTimerRef.current);
      autoNextTimerRef.current = null;
    }

    if (pulseTimerRef.current !== null) {
      window.clearTimeout(pulseTimerRef.current);
      pulseTimerRef.current = null;
    }

    if (milestoneTimerRef.current !== null) {
      window.clearTimeout(milestoneTimerRef.current);
      milestoneTimerRef.current = null;
    }
  }, []);

  useEffect(() => {
    return () => {
      flushTimers();

      if (saveTimerRef.current !== null) {
        window.clearTimeout(saveTimerRef.current);
      }
    };
  }, [flushTimers]);

  useEffect(() => {
    let active = true;

    const syncWithPrayerSchedule = async () => {
      const now = new Date();

      const city = getSelectedCity();

      const schedule = await fetchScheduleForDate(city.id, now);

      if (!active || !schedule) {
        return;
      }

      setTodaySchedule(schedule);

      if (manualPeriodRef.current) {
        return;
      }

      const nextAutoPeriod = resolveDzikirPeriodForSchedule(now, schedule);

      setPeriod((currentPeriod) => {
        if (currentPeriod === nextAutoPeriod) {
          return currentPeriod;
        }

        setCountsMap(entriesToMap(loadDailyDzikirCounts(nextAutoPeriod)));
        setActiveIndex(0);
        setMilestoneBanner(null);

        return nextAutoPeriod;
      });
    };

    void syncWithPrayerSchedule();

    const handleVisibility = () => {
      if (!document.hidden) {
        void syncWithPrayerSchedule();
      }
    };

    document.addEventListener('visibilitychange', handleVisibility);

    return () => {
      active = false;
      document.removeEventListener('visibilitychange', handleVisibility);
    };
  }, []);

  const handleSwitchPeriod = (nextPeriod: DzikirPeriod) => {
    manualPeriodRef.current = true;

    if (nextPeriod === period) {
      return;
    }

    if (saveTimerRef.current !== null) {
      window.clearTimeout(saveTimerRef.current);
      saveTimerRef.current = null;
    }

    saveDailyDzikirCounts(period, mapToEntries(countsMap));
    flushTimers();
    setPeriod(nextPeriod);
    setCountsMap(entriesToMap(loadDailyDzikirCounts(nextPeriod)));
    setActiveIndex(0);
    setMilestoneBanner(null);
  };

  const triggerFeedback = useCallback(
    (isMilestoneHit: boolean, isDoneHit: boolean) => {
      setPulseActive(true);

      if (pulseTimerRef.current !== null) {
        window.clearTimeout(pulseTimerRef.current);
      }

      pulseTimerRef.current = window.setTimeout(() => {
        setPulseActive(false);
      }, 150);

      if (hapticsEnabled && typeof navigator !== 'undefined' && navigator.vibrate) {
        if (isDoneHit) {
          navigator.vibrate([18, 30, 22]);
        } else if (isMilestoneHit) {
          navigator.vibrate([12, 20, 12]);
        } else {
          navigator.vibrate(12);
        }
      }
    },
    [hapticsEnabled]
  );

  const scheduleAutoAdvance = useCallback(
    (currentIdx: number, totalItems: number) => {
      if (!autoAdvance || currentIdx >= totalItems - 1) {
        return;
      }

      if (autoNextTimerRef.current !== null) {
        window.clearTimeout(autoNextTimerRef.current);
      }

      autoNextTimerRef.current = window.setTimeout(() => {
        setActiveIndex((prev) => Math.min(totalItems - 1, prev + 1));
        setMilestoneBanner(null);
      }, 450);
    },
    [autoAdvance]
  );

  const handleIncrement = useCallback(() => {
    if (!activeItem) {
      return;
    }

    const currentCount = countsMap.get(activeItem.id) ?? 0;

    if (currentCount >= activeItem.targetCount) {
      if (safeIndex < items.length - 1) {
        setActiveIndex(safeIndex + 1);
      }

      return;
    }

    const nextCount = currentCount + 1;
    const nextMap = new Map(countsMap);
    nextMap.set(activeItem.id, nextCount);
    setCountsMap(nextMap);
    scheduleSave(period, nextMap);

    const isDoneHit = nextCount === activeItem.targetCount;
    const isMilestoneHit = isDzikirMilestone(nextCount, activeItem.targetCount);
    triggerFeedback(isMilestoneHit, isDoneHit);

    if (isMilestoneHit || isDoneHit) {
      setMilestoneBanner(
        isDoneHit
          ? `Selesai ${activeItem.targetCount}x!`
          : `Capaian ${nextCount} / ${activeItem.targetCount}`
      );

      if (milestoneTimerRef.current !== null) {
        window.clearTimeout(milestoneTimerRef.current);
      }

      milestoneTimerRef.current = window.setTimeout(() => {
        setMilestoneBanner(null);
      }, 1600);
    }

    if (isDoneHit) {
      scheduleAutoAdvance(safeIndex, items.length);
    }
  }, [activeItem, countsMap, items.length, period, safeIndex, scheduleAutoAdvance, scheduleSave, triggerFeedback]);

  const handleCompleteWithFingers = useCallback(() => {
    if (!activeItem) {
      return;
    }

    const nextMap = new Map(countsMap);
    nextMap.set(activeItem.id, activeItem.targetCount);
    setCountsMap(nextMap);
    scheduleSave(period, nextMap);
    triggerFeedback(false, true);
    setMilestoneBanner(`Tuntas dengan hitung jari (${activeItem.targetCount}x)`);
    scheduleAutoAdvance(safeIndex, items.length);
  }, [activeItem, countsMap, items.length, period, safeIndex, scheduleAutoAdvance, scheduleSave, triggerFeedback]);

  const handleResetItem = useCallback(() => {
    if (!activeItem) {
      return;
    }

    flushTimers();
    const nextMap = new Map(countsMap);
    nextMap.set(activeItem.id, 0);
    setCountsMap(nextMap);
    scheduleSave(period, nextMap);
    setMilestoneBanner(null);
  }, [activeItem, countsMap, flushTimers, period, scheduleSave]);

  const goToIndex = useCallback(
    (targetIdx: number) => {
      if (items.length === 0) {
        return;
      }

      if (autoNextTimerRef.current !== null) {
        window.clearTimeout(autoNextTimerRef.current);
        autoNextTimerRef.current = null;
      }

      const clamped = Math.max(0, Math.min(items.length - 1, targetIdx));
      setActiveIndex(clamped);
      setMilestoneBanner(null);
    },
    [items.length]
  );

  useEffect(() => {
    const onKeyDown = (e: KeyboardEvent) => {
      const target = e.target;

      if (
        target instanceof HTMLInputElement ||
        target instanceof HTMLTextAreaElement ||
        target instanceof HTMLSelectElement
      ) {
        return;
      }

      if (e.key === 'ArrowLeft') {
        e.preventDefault();
        goToIndex(safeIndex - 1);

        return;
      }

      if (e.key === 'ArrowRight') {
        e.preventDefault();
        goToIndex(safeIndex + 1);

        return;
      }

      if (e.key === ' ' || e.key === 'Enter') {
        if (target instanceof HTMLButtonElement || target instanceof HTMLAnchorElement) {
          return;
        }

        e.preventDefault();
        handleIncrement();
      }
    };

    window.addEventListener('keydown', onKeyDown);

    return () => window.removeEventListener('keydown', onKeyDown);
  }, [goToIndex, handleIncrement, safeIndex]);

  let completedCount = 0;

  for (const item of items) {
    if ((countsMap.get(item.id) ?? 0) >= item.targetCount) {
      completedCount += 1;
    }
  }

  const sessionPercent = items.length > 0 ? Math.round((completedCount / items.length) * 100) : 0;
  const allCompleted = items.length > 0 && completedCount === items.length;

  const activeCount = activeItem ? (countsMap.get(activeItem.id) ?? 0) : 0;
  const activeTarget = activeItem ? activeItem.targetCount : 1;
  const activeDone = activeCount >= activeTarget;
  const itemRatio = Math.min(1, activeCount / Math.max(1, activeTarget));
  const ringRadius = 42;
  const ringCircumference = 2 * Math.PI * ringRadius;
  const ringDashOffset = ringCircumference * (1 - itemRatio);

  const activeText = activeItem ? getDzikirTextForPeriod(activeItem, period) : null;

  return (
    <div className="space-y-5 pb-10">
      {/* Header */}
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
            <h1 className="text-xl sm:text-2xl font-bold tracking-tight text-slate-900">
              Dzikir Pagi &amp; Petang
            </h1>
            <p className="text-xs sm:text-sm text-slate-600">
              Susunan Ustadz Yazid bin Abdul Qadir Jawas (Pustaka Imam Asy-Syafi&apos;i)
            </p>
          </div>
        </div>

        <div className="flex items-center gap-2">
          <button
            type="button"
            onClick={() => setHapticsEnabled((prev) => !prev)}
            aria-label={hapticsEnabled ? 'Nonaktifkan getar tasbih' : 'Aktifkan getar tasbih'}
            title={hapticsEnabled ? 'Getar aktif' : 'Getar nonaktif'}
            className="inline-flex h-9 w-9 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00768C]"
          >
            {hapticsEnabled ? <Volume2 className="h-4 w-4 text-[#00768C]" /> : <VolumeX className="h-4 w-4 text-slate-400" />}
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

      {/* Reading Settings Drawer */}
      {settingsOpen && (
        <div className="rounded-2xl border border-slate-200 bg-white p-4 shadow-xs space-y-4">
          <div className="flex flex-wrap items-center justify-between gap-3">
            <div>
              <p className="text-sm font-semibold text-slate-900">Ukuran Huruf Arab</p>
              <p className="text-xs text-slate-600">Sesuaikan kenyamanan baca ({arabicSize}px)</p>
            </div>
            <div className="flex items-center gap-2">
              <Button
                type="button"
                variant="outline"
                size="sm"
                onClick={() => setArabicSize((s) => Math.max(22, s - 2))}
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
                onClick={() => setArabicSize((s) => Math.min(36, s + 2))}
                disabled={arabicSize >= 36}
              >
                A+
              </Button>
            </div>
          </div>

          <div className="flex flex-wrap gap-2 border-t border-slate-100 pt-3">
            <button
              type="button"
              onClick={() => setShowLatin((v) => !v)}
              className={`rounded-full border px-3 py-1.5 text-xs font-semibold transition-colors ${
                showLatin ? 'border-[#00768C] bg-[#EAF8FB] text-[#00768C]' : 'border-slate-200 bg-slate-50 text-slate-600'
              }`}
            >
              {showLatin ? '✓ Latin' : 'Latin'}
            </button>
            <button
              type="button"
              onClick={() => setShowTranslation((v) => !v)}
              className={`rounded-full border px-3 py-1.5 text-xs font-semibold transition-colors ${
                showTranslation ? 'border-[#00768C] bg-[#EAF8FB] text-[#00768C]' : 'border-slate-200 bg-slate-50 text-slate-600'
              }`}
            >
              {showTranslation ? '✓ Terjemahan' : 'Terjemahan'}
            </button>
            <button
              type="button"
              onClick={() => setShowDalil((v) => !v)}
              className={`rounded-full border px-3 py-1.5 text-xs font-semibold transition-colors ${
                showDalil ? 'border-[#00768C] bg-[#EAF8FB] text-[#00768C]' : 'border-slate-200 bg-slate-50 text-slate-600'
              }`}
            >
              {showDalil ? '✓ Dalil & Faedah' : 'Dalil & Faedah'}
            </button>
          </div>
        </div>
      )}

      {/* Segmented Period Switcher + Session Progress */}
      <div className="rounded-2xl border border-slate-200 bg-white p-4 shadow-2xs space-y-3">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div className="inline-flex rounded-xl bg-slate-100 p-1" role="tablist" aria-label="Pilih waktu dzikir">
            <button
              type="button"
              role="tab"
              aria-selected={period === 'pagi'}
              onClick={() => handleSwitchPeriod('pagi')}
              className={`inline-flex items-center gap-1.5 rounded-lg px-3.5 py-2 text-xs sm:text-sm font-semibold transition-all ${
                period === 'pagi'
                  ? 'bg-white text-[#00768C] shadow-xs'
                  : 'text-slate-600 hover:text-slate-900'
              }`}
            >
              <Sun className="h-4 w-4 text-amber-500" />
              <span>Dzikir Pagi ({pagiItemsCount})</span>
            </button>
            <button
              type="button"
              role="tab"
              aria-selected={period === 'petang'}
              onClick={() => handleSwitchPeriod('petang')}
              className={`inline-flex items-center gap-1.5 rounded-lg px-3.5 py-2 text-xs sm:text-sm font-semibold transition-all ${
                period === 'petang'
                  ? 'bg-white text-[#00768C] shadow-xs'
                  : 'text-slate-600 hover:text-slate-900'
              }`}
            >
              <Moon className="h-4 w-4 text-indigo-600" />
              <span>Dzikir Petang ({petangItemsCount})</span>
            </button>
          </div>

          <div className="text-right">
            <p className="text-xs font-semibold text-slate-800">
              {completedCount} / {items.length} selesai
            </p>
            <p className="text-[11px] text-slate-500">
              {todaySchedule
                ? period === 'pagi'
                  ? `Otomatis sesuai Subuh (${todaySchedule.subuh}) – Ashar (${todaySchedule.ashar})`
                  : `Otomatis mulai Ashar (${todaySchedule.ashar}) – Subuh`
                : 'Progres harian tersimpan otomatis'}
            </p>
          </div>
        </div>

        <div className="h-2 w-full overflow-hidden rounded-full bg-slate-100">
          <div
            className="h-full rounded-full bg-gradient-to-r from-[#00768C] to-[#00B8D9] transition-all duration-300"
            style={{ width: `${sessionPercent}%` }}
          />
        </div>

        {/* Horizontal Quick-Jump Named Pills */}
        <div className="flex items-center gap-1.5 overflow-x-auto pb-1 custom-scrollbar" aria-label="Lompat cepat nama doa dan dzikir">
          {items.map((item, idx) => {
            const count = countsMap.get(item.id) ?? 0;

            const done = count >= item.targetCount;

            const current = idx === safeIndex;

            const pillLabel = getDzikirTextForPeriod(item, period).shortTitle;

            return (
              <button
                key={item.id}
                ref={(el) => {
                  chipRefs.current[idx] = el;
                }}
                type="button"
                onClick={() => goToIndex(idx)}
                className={`inline-flex shrink-0 items-center gap-1.5 rounded-full border px-3 py-1.5 text-xs font-semibold whitespace-nowrap transition-all focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00768C] ${
                  current
                    ? 'border-[#00768C] bg-[#00768C] text-white shadow-2xs'
                    : done
                      ? 'border-emerald-200 bg-emerald-50 text-emerald-800 hover:bg-emerald-100'
                      : 'border-slate-200 bg-slate-50 text-slate-700 hover:bg-slate-100'
                }`}
              >
                {done && <Check className="h-3 w-3 shrink-0" aria-hidden="true" />}
                <span>
                  {idx + 1}. {pillLabel}
                </span>
              </button>
            );
          })}
        </div>
      </div>

      {/* Completion Banner */}
      {allCompleted && (
        <div className="flex items-center gap-3 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3.5 text-emerald-950">
          <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-emerald-100 text-emerald-700">
            <Sparkles className="h-5 w-5" />
          </div>
          <div>
            <p className="text-sm font-semibold">
              Alhamdulillah, seluruh dzikir {period} hari ini telah selesai!
            </p>
            <p className="text-xs text-emerald-800">
              Semoga Allah senantiasa menjaga dan melimpahkan keberkahan kepada kita semua.
            </p>
          </div>
        </div>
      )}

      {/* Main Reading Card + Interactive Tasbih Dock */}
      {!activeItem || !activeText ? (
        <div className="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center">
          <p className="text-sm text-slate-600">Tidak ada bacaan dzikir untuk waktu ini.</p>
        </div>
      ) : (
        <div className="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
          {/* Reading Card (clickable to increment) */}
          <div className="lg:col-span-8">
            <div
              role="button"
              tabIndex={0}
              onClick={handleIncrement}
              onKeyDown={(e) => {
                if (e.key === ' ' || e.key === 'Enter') {
                  e.preventDefault();
                  e.stopPropagation();
                  handleIncrement();
                }
              }}
              aria-label={`Bacaan ${activeText.title}, ketuk untuk menghitung dzikir (${activeCount} dari ${activeTarget})`}
              className={`group cursor-pointer select-none rounded-2xl border bg-white p-5 sm:p-7 shadow-xs transition-all duration-150 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00768C] ${
                activeDone
                  ? 'border-emerald-300 ring-1 ring-emerald-200'
                  : 'border-slate-200 hover:border-[#CBEBF2]'
              } ${pulseActive ? 'scale-[0.995]' : 'scale-100'}`}
            >
              <div className="space-y-2.5 pb-4 border-b border-slate-100">
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <div className="flex flex-wrap items-center gap-1.5">
                    <span className="inline-flex h-7 items-center rounded-lg bg-[#EAF8FB] px-2.5 text-xs font-bold text-[#00768C]">
                      #{safeIndex + 1} dari {items.length}
                    </span>
                    <span className="inline-flex h-7 items-center gap-1 rounded-lg bg-slate-100 px-2.5 text-xs font-semibold text-slate-700">
                      {activeItem.category}
                    </span>
                    <span
                      className={`inline-flex h-7 items-center gap-1 rounded-lg px-2.5 text-xs font-semibold ${
                        period === 'pagi'
                          ? 'bg-amber-50 text-amber-800'
                          : 'bg-indigo-50 text-indigo-800'
                      }`}
                    >
                      {period === 'pagi' ? (
                        <Sun className="h-3.5 w-3.5" aria-hidden="true" />
                      ) : (
                        <Moon className="h-3.5 w-3.5" aria-hidden="true" />
                      )}
                      <span>{period === 'pagi' ? 'Pagi' : 'Petang'}</span>
                    </span>
                  </div>

                  <span
                    className={`inline-flex items-center gap-1 rounded-full px-3 py-1 text-xs font-semibold ${
                      activeDone ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-50 text-amber-800 border border-amber-200'
                    }`}
                  >
                    {activeDone ? <Check className="h-3.5 w-3.5" /> : null}
                    <span>Dibaca {activeItem.targetCount}x</span>
                  </span>
                </div>

                <h2 className="text-base sm:text-xl font-bold tracking-tight text-slate-900">
                  {activeText.title}
                </h2>
              </div>

              {activeText.countNote && (
                <p className="mt-3 rounded-xl bg-[#F4FBFD] border border-[#CBEBF2] px-3.5 py-2 text-xs font-medium text-[#005F73]">
                  Catatan: {activeText.countNote}
                </p>
              )}

              {/* Arabic Text */}
              <div
                dir="rtl"
                lang="ar"
                className="mt-5 font-serif text-right text-slate-900 leading-[2.2]"
                style={{ fontSize: `${arabicSize}px` }}
              >
                {activeText.arabic}
              </div>

              {showLatin && (
                <p className="mt-5 text-sm sm:text-base italic leading-relaxed text-[#005F73]">
                  {activeText.latin}
                </p>
              )}

              {showTranslation && (
                <div className="mt-4 rounded-xl bg-slate-50 p-4 border border-slate-100">
                  <p className="text-xs font-semibold uppercase tracking-wider text-slate-500 mb-1">
                    Terjemahan
                  </p>
                  <p className="text-sm leading-relaxed text-slate-800">{activeText.translation}</p>
                </div>
              )}

              {showDalil && (
                <div className="mt-4 rounded-xl bg-[#FFFBEB] p-4 border border-amber-200/70 space-y-1.5">
                  <div className="flex items-center gap-1.5 text-xs font-semibold text-amber-900">
                    <BookOpen className="h-3.5 w-3.5" />
                    <span>Dalil &amp; Faedah</span>
                  </div>
                  <p className="text-xs sm:text-sm text-amber-950 leading-relaxed">{activeItem.virtue}</p>
                  <p className="text-xs font-medium text-amber-800">Sumber: {activeItem.reference}</p>
                </div>
              )}

              <p className="mt-5 text-center text-xs text-slate-500">
                Ketuk kartu bacaan ini, tombol tasbih, atau tekan <kbd className="rounded border border-slate-300 bg-slate-100 px-1.5 py-0.5 font-mono text-[11px]">Space</kbd> / <kbd className="rounded border border-slate-300 bg-slate-100 px-1.5 py-0.5 font-mono text-[11px]">Enter</kbd> untuk menghitung
              </p>
            </div>
          </div>

          {/* Interactive Tasbih Orb Panel */}
          <div className="lg:col-span-4 lg:sticky lg:top-4">
            <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs space-y-5">
              {/* Animated 7 Sliding Tasbih Beads */}
              <div className="space-y-2">
                <div className="flex items-center justify-between text-xs font-medium text-slate-600">
                  <span>Tasbih Digital</span>
                  <span className="tabular-nums font-semibold text-[#00768C]">
                    {activeCount} / {activeTarget}
                  </span>
                </div>

                <div className="relative flex h-9 items-center justify-center overflow-hidden rounded-xl bg-[#F4FBFD] border border-[#CBEBF2]">
                  <div className="pointer-events-none absolute inset-x-4 h-0.5 bg-[#00768C]/20" />
                  <div className="relative flex items-center justify-center gap-2.5">
                    {BEAD_OFFSETS.map((offset) => {
                      const virtualIdx = activeCount + offset;
                      const isCenter = offset === 0;
                      const isMilestoneBead = virtualIdx > 0 && isDzikirMilestone(virtualIdx, activeTarget);

                      return (
                        <span
                          key={offset}
                          className={`rounded-full transition-all duration-200 ${
                            isCenter
                              ? activeDone
                                ? 'h-5 w-5 bg-emerald-600 ring-4 ring-emerald-200'
                                : 'h-5 w-5 bg-[#00768C] ring-4 ring-[#00B8D9]/25'
                              : isMilestoneBead
                                ? 'h-3.5 w-3.5 bg-amber-500'
                                : 'h-3 w-3 bg-[#00768C]/45'
                          } ${pulseActive ? '-translate-x-1.5' : 'translate-x-0'}`}
                        />
                      );
                    })}
                  </div>
                </div>
              </div>

              {/* Circular SVG Progress Ring Orb */}
              <div className="flex flex-col items-center">
                <button
                  type="button"
                  onClick={handleIncrement}
                  aria-label={`Hitung dzikir (${activeCount} dari ${activeTarget})`}
                  className={`relative flex h-36 w-36 items-center justify-center rounded-full transition-transform duration-150 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-[#00B8D9]/40 ${
                    pulseActive ? 'scale-95' : 'scale-100 hover:scale-[1.02]'
                  }`}
                >
                  <svg className="h-36 w-36 -rotate-90" viewBox="0 0 100 100" aria-hidden="true">
                    <circle
                      cx="50"
                      cy="50"
                      r={ringRadius}
                      fill="none"
                      stroke="#E2E8F0"
                      strokeWidth="8"
                    />
                    <circle
                      cx="50"
                      cy="50"
                      r={ringRadius}
                      fill="none"
                      stroke={activeDone ? '#059669' : '#00768C'}
                      strokeWidth="8"
                      strokeLinecap="round"
                      strokeDasharray={ringCircumference}
                      strokeDashoffset={ringDashOffset}
                      className="transition-all duration-200"
                    />
                  </svg>

                  <div
                    className={`absolute inset-4 flex flex-col items-center justify-center rounded-full shadow-inner transition-colors ${
                      activeDone
                        ? 'bg-emerald-50 text-emerald-900 border border-emerald-200'
                        : 'bg-gradient-to-br from-[#EAF8FB] to-white text-slate-900 border border-[#CBEBF2]'
                    }`}
                  >
                    <span className="text-3xl font-extrabold tabular-nums">{activeCount}</span>
                    <span className="text-xs font-semibold text-slate-600">dari {activeTarget}x</span>
                    <span className="mt-1 text-[11px] font-semibold text-[#00768C]">
                      {activeDone ? 'Selesai ✓' : 'Ketuk +1'}
                    </span>
                  </div>
                </button>

                {milestoneBanner && (
                  <p className="mt-2 rounded-full bg-amber-100 px-3 py-1 text-xs font-semibold text-amber-900">
                    {milestoneBanner}
                  </p>
                )}
              </div>

              {/* Action Controls: Hitung Jari, Ulang, Auto-Advance */}
              <div className="grid grid-cols-2 gap-2">
                <Button
                  type="button"
                  variant="outline"
                  onClick={handleCompleteWithFingers}
                  disabled={activeDone}
                  className="gap-1.5 border-[#CBEBF2] bg-[#EAF8FB] text-[#005F73] hover:bg-[#DCF4F9]"
                >
                  <Hand className="h-4 w-4" />
                  <span>Hitung Jari</span>
                </Button>

                <Button
                  type="button"
                  variant="outline"
                  onClick={handleResetItem}
                  disabled={activeCount === 0}
                  className="gap-1.5"
                >
                  <RotateCcw className="h-4 w-4" />
                  <span>Ulang</span>
                </Button>
              </div>

              <div className="flex items-center justify-between rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                <div className="flex items-center gap-2 text-xs font-medium text-slate-700">
                  <SkipForward className="h-4 w-4 text-[#00768C]" />
                  <span>Lanjut otomatis saat selesai</span>
                </div>
                <button
                  type="button"
                  role="switch"
                  aria-checked={autoAdvance}
                  onClick={() => setAutoAdvance((v) => !v)}
                  className={`relative inline-flex h-6 w-11 shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00768C] ${
                    autoAdvance ? 'bg-[#00768C]' : 'bg-slate-300'
                  }`}
                >
                  <span
                    className={`pointer-events-none inline-block h-5 w-5 rounded-full bg-white shadow-xs transition-transform ${
                      autoAdvance ? 'translate-x-5' : 'translate-x-0'
                    }`}
                  />
                </button>
              </div>

              {/* Prev / Next Navigation */}
              <div className="flex items-center justify-between gap-2 border-t border-slate-100 pt-3">
                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  onClick={() => goToIndex(safeIndex - 1)}
                  disabled={safeIndex <= 0}
                  className="gap-1 flex-1"
                >
                  <ChevronLeft className="h-4 w-4" />
                  <span>Sebelumnya</span>
                </Button>

                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  onClick={() => goToIndex(safeIndex + 1)}
                  disabled={safeIndex >= items.length - 1}
                  className="gap-1 flex-1"
                >
                  <span>Berikutnya</span>
                  <ChevronRight className="h-4 w-4" />
                </Button>
              </div>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
