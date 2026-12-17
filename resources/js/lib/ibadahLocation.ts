import type { PrayerCity } from '../types/ibadah.ts';

export type RegionType = 'kab' | 'kota' | null;

export interface LocationRegionHint {
  name: string;
  preferredType: RegionType;
}

export interface ReverseGeocodeResult {
  countryCode: string | null;
  hints: LocationRegionHint[];
  displayArea: string | null;
}

export interface BigDataCloudAdminItem {
  name?: string;
  description?: string;
  adminLevel?: number;
}

export interface BigDataCloudPayload {
  countryCode?: string;
  city?: string;
  locality?: string;
  principalSubdivision?: string;
  localityInfo?: {
    administrative?: BigDataCloudAdminItem[];
  };
}

export interface NominatimAddressPayload {
  country_code?: string;
  city?: string;
  county?: string;
  municipality?: string;
  state_district?: string;
  town?: string;
  suburb?: string;
  state?: string;
}

export interface NominatimPayload {
  address?: NominatimAddressPayload;
}

interface NormalizedRegion {
  coreName: string;
  type: RegionType;
}

interface IndexedPrayerCity {
  city: PrayerCity;
  norm: NormalizedRegion;
}

interface RegionPrefixRule {
  prefix: string;
  inferredType: RegionType;
}

const REGION_ALIASES = new Map<string, NormalizedRegion>([
  ['JAKARTA PUSAT', { coreName: 'JAKARTA', type: 'kota' }],
  ['JAKARTA SELATAN', { coreName: 'JAKARTA', type: 'kota' }],
  ['JAKARTA BARAT', { coreName: 'JAKARTA', type: 'kota' }],
  ['JAKARTA TIMUR', { coreName: 'JAKARTA', type: 'kota' }],
  ['JAKARTA UTARA', { coreName: 'JAKARTA', type: 'kota' }],
  ['CENTRAL JAKARTA', { coreName: 'JAKARTA', type: 'kota' }],
  ['SOUTH JAKARTA', { coreName: 'JAKARTA', type: 'kota' }],
  ['WEST JAKARTA', { coreName: 'JAKARTA', type: 'kota' }],
  ['EAST JAKARTA', { coreName: 'JAKARTA', type: 'kota' }],
  ['NORTH JAKARTA', { coreName: 'JAKARTA', type: 'kota' }],
  ['SPECIAL CAPITAL REGION OF JAKARTA', { coreName: 'JAKARTA', type: 'kota' }],
  ['DKI JAKARTA', { coreName: 'JAKARTA', type: 'kota' }],
  ['THOUSAND ISLANDS', { coreName: 'KEPULAUAN SERIBU', type: 'kab' }],
  ['SOUTH TANGERANG', { coreName: 'TANGERANG SELATAN', type: 'kota' }],
  ['WEST BANDUNG', { coreName: 'BANDUNG BARAT', type: 'kab' }],
  ['SOLO', { coreName: 'SURAKARTA', type: 'kota' }],
  ['JOGJA', { coreName: 'YOGYAKARTA', type: null }],
  ['JOGJAKARTA', { coreName: 'YOGYAKARTA', type: null }],
  ['SPECIAL REGION OF YOGYAKARTA', { coreName: 'YOGYAKARTA', type: 'kota' }],
  ['DI YOGYAKARTA', { coreName: 'YOGYAKARTA', type: 'kota' }],
  ['UJUNG PANDANG', { coreName: 'MAKASSAR', type: 'kota' }],
  ['SOUTH LAMPUNG', { coreName: 'LAMPUNG SELATAN', type: 'kab' }],
  ['NORTH LAMPUNG', { coreName: 'LAMPUNG UTARA', type: 'kab' }],
  ['CENTRAL LAMPUNG', { coreName: 'LAMPUNG TENGAH', type: 'kab' }],
  ['WEST LAMPUNG', { coreName: 'LAMPUNG BARAT', type: 'kab' }],
  ['EAST LAMPUNG', { coreName: 'LAMPUNG TIMUR', type: 'kab' }],
]);

const REGION_PREFIXES: readonly RegionPrefixRule[] = [
  { prefix: 'KABUPATEN ADMINISTRASI ', inferredType: 'kab' },
  { prefix: 'KOTA ADMINISTRASI ', inferredType: 'kota' },
  { prefix: 'KOTA ADM ', inferredType: 'kota' },
  { prefix: 'KABUPATEN ', inferredType: 'kab' },
  { prefix: 'KAB ', inferredType: 'kab' },
  { prefix: 'REGENCY OF ', inferredType: 'kab' },
  { prefix: 'KOTA ', inferredType: 'kota' },
  { prefix: 'CITY OF ', inferredType: 'kota' },
  { prefix: 'DAERAH KHUSUS IBUKOTA ', inferredType: null },
  { prefix: 'DAERAH ISTIMEWA ', inferredType: null },
  { prefix: 'PROVINSI ', inferredType: null },
  { prefix: 'ADM ', inferredType: null },
];

function cleanUpper(raw: string): string {
  return raw
    .toUpperCase()
    .replace(/[^A-Z0-9\s]/g, ' ')
    .replace(/\s+/g, ' ')
    .trim();
}

function normalizeRegion(raw: string, preferredType: RegionType = null): NormalizedRegion {
  let cleaned = cleanUpper(raw);

  let regionType: RegionType = preferredType;

  let stripped = true;

  while (stripped) {
    stripped = false;

    for (const rule of REGION_PREFIXES) {
      if (cleaned.startsWith(rule.prefix)) {
        cleaned = cleaned.slice(rule.prefix.length).trim();

        if (regionType === null) {
          regionType = rule.inferredType;
        }

        stripped = true;
        break;
      }
    }
  }

  if (cleaned.endsWith(' REGENCY')) {
    cleaned = cleaned.slice(0, cleaned.length - ' REGENCY'.length).trim();

    if (regionType === null) {
      regionType = 'kab';
    }
  } else if (cleaned.endsWith(' CITY')) {
    cleaned = cleaned.slice(0, cleaned.length - ' CITY'.length).trim();

    if (regionType === null) {
      regionType = 'kota';
    }
  }

  const alias = REGION_ALIASES.get(cleaned);

  if (alias !== undefined) {
    return {
      coreName: alias.coreName,
      type: alias.type ?? regionType,
    };
  }

  return {
    coreName: cleaned,
    type: regionType,
  };
}

function inferTypeFromDescription(description?: string): RegionType {
  if (description === undefined || description.trim() === '') {
    return null;
  }

  const lower = description.toLowerCase();

  if (lower.includes('kabupaten') || lower.includes('regency')) {
    return 'kab';
  }

  if (lower.includes('kota') || lower.includes('city')) {
    return 'kota';
  }

  return null;
}

export function parseBigDataCloudReverseGeocode(payload: BigDataCloudPayload): ReverseGeocodeResult {
  const rawCountry = payload.countryCode?.trim().toUpperCase() ?? '';

  const hints: LocationRegionHint[] = [];

  const seen = new Set<string>();

  const addHint = (name?: string, preferredType: RegionType = null) => {
    const trimmed = name?.trim() ?? '';

    if (trimmed === '') {
      return;
    }

    const key = `${trimmed.toLowerCase()}|${preferredType ?? ''}`;

    if (!seen.has(key)) {
      seen.add(key);
      hints.push({ name: trimmed, preferredType });
    }
  };

  let adminLevel5Name: string | null = null;

  const admins = payload.localityInfo?.administrative ?? [];

  for (const entry of admins) {
    if (entry.adminLevel === 5 && entry.name !== undefined && entry.name.trim() !== '') {
      const trimmedName = entry.name.trim();

      if (adminLevel5Name === null) {
        adminLevel5Name = trimmedName;
      }

      addHint(trimmedName, inferTypeFromDescription(entry.description));
    }
  }

  const city = payload.city?.trim() ?? '';

  const locality = payload.locality?.trim() ?? '';

  const subdivision = payload.principalSubdivision?.trim() ?? '';

  addHint(city);
  addHint(locality);

  for (const entry of admins) {
    if (entry.adminLevel === 4) {
      addHint(entry.name);
    }
  }

  addHint(subdivision);

  const areaParts: string[] = [];

  if (locality !== '') {
    areaParts.push(locality);
  }

  if (adminLevel5Name !== null && adminLevel5Name.toLowerCase() !== locality.toLowerCase()) {
    areaParts.push(adminLevel5Name);
  } else if (city !== '' && city.toLowerCase() !== locality.toLowerCase()) {
    areaParts.push(city);
  }

  return {
    countryCode: rawCountry === '' ? null : rawCountry,
    hints,
    displayArea: areaParts.length === 0 ? null : areaParts.join(', '),
  };
}

export function parseNominatimReverseGeocode(payload: NominatimPayload): ReverseGeocodeResult {
  const address = payload.address;

  if (address === undefined) {
    return {
      countryCode: null,
      hints: [],
      displayArea: null,
    };
  }

  const rawCountry = address.country_code?.trim().toUpperCase() ?? '';

  const hints: LocationRegionHint[] = [];

  const seen = new Set<string>();

  const addHint = (name?: string, preferredType: RegionType = null) => {
    const trimmed = name?.trim() ?? '';

    if (trimmed === '') {
      return;
    }

    const key = `${trimmed.toLowerCase()}|${preferredType ?? ''}`;

    if (!seen.has(key)) {
      seen.add(key);
      hints.push({ name: trimmed, preferredType });
    }
  };

  addHint(address.city);
  addHint(address.county, inferTypeFromDescription(address.county));
  addHint(address.municipality);
  addHint(address.state_district);
  addHint(address.town);
  addHint(address.state);

  const areaParts: string[] = [];

  const suburb = address.suburb?.trim() ?? '';

  const city = address.city?.trim() ?? '';

  const county = address.county?.trim() ?? '';

  if (suburb !== '') {
    areaParts.push(suburb);
  }

  if (city !== '') {
    areaParts.push(city);
  } else if (county !== '') {
    areaParts.push(county);
  }

  return {
    countryCode: rawCountry === '' ? null : rawCountry,
    hints,
    displayArea: areaParts.length === 0 ? null : areaParts.join(', '),
  };
}

/**
 * Mencocokkan kandidat wilayah hasil reverse geocoding GPS ke daftar kota Kemenag RI.
 */
export function matchPrayerCityFromHints(
  cities: readonly PrayerCity[],
  hints: readonly LocationRegionHint[],
): PrayerCity | null {
  if (cities.length === 0 || hints.length === 0) {
    return null;
  }

  const indexed: IndexedPrayerCity[] = [];

  for (const city of cities) {
    const norm = normalizeRegion(city.lokasi);

    if (norm.coreName !== '') {
      indexed.push({ city, norm });
    }
  }

  for (const hint of hints) {
    const target = normalizeRegion(hint.name, hint.preferredType);

    if (target.coreName.length < 3) {
      continue;
    }

    if (target.type !== null) {
      for (const entry of indexed) {
        if (entry.norm.coreName === target.coreName && entry.norm.type === target.type) {
          return entry.city;
        }
      }
    }

    const exactMatches: IndexedPrayerCity[] = [];

    for (const entry of indexed) {
      if (entry.norm.coreName === target.coreName) {
        exactMatches.push(entry);
      }
    }

    if (exactMatches.length === 1) {
      return exactMatches[0].city;
    }

    if (exactMatches.length > 1) {
      for (const entry of exactMatches) {
        if (entry.norm.type === 'kota') {
          return entry.city;
        }
      }

      return exactMatches[0].city;
    }

    const boundaryMatches: IndexedPrayerCity[] = [];

    const paddedTarget = ` ${target.coreName} `;

    for (const entry of indexed) {
      if (entry.norm.coreName.length < 4) {
        continue;
      }

      const paddedCandidate = ` ${entry.norm.coreName} `;

      if (paddedTarget.includes(paddedCandidate) || paddedCandidate.includes(paddedTarget)) {
        boundaryMatches.push(entry);
      }
    }

    if (boundaryMatches.length > 0) {
      boundaryMatches.sort((a, b) => {
        const aTypeMatch = target.type !== null && a.norm.type === target.type ? 1 : 0;

        const bTypeMatch = target.type !== null && b.norm.type === target.type ? 1 : 0;

        if (aTypeMatch !== bTypeMatch) {
          return bTypeMatch - aTypeMatch;
        }

        if (a.norm.coreName.length !== b.norm.coreName.length) {
          return b.norm.coreName.length - a.norm.coreName.length;
        }

        const aKota = a.norm.type === 'kota' ? 1 : 0;

        const bKota = b.norm.type === 'kota' ? 1 : 0;

        return bKota - aKota;
      });

      return boundaryMatches[0].city;
    }
  }

  return null;
}
