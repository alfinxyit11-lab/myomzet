<script setup>
import { nextTick, onMounted, ref } from 'vue';
import { Sparkles, Send, X, Bot, RotateCcw, TrendingUp, Loader2, Maximize2, Minimize2 } from 'lucide-vue-next';

const isOpen = ref(false);
const isExpanded = ref(false);
const inputText = ref('');
const isLoading = ref(false);
const chatBodyRef = ref(null);
const selectedModel = ref('gemini-3.8-flash');

const summary = ref({
    gemini_connected: false,
    model: 'gemini-3.8-flash',
    available_models: [
        'gemini-3.8-flash',
        'gemini-3-flash-preview',
        'gemini-3.1-flash-lite',
        'gemini-2.5-flash',
        'gemini-2.5-flash-lite',
        'gemini-flash-latest',
        'gemini-flash-lite-latest',
    ],
    today_omzet: 0,
    today_tx: 0,
    month_omzet: 0,
});

const messages = ref([
    {
        role: 'assistant',
        text: 'Halo! Saya **My Omzet AI**. Tanyakan apa saja tentang perhitungan omzet hari ini, laba kotor bulan ini, produk terlaris, atau metode pembayaran toko Anda.',
    },
]);

const quickPrompts = [
    'Hitung omzet hari ini',
    'Estimasi laba bulan ini',
    'Produk paling laris',
    'Ringkasan metode bayar',
];

const formatRp = (val) => 'Rp ' + Number(val || 0).toLocaleString('id-ID');

const formatMessageHtml = (text) => {
    const escaped = String(text || '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;');
    return escaped
        .replace(/\*\*(.+?)\*\*/g, '<strong class="font-bold text-[#0F172A]">$1</strong>')
        .replace(/\*(.+?)\*/g, '<em class="italic">$1</em>')
        .replace(/\n/g, '<br>');
};

const scrollToBottom = async () => {
    await nextTick();
    if (chatBodyRef.value) {
        chatBodyRef.value.scrollTop = chatBodyRef.value.scrollHeight;
    }
};

const loadSummary = async () => {
    try {
        const res = await fetch(route('ai.omzet-summary'), {
            headers: { Accept: 'application/json' },
        });
        if (res.ok) {
            const data = await res.json();
            summary.value = data;
            if (data.model) {
                selectedModel.value = data.model;
            }
        }
    } catch {
        // Ignore silent summary fetch errors
    }
};

const openChat = async () => {
    isOpen.value = true;
    await loadSummary();
    await scrollToBottom();
};

const resetChat = () => {
    messages.value = [
        {
            role: 'assistant',
            text: 'Percakapan direset. Silakan tanyakan perhitungan omzet atau analisis penjualan toko Anda!',
        },
    ];
};

const getCsrfToken = () => {
    const meta = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
    if (meta) return meta;
    const match = document.cookie.match(/XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : '';
};

const sendMessage = async (customText = null) => {
    const text = (customText ?? inputText.value).trim();
    if (!text || isLoading.value) return;

    messages.value.push({ role: 'user', text });
    if (!customText) inputText.value = '';
    isLoading.value = true;
    await scrollToBottom();

    try {
        const history = messages.value.slice(-10, -1).map((m) => ({
            role: m.role,
            text: m.text,
        }));

        const res = await fetch(route('ai.omzet-chat'), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': getCsrfToken(),
                'X-XSRF-TOKEN': getCsrfToken(),
            },
            body: JSON.stringify({ message: text, model: selectedModel.value, history }),
        });

        if (!res.ok) throw new Error('HTTP ' + res.status);
        const data = await res.json();
        if (data.metrics) {
            summary.value.today_omzet = data.metrics.today_omzet ?? summary.value.today_omzet;
            summary.value.month_omzet = data.metrics.month_omzet ?? summary.value.month_omzet;
        }
        messages.value.push({
            role: 'assistant',
            text: data.reply || 'Maaf, data tidak dapat diproses saat ini.',
        });
    } catch {
        messages.value.push({
            role: 'assistant',
            text: 'Maaf, terjadi gangguan saat menghitung omzet. Silakan coba lagi.',
        });
    } finally {
        isLoading.value = false;
        await scrollToBottom();
    }
};

onMounted(() => {
    loadSummary();
});
</script>

<template>
    <div class="no-print fixed bottom-5 right-5 z-50 flex flex-col items-end">
        <!-- Expandable AI Chat Box -->
        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0 translate-y-4 scale-95"
            enter-to-class="opacity-100 translate-y-0 scale-100"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="opacity-100 translate-y-0 scale-100"
            leave-to-class="opacity-0 translate-y-4 scale-95"
        >
            <div
                v-if="isOpen"
                :class="[
                    'mb-3 bg-white rounded-3xl shadow-2xl border border-[#E2E8F0] flex flex-col overflow-hidden transition-all duration-200',
                    isExpanded
                        ? 'w-[calc(100vw-2rem)] sm:w-[680px] h-[calc(100vh-7rem)] max-h-[780px]'
                        : 'w-[calc(100vw-2rem)] sm:w-[480px] md:w-[520px] h-[640px] max-h-[84vh]',
                ]"
            >
                <!-- Header (Secondary 20% Emerald + Accent 10% Amber dot) -->
                <div class="bg-[#059669] px-6 py-4 text-white flex items-center justify-between shrink-0">
                    <div class="flex items-center gap-3.5">
                        <div class="w-11 h-11 rounded-2xl bg-white/15 border border-white/25 flex items-center justify-center relative">
                            <Bot class="w-6 h-6 text-white" />
                            <span class="w-2.5 h-2.5 rounded-full bg-[#F59E0B] ring-2 ring-[#059669] absolute -top-0.5 -right-0.5"></span>
                        </div>
                        <div>
                            <div class="font-extrabold text-base leading-tight">My Omzet AI</div>
                            <div class="text-xs text-emerald-100 mt-0.5">Asisten Kalkulator & Analisis Omzet</div>
                        </div>
                    </div>

                    <div class="flex items-center gap-1">
                        <button
                            type="button"
                            @click="isExpanded = !isExpanded"
                            :title="isExpanded ? 'Perkecil' : 'Perbesar'"
                            class="hidden sm:inline-flex p-2 rounded-xl hover:bg-white/15 text-emerald-100 hover:text-white transition"
                        >
                            <Minimize2 v-if="isExpanded" class="w-4 h-4" />
                            <Maximize2 v-else class="w-4 h-4" />
                        </button>
                        <button
                            type="button"
                            @click="resetChat"
                            title="Reset Percakapan"
                            class="p-2 rounded-xl hover:bg-white/15 text-emerald-100 hover:text-white transition"
                        >
                            <RotateCcw class="w-4 h-4" />
                        </button>
                        <button
                            type="button"
                            @click="isOpen = false"
                            title="Tutup"
                            class="p-2 rounded-xl hover:bg-white/15 text-emerald-100 hover:text-white transition"
                        >
                            <X class="w-4 h-4" />
                        </button>
                    </div>
                </div>

                <!-- Live Omzet Quick Strip (Primary 70% Light Surface) -->
                <div class="bg-[#F8FAFC] border-b border-[#E2E8F0] px-5 py-3 grid grid-cols-2 gap-3 shrink-0">
                    <div class="bg-white rounded-2xl border border-[#E2E8F0] px-4 py-2.5 shadow-sm">
                        <div class="text-xs font-semibold text-slate-500 flex items-center gap-1.5">
                            <TrendingUp class="w-3.5 h-3.5 text-[#059669]" />
                            <span>Omzet Hari Ini</span>
                        </div>
                        <div class="text-base sm:text-lg font-extrabold text-[#0F172A] mt-0.5">{{ formatRp(summary.today_omzet) }}</div>
                    </div>
                    <div class="bg-white rounded-2xl border border-[#E2E8F0] px-4 py-2.5 shadow-sm">
                        <div class="text-xs font-semibold text-slate-500">Omzet Bulan Ini</div>
                        <div class="text-base sm:text-lg font-extrabold text-[#059669] mt-0.5">{{ formatRp(summary.month_omzet) }}</div>
                    </div>
                </div>

                <!-- Chat Messages Area (Primary 70%) -->
                <div ref="chatBodyRef" class="flex-1 overflow-y-auto p-5 space-y-3.5 bg-[#F8FAFC] sidebar-scroll">
                    <div
                        v-for="(msg, idx) in messages"
                        :key="idx"
                        :class="['flex', msg.role === 'user' ? 'justify-end' : 'justify-start']"
                    >
                        <div
                            :class="[
                                'max-w-[85%] rounded-2xl px-4 py-3 text-sm leading-relaxed shadow-sm',
                                msg.role === 'user'
                                    ? 'bg-[#059669] text-white rounded-br-md'
                                    : 'bg-white text-slate-700 border border-[#E2E8F0] rounded-bl-md',
                            ]"
                        >
                            <div v-if="msg.role === 'user'">{{ msg.text }}</div>
                            <div v-else v-html="formatMessageHtml(msg.text)"></div>
                        </div>
                    </div>

                    <div v-if="isLoading" class="flex justify-start">
                        <div class="bg-white border border-[#E2E8F0] rounded-2xl rounded-bl-md px-4 py-3 flex items-center gap-2 text-sm text-slate-500 shadow-sm">
                            <Loader2 class="w-4 h-4 text-[#059669] animate-spin" />
                            <span>Menghitung data omzet...</span>
                        </div>
                    </div>
                </div>

                <!-- Quick Prompts (Wrapped cleanly without horizontal scrollbar) -->
                <div class="bg-white border-t border-slate-100 px-4 pt-3 pb-2 flex flex-wrap gap-1.5 shrink-0">
                    <button
                        v-for="chip in quickPrompts"
                        :key="chip"
                        type="button"
                        @click="sendMessage(chip)"
                        class="text-xs font-semibold px-3 py-1.5 rounded-full bg-emerald-50 text-[#059669] hover:bg-[#059669] hover:text-white border border-emerald-200 transition"
                    >
                        {{ chip }}
                    </button>
                </div>

                <!-- Input Bar -->
                <form @submit.prevent="sendMessage()" class="bg-white p-4 border-t border-[#E2E8F0] flex items-center gap-2.5 shrink-0">
                    <input
                        v-model="inputText"
                        type="text"
                        placeholder="Tanya omzet, laba, atau produk..."
                        class="flex-1 rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] px-4 py-3 text-sm text-[#0F172A] placeholder-slate-400 focus:border-[#059669] focus:ring-[#059669]"
                    />
                    <button
                        type="submit"
                        :disabled="isLoading || !inputText.trim()"
                        class="w-11 h-11 rounded-xl bg-[#059669] hover:bg-emerald-700 disabled:opacity-50 text-white flex items-center justify-center transition shadow-sm shrink-0"
                    >
                        <Send class="w-4 h-4" />
                    </button>
                </form>
            </div>
        </Transition>

        <!-- Floating AI Trigger Button (Secondary 20% Emerald + Accent 10% Amber) -->
        <button
            type="button"
            @click="isOpen ? (isOpen = false) : openChat()"
            class="group flex items-center gap-2.5 pl-4 pr-5 py-3.5 rounded-full bg-[#059669] hover:bg-emerald-700 text-white shadow-xl shadow-emerald-900/20 border-2 border-white transition-all duration-200 hover:scale-[1.03]"
        >
            <Sparkles class="w-5 h-5 text-[#F59E0B]" />
            <span class="font-bold text-sm tracking-tight">AI Omzet</span>
        </button>
    </div>
</template>
