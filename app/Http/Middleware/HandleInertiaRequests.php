<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\LaxVoice;
use App\Support\VoiceAssistant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Akun dan kategori dibagikan ke semua halaman karena form transaksi
     * cepat bisa dibuka dari mana saja. Datanya kecil untuk satu pengguna.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $period = $user?->period();

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user?->only(['id', 'name', 'email']),
            ],
            // Asisten suara hanya muncul bila kunci API Gemini/Claude terpasang.
            'features' => [
                'voice' => app(VoiceAssistant::class)->enabled(),
                'voiceProvider' => app(VoiceAssistant::class)->providerLabel(),
                // Suara natural LAX (Gemini TTS); tanpa ini LAX memakai suara perangkat.
                'cloudVoice' => app(LaxVoice::class)->enabled() ? LaxVoice::VOICES : null, // nama => karakter
            ],
            // Awal periode bulanan (tanggal gajian) dan rentang periode berjalan.
            'period' => $period ? [
                'startDay' => $period->startDay,
                'current' => $period->key(),
                'start' => $period->start->toDateString(),
                'end' => $period->end->toDateString(),
            ] : null,
            'accounts' => fn () => $user
                ? $user->accounts()->withBalance()->orderBy('sort')->orderBy('id')->get()
                    ->map(fn ($a) => [
                        'id' => $a->id,
                        'name' => $a->name,
                        'type' => $a->type,
                        'color' => $a->color,
                        'initial_balance' => $a->initial_balance,
                        'balance' => $a->balance,
                        'archived' => $a->archived_at !== null,
                    ])
                : [],
            // uses  = jumlah pemakaian 90 hari terakhir (urutan pilihan di form cepat).
            // spent = pengeluaran periode berjalan (sisa anggaran).
            // urgent = kategori darurat, pengeluarannya di luar anggaran bulanan.
            // daily = anggarannya ikut jatah harian (bawaan); false = alokasi terpisah.
            'categories' => fn () => $user
                ? $user->categories()
                    ->select(['id', 'name', 'type', 'icon', 'color', 'budget', 'urgent', 'daily'])
                    ->withCount(['transactions as uses' => fn ($q) => $q->where('occurred_on', '>=', now()->subDays(90)->toDateString())])
                    ->withSum(['transactions as spent' => fn ($q) => $q->where('type', 'expense')
                        ->whereBetween('occurred_on', $period->range())], 'amount')
                    ->orderBy('type')->orderBy('sort')->orderBy('id')
                    ->get()
                    ->map(fn ($c) => [
                        'id' => $c->id,
                        'name' => $c->name,
                        'type' => $c->type,
                        'icon' => $c->icon,
                        'color' => $c->color,
                        'budget' => $c->budget,
                        'urgent' => (bool) $c->urgent,
                        'daily' => (bool) $c->daily,
                        'uses' => (int) $c->uses,
                        'spent' => (int) $c->spent,
                    ])
                : [],
            // Catatan yang sering ditulis, untuk saran isian di form cepat.
            // amount & account_id = isian terakhir catatan itu (untuk "catat lagi" sekali ketuk).
            'noteSuggestions' => fn () => $user ? $this->noteSuggestions($user) : [],
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function noteSuggestions(User $user): array
    {
        $rows = $user->transactions()
            ->whereIn('type', ['income', 'expense'])
            ->whereNotNull('note')->where('note', '!=', '')
            ->where('occurred_on', '>=', now()->subDays(180)->toDateString())
            ->groupBy('note', 'category_id', 'type')
            ->select('note', 'category_id', 'type', DB::raw('COUNT(*) AS uses'), DB::raw('MAX(id) AS last_id'))
            ->orderByDesc('uses')
            ->limit(80)
            ->toBase()
            ->get();

        $last = $user->transactions()
            ->whereIn('id', $rows->pluck('last_id'))
            ->toBase()
            ->get(['id', 'amount', 'account_id'])
            ->keyBy('id');

        return $rows->map(fn ($row) => [
            'note' => $row->note,
            'category_id' => $row->category_id,
            'type' => $row->type,
            'uses' => (int) $row->uses,
            'amount' => (int) $last[$row->last_id]->amount,
            'account_id' => $last[$row->last_id]->account_id,
        ])->all();
    }
}
