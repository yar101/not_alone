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
const activeTab = ref(props.isIdol && props.initialTab === 'idol' ? 'idol' : 'all');
const activeSectionSlug = ref(props.sections[0]?.slug ?? '');
const mobileTocOpen = ref(false);

const roundedRating = computed(() => Math.round((Number(props.rating) || 0) * 10) / 10);

const audienceLabels = {
    client: 'Для клиентов',
    idol: 'Для айдолов',
    all: 'Общее',
};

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
        .filter((section) => {
            if (!props.isIdol || activeTab.value === 'all') return true;
            if (activeTab.value === 'idol') return section.audience === 'idol' || section.audience === 'all';
            if (activeTab.value === 'client') return section.audience === 'client' || section.audience === 'all';
            return true;
        })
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
    [activeTab, search],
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
</script>

<template>
    <Head title="FAQ — Not Alone" />

    <AppLayout>
        <div class="faq-page">
            <div class="faq-wrap">
                <!-- Header -->
                <header class="faq-hero">
                    <div class="faq-hero__row">
                        <div class="faq-hero__copy">
                            <h1 class="faq-title">FAQ</h1>
                            <p class="faq-sub">
                                <template v-if="isIdol">
                                    Короткие ответы по заказам, услугам, контент-пакам, рейтингу и выплатам.
                                </template>
                                <template v-else>
                                    Короткие ответы о заказах, оплате, контент-паках и безопасности.
                                </template>
                            </p>
                        </div>

                        <div v-if="!isIdol" class="faq-actions">
                            <Link :href="route('users.catalog')" class="faq-catalog-btn">
                                <span>Каталог айдолов</span>
                                <i class="fa-solid fa-arrow-right"></i>
                            </Link>
                        </div>
                        <div v-else class="faq-actions">
                            <Link :href="route('profile.idol_onboarding')" class="faq-btn faq-btn--primary">
                                Онбординг НПД / СБП
                            </Link>
                            <Link :href="route('wallet.show')" class="faq-btn">Финансы</Link>
                            <Link :href="profileUrl" class="faq-btn">Профиль</Link>
                        </div>
                    </div>

                    <div v-if="isIdol" class="faq-hero__meta">
                        <div class="faq-tabs" role="tablist" aria-label="Фильтр разделов FAQ">
                            <button
                                type="button"
                                role="tab"
                                :aria-selected="activeTab === 'all'"
                                class="faq-tab"
                                :class="{ 'is-active': activeTab === 'all' }"
                                @click="activeTab = 'all'"
                            >
                                Все разделы
                            </button>
                            <button
                                type="button"
                                role="tab"
                                :aria-selected="activeTab === 'idol'"
                                class="faq-tab"
                                :class="{ 'is-active': activeTab === 'idol' }"
                                @click="activeTab = 'idol'"
                            >
                                Для айдолов
                            </button>
                            <button
                                type="button"
                                role="tab"
                                :aria-selected="activeTab === 'client'"
                                class="faq-tab"
                                :class="{ 'is-active': activeTab === 'client' }"
                                @click="activeTab = 'client'"
                            >
                                Для клиентов
                            </button>
                        </div>

                        <div class="faq-status">
                            <span class="faq-pill">Рейтинг: <strong>{{ roundedRating }}</strong> / 100</span>
                            <span class="faq-pill" :class="isPayoutReady ? 'is-ok' : 'is-warn'">
                                {{ isPayoutReady ? 'Выплаты СБП настроены' : 'Завершите онбординг НПД / СБП' }}
                            </span>
                        </div>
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
                                placeholder="Поиск по FAQ..."
                                aria-label="Поиск по FAQ"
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
                                    placeholder="Поиск по FAQ..."
                                    aria-label="Поиск по FAQ"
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
                                <div class="faq-section__title-row">
                                    <h2 class="faq-section__title">
                                        <template v-for="(seg, idx) in highlightSegments(section.title)" :key="idx">
                                            <mark v-if="seg.match" class="faq-mark">{{ seg.text }}</mark>
                                            <template v-else>{{ seg.text }}</template>
                                        </template>
                                    </h2>
                                    <span
                                        v-if="isIdol"
                                        class="faq-aud-tag"
                                        :class="`faq-aud-tag--${section.audience}`"
                                    >
                                        {{ audienceLabels[section.audience] || section.audience }}
                                    </span>
                                </div>
                                <p v-if="section.description" class="faq-section__desc">
                                    <template v-for="(seg, idx) in highlightSegments(section.description)" :key="idx">
                                        <mark v-if="seg.match" class="faq-mark">{{ seg.text }}</mark>
                                        <template v-else>{{ seg.text }}</template>
                                    </template>
                                </p>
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
                                            class="faq-item__cta"
                                        >
                                            {{ item.cta_label }}
                                        </a>
                                        <Link v-else :href="item.cta_url" class="faq-item__cta">
                                            {{ item.cta_label }}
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
    padding: 1.5rem 1.75rem;
    border-radius: 16px;
    border: 1px solid rgba(255, 178, 239, 0.2);
    background: linear-gradient(135deg, rgba(255, 178, 239, 0.08), rgba(20, 16, 38, 0.72));
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

.faq-hero__row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
}

.faq-hero__copy {
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
    min-width: 0;
}

.faq-title {
    margin: 0;
    font-size: clamp(1.65rem, 3vw, 2.2rem);
    font-weight: 700;
    letter-spacing: -0.02em;
    line-height: 1.15;
    color: #fff;
}

.faq-sub {
    margin: 0;
    color: rgba(255, 255, 255, 0.72);
    font-size: 0.94rem;
    line-height: 1.45;
}

.faq-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
    flex-shrink: 0;
}

.faq-catalog-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.65rem;
    padding: 0.72rem 1.35rem;
    border-radius: 12px;
    background: linear-gradient(135deg, rgba(255, 178, 239, 0.26) 0%, rgba(100, 210, 255, 0.16) 100%);
    border: 1px solid rgba(255, 178, 239, 0.52);
    box-shadow:
        0 8px 24px rgba(255, 178, 239, 0.16),
        inset 0 1px 0 rgba(255, 255, 255, 0.22);
    color: #fff;
    font-size: 0.9rem;
    font-weight: 600;
    letter-spacing: 0.01em;
    text-decoration: none;
    transition: transform 0.15s ease, border-color 0.15s ease, box-shadow 0.15s ease, background 0.15s ease;
}

.faq-catalog-btn:hover {
    transform: translateY(-1px);
    border-color: rgba(255, 178, 239, 0.78);
    background: linear-gradient(135deg, rgba(255, 178, 239, 0.36) 0%, rgba(100, 210, 255, 0.22) 100%);
    box-shadow:
        0 10px 28px rgba(255, 178, 239, 0.26),
        inset 0 1px 0 rgba(255, 255, 255, 0.3);
}

.faq-catalog-btn i {
    font-size: 0.8rem;
    color: #ffd6f6;
    transition: transform 0.15s ease;
}

.faq-catalog-btn:hover i {
    transform: translateX(2px);
}

.faq-btn {
    padding: 0.54rem 1rem;
    border-radius: 10px;
    border: 1px solid rgba(255, 255, 255, 0.16);
    background: rgba(255, 255, 255, 0.03);
    color: #fff;
    font-size: 0.84rem;
    font-weight: 500;
    text-decoration: none;
    transition: background 0.15s, border-color 0.15s;
}
.faq-btn:hover {
    background: rgba(255, 255, 255, 0.08);
    border-color: rgba(255, 255, 255, 0.28);
}
.faq-btn--primary {
    background: rgba(255, 178, 239, 0.2);
    border-color: rgba(255, 178, 239, 0.38);
    color: #ffd6f6;
    font-weight: 600;
}
.faq-btn--primary:hover {
    background: rgba(255, 178, 239, 0.28);
    border-color: rgba(255, 178, 239, 0.54);
    color: #fff;
}

.faq-hero__meta {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
}

.faq-status {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
}

.faq-pill {
    padding: 0.28rem 0.68rem;
    border-radius: 8px;
    font-size: 0.76rem;
    background: rgba(255, 255, 255, 0.07);
}
.faq-pill.is-ok { background: rgba(16, 185, 129, 0.18); color: #a7f3d0; }
.faq-pill.is-warn { background: rgba(245, 158, 11, 0.18); color: #fde68a; }

.faq-tabs {
    display: flex;
    flex-wrap: wrap;
    gap: 0.45rem;
}

.faq-tab {
    padding: 0.42rem 0.9rem;
    border-radius: 9px;
    border: 1px solid rgba(255, 255, 255, 0.12);
    background: rgba(255, 255, 255, 0.03);
    color: rgba(255, 255, 255, 0.72);
    font-size: 0.82rem;
    font-weight: 500;
    cursor: pointer;
    transition: background 0.15s, border-color 0.15s, color 0.15s;
}
.faq-tab:hover {
    color: #fff;
    background: rgba(255, 255, 255, 0.07);
}
.faq-tab.is-active {
    background: rgba(100, 210, 255, 0.15);
    border-color: rgba(100, 210, 255, 0.4);
    color: #bae6fd;
    font-weight: 600;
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
    padding: 0.48rem 0.65rem;
    border-radius: 8px;
    font-size: 0.85rem;
    font-weight: 500;
    line-height: 1.35;
    color: rgba(255, 255, 255, 0.74);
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
    gap: 2.25rem;
}

.faq-section {
    scroll-margin-top: 104px;
    display: flex;
    flex-direction: column;
    gap: 0.9rem;
}

.faq-section__head {
    display: flex;
    flex-direction: column;
    gap: 0.28rem;
}

.faq-section__title-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.65rem;
}

.faq-section__title {
    margin: 0;
    font-size: clamp(1.2rem, 2.2vw, 1.42rem);
    font-weight: 700;
    letter-spacing: -0.015em;
    color: #fff;
}

.faq-aud-tag {
    margin-left: auto;
    padding: 0.18rem 0.55rem;
    border-radius: 99px;
    font-size: 0.7rem;
    font-weight: 600;
}
.faq-aud-tag--idol {
    background: rgba(255, 178, 239, 0.14);
    border: 1px solid rgba(255, 178, 239, 0.3);
    color: #ffd6f6;
}
.faq-aud-tag--client {
    background: rgba(100, 210, 255, 0.14);
    border: 1px solid rgba(100, 210, 255, 0.3);
    color: #bae6fd;
}
.faq-aud-tag--all {
    background: rgba(255, 255, 255, 0.08);
    border: 1px solid rgba(255, 255, 255, 0.18);
    color: rgba(255, 255, 255, 0.82);
}

.faq-section__desc {
    margin: 0;
    font-size: 0.9rem;
    color: rgba(255, 255, 255, 0.62);
}

.faq-items {
    display: flex;
    flex-direction: column;
    gap: 0.85rem;
}

.faq-item {
    scroll-margin-top: 104px;
    padding: 1.2rem 1.35rem;
    border-radius: 14px;
    border: 1px solid rgba(255, 255, 255, 0.09);
    background: rgba(255, 255, 255, 0.028);
    display: flex;
    flex-direction: column;
    gap: 0.6rem;
}

.faq-item__title {
    margin: 0;
    font-size: 1.02rem;
    font-weight: 650;
    color: #ffd6f6;
}

.faq-item__body {
    font-size: 0.92rem;
    line-height: 1.62;
    color: rgba(255, 255, 255, 0.84);
}
.faq-item__body :deep(p) {
    margin: 0 0 0.55rem;
}
.faq-item__body :deep(p:last-child) {
    margin-bottom: 0;
}
.faq-item__body :deep(ul),
.faq-item__body :deep(ol) {
    margin: 0;
    padding-left: 1.2rem;
    display: flex;
    flex-direction: column;
    gap: 0.4rem;
}
.faq-item__body :deep(strong) {
    color: #fff;
    font-weight: 600;
}
.faq-item__body :deep(a) {
    color: #ffb2ef;
    text-decoration: underline;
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
    margin-top: 0.15rem;
}

.faq-item__cta {
    display: inline-flex;
    align-items: center;
    padding: 0.44rem 0.9rem;
    border-radius: 9px;
    border: 1px solid rgba(100, 210, 255, 0.32);
    background: rgba(100, 210, 255, 0.09);
    color: #bae6fd;
    font-size: 0.82rem;
    font-weight: 600;
    text-decoration: none;
    transition: background 0.15s, border-color 0.15s, color 0.15s;
}
.faq-item__cta:hover {
    background: rgba(100, 210, 255, 0.18);
    border-color: rgba(100, 210, 255, 0.5);
    color: #fff;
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
