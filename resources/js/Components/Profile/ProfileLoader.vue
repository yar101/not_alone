<script setup>
defineProps({
    compact: {
        type: Boolean,
        default: false,
    },
    minHeight: {
        type: String,
        default: null,
    },
    label: {
        type: String,
        default: 'Загрузка',
    },
});
</script>

<template>
    <div
        class="profile-loader"
        :class="{ 'profile-loader--compact': compact }"
        :style="minHeight ? { minHeight } : undefined"
        role="status"
        :aria-label="label"
    >
        <span class="profile-loader__spinner" aria-hidden="true" />
    </div>
</template>

<style scoped>
.profile-loader {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 100%;
    min-height: 120px;
    padding: 1.5rem 0.75rem;
}

.profile-loader--compact {
    min-height: 52px;
    padding: 0.75rem 0.5rem;
}

.profile-loader__spinner {
    width: 28px;
    height: 28px;
    border-radius: 50%;
    border: 2.5px solid rgba(255, 255, 255, 0.12);
    border-top-color: var(--color-base-1, #ffb2ef);
    animation: profile-loader-spin 0.7s linear infinite;
}

.profile-loader--compact .profile-loader__spinner {
    width: 20px;
    height: 20px;
    border-width: 2px;
}

@keyframes profile-loader-spin {
    to {
        transform: rotate(360deg);
    }
}
</style>
