export type TypingLanguage = 'ta' | 'te' | 'hi';

type TokenKind = 'vowel' | 'consonant' | 'other';

type Token = {
  kind: TokenKind;
  roman: string;
  char?: string;
};

type LangSpec = {
  vowels: Record<string, string>;
  signs: Record<string, string>;
  consonants: Record<string, string>;
  virama: string;
  resolve?: (roman: string, index: number, tokens: Token[]) => string;
};

const TA: LangSpec = {
  vowels: {
    a: 'அ', aa: 'ஆ', i: 'இ', ii: 'ஈ', u: 'உ', uu: 'ஊ',
    e: 'எ', ee: 'ஏ', ai: 'ஐ', o: 'ஒ', oo: 'ஓ', au: 'ஔ', ou: 'ஔ',
  },
  signs: {
    a: '', aa: 'ா', i: 'ி', ii: 'ீ', u: 'ு', uu: 'ூ',
    e: 'ெ', ee: 'ே', ai: 'ை', o: 'ொ', oo: 'ோ', au: 'ௌ', ou: 'ௌ',
  },
  consonants: {
    ksh: 'க்ஷ', sh: 'ஷ', chh: 'ச', ch: 'ச', zh: 'ழ', th: 'த', dh: 'த',
    kh: 'க', gh: 'க', ph: 'ப', bh: 'ப', ng: 'ங', nj: 'ஞ', gn: 'ஞ',
    k: 'க', g: 'க', c: 'ச', j: 'ஜ', t: 'த', d: 'த', n: 'ந', p: 'ப',
    b: 'ப', m: 'ம', y: 'ய', r: 'ர', l: 'ல', v: 'வ', w: 'வ', s: 'ஸ',
    h: 'ஹ', f: 'ப', z: 'ஸ', x: 'க', q: 'க',
  },
  virama: '்',
  resolve: (roman, index, tokens) => {
    if (roman === 'n') {
      return index === 0 ? 'ந' : 'ன';
    }

    if (roman === 's') {
      const next = tokens[index + 1];
      return !next || next.kind === 'consonant' ? 'ஸ' : 'ச';
    }

    return TA.consonants[roman] ?? roman;
  },
};

const TE: LangSpec = {
  vowels: {
    a: 'అ', aa: 'ఆ', i: 'ఇ', ii: 'ఈ', u: 'ఉ', uu: 'ఊ',
    e: 'ఎ', ee: 'ఏ', ai: 'ఐ', o: 'ఒ', oo: 'ఓ', au: 'ఔ', ou: 'ఔ',
  },
  signs: {
    a: '', aa: 'ా', i: 'ి', ii: 'ీ', u: 'ు', uu: 'ూ',
    e: 'ె', ee: 'ే', ai: 'ై', o: 'ొ', oo: 'ో', au: 'ౌ', ou: 'ౌ',
  },
  consonants: {
    ksh: 'క్ష', chh: 'ఛ', ch: 'చ', sh: 'శ', zh: 'జ', th: 'థ', dh: 'ధ',
    kh: 'ఖ', gh: 'ఘ', ph: 'ఫ', bh: 'భ', jh: 'ఝ', ng: 'ఙ', ny: 'ఞ', jn: 'జ్ఞ',
    k: 'క', g: 'గ', c: 'చ', j: 'జ', t: 'త', d: 'ద', n: 'న', p: 'ప',
    b: 'బ', m: 'మ', y: 'య', r: 'ర', l: 'ల', v: 'వ', w: 'వ', s: 'స',
    h: 'హ', f: 'ఫ', z: 'జ', x: 'క్స', q: 'క',
  },
  virama: '్',
};

const HI: LangSpec = {
  vowels: {
    a: 'अ', aa: 'आ', i: 'इ', ii: 'ई', u: 'उ', uu: 'ऊ',
    e: 'ए', ee: 'ई', ai: 'ऐ', o: 'ओ', oo: 'ऊ', au: 'औ', ou: 'औ',
  },
  signs: {
    a: '', aa: 'ा', i: 'ि', ii: 'ी', u: 'ु', uu: 'ू',
    e: 'े', ee: 'ी', ai: 'ै', o: 'ो', oo: 'ू', au: 'ौ', ou: 'ौ',
  },
  consonants: {
    ksh: 'क्ष', gy: 'ज्ञ', jn: 'ज्ञ', chh: 'छ', ch: 'च', sh: 'श', zh: 'ज़',
    th: 'थ', dh: 'ध', kh: 'ख', gh: 'घ', ph: 'फ', bh: 'भ', jh: 'झ', tr: 'त्र',
    ng: 'ङ', ny: 'ञ',
    k: 'क', g: 'ग', c: 'च', j: 'ज', t: 'त', d: 'द', n: 'न', p: 'प',
    b: 'ब', m: 'म', y: 'य', r: 'र', l: 'ल', v: 'व', w: 'व', s: 'स',
    h: 'ह', f: 'फ', z: 'ज', x: 'क्स', q: 'क',
  },
  virama: '्',
};

const SPECS: Record<TypingLanguage, LangSpec> = { ta: TA, te: TE, hi: HI };

type Pattern = { key: string; kind: 'vowel' | 'consonant' };

function buildPatterns(spec: LangSpec): Pattern[] {
  const patterns: Pattern[] = [];

  Object.keys(spec.vowels).forEach((key) => patterns.push({ key, kind: 'vowel' }));
  Object.keys(spec.consonants).forEach((key) => patterns.push({ key, kind: 'consonant' }));
  patterns.sort((a, b) => b.key.length - a.key.length);

  return patterns;
}

const PATTERNS: Record<TypingLanguage, Pattern[]> = {
  ta: buildPatterns(TA),
  te: buildPatterns(TE),
  hi: buildPatterns(HI),
};

function tokenize(word: string, patterns: Pattern[]): Token[] {
  const tokens: Token[] = [];
  let index = 0;

  while (index < word.length) {
    const hit = patterns.find((pattern) => word.startsWith(pattern.key, index));

    if (hit) {
      tokens.push({ kind: hit.kind, roman: hit.key });
      index += hit.key.length;
      continue;
    }

    tokens.push({ kind: 'other', roman: word[index], char: word[index] });
    index += 1;
  }

  return tokens;
}

/**
 * Converts a romanized word typed with English letters into Tamil, Telugu or
 * Hindi Unicode text. Example: "yesu" -> "யேசு" (Tamil).
 */
export function transliterateWord(raw: string, language: TypingLanguage): string {
  const spec = SPECS[language];
  const tokens = tokenize(raw.toLowerCase(), PATTERNS[language]);
  let output = '';

  for (let index = 0; index < tokens.length; index += 1) {
    const token = tokens[index];

    if (token.kind === 'other') {
      output += token.char ?? '';
      continue;
    }

    if (token.kind === 'vowel') {
      output += spec.vowels[token.roman] ?? '';
      continue;
    }

    const next = tokens[index + 1];
    const previous = tokens[index - 1];

    // Telugu and Hindi words often end with a nasal sound: "vachanam",
    // "main", "hain".
    if (language === 'te' && token.roman === 'm' && !next && previous?.kind === 'vowel') {
      output += 'ం';
      continue;
    }

    if (language === 'hi' && token.roman === 'n' && !next && previous?.kind === 'vowel') {
      output += 'ं';
      continue;
    }

    const base = spec.resolve
      ? spec.resolve(token.roman, index, tokens)
      : spec.consonants[token.roman] ?? token.roman;

    if (next && next.kind === 'vowel') {
      // In Hindi, a final short "a" is spoken long: "mera" -> "मेरा".
      const vowel = language === 'hi' && next.roman === 'a' && index + 2 >= tokens.length ? 'aa' : next.roman;
      output += base + (spec.signs[vowel] ?? '');
      index += 1;
      continue;
    }

    if (next && next.kind === 'consonant') {
      output += base + spec.virama;
      continue;
    }

    // Hindi rarely writes a halant at the end of a word: "ram" -> "राम".
    output += language === 'hi' ? base : base + spec.virama;
  }

  return output;
}
