<?php

namespace App\Http\Controllers;

use App\Models\CashExpense;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\TransactionItem;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class AiOmzetController extends Controller
{
    private function availableModels(): array
    {
        $primary = config('services.gemini.model', 'gemini-3.8-flash');
        $fallbacks = config('services.gemini.fallback_models', []);

        return array_values(array_unique(array_filter(array_merge([$primary], is_array($fallbacks) ? $fallbacks : []))));
    }

    public function summary(Request $request): JsonResponse
    {
        $metrics = $this->gatherMetrics($request->user()->role === 'admin');
        $models = $this->availableModels();

        return response()->json([
            'gemini_connected' => filled(config('services.gemini.api_key')),
            'model' => $models[0] ?? 'gemini-3.8-flash',
            'available_models' => $models,
            'today_omzet' => $metrics['today']['omzet'],
            'today_tx' => $metrics['today']['count'],
            'month_omzet' => $metrics['this_month']['omzet'],
            'month_gross_profit' => $metrics['this_month']['gross_profit'],
        ]);
    }

    public function chat(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:1000'],
            'model' => ['nullable', 'string', 'max:80'],
            'history' => ['nullable', 'array', 'max:12'],
            'history.*.role' => ['required_with:history', 'in:user,assistant'],
            'history.*.text' => ['required_with:history', 'string', 'max:2000'],
        ]);

        $isAdmin = $request->user()->role === 'admin';
        $metrics = $this->gatherMetrics($isAdmin);
        $apiKey = config('services.gemini.api_key');

        if (filled($apiKey)) {
            $modelsToTry = $this->availableModels();
            if (! empty($validated['model']) && in_array($validated['model'], $modelsToTry, true)) {
                $modelsToTry = array_values(array_unique(array_merge([$validated['model']], $modelsToTry)));
            }

            foreach ($modelsToTry as $modelName) {
                $geminiReply = $this->askGemini(
                    $apiKey,
                    $modelName,
                    $validated['message'],
                    $validated['history'] ?? [],
                    $metrics,
                    $isAdmin
                );

                if ($geminiReply !== null) {
                    return response()->json([
                        'reply' => $geminiReply,
                        'mode' => 'gemini',
                        'used_model' => $modelName,
                        'metrics' => [
                            'today_omzet' => $metrics['today']['omzet'],
                            'month_omzet' => $metrics['this_month']['omzet'],
                        ],
                    ]);
                }
            }
        }

        return response()->json([
            'reply' => $this->localOmzetAnswer($validated['message'], $metrics, $isAdmin),
            'mode' => 'local',
            'metrics' => [
                'today_omzet' => $metrics['today']['omzet'],
                'month_omzet' => $metrics['this_month']['omzet'],
            ],
        ]);
    }

    private function gatherMetrics(bool $isAdmin): array
    {
        $now = Carbon::now();
        $todayStart = $now->copy()->startOfDay();
        $yesterdayStart = $now->copy()->subDay()->startOfDay();
        $yesterdayEnd = $now->copy()->subDay()->endOfDay();
        $weekStart = $now->copy()->subDays(6)->startOfDay();
        $monthStart = $now->copy()->startOfMonth();

        $validTx = fn () => Transaction::query()->where('status', '!=', Transaction::STATUS_REFUNDED);

        $todayQuery = $validTx()->where('created_at', '>=', $todayStart);
        $todayOmzet = (int) (clone $todayQuery)->sum('total_amount');
        $todayCount = (int) (clone $todayQuery)->count();

        $yesterdayOmzet = (int) $validTx()
            ->whereBetween('created_at', [$yesterdayStart, $yesterdayEnd])
            ->sum('total_amount');

        $weekQuery = $validTx()->where('created_at', '>=', $weekStart);
        $weekOmzet = (int) (clone $weekQuery)->sum('total_amount');
        $weekCount = (int) (clone $weekQuery)->count();

        $monthQuery = $validTx()->where('created_at', '>=', $monthStart);
        $monthOmzet = (int) (clone $monthQuery)->sum('total_amount');
        $monthCount = (int) (clone $monthQuery)->count();

        $monthCost = 0;
        $todayCost = 0;
        if ($isAdmin) {
            $todayCost = (int) TransactionItem::query()
                ->join('transactions', 'transactions.id', '=', 'transaction_items.transaction_id')
                ->where('transactions.created_at', '>=', $todayStart)
                ->where('transactions.status', '!=', Transaction::STATUS_REFUNDED)
                ->sum(DB::raw('transaction_items.cost_price * transaction_items.quantity'));

            $monthCost = (int) TransactionItem::query()
                ->join('transactions', 'transactions.id', '=', 'transaction_items.transaction_id')
                ->where('transactions.created_at', '>=', $monthStart)
                ->where('transactions.status', '!=', Transaction::STATUS_REFUNDED)
                ->sum(DB::raw('transaction_items.cost_price * transaction_items.quantity'));
        }

        $paymentMethods = $validTx()
            ->where('created_at', '>=', $monthStart)
            ->select('payment_method', DB::raw('COUNT(*) as total_tx'), DB::raw('SUM(total_amount) as total_omzet'))
            ->groupBy('payment_method')
            ->get()
            ->map(fn ($r) => [
                'method' => strtoupper($r->payment_method ?? 'tunai'),
                'count' => (int) $r->total_tx,
                'omzet' => (int) $r->total_omzet,
            ])
            ->values()
            ->toArray();

        $topProducts = TransactionItem::query()
            ->join('transactions', 'transactions.id', '=', 'transaction_items.transaction_id')
            ->join('products', 'products.id', '=', 'transaction_items.product_id')
            ->where('transactions.created_at', '>=', $monthStart)
            ->where('transactions.status', '!=', Transaction::STATUS_REFUNDED)
            ->select('products.name', DB::raw('SUM(transaction_items.quantity) as qty'), DB::raw('SUM(transaction_items.subtotal) as revenue'))
            ->groupBy('products.id', 'products.name')
            ->orderByDesc('revenue')
            ->limit(5)
            ->get()
            ->map(fn ($r) => [
                'name' => $r->name,
                'qty' => (int) $r->qty,
                'revenue' => (int) $r->revenue,
            ])
            ->values()
            ->toArray();

        $monthExpenses = (int) CashExpense::query()
            ->where('created_at', '>=', $monthStart)
            ->where('approval_status', CashExpense::STATUS_APPROVED)
            ->sum('amount');

        $lowStockCount = Product::query()
            ->where('is_active', true)
            ->whereColumn('stock', '<=', 'min_stock')
            ->count();

        return [
            'date' => $now->copy()->timezone('Asia/Jakarta')->format('d M Y H:i') . ' WIB',
            'today' => [
                'omzet' => $todayOmzet,
                'count' => $todayCount,
                'avg' => $todayCount > 0 ? (int) round($todayOmzet / $todayCount) : 0,
                'gross_profit' => $isAdmin ? max(0, $todayOmzet - $todayCost) : null,
            ],
            'yesterday' => [
                'omzet' => $yesterdayOmzet,
            ],
            'last_7_days' => [
                'omzet' => $weekOmzet,
                'count' => $weekCount,
                'daily_avg' => (int) round($weekOmzet / 7),
            ],
            'this_month' => [
                'omzet' => $monthOmzet,
                'count' => $monthCount,
                'hpp' => $isAdmin ? $monthCost : null,
                'gross_profit' => $isAdmin ? max(0, $monthOmzet - $monthCost) : null,
                'expenses' => $monthExpenses,
                'net_estimate' => $isAdmin ? ($monthOmzet - $monthCost - $monthExpenses) : null,
            ],
            'payment_methods' => $paymentMethods,
            'top_products' => $topProducts,
            'low_stock_count' => $lowStockCount,
        ];
    }

    private function askGemini(string $apiKey, string $model, string $message, array $history, array $metrics, bool $isAdmin): ?string
    {
        $roleNote = $isAdmin
            ? 'Pengguna adalah Pemilik Toko (Admin), boleh melihat omzet, HPP, laba kotor, dan estimasi laba bersih.'
            : 'Pengguna adalah Kasir, fokuskan pada omzet, jumlah transaksi, metode pembayaran, dan produk terlaris (jangan tampilkan HPP/laba kotor).';

        $systemPrompt = "Kamu adalah My Omzet AI, asisten kalkulator omzet dan analisis keuangan toko sembako berbahasa Indonesia yang ramah, ringkas, dan akurat.\n"
            . "{$roleNote}\n"
            . "Aturan menjawab:\n"
            . "1. Jika pengguna hanya menyapa (seperti 'hai', 'halo', 'selamat pagi'), balas sapaan dengan singkat, santai, dan tanyakan apa yang ingin dihitung atau dicek—JANGAN langsung menampilkan daftar angka/ringkasan kecuali diminta.\n"
            . "2. Jika pengguna bertanya tentang omzet, laba, HPP, produk, atau pembayaran, gunakan HANYA data real-time toko berikut (dalam Rupiah) dengan format 'Rp ' dan pemisah ribuan titik.\n"
            . "DATA TOKO REAL-TIME:\n" . json_encode($metrics, JSON_UNESCAPED_UNICODE);

        $contents = [];
        foreach ($history as $item) {
            $contents[] = [
                'role' => $item['role'] === 'assistant' ? 'model' : 'user',
                'parts' => [['text' => $item['text']]],
            ];
        }
        $contents[] = [
            'role' => 'user',
            'parts' => [['text' => $message]],
        ];

        try {
            $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}";
            $response = Http::timeout(20)->post($url, [
                'systemInstruction' => [
                    'parts' => [['text' => $systemPrompt]],
                ],
                'contents' => $contents,
                'generationConfig' => [
                    'temperature' => 0.35,
                    'maxOutputTokens' => 600,
                ],
            ]);

            if ($response->successful()) {
                $text = data_get($response->json(), 'candidates.0.content.parts.0.text');
                if (is_string($text) && trim($text) !== '') {
                    return trim($text);
                }
            }
        } catch (\Throwable $e) {
            // Fallback gracefully to local omzet calculator if Gemini API fails/unreachable
        }

        return null;
    }

    private function localOmzetAnswer(string $message, array $m, bool $isAdmin): string
    {
        $q = mb_strtolower(trim($message));
        $rp = fn (int $n) => 'Rp ' . number_format($n, 0, ',', '.');

        if (preg_match('/^(hai|halo|hello|hi|p|permisi|selamat (pagi|siang|sore|malam))\b/u', $q)) {
            $greet = "Halo! Saya **My Omzet AI**, siap bantu hitung omzet dan cek performa Toko Firman 😊\n\n"
                . "Saat ini:\n"
                . "• **Omzet Hari Ini**: {$rp($m['today']['omzet'])} ({$m['today']['count']} nota)\n"
                . "• **Omzet Bulan Ini**: {$rp($m['this_month']['omzet'])} ({$m['this_month']['count']} nota)\n\n"
                . "Mau saya hitungkan **laba bulan ini**, **produk paling laris**, atau **ringkasan metode bayar**?";
            return $greet;
        }

        if (str_contains($q, 'makasih') || str_contains($q, 'terima kasih') || str_contains($q, 'thanks')) {
            return "Sama-sama! Kalau butuh hitung omzet, cek laba, atau lihat produk terlaris lagi, tinggal chat saya di sini ya 🙌";
        }

        if (str_contains($q, 'stok') || str_contains($q, 'habis') || str_contains($q, 'menipis')) {
            return "📦 **Status Stok Toko**\n"
                . "Saat ini ada **{$m['low_stock_count']} produk** dengan stok menipis atau habis. Anda bisa cek rinciannya lewat ikon **Notifikasi** di pojok kanan atas atau menu **Stok**.";
        }

        if (str_contains($q, 'hari ini') || str_contains($q, 'sekarang')) {
            $diff = $m['today']['omzet'] - $m['yesterday']['omzet'];
            $trend = $diff >= 0 ? 'naik ' . $rp($diff) : 'turun ' . $rp(abs($diff));
            $ans = "📊 **Omzet Hari Ini** ({$m['date']})\n"
                . "• Total Omzet: **{$rp($m['today']['omzet'])}**\n"
                . "• Jumlah Transaksi: **{$m['today']['count']} nota**\n"
                . "• Rata-rata/Nota: **{$rp($m['today']['avg'])}**\n"
                . "• Dibanding kemarin ({$rp($m['yesterday']['omzet'])}): {$trend}.";
            if ($isAdmin && $m['today']['gross_profit'] !== null) {
                $ans .= "\n• Estimasi Laba Kotor Hari Ini: **{$rp($m['today']['gross_profit'])}**";
            }
            return $ans;
        }

        if (str_contains($q, 'laba') || str_contains($q, 'untung') || str_contains($q, 'hpp') || str_contains($q, 'bersih')) {
            if (!$isAdmin) {
                return "Informasi HPP dan estimasi laba hanya tersedia untuk akun Pemilik Toko. Untuk omzet bulan ini tercatat **{$rp($m['this_month']['omzet'])}** dari **{$m['this_month']['count']} transaksi**.";
            }
            return "💰 **Kalkulasi Laba Bulan Ini**\n"
                . "• Total Omzet: **{$rp($m['this_month']['omzet'])}**\n"
                . "• Total HPP Terjual: **{$rp($m['this_month']['hpp'])}**\n"
                . "• Estimasi Laba Kotor: **{$rp($m['this_month']['gross_profit'])}**\n"
                . "• Pengeluaran Kas Disetujui: **{$rp($m['this_month']['expenses'])}**\n"
                . "• Estimasi Laba Bersih: **{$rp($m['this_month']['net_estimate'])}**";
        }

        if (str_contains($q, 'laris') || str_contains($q, 'produk') || str_contains($q, 'top')) {
            if (empty($m['top_products'])) {
                return "Belum ada data penjualan produk bulan ini.";
            }
            $lines = ["🏆 **Top Produk Terlaris Bulan Ini**"];
            foreach ($m['top_products'] as $i => $p) {
                $no = $i + 1;
                $lines[] = "{$no}. **{$p['name']}** — {$p['qty']} terjual ({$rp($p['revenue'])})";
            }
            return implode("\n", $lines);
        }

        if (str_contains($q, 'bayar') || str_contains($q, 'qris') || str_contains($q, 'tunai') || str_contains($q, 'transfer')) {
            if (empty($m['payment_methods'])) {
                return "Belum ada transaksi bulan ini.";
            }
            $lines = ["💳 **Ringkasan Metode Pembayaran Bulan Ini**"];
            foreach ($m['payment_methods'] as $pm) {
                $lines[] = "• **{$pm['method']}**: {$pm['count']} transaksi (**{$rp($pm['omzet'])}**)";
            }
            return implode("\n", $lines);
        }

        if (str_contains($q, 'minggu') || str_contains($q, '7 hari')) {
            return "📈 **Omzet 7 Hari Terakhir**\n"
                . "• Total Omzet: **{$rp($m['last_7_days']['omzet'])}**\n"
                . "• Total Transaksi: **{$m['last_7_days']['count']} nota**\n"
                . "• Rata-rata per Hari: **{$rp($m['last_7_days']['daily_avg'])}**";
        }

        $ans = "📌 **Ringkasan Omzet My Omzet**\n"
            . "• **Hari Ini**: {$rp($m['today']['omzet'])} ({$m['today']['count']} nota)\n"
            . "• **7 Hari Terakhir**: {$rp($m['last_7_days']['omzet'])} ({$m['last_7_days']['count']} nota)\n"
            . "• **Bulan Ini**: {$rp($m['this_month']['omzet'])} ({$m['this_month']['count']} nota)";
        if ($isAdmin && $m['this_month']['gross_profit'] !== null) {
            $ans .= "\n• **Est. Laba Kotor Bulan Ini**: {$rp($m['this_month']['gross_profit'])}";
        }
        $ans .= "\n\nTanyakan misalnya: *\"Hitung laba bulan ini\"*, *\"Produk paling laris\"*, atau *\"Ringkasan metode bayar\"*.";

        return $ans;
    }
}
