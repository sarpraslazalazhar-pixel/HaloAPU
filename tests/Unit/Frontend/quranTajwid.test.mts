import assert from 'node:assert/strict';
import test from 'node:test';

import { TAJWID_COLORS, TAJWID_LEGEND_ITEMS, tokenizeTajwid } from '../../../resources/js/lib/quranTajwid.ts';

function joinText(segments: Array<{ text: string; rule: string | null }>): string {
  let combined = '';

  for (const seg of segments) {
    combined += seg.text;
  }

  return combined;
}

function rulesSummary(segments: Array<{ text: string; rule: string | null }>): Array<string> {
  const result: Array<string> = [];

  for (const seg of segments) {
    if (seg.rule !== null) {
      result.push(`${seg.rule}:${seg.text}`);
    }
  }

  return result;
}

test('preserves exact Unicode text integrity without losing or reordering characters', () => {
  const samples = [
    'بِسْمِ اللّٰهِ الرَّحْمٰنِ الرَّحِيْمِ',
    'الۤمّۤ ۚ',
    'تَرْمِيْهِمْ بِحِجَارَةٍ مِّنْ سِجِّيْلٍۙ',
    'لَيُنْۢبَذَنَّ فِى الْحُطَمَةِۖ',
    'وَمَآ اُمِرُوْٓا اِلَّا لِيَعْبُدُوا اللّٰهَ',
    'مَا لَهُۥٓ أَخْلَدَهُۥۙ',
    'الدُّنْيَا وَالْاٰخِرَةِ',
  ];

  for (const sample of samples) {
    const segments = tokenizeTajwid(sample);
    assert.equal(joinText(segments), sample);
  }
});

test('detects Qalqalah Sugra & Kubra, Idgham Bilaghunnah, and excludes Mad Iwadh', () => {
  // Surah Al-Ikhlas Ayat 3: قلقلة صغرى على دْ مرتين
  const ikhlas3 = 'لَمْ يَلِدْ ۙ وَلَمْ يُوْلَدْۙ';
  assert.deepEqual(rulesSummary(tokenizeTajwid(ikhlas3)), [
    'qalqalah:دْ',
    'qalqalah:دْ',
  ]);

  // Surah Al-Ikhlas Ayat 4: Idgham Bilaghunnah (نْ لَّ) + Qalqalah Kubra (دٌ)
  const ikhlas4 = 'وَلَمْ يَكُنْ لَّهٗ كُفُوًا اَحَدٌ ࣖ';
  assert.deepEqual(rulesSummary(tokenizeTajwid(ikhlas4)), [
    'idgham_bilaghunnah:نْ',
    'idgham_bilaghunnah:لَّ',
    'qalqalah:دٌ',
  ]);

  // Mad 'Iwadh pada akhir ayat tidak salah dideteksi sebagai Qalqalah
  const madIwadhEnd = 'عَمَلًا رَشَدًا';
  assert.deepEqual(rulesSummary(tokenizeTajwid(madIwadhEnd)), [
    'idgham_bilaghunnah:لًا',
    'idgham_bilaghunnah:رَ',
  ]);
});

test('detects Ghunnah, Ikhfa Haqiqi, Idgham Bighunnah, Mim Sukun, Iqlab, and Mad Panjang', () => {
  // Al-Fil 4: Mim Sukun (Ikhfa Syafawi), Idgham Bighunnah, Ikhfa Haqiqi
  const alFil4 = 'تَرْمِيْهِمْ بِحِجَارَةٍ مِّنْ سِجِّيْلٍۙ';
  assert.deepEqual(rulesSummary(tokenizeTajwid(alFil4)), [
    'mim_sukun:مْ',
    'idgham_bighunnah:ةٍ',
    'idgham_bighunnah:مِّ',
    'ikhfa:نْ',
  ]);

  // Al-Humazah 4: Iqlab Kemenag (نْۢ) + Ghunnah (نَّ)
  const alHumazah4 = 'كَلَّا لَيُنْۢبَذَنَّ فِى الْحُطَمَةِۖ';
  assert.deepEqual(rulesSummary(tokenizeTajwid(alHumazah4)), [
    'iqlab:نْۢ',
    'ghunnah:نَّ',
  ]);

  // Al-Baqarah 1 & Al-Bayyinah 5: Mad Panjang (06E4 & 0653)
  assert.deepEqual(rulesSummary(tokenizeTajwid('الۤمّۤ')), ['mad_panjang:لۤمّۤ']);
  assert.deepEqual(rulesSummary(tokenizeTajwid('وَمَآ اُمِرُوْٓا')), [
    'mad_panjang:آ',
    'mad_panjang:وْٓ',
  ]);
});

test('does NOT misclassify Izhar Wajib words as Idgham Bighunnah and stops cross-word at strong waqaf', () => {
  const izharWajib = 'زِيْنَةُ الْحَيٰوةِ الدُّنْيَا وَبُنْيَانٌ وَصِنْوَانٌ وَقِنْوَانٌ';
  const summary = rulesSummary(tokenizeTajwid(izharWajib));
  assert.equal(summary.some((item) => item.startsWith('idgham_bighunnah:نْ')), false);

  const waqafStop = 'نَارًا ۚ فَلَمَّآ';
  assert.deepEqual(rulesSummary(tokenizeTajwid(waqafStop)), [
    'ghunnah:مَّ',
    'mad_panjang:آ',
  ]);
});

test('exposes complete legend metadata matching color map', () => {
  assert.equal(TAJWID_LEGEND_ITEMS.length, 8);

  for (const item of TAJWID_LEGEND_ITEMS) {
    assert.equal(item.color, TAJWID_COLORS[item.id]);
    assert.ok(item.label.length > 0);
    assert.ok(item.sampleArabic.length > 0);
  }
});
