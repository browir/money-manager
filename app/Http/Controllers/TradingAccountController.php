<?php

namespace App\Http\Controllers;

use App\Models\Trade;
use App\Models\TradingAccount;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class TradingAccountController extends Controller
{
    /** Seluruh jurnal dikirim sekaligus: ganti bulan & akun di layar tidak perlu menunggu jaringan. */
    public function index(Request $request)
    {
        $user = $request->user();

        return Inertia::render('trading/Index', [
            'tradingAccounts' => $user->tradingAccounts()->withSum('trades', 'pnl')->orderBy('id')->get()
                ->map(fn (TradingAccount $a) => [
                    'id' => $a->id,
                    'name' => $a->name,
                    'start_balance' => $a->start_balance,
                    'opening_balance' => $a->opening_balance,
                    'target_percent' => $a->target_percent,
                    'max_drawdown_percent' => $a->max_drawdown_percent,
                    'balance' => $a->opening_balance + (int) $a->trades_sum_pnl,
                ]),
            'trades' => $user->trades()->orderByDesc('traded_on')->orderByDesc('id')->get()->map->toListItem(),
            // { "2026-12-31": true|false }, hari yang tidak ada = belum diisi.
            'discipline' => (object) $user->disciplineDays()->orderBy('day')->get()
                ->mapWithKeys(fn ($d) => [$d->day->toDateString() => $d->disciplined])->all(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $request->user()->tradingAccounts()->create([...$data, 'opening_balance' => $data['balance']]);

        Inertia::flash('toast', ['message' => 'Akun trading ditambahkan']);

        return back();
    }

    /** Saldo yang diubah dicatat sebagai penyesuaian, supaya jurnal yang sudah ada tidak bergeser. */
    public function update(Request $request, TradingAccount $tradingAccount)
    {
        $this->ensureOwned($tradingAccount);
        $data = $this->validated($request);

        DB::transaction(function () use ($request, $tradingAccount, $data) {
            $diff = $data['balance'] - $tradingAccount->balance();

            if ($diff !== 0 && ! $tradingAccount->trades()->exists()) {
                $tradingAccount->opening_balance = $data['balance'];
            } elseif ($diff !== 0) {
                $request->user()->trades()->create([
                    'trading_account_id' => $tradingAccount->id,
                    'side' => null,
                    'pnl' => $diff,
                    'traded_on' => now()->toDateString(),
                ]);
            }

            $tradingAccount->update($data);
        });

        Inertia::flash('toast', ['message' => 'Akun trading diperbarui']);

        return back();
    }

    public function destroy(TradingAccount $tradingAccount)
    {
        $this->ensureOwned($tradingAccount);
        $tradingAccount->delete();

        Inertia::flash('toast', ['message' => 'Akun trading dihapus']);

        return back();
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'start_balance' => ['required', 'integer', 'between:1,'.Trade::MAX],
            'balance' => ['required', 'integer', 'between:-'.Trade::MAX.','.Trade::MAX],
            'target_percent' => ['nullable', 'numeric', 'gt:0', 'max:999'],
            'max_drawdown_percent' => ['nullable', 'numeric', 'gt:0', 'max:100'],
        ], [
            'name.required' => 'Nama akun wajib diisi.',
            'start_balance.*' => 'Isi balance awal akun.',
            'balance.*' => 'Isi saldo saat ini.',
            'target_percent.*' => 'Target berupa angka persen, misal 12.',
            'max_drawdown_percent.*' => 'Isi persen antara 0 dan 100, misal 12.',
        ]);
    }
}
