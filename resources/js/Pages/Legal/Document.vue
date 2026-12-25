<script setup>
import { Head, Link } from "@inertiajs/vue3";
import PublicLayout from "@/Layouts/PublicLayout.vue";

defineOptions({
    layout: (h, page) => h(PublicLayout, { activePage: "legal" }, () => page),
});

defineProps({
    document: {
        type: Object,
        required: true,
    },
    allDocuments: {
        type: Array,
        default: () => [],
    },
});
</script>

<template>
    <Head>
        <title>{{ document.title }}</title>
        <meta name="description" :content="`${document.title} — официальный документ платформы Not Alone (18+).`" />
    </Head>

    <main class="legal-page">
        <div class="legal-container">
            <aside class="legal-nav" aria-label="Юридические документы">
                <p class="legal-nav__title">Документы</p>
                <nav class="legal-nav__list">
                    <Link
                        v-for="item in allDocuments"
                        :key="item.type"
                        :href="item.href"
                        class="legal-nav__link"
                        :class="{ 'legal-nav__link--active': item.type === document.type }"
                    >
                        {{ item.label }}
                    </Link>
                </nav>
            </aside>

            <article class="legal-card">
                <div v-if="document.isArchived" class="legal-archive-banner">
                    Вы просматриваете архивную редакцию <strong>{{ document.version }}</strong>
                    <span v-if="document.effectiveFrom || document.effectiveTo">
                        ({{ document.effectiveFrom || '…' }} — {{ document.effectiveTo || '…' }})
                    </span>.
                    <Link :href="`?`" class="legal-archive-link">Открыть действующую редакцию ({{ document.currentVersion }})</Link>
                </div>

                <div class="legal-meta">
                    <span class="legal-meta__badge">18+</span>
                    <span class="legal-meta__text">
                        Редакция {{ document.version }} ({{ document.isArchived ? 'архив' : 'текущая' }})
                        <template v-if="document.effectiveFrom"> · с {{ document.effectiveFrom }}</template>
                    </span>
                    <span class="legal-meta__hash" :title="document.sha256">
                        SHA-256: {{ document.sha256.slice(0, 12) }}…
                    </span>
                </div>

                <nav v-if="document.toc && document.toc.length > 1" class="legal-toc" aria-label="Содержание документа">
                    <p class="legal-toc__title">Содержание</p>
                    <ol class="legal-toc__list">
                        <li v-for="item in document.toc" :key="item.id">
                            <a :href="`#${item.id}`" class="legal-toc__link">{{ item.label }}</a>
                        </li>
                    </ol>
                </nav>

                <div class="legal-prose" v-html="document.html" />

                <footer class="legal-archive">
                    <p class="legal-archive__title">Архив редакций</p>
                    <p class="legal-archive__text">
                        Действующая редакция: <strong>{{ document.currentVersion || document.version }}</strong>
                        <template v-if="document.effectiveFrom && !document.isArchived"> (действует с {{ document.effectiveFrom }})</template>.
                    </p>
                    <ul v-if="document.archive && document.archive.length" class="legal-archive__list">
                        <li v-for="entry in document.archive" :key="entry.version" class="legal-archive__item">
                            <Link :href="`?version=${encodeURIComponent(entry.version)}`" class="legal-archive-link">
                                Редакция {{ entry.version }}
                            </Link>
                            <span>({{ entry.effective_from }} — {{ entry.effective_to || '…' }})</span>
                            <code v-if="entry.sha256" class="legal-archive__sha">{{ entry.sha256.slice(0, 12) }}…</code>
                            <span v-if="entry.summary">— {{ entry.summary }}</span>
                        </li>
                    </ul>
                    <p v-else class="legal-archive__text legal-archive__text--muted">
                        Предыдущих редакций нет — все будущие изменения будут сохраняться здесь с периодом действия и SHA-256.
                    </p>
                </footer>
            </article>
        </div>
    </main>
</template>

<style scoped>
.legal-page {
    flex: 1;
    width: 100%;
    padding: 2rem 1.25rem 3.5rem;
}

.legal-container {
    max-width: 1120px;
    margin: 0 auto;
    display: grid;
    grid-template-columns: 240px minmax(0, 1fr);
    gap: 1.5rem;
    align-items: start;
}

.legal-nav {
    position: sticky;
    top: calc(var(--header-sticky-offset, 116px) + var(--impersonate-banner-height, 0px));
    padding: 1rem;
    border-radius: 14px;
    background: rgba(10, 7, 20, 0.72);
    border: 1px solid rgba(255, 255, 255, 0.08);
    backdrop-filter: blur(20px);
}

.legal-nav__title {
    font-size: 0.72rem;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    color: rgba(255, 255, 255, 0.45);
    margin: 0 0 0.75rem;
}

.legal-nav__list {
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
}

.legal-nav__link {
    padding: 0.5rem 0.7rem;
    border-radius: 8px;
    font-size: 0.86rem;
    color: rgba(255, 255, 255, 0.72);
    text-decoration: none;
    transition: background-color 0.15s ease, color 0.15s ease;
}

.legal-nav__link:hover {
    background: rgba(255, 255, 255, 0.06);
    color: #fff;
}

.legal-nav__link--active {
    background: rgba(255, 178, 239, 0.14);
    color: #ffb2ef;
    font-weight: 500;
}

.legal-card {
    padding: 2rem;
    border-radius: 16px;
    background: rgba(10, 7, 20, 0.78);
    border: 1px solid rgba(255, 255, 255, 0.08);
    backdrop-filter: blur(24px);
    box-shadow: 0 12px 36px rgba(0, 0, 0, 0.35);
}

.legal-meta {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.75rem;
    margin-bottom: 1.5rem;
    padding-bottom: 1rem;
    border-bottom: 1px solid rgba(255, 255, 255, 0.08);
    font-size: 0.8rem;
    color: rgba(255, 255, 255, 0.55);
}

.legal-meta__badge {
    display: inline-flex;
    align-items: center;
    padding: 0.15rem 0.5rem;
    border-radius: 6px;
    background: rgba(255, 92, 168, 0.18);
    border: 1px solid rgba(255, 92, 168, 0.4);
    color: #ffb2ef;
    font-weight: 700;
}

.legal-meta__hash {
    font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
    color: rgba(255, 255, 255, 0.45);
}

.legal-prose :deep(h1) {
    font-size: 1.75rem;
    font-weight: 700;
    color: #fff;
    margin: 0 0 1rem;
}

.legal-prose :deep(h2) {
    font-size: 1.2rem;
    font-weight: 600;
    color: #ffb2ef;
    margin: 1.75rem 0 0.75rem;
}

.legal-prose :deep(h3) {
    font-size: 1rem;
    font-weight: 600;
    color: rgba(255, 255, 255, 0.95);
    margin: 1.25rem 0 0.5rem;
}

.legal-prose :deep(p),
.legal-prose :deep(li) {
    font-size: 0.94rem;
    line-height: 1.65;
    color: rgba(255, 255, 255, 0.82);
}

.legal-prose :deep(ul),
.legal-prose :deep(ol) {
    padding-left: 1.4rem;
    margin: 0.5rem 0 1rem;
}

.legal-prose :deep(blockquote) {
    margin: 1rem 0;
    padding: 0.85rem 1rem;
    border-left: 3px solid rgba(255, 178, 239, 0.55);
    background: rgba(255, 178, 239, 0.06);
    border-radius: 0 8px 8px 0;
}

.legal-prose :deep(code) {
    font-size: 0.85em;
    padding: 0.12rem 0.35rem;
    border-radius: 4px;
    background: rgba(255, 255, 255, 0.08);
    color: #ffe3f8;
}

.legal-prose :deep(a) {
    color: #ffb2ef;
    text-decoration: underline;
    text-underline-offset: 2px;
}

.legal-prose :deep(table) {
    width: 100%;
    border-collapse: collapse;
    margin: 1rem 0;
    font-size: 0.86rem;
    display: block;
    overflow-x: auto;
}

.legal-prose :deep(th),
.legal-prose :deep(td) {
    padding: 0.6rem 0.75rem;
    border: 1px solid rgba(255, 255, 255, 0.12);
    text-align: left;
    vertical-align: top;
}

.legal-prose :deep(th) {
    background: rgba(255, 255, 255, 0.06);
    color: #fff;
    font-weight: 600;
}

.legal-prose :deep(hr) {
    border: none;
    border-top: 1px solid rgba(255, 255, 255, 0.08);
    margin: 1.5rem 0;
}

.legal-toc {
    margin: 0 0 1.5rem;
    padding: 0.9rem 1.1rem;
    border-radius: 10px;
    background: rgba(255, 255, 255, 0.03);
    border: 1px solid rgba(255, 255, 255, 0.08);
}

.legal-toc__title {
    margin: 0 0 0.5rem;
    font-size: 0.74rem;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    color: rgba(255, 255, 255, 0.5);
}

.legal-toc__list {
    margin: 0;
    padding-left: 1.25rem;
    display: grid;
    gap: 0.25rem;
}

.legal-toc__link {
    font-size: 0.85rem;
    color: rgba(255, 178, 239, 0.9);
    text-decoration: none;
}

.legal-toc__link:hover {
    text-decoration: underline;
}

.legal-archive {
    margin-top: 2rem;
    padding-top: 1rem;
    border-top: 1px solid rgba(255, 255, 255, 0.08);
    font-size: 0.82rem;
    color: rgba(255, 255, 255, 0.55);
}

.legal-archive__title {
    margin: 0 0 0.35rem;
    font-size: 0.74rem;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    color: rgba(255, 255, 255, 0.45);
}

.legal-archive__text {
    margin: 0;
    line-height: 1.5;
    color: rgba(255, 255, 255, 0.82);
}

.legal-archive__text--muted {
    margin-top: 0.35rem;
    color: rgba(255, 255, 255, 0.68);
}

.legal-archive-banner {
    margin-bottom: 1rem;
    padding: 0.75rem 1rem;
    border-radius: 8px;
    border: 1px solid rgba(245, 158, 11, 0.35);
    background: rgba(245, 158, 11, 0.1);
    color: #fde68a;
    font-size: 0.85rem;
}

.legal-archive-link {
    color: #ffb2ef;
    text-decoration: underline;
}

.legal-archive__list {
    margin: 0.6rem 0 0;
    padding-left: 1.15rem;
    font-size: 0.84rem;
    display: flex;
    flex-direction: column;
    gap: 0.3rem;
    color: rgba(255, 255, 255, 0.78);
}

.legal-archive__sha {
    font-size: 0.75rem;
    opacity: 0.7;
    margin-left: 0.25rem;
}

@media (max-width: 860px) {
    .legal-container {
        grid-template-columns: 1fr;
    }

    .legal-nav {
        position: static;
    }

    .legal-nav__list {
        flex-direction: row;
        flex-wrap: wrap;
    }

    .legal-card {
        padding: 1.25rem;
    }
}
</style>
