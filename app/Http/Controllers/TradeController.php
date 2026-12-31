<?php

namespace App\Http\Controllers;

use App\Models\Trade;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class TradeController extends Controller
{
    public function store(Request $request)
    {
        $request->user()->trades()->create($this->validated($request));
        Inertia::flash('toast', ['message' => 'Trade dicatat']);

        return back();
    }

    public function update(Request $request, Trade $trade)
    {
        $this->ensureOwned($trade);
        abort_if($trade->side === null, 404); // penyesuaian hanya bisa dihapus
        $trade->update($this->validated($request));
        Inertia::flash('toast', ['message' => 'Trade diperbarui']);

        return back();
    }

    public function destroy(Trade $trade)
    {
        $this->ensureOwned($trade);
        $trade->delete();
        Inertia::flash('toast', ['message' => 'Catatan dihapus']);

        return back();
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'trading_account_id' => ['required', Rule::exists('trading_accounts', 'id')->where('user_id', $request->user()->id)],
            'side' => ['required', Rule::in(Trade::SIDES)],
            'pnl' => ['required', 'integer', 'between:-'.Trade::MAX.','.Trade::MAX],
            'pair' => ['nullable', 'string', 'max:20'],
            'reason' => ['nullable', 'string', 'max:500'],
            // Loss wajib dievaluasi, profit boleh.
            'evaluation' => [Rule::requiredIf(fn () => (int) $request->input('pnl') < 0), 'nullable', 'string', 'max:500'],
            'traded_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:tomorrow'],
        ], [
            'trading_account_id.*' => 'Pilih akun trading.',
            'pnl.*' => 'Isi nominal profit atau loss.',
            'reason.max' => 'Alasan maksimal 500 huruf.',
            'evaluation.required' => 'Loss perlu evaluasi, singkat saja.',
            'evaluation.max' => 'Evaluasi maksimal 500 huruf.',
            'traded_on.*' => 'Tanggal tidak valid.',
        ]);
        $data['pair'] = isset($data['pair']) ? mb_strtoupper(trim($data['pair'])) : null;

        return $data;
    }
}
