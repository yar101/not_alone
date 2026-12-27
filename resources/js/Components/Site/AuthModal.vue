<script setup>
import { ref, computed, watch } from "vue";
import { useForm, usePage, router } from "@inertiajs/vue3";
import SiteModal from "@/Components/Site/SiteModal.vue";
import AppSelect from "@/Components/AppSelect.vue";
import LocaleSwitcher from "@/Components/Site/LocaleSwitcher.vue";
import { useTranslations } from "@/composables/useTranslations";

const { __ } = useTranslations();

const props = defineProps({
    show: { type: Boolean, default: false },
    initialTab: { type: String, default: "login" },
});

const emit = defineEmits(["close"]);

const page = usePage();
const authUser = computed(() => page.props.auth?.user ?? null);

const tab = ref(props.initialTab);
const showLogoutConfirm = ref(false);

const showLoginPassword = ref(false);
const showRegisterPassword = ref(false);
const showRegisterPasswordConfirm = ref(false);

watch(
    () => props.show,
    (val) => {
        if (val) {
            tab.value = props.initialTab;
            showLogoutConfirm.value = false;
        }
        showLoginPassword.value = false;
        showRegisterPassword.value = false;
        showRegisterPasswordConfirm.value = false;
    },
);

function switchTab(t) {
    tab.value = t;
    showLoginPassword.value = false;
    showRegisterPassword.value = false;
    showRegisterPasswordConfirm.value = false;
}

function handleLogout() {
    showLogoutConfirm.value = false;
    router.post(route("logout"));
}

// ── Login Form ────────────────────────────────────────────
const loginForm = useForm({
    email: "",
    password: "",
    remember: false,
});

function submitLogin() {
    loginForm.post(route("login"), {
        onSuccess: () => {
            emit("close");
        },
        onFinish: () => loginForm.reset("password"),
    });
}

// ── Register Form ─────────────────────────────────────────
const registerForm = useForm({
    name: "",
    gender: "",
    birth_date: "",
    email: "",
    password: "",
    password_confirmation: "",
    is_adult: false,
    accept_terms: false,
    accept_pd: false,
    accept_marketing: false,
    show_age: false,
    is_profile_public: false,
});

// ── Birth date selects ─────────────────────────────────────
const bdDay = ref("");
const bdMonth = ref("");
const bdYear = ref("");

const currentYear = new Date().getFullYear();

const yearOptions = computed(() => {
    const years = [];
    for (let y = currentYear - 18; y >= currentYear - 100; y--) {
        years.push(y);
    }
    return years;
});

const dayOptions = computed(() => {
    if (!bdMonth.value) return Array.from({ length: 31 }, (_, i) => i + 1);
    const month = parseInt(bdMonth.value);
    const year = bdYear.value ? parseInt(bdYear.value) : 2000;
    const days = new Date(year, month, 0).getDate();
    return Array.from({ length: days }, (_, i) => i + 1);
});

const monthOptions = computed(() =>
    Array.from({ length: 12 }, (_, i) => ({
        value: i + 1,
        label: __(`auth.month.${i + 1}`),
    })),
);

function submitRegister() {
    if (bdDay.value && bdMonth.value && bdYear.value) {
        const mm = String(bdMonth.value).padStart(2, "0");
        const dd = String(bdDay.value).padStart(2, "0");
        registerForm.birth_date = `${bdYear.value}-${mm}-${dd}`;
    } else {
        registerForm.birth_date = "";
    }
    registerForm.post(route("register"), {
        onSuccess: () => {
            emit("close");
        },
        onFinish: () => registerForm.reset("password", "password_confirmation"),
    });
}
</script>

<template>
    <SiteModal
        :show="show"
        variant="pink"
        :compact="true"
        @close="emit('close')"
    >
        <div class="auth-modal">
            <!-- Already logged in -->
            <Transition name="tab-slide" mode="out-in">
                <div v-if="authUser" class="auth-known-user">
                    <div class="auth-known-avatar">
                        {{ authUser.email.charAt(0).toUpperCase() }}
                    </div>
                    <p class="auth-known-greeting">{{ __("auth.welcome") }}</p>
                    <p class="auth-known-email">{{ authUser.email }}</p>
                    <a
                        :href="route('profile')"
                        class="auth-submit auth-known-continue"
                    >
                        {{ __("auth.continue") }}
                    </a>
                    <button
                        type="button"
                        class="auth-known-logout"
                        @click="showLogoutConfirm = true"
                    >
                        {{ __("auth.logout") }}
                    </button>
                </div>

                <!-- Tab switcher (shown only when not logged in) -->
                <div v-else class="auth-tabs-wrapper">
                    <div class="auth-tabs">
                        <button
                            class="auth-tab"
                            :class="{ 'auth-tab--active': tab === 'login' }"
                            @click="switchTab('login')"
                        >
                            {{ __("auth.tab.login") }}
                        </button>
                        <button
                            class="auth-tab"
                            :class="{ 'auth-tab--active': tab === 'register' }"
                            @click="switchTab('register')"
                        >
                            {{ __("auth.tab.register") }}
                        </button>
                    </div>

                    <!-- Forms with transition -->
                    <Transition name="tab-slide" mode="out-in">
                        <!-- Login Form -->
                        <form
                            v-if="tab === 'login'"
                            key="login"
                            @submit.prevent="submitLogin"
                            class="auth-form"
                        >
                            <div class="auth-field">
                                <label class="auth-field-label">{{
                                    __("auth.email")
                                }}</label>
                                <input
                                    v-model="loginForm.email"
                                    type="email"
                                    class="auth-input"
                                    :class="{
                                        'auth-input--error':
                                            loginForm.errors.email,
                                    }"
                                    autocomplete="username"
                                    :placeholder="__('auth.email.placeholder')"
                                />
                                <Transition name="err-fade">
                                    <p
                                        v-show="loginForm.errors.email"
                                        class="auth-error"
                                    >
                                        {{ loginForm.errors.email }}
                                    </p>
                                </Transition>
                            </div>

                            <div class="auth-field">
                                <label class="auth-field-label">{{
                                    __("auth.password")
                                }}</label>
                                <div class="password-input-wrapper">
                                    <input
                                        v-model="loginForm.password"
                                        :type="showLoginPassword ? 'text' : 'password'"
                                        class="auth-input auth-input--password"
                                        :class="{
                                            'auth-input--error':
                                                loginForm.errors.password,
                                        }"
                                        autocomplete="current-password"
                                        :placeholder="
                                            __('auth.password.placeholder')
                                        "
                                    />
                                    <button
                                        type="button"
                                        class="password-toggle-btn"
                                        @click="showLoginPassword = !showLoginPassword"
                                        tabindex="-1"
                                    >
                                        <svg v-if="showLoginPassword" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path><line x1="1" y1="1" x2="23" y2="23"></line></svg>
                                        <svg v-else xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                    </button>
                                </div>
                                <Transition name="err-fade">
                                    <p
                                        v-show="loginForm.errors.password"
                                        class="auth-error"
                                    >
                                        <svg
                                            width="12"
                                            height="12"
                                            viewBox="0 0 24 24"
                                            fill="none"
                                            stroke="currentColor"
                                            stroke-width="2.5"
                                        >
                                            <circle cx="12" cy="12" r="10" />
                                            <line
                                                x1="12"
                                                y1="8"
                                                x2="12"
                                                y2="12"
                                            />
                                            <line
                                                x1="12"
                                                y1="16"
                                                x2="12.01"
                                                y2="16"
                                            />
                                        </svg>
                                        {{ loginForm.errors.password }}
                                    </p>
                                </Transition>
                            </div>

                            <div class="auth-forgot-wrap">
                                <a
                                    :href="route('password.request')"
                                    class="auth-forgot-link"
                                    >{{ __("auth.forgot") }}</a
                                >
                            </div>

                            <div class="auth-remember">
                                <label class="auth-remember-label">
                                    <input
                                        v-model="loginForm.remember"
                                        type="checkbox"
                                        class="auth-checkbox-native"
                                    />
                                    <span class="auth-checkbox-box">
                                        <svg
                                            class="auth-checkbox-check"
                                            viewBox="0 0 10 8"
                                            fill="none"
                                        >
                                            <path
                                                d="M1 4L3.5 6.5L9 1"
                                                stroke="currentColor"
                                                stroke-width="1.5"
                                                stroke-linecap="round"
                                                stroke-linejoin="round"
                                            />
                                        </svg>
                                    </span>
                                    <span class="auth-remember-text">{{
                                        __("auth.remember")
                                    }}</span>
                                </label>
                            </div>

                            <button
                                type="submit"
                                class="auth-submit"
                                :disabled="loginForm.processing"
                            >
                                {{
                                    loginForm.processing
                                        ? __("auth.login.loading")
                                        : __("auth.login.submit")
                                }}
                            </button>

                            <p class="auth-footer">
                                {{ __("auth.no_account") }}
                                <button
                                    type="button"
                                    class="auth-switch-link"
                                    @click="switchTab('register')"
                                >
                                    {{ __("auth.tab.register") }}
                                </button>
                            </p>
                        </form>

                        <!-- Register Form -->
                        <form
                            v-else
                            key="register"
                            @submit.prevent="submitRegister"
                            class="auth-form"
                        >
                            <div class="auth-field">
                                <label for="register-name" class="auth-field-label">{{
                                    __("auth.login")
                                }}</label>
                                <input
                                    id="register-name"
                                    v-model="registerForm.name"
                                    type="text"
                                    class="auth-input"
                                    :class="{
                                        'auth-input--error':
                                            registerForm.errors.name,
                                    }"
                                    autocomplete="username"
                                    autocorrect="off"
                                    autocapitalize="none"
                                    spellcheck="false"
                                    :aria-invalid="Boolean(registerForm.errors.name)"
                                    :aria-describedby="registerForm.errors.name ? 'register-name-error' : undefined"
                                    :placeholder="__('auth.name.placeholder')"
                                />
                                <Transition name="err-fade">
                                    <p
                                        id="register-name-error"
                                        v-show="registerForm.errors.name"
                                        class="auth-error"
                                    >
                                        <svg
                                            width="12"
                                            height="12"
                                            viewBox="0 0 24 24"
                                            fill="none"
                                            stroke="currentColor"
                                            stroke-width="2.5"
                                        >
                                            <circle cx="12" cy="12" r="10" />
                                            <line
                                                x1="12"
                                                y1="8"
                                                x2="12"
                                                y2="12"
                                            />
                                            <line
                                                x1="12"
                                                y1="16"
                                                x2="12.01"
                                                y2="16"
                                            />
                                        </svg>
                                        {{ registerForm.errors.name }}
                                    </p>
                                </Transition>
                            </div>

                            <div class="auth-field">
                                <label class="auth-field-label">{{
                                    __("auth.gender")
                                }}</label>
                                <div class="auth-gender-group">
                                    <button
                                        type="button"
                                        class="auth-gender-btn"
                                        :class="{
                                            'auth-gender-btn--active':
                                                registerForm.gender === 'male',
                                        }"
                                        @click="registerForm.gender = 'male'"
                                    >
                                        {{ __("auth.gender.male") }}
                                    </button>
                                    <button
                                        type="button"
                                        class="auth-gender-btn"
                                        :class="{
                                            'auth-gender-btn--active':
                                                registerForm.gender ===
                                                'female',
                                        }"
                                        @click="registerForm.gender = 'female'"
                                    >
                                        {{ __("auth.gender.female") }}
                                    </button>
                                </div>
                                <Transition name="err-fade">
                                    <p
                                        v-show="registerForm.errors.gender"
                                        class="auth-error"
                                    >
                                        <svg
                                            width="12"
                                            height="12"
                                            viewBox="0 0 24 24"
                                            fill="none"
                                            stroke="currentColor"
                                            stroke-width="2.5"
                                        >
                                            <circle cx="12" cy="12" r="10" />
                                            <line
                                                x1="12"
                                                y1="8"
                                                x2="12"
                                                y2="12"
                                            />
                                            <line
                                                x1="12"
                                                y1="16"
                                                x2="12.01"
                                                y2="16"
                                            />
                                        </svg>
                                        {{ registerForm.errors.gender }}
                                    </p>
                                </Transition>
                            </div>

                            <div class="auth-field">
                                <label class="auth-field-label">{{
                                    __("auth.birth_date")
                                }}</label>
                                <div class="auth-dob-group">
                                    <AppSelect
                                        v-model="bdDay"
                                        :options="dayOptions"
                                        :placeholder="__('auth.birth_date.day')"
                                        :error="
                                            !!registerForm.errors.birth_date
                                        "
                                        style="flex: 1; min-width: 0"
                                    />
                                    <AppSelect
                                        v-model="bdMonth"
                                        :options="monthOptions"
                                        :placeholder="
                                            __('auth.birth_date.month')
                                        "
                                        :error="
                                            !!registerForm.errors.birth_date
                                        "
                                        style="flex: 1; min-width: 0"
                                    />
                                    <AppSelect
                                        v-model="bdYear"
                                        :options="yearOptions"
                                        :placeholder="
                                            __('auth.birth_date.year')
                                        "
                                        :error="
                                            !!registerForm.errors.birth_date
                                        "
                                        style="flex: 1; min-width: 0"
                                    />
                                </div>
                                <Transition name="err-fade">
                                    <p
                                        v-show="registerForm.errors.birth_date"
                                        class="auth-error"
                                    >
                                        <svg
                                            width="12"
                                            height="12"
                                            viewBox="0 0 24 24"
                                            fill="none"
                                            stroke="currentColor"
                                            stroke-width="2.5"
                                        >
                                            <circle cx="12" cy="12" r="10" />
                                            <line
                                                x1="12"
                                                y1="8"
                                                x2="12"
                                                y2="12"
                                            />
                                            <line
                                                x1="12"
                                                y1="16"
                                                x2="12.01"
                                                y2="16"
                                            />
                                        </svg>
                                        {{ registerForm.errors.birth_date }}
                                    </p>
                                </Transition>
                            </div>

                            <div class="auth-field">
                                <label class="auth-field-label">{{
                                    __("auth.email")
                                }}</label>
                                <input
                                    v-model="registerForm.email"
                                    type="email"
                                    class="auth-input"
                                    :class="{
                                        'auth-input--error':
                                            registerForm.errors.email,
                                    }"
                                    autocomplete="username"
                                    :placeholder="__('auth.email.placeholder')"
                                />
                                <Transition name="err-fade">
                                    <p
                                        v-show="registerForm.errors.email"
                                        class="auth-error"
                                    >
                                        <svg
                                            width="12"
                                            height="12"
                                            viewBox="0 0 24 24"
                                            fill="none"
                                            stroke="currentColor"
                                            stroke-width="2.5"
                                        >
                                            <circle cx="12" cy="12" r="10" />
                                            <line
                                                x1="12"
                                                y1="8"
                                                x2="12"
                                                y2="12"
                                            />
                                            <line
                                                x1="12"
                                                y1="16"
                                                x2="12.01"
                                                y2="16"
                                            />
                                        </svg>
                                        {{ registerForm.errors.email }}
                                    </p>
                                </Transition>
                            </div>

                            <div class="auth-field">
                                <label class="auth-field-label">{{
                                    __("auth.password")
                                }}</label>
                                <div class="password-input-wrapper">
                                    <input
                                        v-model="registerForm.password"
                                        :type="showRegisterPassword ? 'text' : 'password'"
                                        class="auth-input auth-input--password"
                                        :class="{
                                            'auth-input--error':
                                                registerForm.errors.password,
                                        }"
                                        autocomplete="new-password"
                                        :placeholder="
                                            __('auth.password.placeholder')
                                        "
                                    />
                                    <button
                                        type="button"
                                        class="password-toggle-btn"
                                        @click="showRegisterPassword = !showRegisterPassword"
                                        tabindex="-1"
                                    >
                                        <svg v-if="showRegisterPassword" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path><line x1="1" y1="1" x2="23" y2="23"></line></svg>
                                        <svg v-else xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                    </button>
                                </div>
                                <p v-if="!registerForm.errors.password" class="auth-hint">
                                    {{ __('auth.password.requirements') }}
                                </p>
                                <Transition name="err-fade">
                                    <p
                                        v-show="registerForm.errors.password"
                                        class="auth-error"
                                    >
                                        <svg
                                            width="12"
                                            height="12"
                                            viewBox="0 0 24 24"
                                            fill="none"
                                            stroke="currentColor"
                                            stroke-width="2.5"
                                        >
                                            <circle cx="12" cy="12" r="10" />
                                            <line
                                                x1="12"
                                                y1="8"
                                                x2="12"
                                                y2="12"
                                            />
                                            <line
                                                x1="12"
                                                y1="16"
                                                x2="12.01"
                                                y2="16"
                                            />
                                        </svg>
                                        {{ registerForm.errors.password }}
                                    </p>
                                </Transition>
                            </div>

                            <div class="auth-field">
                                <label class="auth-field-label">{{
                                    __("auth.password.confirm")
                                }}</label>
                                <div class="password-input-wrapper">
                                    <input
                                        v-model="registerForm.password_confirmation"
                                        :type="showRegisterPasswordConfirm ? 'text' : 'password'"
                                        class="auth-input auth-input--password"
                                        :class="{
                                            'auth-input--error':
                                                registerForm.errors
                                                    .password_confirmation,
                                        }"
                                        autocomplete="new-password"
                                        :placeholder="
                                            __('auth.password.placeholder')
                                        "
                                    />
                                    <button
                                        type="button"
                                        class="password-toggle-btn"
                                        @click="showRegisterPasswordConfirm = !showRegisterPasswordConfirm"
                                        tabindex="-1"
                                    >
                                        <svg v-if="showRegisterPasswordConfirm" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path><line x1="1" y1="1" x2="23" y2="23"></line></svg>
                                        <svg v-else xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                    </button>
                                </div>
                                <Transition name="err-fade">
                                    <p
                                        v-show="
                                            registerForm.errors
                                                .password_confirmation
                                        "
                                        class="auth-error"
                                    >
                                        <svg
                                            width="12"
                                            height="12"
                                            viewBox="0 0 24 24"
                                            fill="none"
                                            stroke="currentColor"
                                            stroke-width="2.5"
                                        >
                                            <circle cx="12" cy="12" r="10" />
                                            <line
                                                x1="12"
                                                y1="8"
                                                x2="12"
                                                y2="12"
                                            />
                                            <line
                                                x1="12"
                                                y1="16"
                                                x2="12.01"
                                                y2="16"
                                            />
                                        </svg>
                                        {{
                                            registerForm.errors
                                                .password_confirmation
                                        }}
                                    </p>
                                </Transition>
                            </div>

                            <div class="auth-remember" style="margin-bottom: 0.65rem;">
                                <label class="auth-remember-label">
                                    <input
                                        v-model="registerForm.is_adult"
                                        type="checkbox"
                                        class="auth-checkbox-native"
                                        required
                                    />
                                    <span class="auth-checkbox-box">
                                        <svg class="auth-checkbox-check" viewBox="0 0 10 8" fill="none">
                                            <path d="M1 4L3.5 6.5L9 1" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                                        </svg>
                                    </span>
                                    <span class="auth-remember-text">Мне есть 18 лет</span>
                                </label>
                                <Transition name="err-fade">
                                    <p v-show="registerForm.errors.is_adult" class="auth-error">
                                        {{ registerForm.errors.is_adult }}
                                    </p>
                                </Transition>
                            </div>

                            <div class="auth-remember" style="margin-bottom: 0.65rem;">
                                <label class="auth-remember-label">
                                    <input
                                        v-model="registerForm.accept_terms"
                                        type="checkbox"
                                        class="auth-checkbox-native"
                                        required
                                    />
                                    <span class="auth-checkbox-box">
                                        <svg class="auth-checkbox-check" viewBox="0 0 10 8" fill="none">
                                            <path d="M1 4L3.5 6.5L9 1" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                                        </svg>
                                    </span>
                                    <span class="auth-remember-text">
                                        Принимаю <a href="/terms" target="_blank" class="auth-switch-link">Оферту и ПС</a>,
                                        <a href="/rules" target="_blank" class="auth-switch-link">Правила</a> и
                                        <a href="/pep-agreement" target="_blank" class="auth-switch-link">Соглашение ПЭП</a>
                                    </span>
                                </label>
                                <Transition name="err-fade">
                                    <p v-show="registerForm.errors.accept_terms" class="auth-error">
                                        {{ registerForm.errors.accept_terms }}
                                    </p>
                                </Transition>
                            </div>

                            <div class="auth-remember" style="margin-bottom: 0.65rem;">
                                <label class="auth-remember-label">
                                    <input
                                        v-model="registerForm.accept_pd"
                                        type="checkbox"
                                        class="auth-checkbox-native"
                                        required
                                    />
                                    <span class="auth-checkbox-box">
                                        <svg class="auth-checkbox-check" viewBox="0 0 10 8" fill="none">
                                            <path d="M1 4L3.5 6.5L9 1" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                                        </svg>
                                    </span>
                                    <span class="auth-remember-text">
                                        Даю отдельное <a href="/consents/pd" target="_blank" class="auth-switch-link">Согласие на обработку ПДн</a>
                                        (<a href="/privacy" target="_blank" class="auth-switch-link">Политика ПДн</a>)
                                    </span>
                                </label>
                                <Transition name="err-fade">
                                    <p v-show="registerForm.errors.accept_pd" class="auth-error">
                                        {{ registerForm.errors.accept_pd }}
                                    </p>
                                </Transition>
                            </div>

                            <div class="auth-remember" style="margin-bottom: 0.65rem;">
                                <label class="auth-remember-label">
                                    <input
                                        v-model="registerForm.accept_marketing"
                                        type="checkbox"
                                        class="auth-checkbox-native"
                                    />
                                    <span class="auth-checkbox-box">
                                        <svg class="auth-checkbox-check" viewBox="0 0 10 8" fill="none">
                                            <path d="M1 4L3.5 6.5L9 1" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                                        </svg>
                                    </span>
                                    <span class="auth-remember-text">
                                        Согласен(на) получать <a href="/consents/marketing" target="_blank" class="auth-switch-link">рекламные рассылки</a> (необязательно)
                                    </span>
                                </label>
                            </div>

                            <div class="auth-remember" style="margin-bottom: 0.65rem;">
                                <label class="auth-remember-label">
                                    <input
                                        v-model="registerForm.show_age"
                                        type="checkbox"
                                        class="auth-checkbox-native"
                                    />
                                    <span class="auth-checkbox-box">
                                        <svg class="auth-checkbox-check" viewBox="0 0 10 8" fill="none">
                                            <path d="M1 4L3.5 6.5L9 1" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                                        </svg>
                                    </span>
                                    <span class="auth-remember-text">
                                        Показывать мой возраст в профиле и каталоге (необязательно)
                                    </span>
                                </label>
                            </div>

                            <div class="auth-remember" style="margin-bottom: 1rem;">
                                <label class="auth-remember-label">
                                    <input
                                        v-model="registerForm.is_profile_public"
                                        type="checkbox"
                                        class="auth-checkbox-native"
                                    />
                                    <span class="auth-checkbox-box">
                                        <svg class="auth-checkbox-check" viewBox="0 0 10 8" fill="none">
                                            <path d="M1 4L3.5 6.5L9 1" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                                        </svg>
                                    </span>
                                    <span class="auth-remember-text">
                                        Сделать профиль публичным — отдельное <a href="/consents/pd-spread" target="_blank" class="auth-switch-link">согласие на распространение ПДн</a> (необязательно)
                                    </span>
                                </label>
                            </div>

                            <button
                                type="submit"
                                class="auth-submit"
                                :disabled="registerForm.processing"
                            >
                                {{
                                    registerForm.processing
                                        ? __("auth.register.loading")
                                        : __("auth.register.submit")
                                }}
                            </button>

                            <p class="auth-footer">
                                {{ __("auth.have_account") }}
                                <button
                                    type="button"
                                    class="auth-switch-link"
                                    @click="switchTab('login')"
                                >
                                    {{ __("auth.tab.login") }}
                                </button>
                            </p>
                        </form>
                    </Transition>
                </div>
                <!-- /.auth-tabs-wrapper -->
            </Transition>

            <!-- Logout confirmation modal -->
            <SiteModal
                :show="showLogoutConfirm"
                variant="pink"
                :compact="true"
                @close="showLogoutConfirm = false"
            >
                <div class="logout-confirm">
                    <h3 class="logout-confirm__title">
                        {{ __("auth.logout.confirm_title") }}
                    </h3>
                    <p class="logout-confirm__msg">
                        {{ __("auth.logout.confirm_message") }}
                    </p>

                    <div class="logout-confirm__actions">
                        <button
                            class="logout-confirm__btn logout-confirm__btn--cancel"
                            @click="showLogoutConfirm = false"
                        >
                            {{ __("common.cancel") }}
                        </button>
                        <button
                            class="logout-confirm__btn logout-confirm__btn--danger"
                            @click="handleLogout"
                        >
                            {{ __("auth.logout.confirm_btn") }}
                        </button>
                    </div>
                </div>
            </SiteModal>

            <div v-show="false" class="auth-locale-wrap">
                <LocaleSwitcher />
            </div>
        </div>
    </SiteModal>
</template>

<style scoped>
.auth-modal {
    padding: 0.25rem 0.25rem 0.5rem;
    padding-top: 2.25rem;
    display: flex;
    flex-direction: column;
    gap: 1.25rem;
    position: relative;
}

.auth-locale-wrap {
    display: flex;
    justify-content: center;
    padding-top: 0.5rem;
}

/* ── Already logged in ────────────────────────────────── */
.auth-known-user {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.6rem;
    padding: 1rem 0 0.5rem;
    text-align: center;
}

.auth-known-avatar {
    width: 56px;
    height: 56px;
    border-radius: 50%;
    background: linear-gradient(
        135deg,
        rgba(255, 178, 239, 0.35),
        rgba(255, 178, 239, 0.1)
    );
    border: 1px solid rgba(255, 178, 239, 0.4);
    box-shadow: 0 0 20px rgba(255, 178, 239, 0.18);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.4rem;
    font-weight: 500;
    color: rgba(255, 255, 255, 0.9);
    margin-bottom: 0.4rem;
}

.auth-known-greeting {
    font-size: 0.72rem;
    letter-spacing: 0.14em;
    text-transform: uppercase;
    color: var(--color-base-1);
    opacity: 0.55;
    margin: 0;
}

.auth-known-email {
    font-size: 1rem;
    color: rgba(255, 255, 255, 0.85);
    margin: 0 0 0.6rem;
}

.auth-known-continue {
    display: block;
    text-align: center;
    text-decoration: none;
    margin-top: 0.25rem;
}

.auth-known-logout {
    background: rgba(239, 68, 68, 0.04);
    border: 1px solid rgba(239, 68, 68, 0.15);
    border-radius: 6px;
    font-size: 0.85rem;
    color: rgba(239, 68, 68, 0.5);
    cursor: pointer;
    font-family: inherit;
    transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
    padding: 0.4rem 1.25rem;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    font-weight: 500;
    margin-top: 0.5rem;
}

.auth-known-logout:hover {
    background: rgba(239, 68, 68, 0.08);
    border-color: rgba(239, 68, 68, 0.35);
    color: rgba(239, 68, 68, 0.8);
}

/* ── Logout confirm modal ── */
.logout-confirm {
    padding: 2rem 1.5rem;
    text-align: center;
}

.logout-confirm__title {
    font-size: 1.15rem;
    font-weight: 700;
    color: rgba(255, 255, 255, 0.95);
    margin-bottom: 0.6rem;
    letter-spacing: 0.02em;
}

.logout-confirm__msg {
    font-size: 0.92rem;
    color: rgba(255, 255, 255, 0.5);
    margin-bottom: 2rem;
    line-height: 1.5;
}

.logout-confirm__actions {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
}

.logout-confirm__btn {
    width: 100%;
    padding: 0.8rem;
    border-radius: 10px;
    font-size: 0.88rem;
    font-weight: 600;
    cursor: pointer;
    transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease, transform 0.1s ease;
    font-family: inherit;
    border: 1px solid transparent;
}

.logout-confirm__btn--cancel {
    background: rgba(255, 255, 255, 0.03);
    border-color: rgba(255, 255, 255, 0.08);
    color: rgba(255, 255, 255, 0.4);
}

.logout-confirm__btn--cancel:hover {
    background: rgba(255, 255, 255, 0.06);
    border-color: rgba(255, 255, 255, 0.15);
    color: rgba(255, 255, 255, 0.8);
}

.logout-confirm__btn--danger {
    background: rgba(239, 68, 68, 0.06);
    border-color: rgba(239, 68, 68, 0.2);
    color: rgba(239, 68, 68, 0.6);
    backdrop-filter: blur(8px);
    -webkit-backdrop-filter: blur(8px);
}

.logout-confirm__btn--danger:hover {
    background: rgba(239, 68, 68, 0.18);
    border-color: rgba(239, 68, 68, 0.45);
    color: rgba(239, 68, 68, 0.95);
    box-shadow: 0 8px 24px rgba(239, 68, 68, 0.15);
}

.logout-confirm__btn--danger:active {
    transform: scale(0.98);
    background: rgba(239, 68, 68, 0.22);
}

/* ── Tab switcher ──────────────────────────────────────── */
.auth-tabs {
    display: flex;
    gap: 4px;
    background: rgba(255, 255, 255, 0.03);
    border-radius: 3px;
    padding: 4px;
    margin-bottom: 0.5rem;
}

.auth-tab {
    flex: 1;
    padding: 0.55rem 0.75rem;
    font-size: 0.9rem;
    border-radius: 3px;
    border: none;
    background: transparent;
    color: rgba(255, 255, 255, 0.45);
    cursor: pointer;
    transition:
        background 0.2s ease,
        color 0.2s ease;
    font-family: inherit;
}

.auth-tab--active {
    background: rgba(255, 178, 239, 0.15);
    color: #fff;
}

/* ── Form ─────────────────────────────────────────────── */
.auth-form {
    display: flex;
    flex-direction: column;
    gap: 0.9rem;
}

.auth-field {
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
}

.auth-field-label {
    font-size: 0.82rem;
    letter-spacing: 0.1em;
    text-transform: uppercase;
    color: var(--color-base-1);
    opacity: 0.5;
}

.auth-input {
    width: 100%;
    background: rgba(255, 255, 255, 0.04);
    border: 1px solid rgba(255, 255, 255, 0.08);
    border-radius: 3px;
    padding: 0.72rem 0.9rem;
    color: rgba(255, 255, 255, 0.88);
    font-size: 1.05rem;
    outline: none;
    transition:
        border-color 0.2s ease,
        box-shadow 0.2s ease;
    font-family: inherit;
}

.auth-input:focus {
    border-color: rgba(255, 178, 239, 0.45);
    box-shadow: 0 0 0 3px rgba(255, 178, 239, 0.08);
}

.auth-input--error {
    border-color: rgba(255, 178, 239, 0.6);
}

/* ── Date of birth selects ────────────────────────────── */
.auth-dob-group {
    display: flex;
    gap: 0.5rem;
}

.auth-select {
    flex: 1;
    min-width: 0;
    background: rgba(255, 255, 255, 0.04);
    border: 1px solid rgba(255, 255, 255, 0.08);
    border-radius: 3px;
    padding: 0.72rem 0.5rem;
    color: rgba(255, 255, 255, 0.88);
    font-size: 1.05rem;
    outline: none;
    cursor: pointer;
    transition:
        border-color 0.2s ease,
        box-shadow 0.2s ease;
    font-family: inherit;
    appearance: none;
    -webkit-appearance: none;
    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='10' height='6' viewBox='0 0 10 6'%3E%3Cpath d='M1 1l4 4 4-4' stroke='rgba(255,255,255,0.3)' stroke-width='1.5' fill='none' stroke-linecap='round'/%3E%3C/svg%3E");
    background-repeat: no-repeat;
    background-position: right 0.5rem center;
    padding-right: 1.5rem;
}

.auth-select:focus {
    border-color: rgba(255, 178, 239, 0.45);
    box-shadow: 0 0 0 3px rgba(255, 178, 239, 0.08);
}

.auth-select option {
    background: #1a1a2e;
    color: rgba(255, 255, 255, 0.88);
}

/* ── Error messages ───────────────────────────────────── */
.auth-hint {
    font-size: 0.75rem;
    color: rgba(255, 255, 255, 0.45);
    margin: 0;
    line-height: 1.35;
}

.auth-error {
    font-size: 0.8rem;
    color: rgba(220, 100, 140, 0.9);
    display: flex;
    align-items: center;
    gap: 0.3rem;
    margin: 0;
}

/* ── Gender pills ─────────────────────────────────────── */
.auth-gender-group {
    display: flex;
    gap: 0.5rem;
}

.auth-gender-btn {
    flex: 1;
    padding: 0.5rem 0.5rem;
    border-radius: 3px;
    border: 1px solid rgba(255, 255, 255, 0.08);
    background: transparent;
    color: rgba(255, 255, 255, 0.45);
    font-size: 0.88rem;
    cursor: pointer;
    transition:
        border-color 0.2s ease,
        background 0.2s ease,
        color 0.2s ease;
    font-family: inherit;
}

.auth-gender-btn--active {
    border-color: rgba(255, 178, 239, 0.5);
    background: rgba(255, 178, 239, 0.12);
    color: #fff;
}

/* ── Remember checkbox ───────────────────────────────── */
.auth-remember {
    display: flex;
    align-items: center;
}

.auth-remember-label {
    display: flex;
    align-items: center;
    gap: 0.6rem;
    cursor: pointer;
    user-select: none;
}

.auth-checkbox-native {
    position: absolute;
    opacity: 0;
    width: 0;
    height: 0;
    pointer-events: none;
}

.auth-checkbox-box {
    width: 17px;
    height: 17px;
    flex-shrink: 0;
    border-radius: 3px;
    border: 1px solid rgba(255, 255, 255, 0.18);
    background: rgba(255, 255, 255, 0.04);
    display: flex;
    align-items: center;
    justify-content: center;
    transition:
        border-color 0.18s ease,
        background 0.18s ease,
        box-shadow 0.18s ease;
}

.auth-checkbox-check {
    width: 10px;
    height: 8px;
    color: #fff;
    opacity: 0;
    transform: scale(0.6);
    transition:
        opacity 0.15s ease,
        transform 0.15s ease;
}

.auth-checkbox-native:checked ~ .auth-checkbox-box {
    background: rgba(255, 178, 239, 0.65);
    border-color: rgba(255, 178, 239, 0.8);
    box-shadow: 0 0 8px rgba(255, 178, 239, 0.3);
}

.auth-checkbox-native:checked ~ .auth-checkbox-box .auth-checkbox-check {
    opacity: 1;
    transform: scale(1);
}

.auth-remember-label:hover .auth-checkbox-box {
    border-color: rgba(255, 178, 239, 0.45);
}

.auth-remember-text {
    font-size: 0.88rem;
    color: rgba(255, 255, 255, 0.45);
    transition: color 0.15s ease;
}

.auth-checkbox-native:checked ~ .auth-remember-text {
    color: rgba(255, 255, 255, 0.65);
}

/* ── Submit button ────────────────────────────────────── */
.auth-submit {
    width: 100%;
    padding: 0.85rem;
    border-radius: 3px;
    border: 1px solid rgba(255, 178, 239, 0.35);
    background: linear-gradient(
        135deg,
        rgba(255, 178, 239, 0.25),
        rgba(255, 178, 239, 0.1)
    );
    color: #fff;
    font-size: 0.95rem;
    cursor: pointer;
    transition:
        background 0.2s ease,
        box-shadow 0.2s ease,
        opacity 0.2s ease;
    font-family: inherit;
    margin-top: 0.25rem;
}

.auth-submit:hover:not(:disabled) {
    background: linear-gradient(
        135deg,
        rgba(255, 178, 239, 0.38),
        rgba(255, 178, 239, 0.18)
    );
    box-shadow: 0 0 20px rgba(255, 178, 239, 0.2);
}

.auth-submit:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

/* ── Footer switcher ─────────────────────────────────── */
.auth-footer {
    text-align: center;
    font-size: 0.84rem;
    color: rgba(255, 255, 255, 0.35);
    margin: 0;
}

.auth-switch-link {
    background: none;
    border: none;
    color: var(--color-base-1);
    opacity: 0.7;
    cursor: pointer;
    font-size: inherit;
    font-family: inherit;
    padding: 0;
    transition:
        color 0.2s ease,
        opacity 0.2s ease;
}

.auth-switch-link:hover {
    opacity: 1;
}

/* ── Transitions ─────────────────────────────────────── */
.tab-slide-enter-active,
.tab-slide-leave-active {
    transition:
        opacity 0.12s ease,
        transform 0.12s ease;
}

.tab-slide-enter-from {
    opacity: 0;
    transform: translateX(8px);
}

.tab-slide-leave-to {
    opacity: 0;
    transform: translateX(-8px);
}

.err-fade-enter-active,
.err-fade-leave-active {
    transition:
        opacity 0.15s ease,
        transform 0.15s ease;
}

.err-fade-enter-from,
.err-fade-leave-to {
    opacity: 0;
    transform: translateY(-4px);
}
.auth-forgot-wrap {
    display: flex;
    justify-content: flex-end;
    margin-top: -0.25rem;
}
.auth-forgot-link {
    font-size: 0.78rem;
    color: rgba(255, 255, 255, 0.3);
    text-decoration: none;
    transition: color 0.15s;
}
.auth-forgot-link:hover {
    color: var(--color-base-1);
    opacity: 0.7;
}

.password-input-wrapper {
    position: relative;
    display: flex;
    width: 100%;
}

.auth-input--password {
    padding-right: 2.75rem;
}

.password-toggle-btn {
    position: absolute;
    right: 0.5rem;
    top: 50%;
    transform: translateY(-50%);
    background: none;
    border: none;
    color: rgba(255, 255, 255, 0.4);
    cursor: pointer;
    padding: 0.4rem;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: color 0.15s;
    outline: none;
}

.password-toggle-btn:hover {
    color: rgba(255, 255, 255, 0.8);
}
</style>
