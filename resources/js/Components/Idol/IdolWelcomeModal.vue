<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue';
import { usePage, router } from '@inertiajs/vue3';
import axios from 'axios';
import SiteModal from '@/Components/Site/SiteModal.vue';

const page = usePage();
const shouldShow = computed(() => Boolean(page.props.show_idol_welcome));
const dismissed = ref(false);
const isSubmitting = ref(false);
const confirmingLater = ref(false);

const visible = computed(() => shouldShow.value && !dismissed.value);

async function acknowledge(goToGuide = false) {
    if (isSubmitting.value) return;
    isSubmitting.value = true;
    dismissed.value = true;

    try {
        await axios.post(route('idol.guide.welcome-seen'));
    } catch (e) {
        console.error('Failed to mark idol welcome as seen', e);
    } finally {
        isSubmitting.value = false;
    }

    if (goToGuide) {
        const currentUrl = page.url || '';
        const isAlreadyOnGuide = currentUrl === '/guide' || currentUrl.startsWith('/guide?') || currentUrl.startsWith('/guide#');
        if (!isAlreadyOnGuide) {
            router.visit(route('guide', { tab: 'idol' }));
        } else {
            router.visit(route('guide', { tab: 'idol' }), { replace: true });
        }
    } else {
        router.reload({ only: ['show_idol_welcome'] });
    }
}

function requestLater() {
    if (isSubmitting.value) return;
    confirmingLater.value = true;
}

function setScrollLock(locked) {
    if (typeof document === 'undefined') return;
    document.documentElement.classList.toggle('chat-scroll-locked', locked);
}

watch(visible, (val) => {
    setScrollLock(val);
});

onMounted(() => {
    if (visible.value) {
        setScrollLock(true);
    }
});

onUnmounted(() => {
    setScrollLock(false);
});
</script>

<template>
    <SiteModal
        :show="visible"
        compact
        max-width="500px"
        variant="pink"
        no-padding
        no-history
        @close="acknowledge(false)"
    >
        <div
            class="iwm-wrap"
            role="dialog"
            aria-modal="true"
            aria-labelledby="iwm-title"
        >
            <button
                type="button"
                class="iwm-close"
                aria-label="Закрыть"
                @click="acknowledge(false)"
            >
                <i class="fa-solid fa-xmark"></i>
            </button>

            <div class="iwm-content">
                <template v-if="!confirmingLater">
                    <div class="iwm-head">
                        <div class="iwm-icon-ring">
                            <i class="fa-solid fa-crown"></i>
                        </div>
                        <div class="iwm-head-text">
                            <h2 id="iwm-title" class="iwm-title">Поздравляем!</h2>
                            <div class="iwm-status-line">
                                <span>Вы теперь <span class="iwm-role-accent">айдол</span></span>
                            </div>
                        </div>
                    </div>

                    <ul class="iwm-theses">
                        <li class="iwm-thesis">
                            <i class="fa-solid fa-circle-check"></i>
                            <span><strong>Всё готово к работе</strong> — можно добавлять услуги, контент-паки и&nbsp;принимать заказы.</span>
                        </li>
                        <li class="iwm-thesis">
                            <i class="fa-solid fa-bolt"></i>
                            <span><strong>Открыт раздел FAQ для&nbsp;айдолов</strong> — ответы по&nbsp;услугам, пакам, заказам и&nbsp;выплатам всегда под&nbsp;рукой.</span>
                        </li>
                    </ul>

                    <div class="iwm-actions">
                        <button
                            type="button"
                            class="iwm-btn iwm-btn--primary"
                            :disabled="isSubmitting"
                            @click="acknowledge(true)"
                        >
                            <i class="fa-solid fa-book-open"></i>
                            Открыть FAQ для айдолов
                        </button>
                        <button
                            type="button"
                            class="iwm-btn iwm-btn--ghost"
                            :disabled="isSubmitting"
                            @click="requestLater"
                        >
                            Посмотрю потом
                        </button>
                    </div>
                </template>

                <template v-else>
                    <div class="iwm-head">
                        <div class="iwm-icon-ring iwm-icon-ring--info">
                            <i class="fa-solid fa-book-open"></i>
                        </div>
                        <div class="iwm-head-text">
                            <h2 id="iwm-title" class="iwm-title">
                                Точно закрыть окно?
                            </h2>
                            <span class="iwm-status-sub">Вы всегда сможете вернуться к&nbsp;FAQ</span>
                        </div>
                    </div>

                    <ul class="iwm-theses">
                        <li class="iwm-thesis">
                            <i class="fa-solid fa-eye-slash"></i>
                            <span>Это поздравление <strong>больше не&nbsp;появится</strong>.</span>
                        </li>
                        <li class="iwm-thesis">
                            <i class="fa-solid fa-compass"></i>
                            <span>Раздел для&nbsp;айдолов всегда доступен в&nbsp;меню профиля справа&nbsp;— кнопка <strong>«FAQ»</strong>.</span>
                        </li>
                    </ul>

                    <div class="iwm-actions">
                        <button
                            type="button"
                            class="iwm-btn iwm-btn--primary"
                            :disabled="isSubmitting"
                            @click="acknowledge(true)"
                        >
                            <i class="fa-solid fa-book-open"></i>
                            Всё-таки открыть FAQ
                        </button>
                        <button
                            type="button"
                            class="iwm-btn iwm-btn--ghost"
                            :disabled="isSubmitting"
                            @click="acknowledge(false)"
                        >
                            Да, посмотрю потом
                        </button>
                    </div>
                </template>
            </div>
        </div>
    </SiteModal>
</template>

<style scoped>
.iwm-wrap {
    position: relative;
    padding: 1.75rem 1.75rem 1.6rem;
    color: #f4f4f5;
    overflow: hidden;
}

.iwm-content {
    position: relative;
    z-index: 2;
}

.iwm-close {
    position: absolute;
    top: 0.95rem;
    right: 0.95rem;
    width: 32px;
    height: 32px;
    border-radius: 999px;
    border: 1px solid rgba(255, 255, 255, 0.12);
    background: rgba(255, 255, 255, 0.04);
    color: rgba(255, 255, 255, 0.65);
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    z-index: 3;
    transition: background 0.15s, color 0.15s, border-color 0.15s;
}

.iwm-close:hover {
    background: rgba(255, 255, 255, 0.1);
    border-color: rgba(255, 255, 255, 0.24);
    color: #fff;
}

.iwm-head {
    display: flex;
    align-items: center;
    gap: 0.95rem;
    padding-right: 2.4rem;
}

.iwm-head-text {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 0.3rem;
    min-width: 0;
}

.iwm-icon-ring {
    width: 54px;
    height: 54px;
    flex-shrink: 0;
    border-radius: 14px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.4rem;
    color: #ffd6f6;
    background: rgba(255, 178, 239, 0.1);
    border: 1px solid rgba(255, 178, 239, 0.28);
}

.iwm-icon-ring--info {
    color: #bae6fd;
    background: rgba(100, 210, 255, 0.1);
    border-color: rgba(100, 210, 255, 0.28);
}

.iwm-title {
    margin: 0;
    font-size: clamp(1.3rem, 2.8vw, 1.48rem);
    font-weight: 700;
    line-height: 1.15;
    letter-spacing: -0.02em;
    color: #fff;
}

.iwm-status-line {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    font-size: 0.94rem;
    font-weight: 500;
    color: rgba(255, 255, 255, 0.78);
    line-height: 1;
}

.iwm-role-accent {
    color: var(--color-base-1, #ffb2ef);
    font-weight: 600;
}

.iwm-status-sub {
    font-size: 0.88rem;
    color: rgba(255, 255, 255, 0.62);
    line-height: 1.3;
}

.iwm-theses {
    list-style: none;
    margin: 1.2rem 0 0;
    padding: 0.9rem 1rem;
    border-radius: 12px;
    background: rgba(255, 255, 255, 0.032);
    border: 1px solid rgba(255, 255, 255, 0.07);
    display: flex;
    flex-direction: column;
    gap: 0.7rem;
}

.iwm-thesis {
    display: flex;
    align-items: flex-start;
    gap: 0.65rem;
    font-size: 0.9rem;
    line-height: 1.48;
    color: rgba(255, 255, 255, 0.78);
}

.iwm-thesis i {
    margin-top: 0.22rem;
    font-size: 0.85rem;
    color: #f3b0e6;
    width: 15px;
    text-align: center;
    flex-shrink: 0;
}

.iwm-thesis strong {
    font-weight: 600;
    color: #fff;
}

.iwm-actions {
    margin-top: 1.25rem;
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
}

.iwm-btn {
    width: 100%;
    height: 44px;
    border-radius: 11px;
    font-size: 0.92rem;
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    cursor: pointer;
    transition: transform 0.12s ease, opacity 0.15s ease, background 0.15s ease, border-color 0.15s ease;
}

.iwm-btn:active {
    transform: scale(0.985);
}

.iwm-btn:disabled {
    opacity: 0.6;
    cursor: not-allowed;
}

.iwm-btn--primary {
    border: 1px solid rgba(255, 178, 239, 0.36);
    background: linear-gradient(135deg, rgba(255, 178, 239, 0.22) 0%, rgba(255, 178, 239, 0.1) 100%);
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
    color: #ffd6f6;
    box-shadow:
        0 4px 14px rgba(0, 0, 0, 0.22),
        inset 0 1px 0 rgba(255, 255, 255, 0.14);
}

.iwm-btn--primary:hover:not(:disabled) {
    background: linear-gradient(135deg, rgba(255, 178, 239, 0.3) 0%, rgba(255, 178, 239, 0.15) 100%);
    border-color: rgba(255, 178, 239, 0.52);
    color: #fff;
}

.iwm-btn--ghost {
    border: 1px solid rgba(255, 255, 255, 0.14);
    background: rgba(255, 255, 255, 0.035);
    color: rgba(255, 255, 255, 0.82);
}

.iwm-btn--ghost:hover:not(:disabled) {
    background: rgba(255, 255, 255, 0.08);
    border-color: rgba(255, 255, 255, 0.24);
    color: #fff;
}

@media (max-width: 480px) {
    .iwm-wrap {
        padding: 1.75rem 1.2rem 1.25rem;
    }
}

</style>
