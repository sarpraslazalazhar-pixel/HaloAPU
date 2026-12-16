export type TajwidRuleId =
  | 'ghunnah'
  | 'ikhfa'
  | 'idgham_bighunnah'
  | 'idgham_bilaghunnah'
  | 'iqlab'
  | 'mim_sukun'
  | 'qalqalah'
  | 'mad_panjang';

export interface TajwidSegment {
  text: string;
  rule: TajwidRuleId | null;
}

export interface TajwidLegendItem {
  id: TajwidRuleId;
  label: string;
  color: string;
  badgeBg: string;
  badgeText: string;
  summary: string;
  sampleArabic: string;
}

export const TAJWID_COLORS: Record<TajwidRuleId, string> = {
  ghunnah: '#16A34A',
  ikhfa: '#DC2626',
  idgham_bighunnah: '#DB2777',
  idgham_bilaghunnah: '#0D9488',
  iqlab: '#0284C7',
  mim_sukun: '#D97706',
  qalqalah: '#4F46E5',
  mad_panjang: '#9333EA',
};

export const TAJWID_LEGEND_ITEMS: TajwidLegendItem[] = [
  {
    id: 'ghunnah',
    label: 'Ghunnah',
    color: TAJWID_COLORS.ghunnah,
    badgeBg: '#DCFCE7',
    badgeText: '#15803D',
    summary: 'Dengung 2 harakat pada Nun (نّ) atau Mim (مّ) bertasydid.',
    sampleArabic: 'إِنَّ • ثُمَّ',
  },
  {
    id: 'ikhfa',
    label: 'Ikhfa Haqiqi',
    color: TAJWID_COLORS.ikhfa,
    badgeBg: '#FEE2E2',
    badgeText: '#B91C1C',
    summary: 'Samar mendengung saat Nun Sukun / Tanwin bertemu 15 huruf ikhfa.',
    sampleArabic: 'مُنْفَكِّيْنَ • مِنْ سِجِّيْلٍ',
  },
  {
    id: 'idgham_bighunnah',
    label: 'Idgham Bighunnah',
    color: TAJWID_COLORS.idgham_bighunnah,
    badgeBg: '#FCE7F3',
    badgeText: '#BE185D',
    summary: 'Melebur disertai dengung saat Nun Sukun / Tanwin bertemu ي ن م و lintas kata.',
    sampleArabic: 'رَسُوْلٌ مِّنَ • مَالًا وَّ',
  },
  {
    id: 'idgham_bilaghunnah',
    label: 'Idgham Bilaghunnah',
    color: TAJWID_COLORS.idgham_bilaghunnah,
    badgeBg: '#CCFBF1',
    badgeText: '#0F766E',
    summary: 'Melebur tanpa dengung saat Nun Sukun / Tanwin bertemu ل atau ر lintas kata.',
    sampleArabic: 'وَيْلٌ لِّكُلِّ • مِنْ رَّبِّ',
  },
  {
    id: 'iqlab',
    label: 'Iqlab',
    color: TAJWID_COLORS.iqlab,
    badgeBg: '#E0F2FE',
    badgeText: '#0369A1',
    summary: 'Bunyi Nun Sukun / Tanwin berubah menjadi Mim (tanda mim kecil) ketika bertemu ب.',
    sampleArabic: 'مِنْۢ بَعْدِ',
  },
  {
    id: 'mim_sukun',
    label: 'Hukum Mim Sukun',
    color: TAJWID_COLORS.mim_sukun,
    badgeBg: '#FEF3C7',
    badgeText: '#B45309',
    summary: 'Ikhfa Syafawi (مْ + ب) dan Idgham Mimi (مْ + م) disertai dengung.',
    sampleArabic: 'تَرْمِيْهِمْ بِ • عَلَيْهِمْ مُّ',
  },
  {
    id: 'qalqalah',
    label: 'Qalqalah',
    color: TAJWID_COLORS.qalqalah,
    badgeBg: '#E0E7FF',
    badgeText: '#4338CA',
    summary: 'Pantulan suara pada huruf ق ط ب ج د berharakat sukun atau saat waqaf.',
    sampleArabic: 'لَمْ يَلِدْ • أَحَدٌ',
  },
  {
    id: 'mad_panjang',
    label: 'Mad Panjang (4–6 H)',
    color: TAJWID_COLORS.mad_panjang,
    badgeBg: '#F3E8FF',
    badgeText: '#7E22CE',
    summary: 'Bacaan mad lebih dari 2 harakat bertanda layar / gelombang di atas huruf mad.',
    sampleArabic: 'جَاۤءَ • وَمَآ',
  },
];

type TokenKind = 'letter' | 'space' | 'waqaf' | 'other';

interface ArabicToken {
  text: string;
  baseChar: string;
  kind: TokenKind;
  hasFathatain: boolean;
  hasAnyTanwin: boolean;
  hasSukun: boolean;
  hasTasydid: boolean;
  hasVowelMark: boolean;
  hasMaddah: boolean;
  hasIqlabMim: boolean;
  isSilentZero: boolean;
}

const MARKS = {
  fathatain: '\u064B',
  dammatain: '\u064C',
  kasratain: '\u064D',
  fathah: '\u064E',
  dammah: '\u064F',
  kasrah: '\u0650',
  tasydid: '\u0651',
  sukun: '\u0652',
  maddahAbove: '\u0653',
  hamzahAbove: '\u0654',
  hamzahBelow: '\u0655',
  subscriptAlef: '\u0656',
  invertedDamma: '\u0657',
  superscriptAlef: '\u0670',
  smallRoundedZero: '\u06DF',
  smallUprightZero: '\u06E0',
  uthmaniSukun: '\u06E1',
  smallHighMeemIqlab: '\u06E2',
  smallHighMadda: '\u06E4',
  smallHighNoon: '\u06E8',
  smallLowMeemIqlab: '\u06ED',
} as const;

const LETTER_SETS = {
  idghamBighunnah: new Set<string>(['\u064A', '\u0646', '\u0645', '\u0648']),
  idghamBilaghunnah: new Set<string>(['\u0644', '\u0631']),
  ikhfa: new Set<string>([
    '\u062A',
    '\u062B',
    '\u062C',
    '\u062F',
    '\u0630',
    '\u0632',
    '\u0633',
    '\u0634',
    '\u0635',
    '\u0636',
    '\u0637',
    '\u0638',
    '\u0641',
    '\u0642',
    '\u0643',
  ]),
  qalqalah: new Set<string>(['\u0642', '\u0637', '\u0628', '\u062C', '\u062F']),
  // Strong pause waqaf markers break cross-word Tajwid assimilation; LAA waqaf (\u06D9) continues.
  breakingWaqaf: new Set<string>([
    '\u06D6',
    '\u06D7',
    '\u06D8',
    '\u06DA',
    '\u06DB',
    '\u06DC',
    '\u06E8',
    '\u06E9',
    '\u08D6',
  ]),
} as const;

function isArabicBaseLetter(codePoint: number): boolean {
  if (codePoint === 0x0671) {
    return true;
  }

  // Exclude 0x06D5 (pause/silent small heh glyph used before waqaf signs in equran.id).
  return codePoint >= 0x0621 && codePoint <= 0x064a;
}

function isLetterDiacritic(codePoint: number): boolean {
  if (codePoint >= 0x0610 && codePoint <= 0x061a) {
    return true;
  }

  if (codePoint >= 0x064b && codePoint <= 0x065f) {
    return true;
  }

  if (codePoint === 0x0670) {
    return true;
  }

  if (codePoint >= 0x06df && codePoint <= 0x06e7) {
    return true;
  }

  return codePoint >= 0x06ea && codePoint <= 0x06ed;
}

function isWaqafOrAnnotation(codePoint: number): boolean {
  if (codePoint >= 0x06d4 && codePoint <= 0x06de) {
    return true;
  }

  if (codePoint === 0x06e8 || codePoint === 0x06e9) {
    return true;
  }

  return codePoint >= 0x08d4 && codePoint <= 0x08ff;
}

function tokenizeArabicClusters(arabicText: string): ArabicToken[] {
  const tokens: ArabicToken[] = [];
  const length = arabicText.length;
  let index = 0;

  while (index < length) {
    const codePoint = arabicText.charCodeAt(index);

    if (arabicText[index] === ' ' || arabicText[index] === '\t' || arabicText[index] === '\n') {
      let end = index + 1;

      while (
        end < length &&
        (arabicText[end] === ' ' || arabicText[end] === '\t' || arabicText[end] === '\n')
      ) {
        end += 1;
      }

      tokens.push({
        text: arabicText.slice(index, end),
        baseChar: arabicText[index],
        kind: 'space',
        hasFathatain: false,
        hasAnyTanwin: false,
        hasSukun: false,
        hasTasydid: false,
        hasVowelMark: false,
        hasMaddah: false,
        hasIqlabMim: false,
        isSilentZero: false,
      });
      index = end;
      continue;
    }

    if (isArabicBaseLetter(codePoint)) {
      const baseChar = arabicText[index];

      let end = index + 1;

      let hasFathatain = false;

      let hasAnyTanwin = false;

      let hasSukun = false;

      let hasTasydid = false;

      let hasVowelMark = false;

      let hasMaddah = codePoint === 0x0622;

      let hasIqlabMim = false;

      let isSilentZero = false;

      while (end < length) {
        const markCode = arabicText.charCodeAt(end);

        if (!isLetterDiacritic(markCode)) {
          break;
        }

        const markChar = arabicText[end];

        if (markChar === MARKS.fathatain) {
          hasFathatain = true;
          hasAnyTanwin = true;
          hasVowelMark = true;
        } else if (markChar === MARKS.dammatain || markChar === MARKS.kasratain) {
          hasAnyTanwin = true;
          hasVowelMark = true;
        } else if (
          markChar === MARKS.fathah ||
          markChar === MARKS.dammah ||
          markChar === MARKS.kasrah ||
          markChar === MARKS.subscriptAlef ||
          markChar === MARKS.invertedDamma ||
          markChar === MARKS.superscriptAlef ||
          markChar === MARKS.hamzahAbove ||
          markChar === MARKS.hamzahBelow
        ) {
          hasVowelMark = true;
        } else if (markChar === MARKS.sukun || markChar === MARKS.uthmaniSukun) {
          hasSukun = true;
        } else if (markChar === MARKS.tasydid) {
          hasTasydid = true;
        } else if (markChar === MARKS.maddahAbove || markChar === MARKS.smallHighMadda) {
          hasMaddah = true;
        } else if (
          markChar === MARKS.smallHighMeemIqlab ||
          markChar === MARKS.smallLowMeemIqlab
        ) {
          hasIqlabMim = true;
        } else if (markChar === MARKS.smallRoundedZero || markChar === MARKS.smallUprightZero) {
          isSilentZero = true;
        }

        end += 1;
      }

      tokens.push({
        text: arabicText.slice(index, end),
        baseChar,
        kind: 'letter',
        hasFathatain,
        hasAnyTanwin,
        hasSukun,
        hasTasydid,
        hasVowelMark,
        hasMaddah,
        hasIqlabMim,
        isSilentZero,
      });
      index = end;
      continue;
    }

    const kind: TokenKind = isWaqafOrAnnotation(codePoint) ? 'waqaf' : 'other';

    tokens.push({
      text: arabicText[index],
      baseChar: arabicText[index],
      kind,
      hasFathatain: false,
      hasAnyTanwin: false,
      hasSukun: false,
      hasTasydid: false,
      hasVowelMark: false,
      hasMaddah: false,
      hasIqlabMim: false,
      isSilentZero: false,
    });
    index += 1;
  }

  return tokens;
}

function isSilentFathatainCarrier(token: ArabicToken): boolean {
  return (
    token.kind === 'letter' &&
    (token.baseChar === '\u0627' || token.baseChar === '\u0649') &&
    !token.hasVowelMark &&
    !token.hasSukun &&
    !token.hasTasydid &&
    !token.hasMaddah
  );
}

interface NextLetterMatch {
  index: number;
  baseChar: string;
  crossedSpace: boolean;
  carrierIndex: number | null;
}

function findNextPhoneticLetter(tokens: ArabicToken[], fromIndex: number): NextLetterMatch | null {
  const sourceToken = tokens[fromIndex];
  let scanIndex = fromIndex + 1;
  let crossedSpace = false;
  let carrierIndex: number | null = null;

  // Skip orthographic Alif / Alif Maqsurah right after fathatain (e.g. مَالًا or هُدًى).
  if (
    sourceToken.hasFathatain &&
    scanIndex < tokens.length &&
    isSilentFathatainCarrier(tokens[scanIndex])
  ) {
    carrierIndex = scanIndex;
    scanIndex += 1;
  }

  while (scanIndex < tokens.length) {
    const candidate = tokens[scanIndex];

    if (candidate.kind === 'space') {
      crossedSpace = true;
      scanIndex += 1;
      continue;
    }

    if (candidate.kind === 'waqaf') {
      if (LETTER_SETS.breakingWaqaf.has(candidate.baseChar)) {
        return null;
      }

      scanIndex += 1;
      continue;
    }

    if (candidate.kind === 'letter') {
      return {
        index: scanIndex,
        baseChar: candidate.baseChar,
        crossedSpace,
        carrierIndex,
      };
    }

    if (candidate.baseChar === MARKS.smallHighNoon) {
      return null;
    }

    scanIndex += 1;
  }

  return null;
}

function findFinalSpokenLetterIndex(tokens: ArabicToken[]): number {
  for (let index = tokens.length - 1; index >= 0; index -= 1) {
    const token = tokens[index];

    if (token.kind === 'letter' && !token.isSilentZero) {
      return index;
    }
  }

  return -1;
}

export function tokenizeTajwid(arabicText: string): TajwidSegment[] {
  if (!arabicText) {
    return [];
  }

  const tokens = tokenizeArabicClusters(arabicText);

  const rules: Array<TajwidRuleId | null> = Array.from(
    { length: tokens.length },
    (): TajwidRuleId | null => null,
  );

  const finalLetterIndex = findFinalSpokenLetterIndex(tokens);

  for (let index = 0; index < tokens.length; index += 1) {
    const token = tokens[index];

    if (token.kind !== 'letter' || token.isSilentZero) {
      continue;
    }

    // Preserve color already assigned as the assimilated target of Idgham Bighunnah / Bilaghunnah / Mimi.
    if (rules[index] !== null) {
      continue;
    }

    // 1. Mad Panjang (4-6 harakat) signaled by Kemenag madda marks.
    if (token.hasMaddah) {
      rules[index] = 'mad_panjang';
      continue;
    }

    // 2. Nun Sukun / Tanwin rules (Iqlab, Idgham Bighunnah, Idgham Bilaghunnah, Ikhfa).
    const isNunSukun = token.baseChar === '\u0646' && token.hasSukun && !token.hasTasydid;

    if (isNunSukun || token.hasAnyTanwin) {
      const nextLetter = findNextPhoneticLetter(tokens, index);
      const nextChar = nextLetter ? nextLetter.baseChar : null;
      const carrierIndex = nextLetter ? nextLetter.carrierIndex : null;

      if (token.hasIqlabMim || nextChar === '\u0628') {
        rules[index] = 'iqlab';

        if (carrierIndex !== null && !tokens[carrierIndex].hasMaddah) {
          rules[carrierIndex] = 'iqlab';
        }

        continue;
      }

      if (nextLetter !== null && nextLetter.crossedSpace && nextChar !== null) {
        if (LETTER_SETS.idghamBighunnah.has(nextChar)) {
          rules[index] = 'idgham_bighunnah';

          if (carrierIndex !== null && !tokens[carrierIndex].hasMaddah) {
            rules[carrierIndex] = 'idgham_bighunnah';
          }

          if (!tokens[nextLetter.index].hasMaddah) {
            rules[nextLetter.index] = 'idgham_bighunnah';
          }

          continue;
        }

        if (LETTER_SETS.idghamBilaghunnah.has(nextChar)) {
          rules[index] = 'idgham_bilaghunnah';

          if (carrierIndex !== null && !tokens[carrierIndex].hasMaddah) {
            rules[carrierIndex] = 'idgham_bilaghunnah';
          }

          if (!tokens[nextLetter.index].hasMaddah) {
            rules[nextLetter.index] = 'idgham_bilaghunnah';
          }

          continue;
        }
      }

      if (nextChar !== null && LETTER_SETS.ikhfa.has(nextChar)) {
        rules[index] = 'ikhfa';

        if (carrierIndex !== null && !tokens[carrierIndex].hasMaddah) {
          rules[carrierIndex] = 'ikhfa';
        }

        continue;
      }
    }

    // 3. Hukum Mim Sukun (Ikhfa Syafawi & Idgham Mimi).
    const isMimSukun = token.baseChar === '\u0645' && token.hasSukun && !token.hasTasydid;

    if (isMimSukun) {
      const nextLetter = findNextPhoneticLetter(tokens, index);

      if (nextLetter !== null) {
        if (nextLetter.baseChar === '\u0628') {
          rules[index] = 'mim_sukun';
          continue;
        }

        if (nextLetter.baseChar === '\u0645') {
          rules[index] = 'mim_sukun';

          if (!tokens[nextLetter.index].hasMaddah) {
            rules[nextLetter.index] = 'mim_sukun';
          }

          continue;
        }
      }
    }

    // 4. Ghunnah Musyaddadah (نّ / مّ) not already part of Idgham.
    if ((token.baseChar === '\u0646' || token.baseChar === '\u0645') && token.hasTasydid) {
      rules[index] = 'ghunnah';
      continue;
    }

    // 5. Qalqalah Sugra (sukun mid-ayah) & Kubra (final consonant at waqaf end of ayah).
    if (LETTER_SETS.qalqalah.has(token.baseChar)) {
      const isSugra = token.hasSukun && !token.hasTasydid;
      const isKubraAtAyahEnd = index === finalLetterIndex;

      if (isSugra || isKubraAtAyahEnd) {
        rules[index] = 'qalqalah';
      }
    }
  }

  // Merge adjacent tokens sharing the exact same rule so spans only split on color change.
  const segments: TajwidSegment[] = [];

  for (let index = 0; index < tokens.length; index += 1) {
    const tokenText = tokens[index].text;
    const rule = rules[index];
    const previous = segments[segments.length - 1];

    if (previous !== undefined && previous.rule === rule) {
      previous.text += tokenText;
    } else {
      segments.push({ text: tokenText, rule });
    }
  }

  return segments;
}
