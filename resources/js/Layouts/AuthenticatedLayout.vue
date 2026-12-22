<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Link, usePage, router } from '@inertiajs/vue3';
import AiOmzetChatBox from '@/Components/AiOmzetChatBox.vue';
import {
    LayoutDashboard,
    ShoppingCart,
    Package,
    Tags,
    Boxes,
    Truck,
    ShoppingBasket,
    History,
    BarChart3,
    Users,
    UserCheck,
    Activity,
    Clock,
    Wallet,
    LogOut,
    Menu,
    X,
    Store,
    CheckCircle2,
    AlertCircle,
    AlertTriangle,
    Bell,
    ChevronRight,
} from 'lucide-vue-next';

const page = usePage();
const user = computed(() => page.props.auth?.user);
const isAdmin = computed(() => user.value?.role === 'admin');
const stockAlerts = computed(() => page.props.stockAlerts);
const totalAlertCount = computed(() =>
    (stockAlerts.value?.low_stock_count || 0) + (stockAlerts.value?.out_of_stock_count || 0)
);
const mobileOpen = ref(false);
const showAlertPopover = ref(false);
const notifWrapperRef = ref(null);

const handleOutsideClick = (e) => {
    if (showAlertPopover.value && notifWrapperRef.value && !notifWrapperRef.value.contains(e.target)) {
        showAlertPopover.value = false;
    }
};

onMounted(() => document.addEventListener('click', handleOutsideClick));
onBeforeUnmount(() => document.removeEventListener('click', handleOutsideClick));

const toast = ref({ visible: false, type: 'success', message: '' });
let toastTimer = null;

const showToast = (type, message) => {
    toast.value = { visible: true, type, message };
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => {
        toast.value.visible = false;
    }, 6000);
};

watch(
    () => [page.props.flash?.success, page.props.flash?.error, page.props.flash?.warning],
    ([success, error, warning]) => {
        if (error) showToast('error', error);
        else if (warning) showToast('warning', warning);
        else if (success) showToast('success', success);
    },
    { immediate: true }
);

const navGroups = computed(() => {
    if (isAdmin.value) {
        return [
            {
                title: 'Utama',
                items: [
                    { label: 'Dashboard', href: route('dashboard'), active: route().current('dashboard'), icon: LayoutDashboard },
                    { label: 'Kasir (POS)', href: route('pos.index'), active: route().current('pos.*'), icon: ShoppingCart },
                ],
            },
            {
                title: 'Operasional Toko',
                items: [
                    { label: 'Pencatatan', href: route('transactions.index'), active: route().current('transactions.*'), icon: History },
                    { label: 'Pelanggan', href: route('customers.index'), active: route().current('customers.*'), icon: UserCheck },
                    { label: 'Shift Kasir', href: route('shifts.index'), active: route().current('shifts.*'), icon: Clock },
                    { label: 'Pengeluaran Kas', href: route('expenses.index'), active: route().current('expenses.*'), icon: Wallet },
                ],
            },
            {
                title: 'Inventaris & Suplai',
                items: [
                    { label: 'Produk', href: route('products.index'), active: route().current('products.*'), icon: Package },
                    { label: 'Kategori', href: route('categories.index'), active: route().current('categories.*'), icon: Tags },
                    { label: 'Stok', href: route('stocks.index'), active: route().current('stocks.*'), icon: Boxes, badge: totalAlertCount.value },
                    { label: 'Supplier', href: route('suppliers.index'), active: route().current('suppliers.*'), icon: Truck },
                    { label: 'Pembelian', href: route('purchases.index'), active: route().current('purchases.*'), icon: ShoppingBasket },
                ],
            },
            {
                title: 'Laporan & Sistem',
                items: [
                    { label: 'Laporan', href: route('reports.index'), active: route().current('reports.*'), icon: BarChart3 },
                    { label: 'Pengguna', href: route('users.index'), active: route().current('users.*'), icon: Users },
                    { label: 'Activity Log', href: route('activity-logs.index'), active: route().current('activity-logs.*'), icon: Activity },
                ],
            },
        ];
    }

    return [
        {
            title: 'Kasir',
            items: [
                { label: 'Dashboard Kasir', href: route('kasir.dashboard'), active: route().current('kasir.dashboard'), icon: LayoutDashboard },
                { label: 'Kasir (POS)', href: route('pos.index'), active: route().current('pos.*'), icon: ShoppingCart },
            ],
        },
        {
            title: 'Operasional',
            items: [
                { label: 'Pencatatan', href: route('transactions.index'), active: route().current('transactions.*'), icon: History },
                { label: 'Pelanggan', href: route('customers.index'), active: route().current('customers.*'), icon: UserCheck },
                { label: 'Informasi Stok', href: route('stock-info.index'), active: route().current('stock-info.*'), icon: Boxes, badge: totalAlertCount.value },
                { label: 'Shift Kasir', href: route('shifts.index'), active: route().current('shifts.*'), icon: Clock },
                { label: 'Pengeluaran Kas', href: route('expenses.index'), active: route().current('expenses.*'), icon: Wallet },
            ],
        },
    ];
});

const logout = () => {
    router.post(route('logout'));
};

const userInitials = computed(() => {
    const name = (user.value?.name || 'U').replace(/[^a-zA-Z\s]/g, ' ');
    return name
        .split(' ')
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase() || '')
        .join('') || 'U';
});
</script>

<template>
    <div class="min-h-screen bg-[#F8FAFC] text-[#111827] flex">
        <!-- Toast Notification (70% Clean White, 20% Emerald/Slate, 10% Accent) -->
        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0 translate-y-2 scale-95"
            enter-to-class="opacity-100 translate-y-0 scale-100"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="opacity-100 translate-y-0 scale-100"
            leave-to-class="opacity-0 translate-y-2 scale-95"
        >
            <div
                v-if="toast.visible"
                class="no-print fixed top-5 right-5 z-50 max-w-sm w-full bg-white rounded-2xl shadow-xl border border-[#E2E8F0] p-3.5 flex items-center gap-3"
            >
                <div
                    class="w-9 h-9 rounded-xl flex items-center justify-center shrink-0"
                    :class="toast.type === 'error' ? 'bg-red-50 text-red-600' : toast.type === 'warning' ? 'bg-amber-50 text-[#F59E0B]' : 'bg-emerald-50 text-[#059669]'"
                >
                    <AlertCircle v-if="toast.type === 'error'" class="w-5 h-5" />
                    <AlertTriangle v-else-if="toast.type === 'warning'" class="w-5 h-5" />
                    <CheckCircle2 v-else class="w-5 h-5" />
                </div>
                <div class="flex-1 text-sm font-semibold text-[#0F172A] leading-snug">{{ toast.message }}</div>
                <button @click="toast.visible = false" class="p-1.5 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 transition">
                    <X class="w-4 h-4" />
                </button>
            </div>
        </Transition>

        <!-- Desktop Left Sidebar (280px - 290px) -->
        <aside class="no-print hidden lg:flex lg:flex-col lg:w-[280px] xl:w-[290px] lg:fixed lg:inset-y-0 bg-white border-r border-[#E2E8F0] z-30">
            <!-- Brand -->
            <div class="h-[76px] px-5 border-b border-slate-100 flex items-center shrink-0">
                <Link :href="isAdmin ? route('dashboard') : route('kasir.dashboard')" class="flex items-center gap-3.5 w-full">
                    <div class="w-11 h-11 rounded-xl bg-gradient-to-br from-[#059669] to-teal-600 flex items-center justify-center text-white shadow-sm shrink-0">
                        <Store class="w-6 h-6" />
                    </div>
                    <div class="min-w-0">
                        <div class="font-extrabold text-[#111827] text-xl leading-tight tracking-tight">My Omzet</div>
                        <div class="text-[13px] font-semibold text-[#059669] mt-0.5">Toko Firman</div>
                    </div>
                </Link>
            </div>

            <!-- Nav Groups -->
            <nav class="sidebar-scroll flex-1 overflow-y-auto px-4 py-5 space-y-6">
                <div v-for="group in navGroups" :key="group.title" class="space-y-1.5">
                    <div class="px-4 pb-1 text-xs font-bold uppercase tracking-wider text-slate-400">
                        {{ group.title }}
                    </div>
                    <Link
                        v-for="item in group.items"
                        :key="item.label"
                        :href="item.href"
                        :class="[
                            'flex items-center gap-3.5 px-4 py-3 rounded-xl text-base font-semibold transition-all duration-150',
                            item.active
                                ? 'bg-[#059669] text-white shadow-sm shadow-emerald-600/25'
                                : 'text-slate-700 hover:bg-slate-100 hover:text-[#111827]',
                        ]"
                    >
                        <component
                            :is="item.icon"
                            :class="['w-[22px] h-[22px] shrink-0', item.active ? 'text-white' : 'text-slate-500']"
                        />
                        <span class="whitespace-nowrap flex-1">{{ item.label }}</span>
                        <span
                            v-if="item.badge > 0"
                            :class="item.active ? 'bg-white text-[#059669]' : 'bg-amber-100 text-amber-800'"
                            class="px-2.5 py-0.5 rounded-full text-xs font-bold shrink-0"
                        >
                            {{ item.badge }}
                        </span>
                    </Link>
                </div>
            </nav>

            <!-- Sidebar Footer -->
            <div class="p-4 border-t border-[#E2E8F0] bg-slate-50/80 shrink-0">
                <div class="flex items-center gap-3">
                    <div class="w-11 h-11 rounded-xl bg-emerald-100 text-[#059669] font-extrabold text-[15px] flex items-center justify-center shrink-0">
                        {{ userInitials }}
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="text-[15px] font-bold text-[#111827] truncate">{{ user?.name }}</div>
                        <div class="text-xs font-medium text-[#64748B]">
                            {{ isAdmin ? 'Pemilik Toko' : 'Petugas Kasir' }}
                        </div>
                    </div>
                </div>
                <button
                    type="button"
                    @click="logout"
                    class="mt-3.5 w-full flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl border border-[#E2E8F0] bg-white text-slate-700 hover:text-red-600 hover:border-red-200 hover:bg-red-50 text-[15px] font-semibold transition-colors"
                >
                    <LogOut class="w-[18px] h-[18px]" />
                    <span>Keluar</span>
                </button>
            </div>
        </aside>

        <!-- Mobile / Tablet Drawer Overlay -->
        <div
            v-if="mobileOpen"
            class="no-print lg:hidden fixed inset-0 z-50 flex"
        >
            <div
                class="fixed inset-0 bg-slate-900/50 backdrop-blur-[1px]"
                @click="mobileOpen = false"
            ></div>
            <aside class="relative w-[272px] max-w-[85vw] bg-white h-full flex flex-col shadow-2xl z-10">
                <div class="h-16 px-4 border-b border-slate-100 flex items-center justify-between shrink-0">
                    <Link
                        :href="isAdmin ? route('dashboard') : route('kasir.dashboard')"
                        @click="mobileOpen = false"
                        class="flex items-center gap-2.5"
                    >
                        <div class="w-9 h-9 rounded-xl bg-gradient-to-br from-[#059669] to-teal-600 flex items-center justify-center text-white shadow-sm">
                            <Store class="w-5 h-5" />
                        </div>
                        <div>
                            <div class="font-extrabold text-[#111827] text-base leading-tight">My Omzet</div>
                            <div class="text-xs font-semibold text-[#059669]">Toko Firman</div>
                        </div>
                    </Link>
                    <button
                        type="button"
                        @click="mobileOpen = false"
                        class="p-2 rounded-xl text-slate-500 hover:bg-slate-100"
                    >
                        <X class="w-5 h-5" />
                    </button>
                </div>

                <nav class="flex-1 overflow-y-auto px-4 py-4 space-y-5">
                    <div v-for="group in navGroups" :key="group.title" class="space-y-1.5">
                        <div class="px-3 text-xs font-bold uppercase tracking-wider text-slate-400">
                            {{ group.title }}
                        </div>
                        <Link
                            v-for="item in group.items"
                            :key="item.label"
                            :href="item.href"
                            @click="mobileOpen = false"
                            :class="[
                                'flex items-center gap-3.5 px-3.5 py-2.5 rounded-xl text-[15px] font-semibold transition-colors',
                                item.active
                                    ? 'bg-[#059669] text-white shadow-sm'
                                    : 'text-slate-700 hover:bg-slate-100 hover:text-[#111827]',
                            ]"
                        >
                            <component
                                :is="item.icon"
                                :class="['w-5 h-5 shrink-0', item.active ? 'text-white' : 'text-slate-500']"
                            />
                            <span class="flex-1">{{ item.label }}</span>
                            <span
                                v-if="item.badge > 0"
                                :class="item.active ? 'bg-white text-[#059669]' : 'bg-amber-100 text-amber-800'"
                                class="px-2.5 py-0.5 rounded-full text-xs font-bold shrink-0"
                            >
                                {{ item.badge }}
                            </span>
                        </Link>
                    </div>
                </nav>

                <div class="p-4 border-t border-[#E2E8F0] bg-slate-50/80 shrink-0">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-emerald-100 text-[#059669] font-extrabold text-sm flex items-center justify-center shrink-0">
                            {{ userInitials }}
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="text-sm font-bold text-[#111827] truncate">{{ user?.name }}</div>
                            <div class="text-xs font-medium text-[#64748B]">
                                {{ isAdmin ? 'Pemilik Toko' : 'Petugas Kasir' }}
                            </div>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="logout"
                        class="mt-3 w-full flex items-center justify-center gap-2 px-3.5 py-2.5 rounded-xl border border-red-200 bg-red-50 text-red-600 hover:bg-red-100 text-sm font-semibold transition-colors"
                    >
                        <LogOut class="w-4 h-4" />
                        <span>Keluar</span>
                    </button>
                </div>
            </aside>
        </div>

        <!-- Main Content Wrapper (Primary 70%: #F8FAFC canvas + #FFFFFF cards) -->
        <div class="flex-1 flex flex-col lg:pl-[280px] xl:pl-[290px] min-w-0">
            <!-- Unified Top Header (Mobile + Desktop Notification Center) -->
            <header class="no-print bg-white/95 backdrop-blur border-b border-[#E2E8F0] sticky top-0 z-30">
                <div class="px-4 sm:px-6 lg:px-8 h-16 lg:h-[76px] flex items-center justify-between gap-4 max-w-[1600px] mx-auto">
                    <div class="flex items-center gap-3 min-w-0">
                        <button
                            type="button"
                            @click="mobileOpen = !mobileOpen"
                            class="lg:hidden p-2 rounded-xl text-slate-600 hover:bg-slate-100 border border-[#E2E8F0]"
                            aria-label="Buka Menu"
                        >
                            <Menu class="w-5 h-5" />
                        </button>

                        <Link :href="isAdmin ? route('dashboard') : route('kasir.dashboard')" class="lg:hidden flex items-center gap-2.5">
                            <div class="w-9 h-9 rounded-xl bg-[#059669] flex items-center justify-center text-white shadow-sm">
                                <Store class="w-5 h-5" />
                            </div>
                            <span class="font-extrabold text-[#0F172A] text-base tracking-tight">My Omzet</span>
                        </Link>

                        <div class="hidden lg:flex items-center gap-2.5 text-sm">
                            <span class="px-3 py-1 rounded-full bg-emerald-50 text-[#059669] font-bold border border-emerald-200/80">
                                Toko Firman
                            </span>
                            <span class="text-slate-400">•</span>
                            <span class="text-slate-600 font-medium">
                                {{ isAdmin ? 'Panel Pemilik Toko' : 'Panel Kasir POS' }}
                            </span>
                        </div>
                    </div>

                    <!-- Right Actions: Sleek Notification Bell (Accent 10% Amber) -->
                    <div class="flex items-center gap-3" ref="notifWrapperRef">
                        <div class="relative">
                            <button
                                type="button"
                                @click.stop="showAlertPopover = !showAlertPopover"
                                class="relative flex items-center gap-2 px-3.5 py-2 rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] hover:bg-white text-slate-700 hover:text-[#0F172A] transition shadow-sm"
                                aria-label="Notifikasi Stok"
                            >
                                <Bell class="w-5 h-5" :class="totalAlertCount > 0 ? 'text-[#F59E0B]' : 'text-slate-500'" />
                                <span class="hidden sm:inline text-sm font-semibold">Notifikasi</span>
                                <span
                                    v-if="totalAlertCount > 0"
                                    class="px-2 py-0.5 rounded-full text-xs font-extrabold bg-[#F59E0B] text-slate-950 leading-none"
                                >
                                    {{ totalAlertCount }}
                                </span>
                            </button>

                            <!-- Sleek Notification Popover -->
                            <Transition
                                enter-active-class="transition duration-150 ease-out"
                                enter-from-class="opacity-0 translate-y-2 scale-95"
                                enter-to-class="opacity-100 translate-y-0 scale-100"
                                leave-active-class="transition duration-100 ease-in"
                                leave-from-class="opacity-100 translate-y-0 scale-100"
                                leave-to-class="opacity-0 translate-y-2 scale-95"
                            >
                                <div
                                    v-if="showAlertPopover"
                                    class="absolute right-0 top-full mt-2.5 w-[calc(100vw-2rem)] sm:w-[400px] bg-white rounded-2xl border border-[#E2E8F0] shadow-2xl overflow-hidden z-50"
                                >
                                    <div class="px-4 py-3.5 border-b border-slate-100 flex items-center justify-between bg-[#F8FAFC]">
                                        <div class="flex items-center gap-2">
                                            <Bell class="w-4 h-4 text-[#F59E0B]" />
                                            <span class="font-bold text-sm text-[#0F172A]">Pusat Notifikasi Stok</span>
                                        </div>
                                        <button
                                            type="button"
                                            @click="showAlertPopover = false"
                                            class="p-1 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-200/60"
                                        >
                                            <X class="w-4 h-4" />
                                        </button>
                                    </div>

                                    <div class="p-4 max-h-[360px] overflow-y-auto space-y-4 text-[13px]">
                                        <div v-if="totalAlertCount === 0" class="py-6 text-center text-slate-500">
                                            <CheckCircle2 class="w-8 h-8 text-[#059669] mx-auto mb-2" />
                                            <div class="font-semibold text-[#0F172A]">Semua Stok Aman</div>
                                            <div class="text-xs text-slate-400 mt-0.5">Tidak ada produk menipis atau habis.</div>
                                        </div>

                                        <template v-else>
                                            <div v-if="stockAlerts.out_of_stock_count > 0">
                                                <div class="font-bold text-red-700 mb-2 flex items-center gap-1.5 text-xs uppercase tracking-wider">
                                                    <AlertCircle class="w-4 h-4 text-red-500" />
                                                    <span>Stok Habis ({{ stockAlerts.out_of_stock_count }})</span>
                                                </div>
                                                <ul class="space-y-1.5">
                                                    <li
                                                        v-for="p in stockAlerts.out_of_stock_items"
                                                        :key="p.id"
                                                        class="flex justify-between items-center gap-2 text-slate-700 bg-red-50/70 border border-red-100 px-3 py-2 rounded-xl"
                                                    >
                                                        <span class="truncate font-semibold">{{ p.name }}</span>
                                                        <span class="font-bold text-red-700 shrink-0">0 {{ p.unit }}</span>
                                                    </li>
                                                </ul>
                                            </div>

                                            <div v-if="stockAlerts.low_stock_count > 0">
                                                <div class="font-bold text-amber-800 mb-2 flex items-center gap-1.5 text-xs uppercase tracking-wider">
                                                    <AlertTriangle class="w-4 h-4 text-[#F59E0B]" />
                                                    <span>Stok Menipis ({{ stockAlerts.low_stock_count }})</span>
                                                </div>
                                                <ul class="space-y-1.5">
                                                    <li
                                                        v-for="p in stockAlerts.low_stock_items"
                                                        :key="p.id"
                                                        class="flex justify-between items-center gap-2 text-slate-700 bg-amber-50/70 border border-amber-100 px-3 py-2 rounded-xl"
                                                    >
                                                        <span class="truncate font-semibold">{{ p.name }}</span>
                                                        <span class="font-bold text-amber-700 shrink-0">{{ p.stock }} {{ p.unit }}</span>
                                                    </li>
                                                </ul>
                                            </div>
                                        </template>
                                    </div>

                                    <div class="px-4 py-3 border-t border-slate-100 bg-[#F8FAFC] flex justify-end">
                                        <Link
                                            :href="isAdmin ? route('stocks.index', { status: 'low' }) : route('stock-info.index', { status: 'low' })"
                                            @click="showAlertPopover = false"
                                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-[#059669] hover:bg-emerald-700 text-white text-xs font-bold transition shadow-sm"
                                        >
                                            <span>Kelola Daftar Stok</span>
                                            <ChevronRight class="w-3.5 h-3.5" />
                                        </Link>
                                    </div>
                                </div>
                            </Transition>
                        </div>
                    </div>
                </div>
            </header>

            <main class="flex-1 w-full max-w-[1600px] mx-auto px-4 sm:px-6 lg:px-8 py-6 lg:py-8 pb-24">
                <slot />
            </main>
        </div>

        <!-- Floating AI Omzet Chat Box -->
        <AiOmzetChatBox />
    </div>
</template>
