import React, { useMemo } from 'react';
import { TAJWID_COLORS, TAJWID_LEGEND_ITEMS, tokenizeTajwid } from '@/lib/quranTajwid';

interface TajwidTextProps {
  text: string;
  enabled: boolean;
}

/** Render teks Arab ayat Al-Qur'an dengan pewarnaan hukum tajwid per klaster huruf. */
export function TajwidText({ text, enabled }: TajwidTextProps) {
  const segments = useMemo(() => {
    if (!enabled) {
      return [];
    }

    return tokenizeTajwid(text);
  }, [text, enabled]);

  if (!enabled) {
    return <>{text}</>;
  }

  return (
    <>
      {segments.map((segment, index) => {
        if (segment.rule === null) {
          return <React.Fragment key={index}>{segment.text}</React.Fragment>;
        }

        return (
          <span key={index} style={{ color: TAJWID_COLORS[segment.rule] }}>
            {segment.text}
          </span>
        );
      })}
    </>
  );
}

/** Panel panduan ringkas 8 kategori warna hukum tajwid Standar Mushaf Indonesia. */
export function TajwidLegendPanel() {
  return (
    <section
      aria-label="Panduan Warna Hukum Tajwid"
      className="rounded-2xl border border-slate-200 bg-white p-4 shadow-xs space-y-3"
    >
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h2 className="text-sm font-bold text-slate-900">Panduan Warna Hukum Tajwid</h2>
          <p className="text-xs text-slate-600">
            Font Mushaf LPMQ Isep Misbah (Kemenag RI) dengan penandaan tajwid otomatis.
          </p>
        </div>
      </div>

      <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2.5">
        {TAJWID_LEGEND_ITEMS.map((item) => (
          <div
            key={item.id}
            className="rounded-xl border border-slate-100 bg-slate-50/70 p-3 flex flex-col justify-between gap-1.5"
          >
            <div className="flex items-center justify-between gap-2">
              <span
                className="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-[11px] font-bold"
                style={{
                  backgroundColor: item.badgeBg,
                  color: item.badgeText,
                }}
              >
                <span
                  className="h-2 w-2 rounded-full shrink-0"
                  style={{ backgroundColor: item.color }}
                />
                <span>{item.label}</span>
              </span>
            </div>

            <p className="text-[11.5px] leading-snug text-slate-600">{item.summary}</p>

            <p
              dir="rtl"
              lang="ar"
              className="font-quran text-right text-lg leading-[1.9] text-slate-900 pt-0.5"
            >
              <TajwidText text={item.sampleArabic} enabled />
            </p>
          </div>
        ))}
      </div>
    </section>
  );
}
