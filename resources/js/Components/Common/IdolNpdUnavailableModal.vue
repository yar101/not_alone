<script setup>
import { ref, onMounted, onUnmounted } from 'vue';

const visible = ref(false);
const message = ref('Айдол временно лишён статуса самозанятого (НПД). Приём платежей приостановлен.');

function handleEvent(e) {
    message.value = e?.detail?.message || e?.detail?.error || 'Айдол временно лишён статуса самозанятого (НПД). Приём платежей приостановлен.';
    visible.value = true;
}

onMounted(() => {
    window.addEventListener('notalone:idol-npd-unavailable', handleEvent);
});

onUnmounted(() => {
    window.removeEventListener('notalone:idol-npd-unavailable', handleEvent);
});
</script>

<template>
    <Teleport to="body">
        <Transition name="npd-fade">
            <div v-if="visible" class="npd-modal-backdrop" @click.self="visible = false">
                <div class="npd-modal-card" role="dialog" aria-modal="true" aria-labelledby="npd-modal-title">
                    <div class="npd-modal-icon" aria-hidden="true">
                        <i class="fa-solid fa-triangle-exclamation"></i>
                    </div>
                    <h3 id="npd-modal-title" class="npd-modal-title">Оплата временно недоступна</h3>
                    <p class="npd-modal-text">{{ message }}</p>
                    <button type="button" class="npd-modal-btn" @click="visible = false">
                        Понятно
                    </button>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>

<style scoped>
.npd-modal-backdrop {
    position: fixed;
    inset: 0;
    z-index: 9999;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 1rem;
    background: rgba(5, 4, 10, 0.72);
    backdrop-filter: blur(6px);
}

.npd-modal-card {
    width: 100%;
    max-width: 380px;
    padding: 1.5rem;
    border-radius: 1rem;
    background: #141221;
    border: 1px solid rgba(244, 63, 94, 0.35);
    box-shadow: 0 24px 48px rgba(0, 0, 0, 0.55);
    text-align: center;
    color: #f4f4f5;
}

.npd-modal-icon {
    width: 48px;
    height: 48px;
    margin: 0 auto 0.9rem;
    border-radius: 9999px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: rgba(244, 63, 94, 0.14);
    color: #fb7185;
    font-size: 1.25rem;
}

.npd-modal-title {
    font-size: 1.05rem;
    font-weight: 700;
    margin-bottom: 0.5rem;
    color: #ffffff;
}

.npd-modal-text {
    font-size: 0.875rem;
    line-height: 1.5;
    color: #a1a1aa;
    margin-bottom: 1.25rem;
}

.npd-modal-btn {
    width: 100%;
    height: 2.5rem;
    border-radius: 0.625rem;
    background: #ec4899;
    color: #ffffff;
    font-size: 0.875rem;
    font-weight: 600;
    cursor: pointer;
    transition: background 0.15s ease;
}

.npd-modal-btn:hover {
    background: #db2777;
}

.npd-fade-enter-active,
.npd-fade-leave-active {
    transition: opacity 0.18s ease;
}

.npd-fade-enter-from,
.npd-fade-leave-to {
    opacity: 0;
}
</style>
