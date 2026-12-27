<script setup>
import { ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { useTranslations } from '@/composables/useTranslations';
import { Camera } from '@element-plus/icons-vue';
import SiteModal from '@/Components/Site/SiteModal.vue';
import ImageDropzone from '@/Components/ImageDropzone.vue';
import { Cropper, CircleStencil } from 'vue-advanced-cropper';
import 'vue-advanced-cropper/dist/style.css';

const props = defineProps({
    user:        { type: Object, required: true },
    size:        { type: Number, default: 88 },
    editable:    { type: Boolean, default: false },
    openOnClick: { type: Boolean, default: true },
    headless:    { type: Boolean, default: false },
    inline:      { type: Boolean, default: false },
});

const emit = defineEmits(['cancel', 'uploaded']);

const { __ } = useTranslations();

const initials = props.user?.name?.charAt(0).toUpperCase() ?? '?';
const avatarLoaded = ref(false);
watch(() => props.user?.avatar_url, () => { avatarLoaded.value = false; });

// ── Upload modal ───────────────────────────────────────────
const avatarModal    = ref(false);
const avatarModalRef = ref(null);

// ── Crop modal ─────────────────────────────────────────────
const cropModal      = ref(false);
const cropSrc        = ref('');
const cropperRef     = ref(null);
const cropError      = ref('');
const cropUploading  = ref(false);
const cropWrapHeight = ref(380);

function openUpload() {
    avatarModal.value = true;
}

function onWrapClick() {
    if (props.editable && props.openOnClick) {
        openUpload();
    }
}

defineExpose({ openUpload });

// ── Inline crop state ──────────────────────────────────────
const inlineCropping = ref(false);

function processAvatarFile(file) {
    cropError.value = '';
    const url = URL.createObjectURL(file);
    cropSrc.value = url;
    const img = new Image();
    img.onload = () => {
        const ratio = img.naturalHeight / img.naturalWidth;
        cropWrapHeight.value = Math.min(340, Math.max(200, Math.round(380 * ratio)));
    };
    img.src = url;

    if (props.inline) {
        inlineCropping.value = true;
        return;
    }

    if (avatarModalRef.value) {
        avatarModalRef.value.skipHistoryBack();
    }
    avatarModal.value = false;
    cropModal.value = true;
}

function cancelCrop() {
    cropModal.value = false;
    inlineCropping.value = false;
    cropSrc.value = '';
    cropError.value = '';
    cropWrapHeight.value = 380;
}

function cancelInline() {
    cancelCrop();
    emit('cancel');
}

function defaultCropSize({ imageSize }) {
    const side = Math.round(Math.min(imageSize.width, imageSize.height) * 0.9);
    return {
        width: side,
        height: side,
    };
}

function defaultCropPosition({ imageSize, coordinates }) {
    const left = Math.max(0, Math.round((imageSize.width - coordinates.width) / 2));
    // For tall portraits, start higher so the face is framed by default instead of the torso
    const isPortrait = imageSize.height > imageSize.width * 1.15;
    const maxTop = Math.max(0, imageSize.height - coordinates.height);
    const top = isPortrait
        ? Math.min(maxTop, Math.round(maxTop * 0.1))
        : Math.round(maxTop / 2);

    return { left, top };
}

function applyCrop() {
    if (cropError.value || !cropperRef.value) return;
    const { canvas } = cropperRef.value.getResult();
    if (!canvas) return;
    cropUploading.value = true;
    canvas.toBlob(blob => {
        const fd = new FormData();
        fd.append('avatar', blob, 'avatar.jpg');
        router.post(route('profile.update.avatar'), fd, {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => {
                emit('uploaded');
            },
            onFinish: () => {
                cropUploading.value = false;
                cancelCrop();
            },
        });
    }, 'image/jpeg', 0.92);
}
</script>

<template>
    <!-- Inline mode (renders dropzone + cropper right below buttons in a form) -->
    <div v-if="inline" class="au-inline">
        <div v-if="!inlineCropping" class="au-upload-form">
            <ImageDropzone :max-size-mb="10" @change="processAvatarFile" />
            <div class="au-inline-actions">
                <button class="au-cancel-btn" type="button" @click="cancelInline">
                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                    <span>{{ __('common.cancel') }}</span>
                </button>
            </div>
        </div>
        <div v-else class="au-crop-form">
            <div v-if="cropError" class="au-crop-error">{{ cropError }}</div>
            <template v-else>
                <div class="au-crop-wrap" :style="{ height: cropWrapHeight + 'px' }">
                    <Cropper
                        ref="cropperRef"
                        :src="cropSrc"
                        :stencil-component="CircleStencil"
                        :stencil-props="{ movable: true, resizable: true, aspectRatio: 1 }"
                        :default-size="defaultCropSize"
                        :default-position="defaultCropPosition"
                        image-restriction="stencil"
                        background-class="cropper-bg"
                        class="au-cropper"
                    />
                </div>
                <div class="au-rotate-row">
                    <button class="au-rotate-btn" type="button" @click="cropperRef.rotate(-90)" title="Повернуть влево">
                        <i class="fa-solid fa-rotate-left" aria-hidden="true"></i>
                    </button>
                    <button class="au-rotate-btn" type="button" @click="cropperRef.rotate(90)" title="Повернуть вправо">
                        <i class="fa-solid fa-rotate-right" aria-hidden="true"></i>
                    </button>
                </div>
            </template>
            <div class="au-inline-actions">
                <button class="au-cancel-btn" type="button" :disabled="cropUploading" @click="cancelInline">
                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                    <span>{{ __('common.cancel') }}</span>
                </button>
                <button class="au-save-btn" type="button" :disabled="!!cropError || cropUploading" @click="applyCrop">
                    <i class="fa-solid fa-paper-plane" aria-hidden="true"></i>
                    <span>{{ cropUploading ? __('upload.avatar.saving') : __('common.save') }}</span>
                </button>
            </div>
        </div>
    </div>

    <div
        v-else-if="!headless"
        class="au-wrap"
        :style="{ width: size + 'px', height: size + 'px' }"
        :class="{ 'au-wrap--editable': editable && openOnClick, 'is-male': user?.gender === 'male' }"
        @click="onWrapClick"
    >
        <template v-if="user.avatar_url">
            <div v-if="!avatarLoaded" class="au-shimmer" />
            <img
                :src="user.avatar_url"
                class="au-img"
                :class="{ 'au-img--loaded': avatarLoaded }"
                alt=""
                @load="avatarLoaded = true"
            />
        </template>
        <span v-else class="au-initials" :style="{ fontSize: size * 0.28 + 'px' }">{{ initials }}</span>

        <div v-if="editable && openOnClick" class="au-overlay">
            <el-icon class="au-overlay-icon"><Camera /></el-icon>
        </div>

        <img
            v-if="user?.active_frame?.image_url"
            :src="user.active_frame.image_url"
            class="au-frame"
            alt="Рамка"
            @dragstart.prevent
            @contextmenu.prevent
        />
    </div>

    <!-- Upload modal -->
    <SiteModal v-if="!inline" ref="avatarModalRef" :show="avatarModal" variant="pink" :compact="true" @close="avatarModal = false">
        <div class="au-upload-form">
            <h3 class="au-title">{{ __('upload.avatar.title') }}</h3>
            <ImageDropzone :max-size-mb="10" @change="processAvatarFile" />
        </div>
    </SiteModal>

    <!-- Crop modal -->
    <SiteModal v-if="!inline" :show="cropModal" variant="pink" :compact="true" @close="cancelCrop">
        <div class="au-crop-form">
            <h3 class="au-title">{{ __('upload.avatar.crop') }}</h3>
            <div v-if="cropError" class="au-crop-error">{{ cropError }}</div>
            <template v-else>
                <div class="au-crop-wrap" :style="{ height: cropWrapHeight + 'px' }">
                    <Cropper
                        ref="cropperRef"
                        :src="cropSrc"
                        :stencil-component="CircleStencil"
                        :stencil-props="{ movable: true, resizable: true, aspectRatio: 1 }"
                        :default-size="defaultCropSize"
                        :default-position="defaultCropPosition"
                        image-restriction="stencil"
                        background-class="cropper-bg"
                        class="au-cropper"
                    />
                </div>
                <div class="au-rotate-row">
                    <button class="au-rotate-btn" type="button" @click="cropperRef.rotate(-90)" title="Повернуть влево">↺</button>
                    <button class="au-rotate-btn" type="button" @click="cropperRef.rotate(90)" title="Повернуть вправо">↻</button>
                </div>
            </template>
            <div class="au-crop-actions">
                <button class="au-save-btn" type="button" :disabled="!!cropError || cropUploading" @click="applyCrop">
                    {{ cropUploading ? __('upload.avatar.saving') : __('common.save') }}
                </button>
            </div>
        </div>
    </SiteModal>
</template>

<style scoped>
.au-wrap {
    position: relative;
    border-radius: 50%;
    flex-shrink: 0;
    background: color-mix(in srgb, var(--color-base-1), transparent 85%);
    border: 2px solid color-mix(in srgb, var(--color-base-1), transparent 55%);
    display: flex;
    align-items: center;
    justify-content: center;
}

.au-wrap.is-male {
    --color-base-1: var(--color-base-2);
}

.au-wrap--editable {
    cursor: pointer;
}

.au-img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    border-radius: 50%;
    opacity: 0;
    transition: opacity 0.35s;
    z-index: 1;
}
.au-img--loaded { opacity: 1; }

.au-frame {
    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%) scale(1.15);
    width: 100%;
    height: 100%;
    object-fit: contain;
    z-index: 5;
    pointer-events: none;
}
.au-shimmer {
    position: absolute;
    inset: 0;
    border-radius: 50%;
    background: linear-gradient(90deg,
        rgba(255,255,255,0.04) 25%,
        rgba(255,255,255,0.1)  50%,
        rgba(255,255,255,0.04) 75%);
    background-size: 200% 100%;
    animation: au-shimmer 1.5s ease-in-out infinite;
}
@keyframes au-shimmer {
    0%   { background-position: 200% 0; }
    100% { background-position: -200% 0; }
}

.au-initials {
    font-weight: 600;
    color: color-mix(in srgb, var(--color-base-1), white 30%);
    line-height: 1;
    user-select: none;
}

/* Hover overlay */
.au-overlay {
    position: absolute;
    inset: 0;
    background: rgba(0, 0, 0, 0.55);
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 50%;
    opacity: 0;
    transition: opacity 0.2s ease;
    z-index: 6;
}

.au-wrap--editable:hover .au-overlay {
    opacity: 1;
}

.au-overlay-icon {
    font-size: 1.4rem;
    color: #fff;
}

/* Modals */
.au-upload-form,
.au-crop-form {
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

.au-title {
    font-size: 1rem;
    font-weight: 600;
    color: rgba(255, 255, 255, 0.85);
    margin: 0;
}

.au-crop-error {
    color: #f87171;
    font-size: 0.85rem;
}

.au-crop-wrap {
    width: 100%;
    position: relative;
    border-radius: var(--profile-border-radius, 8px);
    overflow: hidden;
    background: rgba(8, 6, 14, 0.85);
    border: 1px solid rgba(255, 255, 255, 0.08);
}

.au-cropper {
    width: 100%;
    height: 100%;
}

.au-crop-wrap :deep(.cropper-bg),
.au-crop-wrap :deep(.vue-advanced-cropper__background),
.au-crop-wrap :deep(.vue-advanced-cropper__image-wrapper) {
    background: rgba(8, 6, 14, 0.9);
}

.au-crop-wrap :deep(.vue-circle-stencil__preview) {
    border: 1.5px solid color-mix(in srgb, var(--color-base-1), transparent 20%);
}

.au-crop-wrap :deep(.vue-simple-handler) {
    width: 10px;
    height: 10px;
    border-radius: 3px;
    background: var(--color-base-1);
    border: 1px solid rgba(10, 7, 20, 0.85);
}

.au-rotate-row {
    display: flex;
    gap: 0.5rem;
    justify-content: center;
}

.au-rotate-btn {
    background: rgba(255, 255, 255, 0.06);
    border: 1px solid rgba(255, 255, 255, 0.12);
    color: rgba(255, 255, 255, 0.75);
    border-radius: 6px;
    padding: 0.3rem 0.9rem;
    font-size: 1.1rem;
    cursor: pointer;
    transition: background 0.15s;
}
.au-rotate-btn:hover { background: rgba(255, 255, 255, 0.12); }

.au-crop-actions {
    display: flex;
    justify-content: flex-end;
}

.au-save-btn {
    padding: 0.6rem 1.5rem;
    border-radius: 3px;
    font-size: 0.88rem;
    font-weight: 500;
    border: 1px solid color-mix(in srgb, var(--color-base-1), transparent 65%);
    cursor: pointer;
    background: linear-gradient(
        135deg,
        color-mix(in srgb, var(--color-base-1), transparent 75%),
        color-mix(in srgb, var(--color-base-1), transparent 90%)
    );
    color: #fff;
    transition: all 0.2s ease;
    font-family: inherit;
    letter-spacing: 0.02em;
}

.au-save-btn:disabled {
    opacity: 0.4;
    cursor: default;
}

.au-save-btn:not(:disabled):hover {
    background: linear-gradient(
        135deg,
        color-mix(in srgb, var(--color-base-1), transparent 62%),
        color-mix(in srgb, var(--color-base-1), transparent 82%)
    );
    border-color: color-mix(in srgb, var(--color-base-1), transparent 45%);
    box-shadow: 0 0 20px color-mix(in srgb, var(--color-base-1), transparent 80%);
}

.au-save-btn:not(:disabled):active {
    transform: scale(0.98);
}

.au-upload-form :deep(.dz-zone) { min-height: 140px; }

.au-inline {
    margin-top: 0.65rem;
    padding: 0.85rem;
    border-radius: var(--profile-border-radius, 8px);
    border: 1px solid rgba(255, 255, 255, 0.1);
    background: rgba(255, 255, 255, 0.03);
}
.au-inline-actions {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 0.5rem;
}
.au-cancel-btn,
.au-inline .au-save-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.4rem;
    min-width: 118px;
    height: 34px;
    padding: 0 0.9rem;
    border-radius: var(--profile-border-radius, 8px);
    font-size: 0.82rem;
    font-weight: 500;
    font-family: inherit;
    line-height: 1;
    cursor: pointer;
    transition: all 0.15s ease;
    box-sizing: border-box;
}
.au-cancel-btn {
    border: 1px solid rgba(255, 255, 255, 0.14);
    background: transparent;
    color: rgba(255, 255, 255, 0.72);
}
.au-cancel-btn:hover:not(:disabled) {
    border-color: rgba(255, 255, 255, 0.32);
    color: #fff;
}
</style>
