<script setup>
import { ref, shallowRef, markRaw, computed, provide, watch, nextTick, onMounted, onUnmounted } from "vue";
import { Link, usePage, router } from "@inertiajs/vue3";
import { ElNotification } from "element-plus";
import NotificationBell from "@/Components/NotificationBell.vue";
import ChatButton from "@/Components/Chat/ChatButton.vue";
import CartIcon from "@/Components/Cart/CartIcon.vue";
import LocaleLoader from "@/Components/LocaleLoader.vue";
import PwaUpdateModal from "@/Components/PwaUpdateModal.vue";
import StrikeAlertModal from "@/Components/Site/StrikeAlertModal.vue";
import IdolNpdUnavailableModal from "@/Components/Common/IdolNpdUnavailableModal.vue";
import IdolWelcomeModal from "@/Components/Idol/IdolWelcomeModal.vue";
import ModerationModal from "@/Components/Site/ModerationModal.vue";
import ImpersonateBanner from "@/Components/ImpersonateBanner.vue";
import SiteFooter from "@/Components/Site/SiteFooter.vue";
import CookieBanner from "@/Components/Site/CookieBanner.vue";
import { useTranslations } from "@/composables/useTranslations";
import { useModerationModal } from "@/composables/useModerationModal";

// ── Cached lazy loaders (prefetched on hover/focus) ───────
let chatPanelPromise = null;
let cartDropdownPromise = null;
let userSidebarPromise = null;

const ChatPanelComp = shallowRef(null);
const CartDropdownComp = shallowRef(null);
const UserSidebarComp = shallowRef(null);

function loadChatPanel() {
    if (!chatPanelPromise) {
        chatPanelPromise = import("@/Components/Chat/ChatPanel.vue").then((m) => {
            ChatPanelComp.value = markRaw(m.default ?? m);
            return ChatPanelComp.value;
        });
    }
    return chatPanelPromise;
}

function loadCartDropdown() {
    if (!cartDropdownPromise) {
        cartDropdownPromise = import("@/Components/Cart/CartDropdown.vue").then((m) => {
            CartDropdownComp.value = markRaw(m.default ?? m);
            return CartDropdownComp.value;
        });
    }
    return cartDropdownPromise;
}

function loadUserSidebar() {
    if (!userSidebarPromise) {
        userSidebarPromise = import("@/Components/UserSidebar.vue").then((m) => {
            UserSidebarComp.value = markRaw(m.default ?? m);
            return UserSidebarComp.value;
        });
    }
    return userSidebarPromise;
}

function waitTwoFrames() {
    if (typeof requestAnimationFrame === "undefined") {
        return Promise.resolve();
    }
    return new Promise((resolve) => {
        requestAnimationFrame(() => requestAnimationFrame(resolve));
    });
}

const { __ } = useTranslations();
const {
    state: moderationModalState,
    openModerationModalFromFlash,
    closeModerationModal,
} = useModerationModal();

const page = usePage();
watch(
    () => [page.props.flash?.moderation_submitted, page.props.flash?.token],
    ([payload, token]) => {
        if (payload) {
            nextTick(() => openModerationModalFromFlash(payload, token));
        }
    },
    { immediate: true },
);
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

const chatOpen = ref(false);
const chatMounted = ref(false);
const chatLoading = ref(false);
const chatPanel = ref(null);
const cartOpen = ref(false);
const cartMounted = ref(false);
const cartLoading = ref(false);
const cartDropdown = ref(null);
const cartInitialTab = ref("services");
const sidebarOpen = ref(false);
const sidebarMounted = ref(false);
const sidebarLoading = ref(false);
const pwaUpdateAvailable = ref(false);
const isScrolled = ref(false);

async function openAsyncPanel({ compRef, load, mountedRef, openRef, loadingRef, shouldOpen }) {
    const wasMounted = Boolean(mountedRef.value && compRef.value);

    if (!compRef.value) {
        const timer = setTimeout(() => {
            loadingRef.value = true;
        }, 120);

        try {
            await load();
        } finally {
            clearTimeout(timer);
            loadingRef.value = false;
        }
    }

    if (!shouldOpen()) {
        return;
    }

    mountedRef.value = true;

    if (!wasMounted) {
        // Always mount closed first and wait 2 paint frames so <Transition> animates on first open
        await nextTick();
        await waitTwoFrames();
    }

    if (shouldOpen()) {
        openRef.value = true;
    }
}

let chatPendingOpen = false;
let cartPendingOpen = false;
let sidebarPendingOpen = false;

function handleScroll() {
    isScrolled.value = window.scrollY > 10;
}

function handleToggleChatEvent(e) {
    cartPendingOpen = false;
    cartOpen.value = false;
    if (e.detail) {
        chatPendingOpen = true;
        openAsyncPanel({
            compRef: ChatPanelComp,
            load: loadChatPanel,
            mountedRef: chatMounted,
            openRef: chatOpen,
            loadingRef: chatLoading,
            shouldOpen: () => chatPendingOpen,
        });
    } else {
        chatPendingOpen = false;
        chatOpen.value = false;
    }
}
function handleToggleSidebarEvent(e) {
    if (e.detail) {
        sidebarPendingOpen = true;
        openAsyncPanel({
            compRef: UserSidebarComp,
            load: loadUserSidebar,
            mountedRef: sidebarMounted,
            openRef: sidebarOpen,
            loadingRef: sidebarLoading,
            shouldOpen: () => sidebarPendingOpen,
        });
    } else {
        sidebarPendingOpen = false;
        sidebarOpen.value = false;
    }
}

function onCartClick() {
    if (cartOpen.value || cartPendingOpen) {
        cartPendingOpen = false;
        cartOpen.value = false;
        return;
    }
    chatPendingOpen = false;
    if (chatOpen.value) chatPanel.value?.silentClose?.();
    cartPendingOpen = true;
    openAsyncPanel({
        compRef: CartDropdownComp,
        load: loadCartDropdown,
        mountedRef: cartMounted,
        openRef: cartOpen,
        loadingRef: cartLoading,
        shouldOpen: () => cartPendingOpen,
    });
}

function onChatClick() {
    if (chatOpen.value || chatPendingOpen) {
        chatPendingOpen = false;
        chatOpen.value = false;
        return;
    }
    cartPendingOpen = false;
    if (cartOpen.value) cartDropdown.value?.silentClose?.();
    chatPendingOpen = true;
    openAsyncPanel({
        compRef: ChatPanelComp,
        load: loadChatPanel,
        mountedRef: chatMounted,
        openRef: chatOpen,
        loadingRef: chatLoading,
        shouldOpen: () => chatPendingOpen,
    });
}

function onSidebarOpen() {
    if (sidebarOpen.value || sidebarPendingOpen) {
        sidebarPendingOpen = false;
        sidebarOpen.value = false;
        return;
    }
    sidebarPendingOpen = true;
    openAsyncPanel({
        compRef: UserSidebarComp,
        load: loadUserSidebar,
        mountedRef: sidebarMounted,
        openRef: sidebarOpen,
        loadingRef: sidebarLoading,
        shouldOpen: () => sidebarPendingOpen,
    });
}

watch(chatOpen, (val) => {
    if (!val) chatPendingOpen = false;
});
watch(cartOpen, (val) => {
    if (!val) cartPendingOpen = false;
});
watch(sidebarOpen, (val) => {
    if (!val) sidebarPendingOpen = false;
});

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

async function invokeChatMethod(method, ...args) {
    const wasMounted = Boolean(chatMounted.value && ChatPanelComp.value);

    if (!ChatPanelComp.value) {
        const timer = setTimeout(() => {
            chatLoading.value = true;
        }, 120);
        try {
            await loadChatPanel();
        } finally {
            clearTimeout(timer);
            chatLoading.value = false;
        }
    }

    chatMounted.value = true;
    if (!wasMounted) {
        await nextTick();
        await waitTwoFrames();
    } else {
        await nextTick();
    }

    // Wait briefly until component mounts and exposes methods
    for (let i = 0; i < 40; i++) {
        if (typeof chatPanel.value?.[method] === "function") {
            return chatPanel.value[method](...args);
        }
        await new Promise((resolve) => setTimeout(resolve, 25));
    }
}

function openChatWith(userId) {
    cartPendingOpen = false;
    cartOpen.value = false;
    chatPendingOpen = true;
    invokeChatMethod("startWith", userId);
}

function handleOpenOrderEvent(e) {
    openOrder(e.detail);
}

function openOrder(orderId) {
    cartPendingOpen = false;
    cartOpen.value = false;
    chatPendingOpen = true;
    invokeChatMethod("openOrder", orderId);
}

function openConversation(conversationId) {
    cartPendingOpen = false;
    cartOpen.value = false;
    chatPendingOpen = true;
    invokeChatMethod("startConversation", conversationId);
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

provide("openChatWith", openChatWith);
provide("openConversation", openConversation);
provide("openOrder", openOrder);
provide("addToCart", addToCart);
provide("addToContentCart", addToContentCart);
provide("cart", cart);
provide("openCart", (tab = "services") => {
    cartInitialTab.value = tab;
    chatPendingOpen = false;
    if (chatOpen.value) chatPanel.value?.silentClose?.();
    cartPendingOpen = true;
    openAsyncPanel({
        compRef: CartDropdownComp,
        load: loadCartDropdown,
        mountedRef: cartMounted,
        openRef: cartOpen,
        loadingRef: cartLoading,
        shouldOpen: () => cartPendingOpen,
    });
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
    <IdolWelcomeModal />
    <ModerationModal
        :show="moderationModalState.show"
        :title="moderationModalState.title"
        :message="moderationModalState.message"
        :chat-note="moderationModalState.chatNote"
        :show-chat-note="moderationModalState.showChatNote"
        :confirm-text="moderationModalState.confirmText"
        :tone="moderationModalState.tone"
        @close="closeModerationModal"
    />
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
                    :loading="cartLoading"
                    @mouseenter="loadCartDropdown"
                    @focusin="loadCartDropdown"
                    @click="onCartClick"
                />
                <ChatButton
                    v-if="user"
                    id="tour-chat"
                    :active="chatOpen"
                    :loading="chatLoading"
                    @mouseenter="loadChatPanel"
                    @focusin="loadChatPanel"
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
                        @mouseenter="loadUserSidebar"
                        @focusin="loadUserSidebar"
                        @click="onSidebarOpen"
                        @keydown.enter.self="onSidebarOpen"
                        @keydown.space.self.prevent="onSidebarOpen"
                    >
                        <div class="user-avatar-wrap">
                            <div
                                class="user-avatar"
                                :class="{ 'is-male': user.gender === 'male' }"
                            >
                                <span v-if="sidebarLoading" class="user-avatar__spinner" aria-hidden="true"></span>
                                <template v-else-if="user.avatar_url">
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
            </div>
        </header>

        <main class="app-main">
            <slot />
        </main>

        <SiteFooter />
        <CookieBanner />

        <component
            :is="CartDropdownComp"
            v-if="user && cartMounted && CartDropdownComp"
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
        <component
            :is="ChatPanelComp"
            v-if="user && chatMounted && ChatPanelComp"
            ref="chatPanel"
            v-model="chatOpen"
        />
        <component
            :is="UserSidebarComp"
            v-if="user && sidebarMounted && UserSidebarComp"
            v-model="sidebarOpen"
            :user="user"
            :is-idol="isIdol"
            :rating="user?.rating"
        />
    </div>
</template>
