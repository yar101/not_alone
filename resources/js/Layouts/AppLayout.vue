<script setup>
import { ref, computed, provide, watch, onMounted, onUnmounted } from "vue";
import { Link, usePage, router } from "@inertiajs/vue3";
import { ElNotification } from "element-plus";
import NotificationBell from "@/Components/NotificationBell.vue";
import ChatButton from "@/Components/Chat/ChatButton.vue";
import ChatPanel from "@/Components/Chat/ChatPanel.vue";
import CartIcon from "@/Components/Cart/CartIcon.vue";
import CartDropdown from "@/Components/Cart/CartDropdown.vue";
import AuthModal from "@/Components/Site/AuthModal.vue";
import UserSidebar from "@/Components/UserSidebar.vue";
import LocaleLoader from "@/Components/LocaleLoader.vue";
import PwaUpdateModal from "@/Components/PwaUpdateModal.vue";
import StrikeAlertModal from "@/Components/Site/StrikeAlertModal.vue";
import IdolNpdUnavailableModal from "@/Components/Common/IdolNpdUnavailableModal.vue";
import ImpersonateBanner from "@/Components/ImpersonateBanner.vue";
import SiteFooter from "@/Components/Site/SiteFooter.vue";
import CookieBanner from "@/Components/Site/CookieBanner.vue";
import { useTranslations } from "@/composables/useTranslations";

const { __ } = useTranslations();

const page = usePage();
const user = computed(() => page.props.auth.user);
const initials = computed(
    () => user.value?.name?.charAt(0).toUpperCase() ?? "?",
);
const avatarLoaded = ref(false);
watch(
    () => user.value?.avatar_url,
    () => {
        avatarLoaded.value = false;
    },
);
const profileHref = computed(() =>
    user.value ? route("profile.show", { user: user.value.id }) : "/",
);
const isIdol = computed(() => page.props.is_idol);
const idolStatus = computed(() => page.props.idol_status);

const showAuthModal = ref(false);
const authModalTab = ref("login");
const chatOpen = ref(false);
const chatPanel = ref(null);
const cartOpen = ref(false);
const cartDropdown = ref(null);
const cartInitialTab = ref("services");
const sidebarOpen = ref(false);
const pwaUpdateAvailable = ref(false);
const isScrolled = ref(false);

function handleScroll() {
    isScrolled.value = window.scrollY > 10;
}

function handleToggleChatEvent(e) {
    cartOpen.value = false;
    chatOpen.value = e.detail;
}
function handleToggleSidebarEvent(e) {
    sidebarOpen.value = e.detail;
}

function onCartClick() {
    if (cartOpen.value) {
        cartOpen.value = false;
        return;
    }
    if (chatOpen.value) chatPanel.value?.silentClose?.();
    cartOpen.value = true;
}

function onChatClick() {
    if (chatOpen.value) {
        chatOpen.value = false;
        return;
    }
    if (cartOpen.value) cartDropdown.value?.silentClose?.();
    chatOpen.value = true;
}

// ── Cart state (localStorage) ─────────────────────────────
const CART_KEY = computed(() => (user.value ? `cart_${user.value.id}` : null));

const emptyCart = () => ({
    services: { idol_id: null, idol_name: "", idol_avatar: null, items: [] },
    content: { items: [] },
});

const cart = ref(emptyCart());

function loadCart() {
    if (!CART_KEY.value) return;
    try {
        const raw = localStorage.getItem(CART_KEY.value);
        if (raw) {
            const parsed = JSON.parse(raw);
            // Migrate old format: if it has .items directly (old services-only format)
            if (Array.isArray(parsed.items)) {
                cart.value = {
                    services: {
                        idol_id: parsed.idol_id ?? null,
                        idol_name: parsed.idol_name ?? "",
                        idol_avatar: parsed.idol_avatar ?? null,
                        items: parsed.items ?? [],
                    },
                    content: { items: [] },
                };
                localStorage.setItem(
                    CART_KEY.value,
                    JSON.stringify(cart.value),
                );
            } else {
                cart.value = parsed;
            }
        }
    } catch {}
}

function saveCart() {
    if (!CART_KEY.value) return;
    localStorage.setItem(CART_KEY.value, JSON.stringify(cart.value));
}

watch(cart, saveCart, { deep: true });

onMounted(loadCart);

function addToContentCart(pack) {
    const limits = page.props.payment_limits ?? {};
    const maxItems = Number(limits.cart_max_items ?? 10);
    const maxTotal = Number(limits.cart_max_total ?? 50000);
    const items = cart.value.content.items;
    const already = items.find((i) => i.pack_id === pack.id);
    if (already) return;
    if (items.length >= maxItems) {
        ElNotification({
            title: "Лимит корзины",
            message: `В одной покупке можно выбрать не более ${maxItems} контент-паков.`,
            type: "warning",
            duration: 4000,
        });
        return;
    }
    const nextTotal = items.reduce((s, i) => s + Number(i.price || 0), 0) + Number(pack.price || 0);
    if (nextTotal > maxTotal) {
        ElNotification({
            title: "Лимит корзины",
            message: `Сумма корзины не может превышать ${maxTotal.toLocaleString("ru-RU")} ₽.`,
            type: "warning",
            duration: 4000,
        });
        return;
    }
    items.push({
        pack_id: pack.id,
        title: pack.title,
        price: pack.price,
        cover_url: pack.cover_url ?? null,
        idol_id: pack.idol_id ?? null,
        idol_name: pack.idol_name ?? null,
    });
}

function openAuth(tab) {
    authModalTab.value = tab;
    showAuthModal.value = true;
}

function openChatWith(userId) {
    chatPanel.value?.startWith(userId);
}

function handleOpenOrderEvent(e) {
    openOrder(e.detail);
}

function openOrder(orderId) {
    cartOpen.value = false;
    chatOpen.value = true;
    chatPanel.value?.openOrder(orderId);
}

function openConversation(conversationId) {
    cartOpen.value = false;
    chatOpen.value = true;
    chatPanel.value?.startConversation(conversationId);
}

function addToCart(service, idol) {
    const sc = cart.value.services;
    // If cart has items from a different idol — clear and start fresh
    if (sc.idol_id && sc.idol_id !== idol.id) {
        cart.value.services = {
            idol_id: idol.id,
            idol_name: idol.name,
            idol_avatar: idol.avatar_url ?? null,
            items: [],
        };
    } else if (!sc.idol_id) {
        sc.idol_id = idol.id;
        sc.idol_name = idol.name;
        sc.idol_avatar = idol.avatar_url ?? null;
    }

    const maxOrderTotal = Number(page.props.payment_limits?.order_max_total ?? 50000);
    const currentOrderSum = cart.value.services.items.reduce(
        (s, i) => s + Number(i.price || 0) * Number(i.quantity || 1),
        0,
    );
    if (currentOrderSum + Number(service.price || 0) > maxOrderTotal) {
        ElNotification({
            title: "Лимит заказа",
            message: `Сумма одного заказа не может превышать ${maxOrderTotal.toLocaleString("ru-RU")} ₽.`,
            type: "warning",
            duration: 4000,
        });
        return;
    }

    const existing = cart.value.services.items.find(
        (i) => i.service_id === service.id,
    );
    if (existing) {
        existing.quantity = (existing.quantity || 1) + 1;
    } else {
        cart.value.services.items.push({
            service_id: service.id,
            name: service.name,
            price: service.price,
            quantity: 1,
            time_unit: service.time_unit ?? null,
        });
    }
}

provide("openAuth", openAuth);
provide("openChatWith", openChatWith);
provide("openConversation", openConversation);
provide("openOrder", openOrder);
provide("addToCart", addToCart);
provide("addToContentCart", addToContentCart);
provide("cart", cart);
provide("openCart", (tab = "services") => {
    cartInitialTab.value = tab;
    cartOpen.value = true;
});

// ── Global online presence ────────────────────────────────
const onlineUserIds = ref([]);
provide("onlineUserIds", onlineUserIds);

// ── Global listeners ──────────────────────────────────────
let msgChannel = null;
let onlineChannel = null;

function handleWalletUpdated(e) {
    if (page.props.auth?.user) {
        if (!page.props.auth.user.wallet) {
            page.props.auth.user.wallet = {};
        }
        if (e.pink_balance !== undefined) {
            page.props.auth.user.wallet.pink_balance = Number(e.pink_balance);
        }
        if (e.pink_held_balance !== undefined) {
            page.props.auth.user.wallet.pink_held_balance = Number(e.pink_held_balance);
        }
        if (e.pink_total_balance !== undefined) {
            page.props.auth.user.wallet.pink_total_balance = Number(e.pink_total_balance);
        }
    }
    window.dispatchEvent(new CustomEvent("notalone:wallet-updated", { detail: e }));
}

onMounted(() => {
    if (user.value && window.Echo) {
        msgChannel = window.Echo.private(
            `App.Models.User.${user.value.id}`,
        )
            .listen(".message.received", () => {
                router.reload({ only: ["has_unread_messages"] });
            })
            .listen(".wallet.updated", handleWalletUpdated);

        onlineChannel = window.Echo.join("presence-online")
            .here((members) => {
                onlineUserIds.value = members.map((m) => m.id);
            })
            .joining((member) => {
                if (!onlineUserIds.value.includes(member.id)) {
                    onlineUserIds.value.push(member.id);
                }
            })
            .leaving((member) => {
                onlineUserIds.value = onlineUserIds.value.filter(
                    (id) => id !== member.id,
                );
            });
    }
});
function handleUserBannedEvent() {
    ElNotification({
        duration: 5000,
        position: "top-right",
        offset: 70,
        customClass: "app-notif app-notif--warn",
        showClose: true,
        message: __("layout.banned_error"),
    });
}

onMounted(() => {
    window.addEventListener("scroll", handleScroll, { passive: true });
    handleScroll();
    window.addEventListener("notalone:open-order", handleOpenOrderEvent);
    window.addEventListener("notalone:user-banned", handleUserBannedEvent);
    window.addEventListener("notalone:toggle-chat", handleToggleChatEvent);
    window.addEventListener("notalone:toggle-sidebar", handleToggleSidebarEvent);

    if ("serviceWorker" in navigator) {
        let refreshing = false;
        navigator.serviceWorker.addEventListener("controllerchange", () => {
            if (refreshing) return;
            refreshing = true;
            pwaUpdateAvailable.value = true;
        });
    }
});

onUnmounted(() => {
    window.removeEventListener("scroll", handleScroll);
    window.removeEventListener("notalone:open-order", handleOpenOrderEvent);
    window.removeEventListener("notalone:user-banned", handleUserBannedEvent);
    window.removeEventListener("notalone:toggle-chat", handleToggleChatEvent);
    window.removeEventListener("notalone:toggle-sidebar", handleToggleSidebarEvent);
    if (msgChannel) {
        msgChannel.stopListening(".message.received");
        msgChannel.stopListening(".wallet.updated");
    }
    if (window.Echo) window.Echo.leave("presence-online");
});

</script>

<template>
    <ImpersonateBanner />
    <LocaleLoader />
    <PwaUpdateModal :show="pwaUpdateAvailable" />
    <StrikeAlertModal />
    <IdolNpdUnavailableModal />
    <div class="app-wrap">
        <header class="app-header" :class="{ 'app-header--scrolled': isScrolled }">
            <Link href="/" class="app-logo">
                <img
                    src="/app-logo-v4.webp"
                    alt="Not Alone"
                    width="66"
                    height="44"
                    decoding="sync"
                    fetchpriority="high"
                    class="app-logo__img"
                />
            </Link>

            <div class="header-right">
                <CartIcon
                    v-if="user"
                    id="tour-cart"
                    :cart="cart"
                    :active="cartOpen"
                    @click="onCartClick"
                />
                <ChatButton
                    v-if="user"
                    id="tour-chat"
                    :active="chatOpen"
                    @click="onChatClick"
                />
                <NotificationBell v-if="user" id="tour-notifications" />

                <template v-if="user">
                    <div
                        id="tour-user-chip"
                        class="user-chip"
                        role="button"
                        tabindex="0"
                        :title="__('common.profile')"
                        @click="sidebarOpen = true"
                        @keydown.enter.self="sidebarOpen = true"
                        @keydown.space.self.prevent="sidebarOpen = true"
                    >
                        <div class="user-avatar-wrap">
                            <div
                                class="user-avatar"
                                :class="{ 'is-male': user.gender === 'male' }"
                            >
                                <template v-if="user.avatar_url">
                                    <div
                                        v-if="!avatarLoaded"
                                        class="user-avatar__shimmer"
                                    />
                                    <img
                                        :src="user.avatar_url"
                                        class="user-avatar__img"
                                        :class="{
                                            'user-avatar__img--loaded':
                                                avatarLoaded,
                                        }"
                                        :alt="__('common.avatar')"
                                        @load="avatarLoaded = true"
                                    />
                                </template>
                                <span v-else class="user-avatar__initials">{{
                                    initials
                                }}</span>
                            </div>
                            <img
                                v-if="user.active_frame_url || user.active_frame?.image_url"
                                :src="user.active_frame_url || user.active_frame.image_url"
                                class="applayout-active-frame"
                                alt=""
                            />
                        </div>

                        <div class="user-chip__info">
                            <span class="user-name" :title="user.name">{{ user.name }}</span>
                        </div>
                    </div>
                </template>
                <template v-else>
                    <button
                        @click="openAuth('login')"
                        class="guest-btn guest-btn--outline"
                    >
                        {{ __("common.login") }}
                    </button>
                    <button
                        @click="openAuth('register')"
                        class="guest-btn guest-btn--outline"
                    >
                        {{ __("common.register") }}
                    </button>
                </template>
            </div>
        </header>

        <main class="app-main">
            <slot />
        </main>

        <SiteFooter />
        <CookieBanner />

        <AuthModal
            :show="showAuthModal"
            :initial-tab="authModalTab"
            @close="showAuthModal = false"
        />
        <CartDropdown
            v-if="user"
            ref="cartDropdown"
            v-model="cartOpen"
            :cart="cart"
            :initial-tab="cartInitialTab"
            @clear-services="
                cart.services = {
                    idol_id: null,
                    idol_name: '',
                    idol_avatar: null,
                    items: [],
                }
            "
            @clear-content="cart.content.items = []"
            @remove-service="(idx) => cart.services.items.splice(idx, 1)"
            @remove-content="(idx) => cart.content.items.splice(idx, 1)"
            @change-quantity="
                (idx, delta) => {
                    const q = (cart.services.items[idx].quantity || 1) + delta;
                    cart.services.items[idx].quantity = Math.max(1, q);
                }
            "
        />
        <ChatPanel v-if="user" ref="chatPanel" v-model="chatOpen" />
        <UserSidebar
            v-if="user"
            v-model="sidebarOpen"
            :user="user"
            :is-idol="isIdol"
            :rating="user?.rating"
        />
    </div>
</template>
