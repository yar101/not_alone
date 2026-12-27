/**
 * Клиентский полнотекстовый поиск по FAQ (/guide):
 * - русская морфология (компактный Snowball stemmer)
 * - базовый английский стемминг
 * - нечёткий поиск опечаток (Damerau-Levenshtein: «закзы» → «заказ»/«заказы»/«заказов»)
 * - префиксное совпадение («зака» → «заказ»/«заказы»/«заказов»)
 * - нормализация ё ↔ е
 * SSR-безопасный, без запросов к серверу/БД.
 */

const NAMED_ENTITIES = {
    '&nbsp;': ' ',
    '&laquo;': '«',
    '&raquo;': '»',
    '&quot;': '"',
    '&#39;': "'",
    '&apos;': "'",
    '&mdash;': '—',
    '&ndash;': '–',
    '&amp;': '&',
    '&lt;': '<',
    '&gt;': '>',
};

const RU_STOPWORDS = new Set([
    'и', 'в', 'во', 'не', 'что', 'он', 'на', 'я', 'с', 'со', 'как', 'а', 'то', 'все',
    'она', 'так', 'его', 'но', 'да', 'ты', 'к', 'у', 'же', 'вы', 'за', 'бы', 'по',
    'только', 'ее', 'мне', 'было', 'вот', 'от', 'меня', 'еще', 'нет', 'о', 'из',
    'ему', 'теперь', 'когда', 'даже', 'ну', 'вдруг', 'ли', 'если', 'уже', 'или',
    'ни', 'быть', 'был', 'него', 'до', 'вас', 'нибудь', 'опять', 'уж', 'вам', 'ведь',
    'там', 'потом', 'себя', 'ничего', 'ей', 'может', 'они', 'тут', 'где', 'есть',
    'надо', 'ней', 'для', 'мы', 'тебя', 'их', 'чем', 'была', 'сам', 'чтоб', 'без',
    'будто', 'чего', 'раз', 'тоже', 'себе', 'под', 'будет', 'ж', 'тогда', 'кто',
    'этот', 'того', 'потому', 'этого', 'какой', 'совсем', 'ним', 'здесь', 'этом',
    'один', 'почти', 'мой', 'тем', 'чтобы', 'нее', 'сейчас', 'были', 'куда', 'зачем',
    'всех', 'никогда', 'можно', 'при', 'наконец', 'два', 'об', 'другой', 'хоть',
    'после', 'над', 'больше', 'тот', 'через', 'эти', 'нас', 'про', 'всего', 'них',
    'какая', 'много', 'разве', 'три', 'эту', 'моя', 'впрочем', 'хорошо', 'свою',
    'этой', 'перед', 'иногда', 'лучше', 'чуть', 'том', 'нельзя', 'такой', 'им',
    'более', 'всегда', 'конечно', 'всю', 'между',
]);

// Russian Snowball regexes (operating on lowercase text with ё normalized to е)
const VOWEL_RE = /[аеиоуыэюя]/;
const PERFECTIVE_GERUND_1_RE = /([ая])(в|вши|вшись)$/;
const PERFECTIVE_GERUND_2_RE = /(ив|ивши|ившись|ыв|ывши|ывшись)$/;
const REFLEXIVE_RE = /(ся|сь)$/;
const ADJECTIVE_RE = /(ее|ие|ые|ое|ими|ыми|ей|ий|ый|ой|ем|им|ым|ом|его|ого|ему|ому|их|ых|ую|юю|ая|яя|ою|ею)$/;
const PARTICIPLE_1_RE = /([ая])(ем|нн|вш|ющ|щ)$/;
const PARTICIPLE_2_RE = /(ивш|ывш|ующ)$/;
const VERB_1_RE = /([ая])(ла|на|ете|йте|ли|й|л|ем|н|ло|но|ет|ют|ны|ть|ешь|нно)$/;
const VERB_2_RE = /(ила|ыла|ена|ейте|уйте|ите|или|ыли|ей|уй|ил|ыл|им|ым|ен|ило|ыло|ено|ят|ует|уют|ит|ыт|ены|ить|ыть|ишь|ую|ю)$/;
const NOUN_RE = /(а|ев|ов|ие|ье|е|иями|ями|ами|еи|ии|и|ией|ей|ой|ий|й|иям|ям|ием|ем|ам|ом|о|у|ах|иях|ях|ы|ь|ию|ью|ю|ия|ья|я)$/;
const SUPERLATIVE_RE = /(ейше|ейш)$/;
const DERIVATIONAL_RE = /[^аеиоуыэюя][аеиоуыэюя]+[^аеиоуыэюя]+[аеиоуыэюя].*(?<=о)сть?$/;
const I_END_RE = /и$/;
const P_END_RE = /ь$/;
const NN_RE = /нн$/;

function decodeEntities(str) {
    if (!str) return '';
    return String(str)
        .replace(/&(nbsp|laquo|raquo|quot|apos|mdash|ndash|amp|lt|gt|#39);/gi, (m) => NAMED_ENTITIES[m.toLowerCase()] ?? ' ')
        .replace(/&#(\d+);/g, (_, code) => String.fromCharCode(Number(code)))
        .replace(/&#x([0-9a-f]+);/gi, (_, hex) => String.fromCharCode(parseInt(hex, 16)));
}

export function normalizeWord(word) {
    return String(word || '')
        .toLowerCase()
        .replace(/ё/g, 'е');
}

export function toPlainText(html) {
    return decodeEntities(html)
        .replace(/<[^>]+>/g, ' ')
        .replace(/\u00a0/g, ' ')
        .replace(/\s+/g, ' ')
        .trim();
}

export function extractWords(text) {
    if (!text) return [];
    const matches = String(text).match(/[\p{L}\p{N}]+/gu);
    return matches ?? [];
}

function splitRvR2(word) {
    const vMatch = word.match(VOWEL_RE);
    if (!vMatch || vMatch.index === undefined) return null;
    const rvStart = vMatch.index + 1;
    const rv = word.slice(rvStart);

    // Compute R2 for derivational step
    const findRegion = (s) => {
        for (let i = 1; i < s.length; i++) {
            if (VOWEL_RE.test(s[i - 1]) && !VOWEL_RE.test(s[i])) {
                return i + 1;
            }
        }
        return s.length;
    };
    const r1Idx = findRegion(word);
    const r2Idx = r1Idx + findRegion(word.slice(r1Idx));

    return { head: word.slice(0, rvStart), rv, r2Idx };
}

function stemRussian(word) {
    if (word.length < 3 || !/[а-я]/.test(word)) return word;
    const regions = splitRvR2(word);
    if (!regions) return word;

    let { rv } = regions;
    const { head } = regions;
    let changed = false;

    // Step 1
    if (PERFECTIVE_GERUND_2_RE.test(rv)) {
        rv = rv.replace(PERFECTIVE_GERUND_2_RE, '');
        changed = true;
    } else if (PERFECTIVE_GERUND_1_RE.test(rv)) {
        rv = rv.replace(PERFECTIVE_GERUND_1_RE, '$1');
        changed = true;
    }

    if (!changed) {
        rv = rv.replace(REFLEXIVE_RE, '');
        if (ADJECTIVE_RE.test(rv)) {
            rv = rv.replace(ADJECTIVE_RE, '');
            if (PARTICIPLE_2_RE.test(rv)) {
                rv = rv.replace(PARTICIPLE_2_RE, '');
            } else if (PARTICIPLE_1_RE.test(rv)) {
                rv = rv.replace(PARTICIPLE_1_RE, '$1');
            }
        } else if (VERB_2_RE.test(rv)) {
            rv = rv.replace(VERB_2_RE, '');
        } else if (VERB_1_RE.test(rv)) {
            rv = rv.replace(VERB_1_RE, '$1');
        } else {
            rv = rv.replace(NOUN_RE, '');
        }
    }

    // Step 2
    rv = rv.replace(I_END_RE, '');

    // Step 3 (derivational)
    const fullAfter2 = head + rv;
    if (DERIVATIONAL_RE.test(fullAfter2) && regions.r2Idx <= fullAfter2.length) {
        rv = rv.replace(/ость?$/, '');
    }

    // Step 4
    if (P_END_RE.test(rv)) {
        rv = rv.replace(P_END_RE, '');
    } else {
        rv = rv.replace(SUPERLATIVE_RE, '');
        rv = rv.replace(NN_RE, 'н');
    }

    return head + rv;
}

function stemEnglish(word) {
    if (word.length < 4 || !/^[a-z]+$/.test(word)) return word;
    if (word.endsWith('ies') && word.length > 4) return word.slice(0, -3) + 'y';
    if (word.endsWith('ing') && word.length > 5) return word.slice(0, -3);
    if (word.endsWith('ed') && word.length > 4) return word.slice(0, -2);
    if (word.endsWith('es') && word.length > 4) return word.slice(0, -2);
    if (word.endsWith('s') && !word.endsWith('ss') && word.length > 3) return word.slice(0, -1);
    return word;
}

export function stemWord(rawWord) {
    const norm = normalizeWord(rawWord);
    if (!norm) return '';
    if (/[а-я]/.test(norm)) return stemRussian(norm);
    if (/^[a-z]+$/.test(norm)) return stemEnglish(norm);
    return norm;
}

/**
 * Optimal string alignment (restricted Damerau-Levenshtein) distance.
 * Handles insertions, deletions, substitutions, and adjacent transpositions.
 */
function damerauLevenshtein(a, b, maxDist) {
    const la = a.length;
    const lb = b.length;
    if (Math.abs(la - lb) > maxDist) return maxDist + 1;
    if (a === b) return 0;

    const d = Array.from({ length: la + 1 }, () => new Array(lb + 1).fill(0));
    for (let i = 0; i <= la; i++) d[i][0] = i;
    for (let j = 0; j <= lb; j++) d[0][j] = j;

    for (let i = 1; i <= la; i++) {
        let rowMin = maxDist + 1;
        for (let j = 1; j <= lb; j++) {
            const cost = a[i - 1] === b[j - 1] ? 0 : 1;
            let val = Math.min(
                d[i - 1][j] + 1,
                d[i][j - 1] + 1,
                d[i - 1][j - 1] + cost,
            );
            if (i > 1 && j > 1 && a[i - 1] === b[j - 2] && a[i - 2] === b[j - 1]) {
                val = Math.min(val, d[i - 2][j - 2] + 1);
            }
            d[i][j] = val;
            if (val < rowMin) rowMin = val;
        }
        if (rowMin > maxDist) return maxDist + 1;
    }

    return d[la][lb];
}

function maxFuzzyDistance(len) {
    if (len <= 3) return 0;
    if (len <= 6) return 1;
    return 2;
}

function wordMatchesTerm(wordEntry, term) {
    const { norm, stem } = wordEntry;
    const tNorm = term.norm;
    const tStem = term.stem;

    // 1. Exact normalized match
    if (norm === tNorm) return 3;

    // 2. Same Snowball stem (e.g. заказы ↔ заказ ↔ заказов)
    if (tStem.length >= 2 && stem.length >= 2 && stem === tStem) return 3;

    // 3. Prefix match (e.g. зака → заказ / заказы / заказов)
    if (tNorm.length >= 2 && (norm.startsWith(tNorm) || (tStem.length >= 3 && stem.startsWith(tStem)))) {
        return 2;
    }

    // 4. Fuzzy typo tolerance (e.g. закзы → заказ / заказы)
    const maxDist = maxFuzzyDistance(tNorm.length);
    if (maxDist > 0) {
        // Avoid matching pure numbers with fuzzy edits
        if (/^\d+$/.test(tNorm) || /^\d+$/.test(norm)) {
            return 0;
        }

        // Check full word against full word
        if (damerauLevenshtein(tNorm, norm, maxDist) <= maxDist) {
            return 1;
        }
        // Check query against target stem (e.g. «закзы» vs stem «заказ» -> dist 2; «закз» vs «заказ» -> dist 1)
        if (stem.length >= 3 && damerauLevenshtein(tNorm, stem, maxDist) <= maxDist) {
            return 1;
        }
        // Check query stem against target stem (e.g. «закзы» stem «закз» vs «заказ» -> dist 1!)
        if (tStem.length >= 3 && stem.length >= 3) {
            const stemMax = maxFuzzyDistance(Math.min(tStem.length, stem.length));
            if (stemMax > 0 && damerauLevenshtein(tStem, stem, stemMax) <= stemMax) {
                return 1;
            }
            // Special case: missing single vowel inside short 4-5 char stem («закз» → «заказ» = 1 insert)
            if (tStem.length >= 4 && stem.length >= 4 && damerauLevenshtein(tStem, stem, 1) <= 1) {
                return 1;
            }
        }
    }

    return 0;
}

function buildWordEntries(text) {
    return extractWords(text).map((raw) => {
        const norm = normalizeWord(raw);
        return { raw, norm, stem: stemWord(norm) };
    });
}

function findMatchingEntries(entries, term) {
    const matched = [];
    let bestScore = 0;
    for (const entry of entries) {
        const s = wordMatchesTerm(entry, term);
        if (s > 0) {
            matched.push(entry);
            if (s > bestScore) bestScore = s;
        }
    }
    return { matched, bestScore };
}

export function searchFaqSections(sections, rawQuery) {
    const query = String(rawQuery || '').trim().replace(/\s+/g, ' ').slice(0, 200);
    if (!query) {
        const totalItems = (sections || []).reduce((acc, s) => acc + (s.items?.length || 0), 0);
        return { sections: sections || [], totalItems, highlightWords: [], active: false };
    }

    const rawTokens = extractWords(query);
    if (!rawTokens.length) {
        return { sections: [], totalItems: 0, highlightWords: [], active: true };
    }

    const seenTerms = new Set();
    const rawTerms = [];
    let hasContentTerm = false;

    for (const raw of rawTokens) {
        const norm = normalizeWord(raw);
        if (!norm || seenTerms.has(norm)) continue;
        seenTerms.add(norm);
        const isStop = RU_STOPWORDS.has(norm);
        if (!isStop) hasContentTerm = true;
        rawTerms.push({ raw, norm, stem: stemWord(norm), isStop });
    }

    // If query has real words, skip short stopwords like «и», «в», «на»
    const terms = rawTerms.filter((t) => !t.isStop || !hasContentTerm || t.norm.length >= 3);
    if (!terms.length) {
        return { sections: [], totalItems: 0, highlightWords: [], active: true };
    }

    const highlightMap = new Map();
    const addHighlights = (entries) => {
        for (const e of entries) {
            if (!highlightMap.has(e.norm)) {
                highlightMap.set(e.norm, e.raw);
            }
        }
    };

    const resultSections = [];

    for (const section of sections || []) {
        const sectionPlain = toPlainText(`${section.title || ''} ${section.description || ''}`);
        const sectionEntries = buildWordEntries(sectionPlain);
        const sectionHits = terms.map((term) => findMatchingEntries(sectionEntries, term));
        const sectionMatchedAll = sectionHits.every((h) => h.matched.length > 0);

        const matchedItems = [];

        for (const item of section.items || []) {
            const titleEntries = buildWordEntries(toPlainText(item.title || ''));
            const bodyEntries = buildWordEntries(toPlainText(item.content || ''));

            let itemOk = true;
            let hasDirectHit = false;
            let score = 0;
            const itemMatchedEntries = [];

            for (let i = 0; i < terms.length; i++) {
                const term = terms[i];
                const tHit = findMatchingEntries(titleEntries, term);
                const bHit = findMatchingEntries(bodyEntries, term);

                if (tHit.matched.length > 0 || bHit.matched.length > 0) {
                    hasDirectHit = true;
                    score += tHit.bestScore * 4 + tHit.matched.length + bHit.bestScore * 2 + bHit.matched.length;
                    itemMatchedEntries.push(...tHit.matched, ...bHit.matched);
                } else if (sectionHits[i].matched.length > 0) {
                    score += 1;
                    itemMatchedEntries.push(...sectionHits[i].matched);
                } else {
                    itemOk = false;
                    break;
                }
            }

            if (itemOk && hasDirectHit) {
                matchedItems.push({ item, score });
                addHighlights(itemMatchedEntries);
                for (const h of sectionHits) {
                    if (h.matched.length > 0) addHighlights(h.matched);
                }
            }
        }

        if (matchedItems.length > 0) {
            matchedItems.sort((a, b) => b.score - a.score);
            resultSections.push({
                ...section,
                items: matchedItems.map((m) => m.item),
            });
        } else if (sectionMatchedAll && (section.items || []).length > 0) {
            for (const h of sectionHits) addHighlights(h.matched);
            resultSections.push(section);
        }
    }

    const highlightWords = Array.from(highlightMap.values()).sort((a, b) => b.length - a.length);
    const totalItems = resultSections.reduce((acc, s) => acc + (s.items?.length || 0), 0);

    return { sections: resultSections, totalItems, highlightWords, active: true };
}
