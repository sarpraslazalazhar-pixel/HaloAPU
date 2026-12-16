import assert from 'node:assert/strict';
import test from 'node:test';

import {
  DZIKIR_YAZID_JAWAS,
  getDzikirItemsForPeriod,
  getDzikirTextForPeriod,
} from '../../../resources/js/data/dzikirYazidJawas.ts';
import { resolveDzikirPeriodForSchedule } from '../../../resources/js/lib/ibadahPeriod.ts';
import type { DailyPrayerSchedule } from '../../../resources/js/types/ibadah.ts';

test('all 22 dzikir items define descriptive titles, short header labels, and categories', () => {
  assert.equal(DZIKIR_YAZID_JAWAS.length, 22);

  for (const item of DZIKIR_YAZID_JAWAS) {
    assert.ok(item.title.trim().length > 0);
    assert.ok(item.shortTitle.trim().length > 0);
    assert.ok(item.category.trim().length > 0);
    assert.equal(item.title.includes('/'), false);
    assert.equal(item.shortTitle.includes('/'), false);
  }
});

test('separates pagi and petang item lists and adapts period-specific titles cleanly', () => {
  const pagiItems = getDzikirItemsForPeriod('pagi');
  const petangItems = getDzikirItemsForPeriod('petang');

  assert.equal(pagiItems.length, 21);
  assert.equal(petangItems.length, 20);
  assert.equal(pagiItems.some((item) => item.id === 21), false);
  assert.equal(petangItems.some((item) => item.id === 18 || item.id === 19), false);

  for (const id of [6, 7, 15]) {
    const target = DZIKIR_YAZID_JAWAS.find((item) => item.id === id);
    assert.ok(target !== undefined);

    const pagi = getDzikirTextForPeriod(target, 'pagi');
    const petang = getDzikirTextForPeriod(target, 'petang');

    assert.ok(pagi.title.includes('Pagi'));
    assert.ok(pagi.shortTitle.includes('Pagi'));
    assert.equal(pagi.title.includes('Petang'), false);

    assert.ok(petang.title.includes('Petang'));
    assert.ok(petang.shortTitle.includes('Petang'));
    assert.equal(petang.title.includes('Pagi'), false);
  }

  const tauhid = DZIKIR_YAZID_JAWAS.find((item) => item.id === 17);
  assert.ok(tauhid !== undefined);
  assert.equal(getDzikirTextForPeriod(tauhid, 'pagi').countNote?.includes('pagi & petang'), false);
  assert.equal(getDzikirTextForPeriod(tauhid, 'petang').countNote?.includes('waktu petang'), true);
});

test('auto-selects pagi from Subuh until Ashar and petang from Ashar until Subuh', () => {
  const sampleSchedule: DailyPrayerSchedule = {
    dateKey: '2026-12-16',
    tanggalLabel: 'Rabu, 16/12/2026',
    imsak: '04:01',
    subuh: '04:11',
    terbit: '05:30',
    dhuha: '05:58',
    dzuhur: '11:54',
    ashar: '15:20',
    maghrib: '18:05',
    isya: '19:20',
  };

  assert.equal(resolveDzikirPeriodForSchedule(new Date(2026, 11, 16, 4, 10), sampleSchedule), 'petang');
  assert.equal(resolveDzikirPeriodForSchedule(new Date(2026, 11, 16, 4, 11), sampleSchedule), 'pagi');
  assert.equal(resolveDzikirPeriodForSchedule(new Date(2026, 11, 16, 15, 10), sampleSchedule), 'pagi');
  assert.equal(resolveDzikirPeriodForSchedule(new Date(2026, 11, 16, 15, 20), sampleSchedule), 'petang');
  assert.equal(resolveDzikirPeriodForSchedule(new Date(2026, 11, 16, 21, 0), sampleSchedule), 'petang');

  // Offline fallback without schedule (04:00 - 14:59 pagi, else petang)
  assert.equal(resolveDzikirPeriodForSchedule(new Date(2026, 11, 16, 3, 55), null), 'petang');
  assert.equal(resolveDzikirPeriodForSchedule(new Date(2026, 11, 16, 5, 0), null), 'pagi');
  assert.equal(resolveDzikirPeriodForSchedule(new Date(2026, 11, 16, 15, 5), null), 'petang');
});
