import assert from 'node:assert/strict';
import test from 'node:test';

import {
  matchPrayerCityFromHints,
  parseBigDataCloudReverseGeocode,
  parseNominatimReverseGeocode,
} from '../../../resources/js/lib/ibadahLocation.ts';
import type { PrayerCity } from '../../../resources/js/types/ibadah.ts';

const SAMPLE_CITIES: readonly PrayerCity[] = [
  { id: '1301', lokasi: 'KOTA JAKARTA' },
  { id: '1302', lokasi: 'KAB. KEPULAUAN SERIBU' },
  { id: '1204', lokasi: 'KAB. BOGOR' },
  { id: '1222', lokasi: 'KOTA BOGOR' },
  { id: '1203', lokasi: 'KAB. BEKASI' },
  { id: '1221', lokasi: 'KOTA BEKASI' },
  { id: '1104', lokasi: 'KAB. TANGERANG' },
  { id: '1107', lokasi: 'KOTA TANGERANG' },
  { id: '1108', lokasi: 'KOTA TANGERANG SELATAN' },
  { id: '1504', lokasi: 'KAB. SLEMAN' },
  { id: '1505', lokasi: 'KOTA YOGYAKARTA' },
  { id: '1434', lokasi: 'KOTA SURAKARTA' },
];

test('maps Jakarta Selatan municipality from BigDataCloud to KOTA JAKARTA', () => {
  const geocode = parseBigDataCloudReverseGeocode({
    countryCode: 'ID',
    city: 'Jakarta',
    locality: 'Kebayoran Baru',
    localityInfo: {
      administrative: [
        { adminLevel: 4, name: 'Jakarta' },
        { adminLevel: 5, name: 'Jakarta Selatan', description: 'kota di Provinsi Jakarta' },
      ],
    },
  });

  const matched = matchPrayerCityFromHints(SAMPLE_CITIES, geocode.hints);

  assert.equal(geocode.countryCode, 'ID');
  assert.equal(matched?.id, '1301');
  assert.equal(geocode.displayArea, 'Kebayoran Baru, Jakarta Selatan');
});

test('distinguishes KAB. BOGOR from KOTA BOGOR using BigDataCloud description', () => {
  const kab = parseBigDataCloudReverseGeocode({
    countryCode: 'ID',
    city: 'Cibinong',
    locality: 'Cibinong',
    localityInfo: {
      administrative: [
        { adminLevel: 5, name: 'Bogor', description: 'kabupaten di Provinsi Jawa Barat' },
      ],
    },
  });

  const kota = parseBigDataCloudReverseGeocode({
    countryCode: 'ID',
    city: 'Bogor',
    locality: 'Bogor Tengah',
    localityInfo: {
      administrative: [
        { adminLevel: 5, name: 'Bogor', description: 'kota di Provinsi Jawa Barat' },
      ],
    },
  });

  assert.equal(matchPrayerCityFromHints(SAMPLE_CITIES, kab.hints)?.id, '1204');
  assert.equal(matchPrayerCityFromHints(SAMPLE_CITIES, kota.hints)?.id, '1222');
});

test('prioritizes adminLevel 5 Sleman over Yogyakarta and matches Tangerang Selatan exactly', () => {
  const sleman = parseBigDataCloudReverseGeocode({
    countryCode: 'ID',
    city: 'Yogyakarta',
    locality: 'Sleman',
    localityInfo: {
      administrative: [
        { adminLevel: 5, name: 'Sleman', description: 'kabupaten di Daerah Istimewa Yogyakarta' },
      ],
    },
  });

  const tangsel = parseBigDataCloudReverseGeocode({
    countryCode: 'ID',
    city: 'Tangerang Selatan',
    locality: 'Ciputat',
    localityInfo: {
      administrative: [
        { adminLevel: 5, name: 'Tangerang Selatan', description: 'kota di Provinsi Banten' },
      ],
    },
  });

  assert.equal(matchPrayerCityFromHints(SAMPLE_CITIES, sleman.hints)?.id, '1504');
  assert.equal(matchPrayerCityFromHints(SAMPLE_CITIES, tangsel.hints)?.id, '1108');
});

test('supports aliases and Nominatim county fallback', () => {
  const solo = matchPrayerCityFromHints(SAMPLE_CITIES, [{ name: 'Solo', preferredType: null }]);

  assert.equal(solo?.id, '1434');

  const nominatim = parseNominatimReverseGeocode({
    address: {
      country_code: 'id',
      county: 'Kabupaten Bekasi',
      suburb: 'Cikarang Pusat',
      state: 'Jawa Barat',
    },
  });

  assert.equal(nominatim.countryCode, 'ID');
  assert.equal(matchPrayerCityFromHints(SAMPLE_CITIES, nominatim.hints)?.id, '1203');
});
