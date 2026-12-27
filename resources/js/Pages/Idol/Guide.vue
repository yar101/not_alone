<script setup>
import { ref, computed, watch, nextTick, onMounted, onUnmounted } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
    isIdol: { type: Boolean, default: false },
    userName: { type: String, default: '' },
    isPayoutReady: { type: Boolean, default: false },
    rating: { type: Number, default: 0 },
    profileUrl: { type: String, default: '/profile' },
    initialTab: { type: String, default: 'all' },
    sections: { type: Array, default: () => [] },
});

const search = ref('');
const activeSectionSlug = ref(props.sections[0]?.slug ?? '');
const mobileTocOpen = ref(false);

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

function decodeEntities(str) {
    if (!str) return '';
    return str
        .replace(/&(nbsp|laquo|raquo|quot|apos|mdash|ndash|amp|lt|gt|#39);/gi, (m) => NAMED_ENTITIES[m.toLowerCase()] ?? ' ')
        .replace(/&#(\d+);/g, (_, code) => String.fromCharCode(Number(code)))
        .replace(/&#x([0-9a-f]+);/gi, (_, hex) => String.fromCharCode(parseInt(hex, 16)));
}

function normalizeForSearch(str) {
    return decodeEntities(str)
        .replace(/<[^>]+>/g, ' ')
        .replace(/\u00a0/g, ' ')
        .replace(/\s+/g, ' ')
        .trim()
        .toLowerCase()
        .replace(/ё/g, 'е');
}

const searchTerms = computed(() => {
    const raw = search.value
        .trim()
        .replace(/\s+/g, ' ');
    if (!raw) return [];

    const parts = raw
        .split(' ')
        .map((t) => t.trim())
        .filter((t) => t.length > 0);

    const seen = new Set();
    const unique = [];
    for (const part of parts) {
        const key = part.toLowerCase().replace(/ё/g, 'е');
        if (!seen.has(key)) {
            seen.add(key);
            unique.push(part);
        }
    }
    return unique.sort((a, b) => b.length - a.length);
});

const normalizedTerms = computed(() =>
    searchTerms.value.map((t) => t.toLowerCase().replace(/ё/g, 'е'))
);

function escapeRegex(str) {
    return str.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

const highlightRegex = computed(() => {
    if (!searchTerms.value.length) return null;
    const patterns = searchTerms.value.map((term) =>
        escapeRegex(term).replace(/[её]/gi, '[её]')
    );
    return new RegExp(`(${patterns.join('|')})`, 'giu');
});

function matchesAllTerms(haystack, terms) {
    return terms.every((term) => haystack.includes(term));
}

const filteredSections = computed(() => {
    const terms = normalizedTerms.value;

    return props.sections
        .map((section) => {
            if (!terms.length) return section;

            const sectionHaystack = normalizeForSearch(`${section.title || ''} ${section.description || ''}`);
            const matchedItems = (section.items || []).filter((item) => {
                const itemHaystack = normalizeForSearch(`${item.title || ''} ${item.content || ''}`);
                if (matchesAllTerms(itemHaystack, terms)) {
                    return true;
                }
                return matchesAllTerms(`${sectionHaystack} ${itemHaystack}`, terms) && terms.some((t) => itemHaystack.includes(t));
            });

            if (matchedItems.length > 0) {
                return { ...section, items: matchedItems };
            }

            if (matchesAllTerms(sectionHaystack, terms)) {
                return section;
            }

            return { ...section, items: [] };
        })
        .filter((section) => (section.items || []).length > 0);
});

const totalMatchedItems = computed(() =>
    filteredSections.value.reduce((acc, s) => acc + (s.items?.length || 0), 0)
);

function highlightSegments(text) {
    if (!text) return [];
    const rx = highlightRegex.value;
    if (!rx) return [{ text, match: false }];

    const splitRx = new RegExp(rx.source, rx.flags);
    const parts = String(text).split(splitRx);
    if (parts.length === 1) return [{ text, match: false }];

    return parts
        .map((part, idx) => ({
            text: part,
            match: idx % 2 === 1,
        }))
        .filter((seg) => seg.text !== '');
}

function highlightHtml(html) {
    if (!html) return '';
    const rx = highlightRegex.value;
    if (!rx) return html;

    return String(html)
        .split(/(<[^>]+>|&[a-zA-Z0-9#]+;)/g)
        .map((chunk) => {
            if (!chunk || chunk.startsWith('<') || (chunk.startsWith('&') && chunk.endsWith(';'))) {
                return chunk;
            }
            return chunk.replace(rx, '<mark class="faq-mark">$1</mark>');
        })
        .join('');
}

// ── Scroll-spy & smooth navigation ───────────────────────────────────────────
const SCROLL_OFFSET = 104;
let rafId = null;
let programmaticScroll = false;
let settleTimer = null;
let hardUnlockTimer = null;

function clearProgrammaticTimers() {
    if (settleTimer) {
        clearTimeout(settleTimer);
        settleTimer = null;
    }
    if (hardUnlockTimer) {
        clearTimeout(hardUnlockTimer);
        hardUnlockTimer = null;
    }
}

function unlockProgrammaticScroll() {
    programmaticScroll = false;
    clearProgrammaticTimers();
}

function computeActiveSection() {
    if (typeof window === 'undefined' || typeof document === 'undefined') return;
    const list = filteredSections.value;
    if (!list.length) {
        activeSectionSlug.value = '';
        return;
    }

    const docEl = document.documentElement;
    const atBottom = window.innerHeight + window.scrollY >= docEl.scrollHeight - 24;
    if (atBottom) {
        activeSectionSlug.value = list[list.length - 1].slug;
        return;
    }

    let current = list[0].slug;
    for (const section of list) {
        const el = document.getElementById(`section-${section.slug}`);
        if (!el) continue;
        if (el.getBoundingClientRect().top <= SCROLL_OFFSET + 28) {
            current = section.slug;
        } else {
            break;
        }
    }
    activeSectionSlug.value = current;
}

function handleScroll() {
    if (programmaticScroll) {
        if (settleTimer) clearTimeout(settleTimer);
        settleTimer = setTimeout(unlockProgrammaticScroll, 140);
        return;
    }

    if (rafId !== null) return;
    rafId = window.requestAnimationFrame(() => {
        rafId = null;
        computeActiveSection();
    });
}

function handleScrollEnd() {
    if (programmaticScroll) {
        unlockProgrammaticScroll();
    }
}

function scrollToSection(slug) {
    mobileTocOpen.value = false;
    activeSectionSlug.value = slug;

    if (typeof document === 'undefined' || typeof window === 'undefined') return;
    const el = document.getElementById(`section-${slug}`);
    if (!el) return;

    clearProgrammaticTimers();
    programmaticScroll = true;

    const targetTop = Math.max(0, el.getBoundingClientRect().top + window.scrollY - SCROLL_OFFSET + 8);
    window.scrollTo({ top: targetTop, behavior: 'smooth' });

    settleTimer = setTimeout(unlockProgrammaticScroll, 180);
    hardUnlockTimer = setTimeout(unlockProgrammaticScroll, 900);
}

watch(
    search,
    async () => {
        unlockProgrammaticScroll();
        await nextTick();
        const list = filteredSections.value;
        if (!list.length) {
            activeSectionSlug.value = '';
            return;
        }
        if (!list.some((s) => s.slug === activeSectionSlug.value)) {
            activeSectionSlug.value = list[0].slug;
        }
        computeActiveSection();
    }
);

onMounted(() => {
    if (typeof window === 'undefined') return;
    window.addEventListener('scroll', handleScroll, { passive: true });
    window.addEventListener('scrollend', handleScrollEnd, { passive: true });
    computeActiveSection();
});

onUnmounted(() => {
    if (typeof window === 'undefined') return;
    window.removeEventListener('scroll', handleScroll);
    window.removeEventListener('scrollend', handleScrollEnd);
    if (rafId !== null) {
        window.cancelAnimationFrame(rafId);
        rafId = null;
    }
    clearProgrammaticTimers();
});

function isExternalUrl(url) {
    return /^https?:\/\//i.test(url || '');
}

function getCtaIcon(url) {
    const u = String(url || '').toLowerCase();
    if (isExternalUrl(u)) return 'fa-solid fa-arrow-up-right-from-square';
    if (u.startsWith('/catalog')) return 'fa-solid fa-users';
    if (u.startsWith('/wallet')) return 'fa-solid fa-wallet';
    if (u.startsWith('/gallery')) return 'fa-solid fa-images';
    if (u.startsWith('/orders')) return 'fa-solid fa-bag-shopping';
    if (u.startsWith('/idol/apply')) return 'fa-solid fa-star';
    if (u.startsWith('/profile/idol-onboarding')) return 'fa-solid fa-building-columns';
    if (u.startsWith('/users/')) return 'fa-solid fa-user';
    return 'fa-solid fa-arrow-right';
}
</script>

<template>
    <Head title="FAQ — Not Alone" />

    <AppLayout>
        <div class="faq-page">
            <div class="faq-wrap">
                <!-- Header -->
                <header class="faq-hero">
                    <div class="faq-hero__copy">
                        <h1 class="faq-title">FAQ</h1>
                        <p class="faq-sub">
                            Не&nbsp;получается разобраться? Здесь ты найдёшь ответ.
                        </p>
                        <p class="faq-sub faq-sub--muted">
                            Просто полистай разделы или&nbsp;воспользуйся поиском.
                        </p>
                    </div>
                    <div class="faq-hero__icon" aria-hidden="true">
                        <i class="fa-solid fa-book-open"></i>
                    </div>
                </header>

                <!-- Mobile Search + TOC -->
                <div class="faq-mobile-nav">
                    <div class="faq-search-box">
                        <div class="faq-search-wrap">
                            <input
                                v-model="search"
                                type="search"
                                class="faq-search"
                                :class="{ 'has-value': search.trim().length > 0 }"
                                placeholder="Поиск..."
                                aria-label="Поиск"
                            />
                            <button
                                v-if="search.length > 0"
                                type="button"
                                class="faq-search-clear"
                                aria-label="Очистить поиск"
                                @click="search = ''"
                            >
                                ×
                            </button>
                        </div>
                        <div v-if="searchTerms.length" class="faq-search-count">
                            Найдено: <strong>{{ totalMatchedItems }}</strong>
                        </div>
                    </div>

                    <div v-if="filteredSections.length" class="faq-mobile-toc">
                        <button
                            type="button"
                            class="faq-mobile-toc__toggle"
                            :aria-expanded="mobileTocOpen"
                            @click="mobileTocOpen = !mobileTocOpen"
                        >
                            <span>Содержание ({{ filteredSections.length }})</span>
                            <span class="faq-mobile-toc__arrow">{{ mobileTocOpen ? '▲' : '▼' }}</span>
                        </button>
                        <nav v-show="mobileTocOpen" class="faq-mobile-toc__body" aria-label="Содержание FAQ">
                            <a
                                v-for="section in filteredSections"
                                :key="section.slug"
                                :href="`#section-${section.slug}`"
                                class="faq-toc__link"
                                :class="{ 'is-active': activeSectionSlug === section.slug }"
                                @click.prevent="scrollToSection(section.slug)"
                            >
                                {{ section.title }}
                            </a>
                        </nav>
                    </div>
                </div>

                <!-- Content layout -->
                <div class="faq-layout">
                    <!-- Sticky Left Sidebar: Search + TOC -->
                    <aside class="faq-sidebar" aria-label="Поиск и содержание FAQ">
                        <div class="faq-search-box">
                            <div class="faq-search-wrap">
                                <input
                                    v-model="search"
                                    type="search"
                                    class="faq-search"
                                    :class="{ 'has-value': search.trim().length > 0 }"
                                    placeholder="Поиск..."
                                    aria-label="Поиск"
                                />
                                <button
                                    v-if="search.length > 0"
                                    type="button"
                                    class="faq-search-clear"
                                    aria-label="Очистить поиск"
                                    @click="search = ''"
                                >
                                    ×
                                </button>
                            </div>
                            <div v-if="searchTerms.length" class="faq-search-count">
                                Найдено ответов: <strong>{{ totalMatchedItems }}</strong>
                            </div>
                        </div>

                        <div v-if="filteredSections.length" class="faq-sidebar__box">
                            <div class="faq-sidebar__title">Содержание</div>
                            <nav class="faq-toc">
                                <a
                                    v-for="section in filteredSections"
                                    :key="section.slug"
                                    :href="`#section-${section.slug}`"
                                    class="faq-toc__link"
                                    :class="{ 'is-active': activeSectionSlug === section.slug }"
                                    @click.prevent="scrollToSection(section.slug)"
                                >
                                    {{ section.title }}
                                </a>
                            </nav>
                        </div>
                    </aside>

                    <!-- Right: Sections & Items -->
                    <div v-if="filteredSections.length" class="faq-content">
                        <section
                            v-for="section in filteredSections"
                            :id="`section-${section.slug}`"
                            :key="section.slug"
                            class="faq-section"
                        >
                            <div class="faq-section__head">
                                <h2 class="faq-section__title">
                                    <template v-for="(seg, idx) in highlightSegments(section.title)" :key="idx">
                                        <mark v-if="seg.match" class="faq-mark">{{ seg.text }}</mark>
                                        <template v-else>{{ seg.text }}</template>
                                    </template>
                                </h2>
                            </div>

                            <div class="faq-items">
                                <article
                                    v-for="item in section.items"
                                    :id="`item-${item.slug}`"
                                    :key="item.slug"
                                    class="faq-item"
                                >
                                    <h3 class="faq-item__title">
                                        <template v-for="(seg, idx) in highlightSegments(item.title)" :key="idx">
                                            <mark v-if="seg.match" class="faq-mark">{{ seg.text }}</mark>
                                            <template v-else>{{ seg.text }}</template>
                                        </template>
                                    </h3>
                                    <div class="faq-item__body" v-html="highlightHtml(item.content)" />

                                    <div v-if="item.cta_label && item.cta_url" class="faq-item__cta-wrap">
                                        <a
                                            v-if="isExternalUrl(item.cta_url)"
                                            :href="item.cta_url"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="faq-link"
                                        >
                                            <i :class="[getCtaIcon(item.cta_url), 'faq-link__icon']" aria-hidden="true"></i>
                                            <span>{{ item.cta_label }}</span>
                                        </a>
                                        <Link v-else :href="item.cta_url" class="faq-link">
                                            <i :class="[getCtaIcon(item.cta_url), 'faq-link__icon']" aria-hidden="true"></i>
                                            <span>{{ item.cta_label }}</span>
                                        </Link>
                                    </div>
                                </article>
                            </div>
                        </section>
                    </div>

                    <div v-else class="faq-empty">
                        <template v-if="search.trim()">
                            По запросу «{{ search }}» ничего не найдено.
                            <button type="button" class="faq-empty__reset" @click="search = ''">Сбросить поиск</button>
                        </template>
                        <template v-else>
                            Разделы FAQ пока наполняются.
                        </template>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

<style scoped>
.faq-page {
    padding: 1.75rem 1.25rem 4.5rem;
    color: #f4f4f5;
}

.faq-wrap {
    max-width: 1120px;
    margin: 0 auto;
    display: flex;
    flex-direction: column;
    gap: 1.75rem;
}

/* ── Hero ── */
.faq-hero {
    position: relative;
    overflow: hidden;
    padding: 1.65rem 1.85rem;
    border-radius: 16px;
    border: 1px solid rgba(255, 178, 239, 0.2);
    background: linear-gradient(135deg, rgba(255, 178, 239, 0.08), rgba(20, 16, 38, 0.72));
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1.5rem;
}

.faq-hero__copy {
    position: relative;
    z-index: 1;
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
    min-width: 0;
    max-width: 640px;
}

.faq-title {
    margin: 0 0 0.2rem;
    font-size: clamp(1.7rem, 3vw, 2.2rem);
    font-weight: 700;
    letter-spacing: -0.02em;
    line-height: 1.1;
    color: #fff;
}

.faq-sub {
    margin: 0;
    color: rgba(255, 255, 255, 0.86);
    font-size: 0.96rem;
    font-weight: 500;
    line-height: 1.45;
}

.faq-sub--muted {
    color: rgba(255, 255, 255, 0.62);
    font-size: 0.9rem;
    font-weight: 400;
    line-height: 1.5;
}

.faq-hero__icon {
    position: absolute;
    right: -12px;
    bottom: -24px;
    z-index: 0;
    font-size: 9.5rem;
    line-height: 1;
    color: rgba(255, 178, 239, 0.14);
    transform: rotate(-10deg);
    pointer-events: none;
    user-select: none;
}

/* ── Search box (attached to sticky sidebar & mobile nav) ── */
.faq-search-box {
    display: flex;
    flex-direction: column;
    gap: 0.45rem;
}

.faq-search-wrap {
    position: relative;
}

.faq-search {
    width: 100%;
    padding: 0.62rem 0.85rem;
    border-radius: 12px;
    border: 1px solid rgba(255, 255, 255, 0.12);
    background: rgba(14, 14, 30, 0.78);
    color: #fff;
    font-size: 0.86rem;
    outline: none;
    transition: border-color 0.15s, box-shadow 0.15s;
}
.faq-search.has-value {
    padding-right: 2.1rem;
}
.faq-search::-webkit-search-cancel-button {
    -webkit-appearance: none;
    appearance: none;
}
.faq-search:focus {
    border-color: rgba(255, 178, 239, 0.55);
    box-shadow: 0 0 0 3px rgba(255, 178, 239, 0.1);
}

.faq-search-clear {
    position: absolute;
    right: 0.45rem;
    top: 50%;
    transform: translateY(-50%);
    width: 24px;
    height: 24px;
    border-radius: 6px;
    border: none;
    background: rgba(255, 255, 255, 0.08);
    color: rgba(255, 255, 255, 0.75);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 0.95rem;
    line-height: 1;
    cursor: pointer;
    transition: background 0.15s, color 0.15s;
}
.faq-search-clear:hover {
    background: rgba(255, 178, 239, 0.22);
    color: #fff;
}

.faq-search-count {
    padding: 0 0.25rem;
    font-size: 0.76rem;
    color: rgba(255, 255, 255, 0.6);
}
.faq-search-count strong {
    color: #ffb2ef;
}

/* ── Mobile nav ── */
.faq-mobile-nav {
    display: none;
    flex-direction: column;
    gap: 0.75rem;
}

.faq-mobile-toc {
    border-radius: 12px;
    border: 1px solid rgba(255, 255, 255, 0.1);
    background: rgba(255, 255, 255, 0.03);
    overflow: hidden;
}

.faq-mobile-toc__toggle {
    width: 100%;
    padding: 0.8rem 1rem;
    display: flex;
    align-items: center;
    justify-content: space-between;
    background: transparent;
    border: none;
    color: #fff;
    font-size: 0.88rem;
    font-weight: 600;
    cursor: pointer;
}

.faq-mobile-toc__arrow {
    font-size: 0.7rem;
    color: rgba(255, 255, 255, 0.55);
}

.faq-mobile-toc__body {
    padding: 0.25rem 0.65rem 0.7rem;
    display: flex;
    flex-direction: column;
    gap: 0.2rem;
}

/* ── Layout ── */
.faq-layout {
    display: grid;
    grid-template-columns: 270px minmax(0, 1fr);
    gap: 2rem;
    align-items: start;
}

.faq-sidebar {
    position: sticky;
    top: calc(var(--header-sticky-offset, 84px) + 12px);
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
}

.faq-sidebar__box {
    padding: 0.9rem 0.75rem;
    border-radius: 14px;
    border: 1px solid rgba(255, 255, 255, 0.1);
    background: rgba(14, 14, 30, 0.72);
    max-height: calc(100vh - 180px);
    overflow-y: auto;
}

.faq-sidebar__title {
    font-size: 0.7rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.09em;
    color: rgba(255, 255, 255, 0.45);
    padding: 0 0.55rem 0.5rem;
}

.faq-toc {
    display: flex;
    flex-direction: column;
    gap: 0.2rem;
}

.faq-toc__link {
    display: block;
    padding: 0.5rem 0.7rem;
    border-radius: 8px;
    font-size: 0.86rem;
    font-weight: 500;
    line-height: 1.45;
    color: rgba(255, 255, 255, 0.7);
    text-decoration: none;
    transition: background 0.15s, color 0.15s;
}
.faq-toc__link:hover {
    background: rgba(255, 255, 255, 0.05);
    color: #fff;
}
.faq-toc__link.is-active {
    background: rgba(255, 178, 239, 0.14);
    color: #ffd6f6;
    font-weight: 600;
}

/* ── Sections & Items ── */
.faq-content {
    display: flex;
    flex-direction: column;
    gap: 4rem;
}

.faq-section {
    scroll-margin-top: 104px;
    display: flex;
    flex-direction: column;
    gap: 1.4rem;
}

.faq-section__head {
    display: flex;
    flex-direction: column;
}

.faq-section__title {
    margin: 0;
    font-size: clamp(1.38rem, 2.2vw, 1.65rem);
    font-weight: 700;
    line-height: 1.25;
    letter-spacing: -0.02em;
    color: #fff;
}

.faq-items {
    display: flex;
    flex-direction: column;
    gap: 2.1rem;
}

.faq-item {
    scroll-margin-top: 104px;
    padding: 0;
    border: none;
    background: none;
    display: flex;
    flex-direction: column;
    gap: 0.55rem;
}

.faq-item__title {
    margin: 0;
    max-width: 62ch;
    font-size: 1.08rem;
    font-weight: 600;
    line-height: 1.38;
    letter-spacing: -0.01em;
    color: #f8c8ef;
}

.faq-item__body {
    max-width: 66ch;
    font-size: 0.97rem;
    line-height: 1.72;
    letter-spacing: 0.004em;
    color: rgba(255, 255, 255, 0.8);
}
.faq-item__body :deep(p) {
    margin: 0 0 0.85rem;
}
.faq-item__body :deep(p:last-child) {
    margin-bottom: 0;
}
.faq-item__body :deep(ul),
.faq-item__body :deep(ol) {
    margin: 0;
    padding-left: 1.25rem;
    display: flex;
    flex-direction: column;
    gap: 0.55rem;
}
.faq-item__body :deep(strong) {
    color: rgba(255, 255, 255, 0.96);
    font-weight: 600;
}
.faq-item__body :deep(a) {
    color: var(--color-base-2, #64d2ff);
    text-decoration: underline;
    text-decoration-color: rgba(100, 210, 255, 0.45);
    text-underline-offset: 3px;
    transition: color 0.15s ease, text-decoration-color 0.15s ease;
}
.faq-item__body :deep(a:hover) {
    color: #b8ecff;
    text-decoration-color: #b8ecff;
}

.faq-mark,
.faq-item__body :deep(.faq-mark) {
    background: rgba(255, 178, 239, 0.18);
    color: #ffb2ef;
    border-radius: 2px;
    padding: 0;
    box-shadow: none;
    font-weight: inherit;
}

.faq-item__cta-wrap {
    margin-top: 0.25rem;
}

.faq-link {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    font-size: 0.94rem;
    font-weight: 500;
    color: var(--color-base-2, #64d2ff);
    text-decoration: none;
    border-bottom: 1px solid rgba(100, 210, 255, 0.35);
    padding-bottom: 1px;
    transition: color 0.15s ease, border-color 0.15s ease;
}

.faq-link__icon {
    font-size: 0.82rem;
    opacity: 0.88;
}

.faq-link:hover {
    color: #b8ecff;
    border-bottom-color: #b8ecff;
}

.faq-empty {
    padding: 2.25rem 1.5rem;
    text-align: center;
    border-radius: 14px;
    border: 1px solid rgba(255, 255, 255, 0.1);
    background: rgba(255, 255, 255, 0.03);
    color: rgba(255, 255, 255, 0.7);
}
.faq-empty__reset {
    margin-left: 0.5rem;
    background: none;
    border: none;
    color: #ffb2ef;
    text-decoration: underline;
    cursor: pointer;
    font-size: inherit;
}

@media (max-width: 960px) {
    .faq-mobile-nav {
        display: flex;
    }

    .faq-layout {
        grid-template-columns: 1fr;
    }

    .faq-sidebar {
        display: none;
    }
}
</style>
