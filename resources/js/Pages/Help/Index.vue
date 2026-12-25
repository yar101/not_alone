<script setup>
import { ref, computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import PublicLayout from '@/Layouts/PublicLayout.vue';

defineOptions({
    layout: (h, page) => h(PublicLayout, { activePage: 'help' }, () => page),
});

const props = defineProps({
    categories: { type: Array, default: () => [] },
});

const search = ref('');
const activeCategoryId = ref(props.categories[0]?.id ?? null);
const openArticleId = ref(props.categories[0]?.questions?.[0]?.id ?? null);

const filteredCategories = computed(() => {
    const q = search.value.trim().toLowerCase();
    if (!q) return props.categories;

    return props.categories
        .map((cat) => ({
            ...cat,
            questions: (cat.questions || []).filter((art) => {
                const hay = `${art.q || ''} ${art.a || ''} ${cat.title || ''}`.toLowerCase();
                return hay.includes(q);
            }),
        }))
        .filter((cat) => cat.questions.length > 0);
});

const visibleQuestions = computed(() => {
    if (search.value.trim()) {
        return filteredCategories.value.flatMap((cat) =>
            cat.questions.map((art) => ({ ...art, categoryTitle: cat.title }))
        );
    }
    const cat = props.categories.find((c) => c.id === activeCategoryId.value) || props.categories[0];
    return (cat?.questions || []).map((art) => ({ ...art, categoryTitle: cat?.title }));
});

function selectCategory(id) {
    activeCategoryId.value = id;
    const cat = props.categories.find((c) => c.id === id);
    openArticleId.value = cat?.questions?.[0]?.id ?? null;
}
</script>

<template>
    <Head>
        <title>Справка — Not Alone</title>
        <meta name="description" content="Справочный центр Not Alone: оплата в рублях через СБП и карты «Мир», возвраты, споры, самозанятость (422-ФЗ) и безопасность." />
    </Head>

    <main class="help-page">
        <div class="help-wrap">
            <header class="help-hero">
                <h1 class="help-title">Справочный центр</h1>
                <p class="help-sub">Ответы на вопросы об оплате через СБП и карты «Мир», возвратах, заказах, контент-паках и выплатах самозанятым (422-ФЗ).</p>
                <input
                    id="help-search"
                    v-model="search"
                    name="q"
                    type="search"
                    aria-label="Поиск по справке"
                    placeholder="Поиск по вопросам и ответам..."
                    class="help-search"
                />
            </header>

            <div class="help-grid">
                <aside v-if="!search.trim()" class="help-sidebar" aria-label="Разделы справки">
                    <button
                        v-for="cat in categories"
                        :key="cat.id"
                        type="button"
                        class="help-cat-btn"
                        :class="{ 'is-active': (activeCategoryId || categories[0]?.id) === cat.id }"
                        @click="selectCategory(cat.id)"
                    >
                        <span>{{ cat.title }}</span>
                        <span class="help-cat-count">{{ cat.questions?.length ?? 0 }}</span>
                    </button>
                </aside>

                <section class="help-content" :class="{ 'is-full': !!search.trim() }">
                    <div v-if="!visibleQuestions.length" class="help-empty">
                        По вашему запросу ничего не найдено.
                        <Link href="/contacts" class="help-link">Написать в поддержку</Link>
                    </div>

                    <article
                        v-for="art in visibleQuestions"
                        :key="art.id"
                        class="help-item"
                    >
                        <button
                            type="button"
                            class="help-item__head"
                            @click="openArticleId = openArticleId === art.id ? null : art.id"
                        >
                            <div>
                                <span v-if="search.trim() && art.categoryTitle" class="help-item__cat">{{ art.categoryTitle }}</span>
                                <h2 class="help-item__q">{{ art.q }}</h2>
                            </div>
                            <span class="help-item__icon">{{ openArticleId === art.id ? '−' : '+' }}</span>
                        </button>
                        <div v-if="openArticleId === art.id" class="help-item__body" v-html="art.a" />
                    </article>
                </section>
            </div>

            <footer class="help-footer">
                <span>Не нашли ответ?</span>
                <Link href="/contacts" class="help-link">Контакты и обращение в поддержку →</Link>
            </footer>
        </div>
    </main>
</template>

<style scoped>
.help-page { flex: 1; width: 100%; padding: 5.5rem 1.25rem 3.5rem; }
.help-wrap { max-width: 1080px; margin: 0 auto; display: flex; flex-direction: column; gap: 2rem; }
.help-hero { text-align: center; display: flex; flex-direction: column; align-items: center; gap: 0.75rem; }
.help-title { margin: 0; font-size: clamp(1.8rem, 3vw, 2.4rem); font-weight: 700; color: #fff; }
.help-sub { margin: 0; max-width: 640px; color: rgba(255,255,255,0.68); font-size: 0.95rem; line-height: 1.5; }
.help-search {
    width: 100%; max-width: 520px; margin-top: 0.5rem; padding: 0.85rem 1.1rem;
    border-radius: 12px; border: 1px solid rgba(255,255,255,0.16);
    background: rgba(255,255,255,0.05); color: #fff; font-size: 0.95rem; outline: none;
}
.help-search:focus { border-color: #ffb2ef; }
.help-grid { display: grid; grid-template-columns: 260px 1fr; gap: 1.5rem; align-items: start; }
.help-sidebar { display: flex; flex-direction: column; gap: 0.4rem; }
.help-cat-btn {
    display: flex; justify-content: space-between; align-items: center; gap: 0.5rem;
    padding: 0.75rem 1rem; border-radius: 10px; border: 1px solid rgba(255,255,255,0.08);
    background: rgba(255,255,255,0.025); color: rgba(255,255,255,0.78); font-size: 0.88rem; cursor: pointer; text-align: left;
}
.help-cat-btn.is-active { border-color: rgba(255,178,239,0.5); background: rgba(255,178,239,0.12); color: #fff; }
.help-cat-count { font-size: 0.75rem; opacity: 0.6; }
.help-content { display: flex; flex-direction: column; gap: 0.75rem; }
.help-content.is-full { grid-column: 1 / -1; }
.help-item { border: 1px solid rgba(255,255,255,0.1); border-radius: 12px; background: rgba(255,255,255,0.03); overflow: hidden; }
.help-item__head {
    width: 100%; display: flex; justify-content: space-between; align-items: center; gap: 1rem;
    padding: 1rem 1.2rem; background: transparent; border: none; color: #fff; text-align: left; cursor: pointer;
}
.help-item__cat { display: block; font-size: 0.72rem; color: #ffb2ef; margin-bottom: 0.2rem; }
.help-item__q { margin: 0; font-size: 0.96rem; font-weight: 600; }
.help-item__icon { font-size: 1.2rem; color: #ffb2ef; flex-shrink: 0; }
.help-item__body { padding: 0 1.2rem 1.1rem; font-size: 0.9rem; line-height: 1.65; color: rgba(255,255,255,0.78); }
.help-empty { padding: 2rem; text-align: center; border-radius: 12px; border: 1px solid rgba(255,255,255,0.1); color: rgba(255,255,255,0.65); }
.help-footer { display: flex; justify-content: center; gap: 0.5rem; font-size: 0.9rem; color: rgba(255,255,255,0.65); padding-top: 1rem; border-top: 1px solid rgba(255,255,255,0.08); }
.help-link { color: #ffb2ef; text-decoration: underline; }
@media (max-width: 760px) { .help-grid { grid-template-columns: 1fr; } }
</style>
