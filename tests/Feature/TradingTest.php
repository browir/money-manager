<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TradingTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    private function makeAccount(array $data = []): int
    {
        $this->post(route('trading.accounts.store'), [
            'name' => 'Funding 50K', 'start_balance' => 5000000, 'balance' => 4652289, 'target_percent' => 12, 'max_drawdown_percent' => 12, ...$data,
        ])->assertSessionHasNoErrors();

        return $this->user->tradingAccounts()->latest('id')->value('id');
    }

    private function trade(int $account, array $data = []): array
    {
        return [
            'trading_account_id' => $account, 'side' => 'sell', 'pnl' => -4550, 'pair' => ' xauusd ',
            'reason' => 'Masuk kecepatan', 'evaluation' => 'Tunggu konfirmasi', 'traded_on' => now()->toDateString(), ...$data,
        ];
    }

    public function test_saldo_akun_mengikuti_jurnal_sampai_sen(): void
    {
        $id = $this->makeAccount();
        $this->post(route('trading.trades.store'), $this->trade($id))->assertSessionHasNoErrors();
        $this->post(route('trading.trades.store'), $this->trade($id, ['side' => 'buy', 'pnl' => 10025, 'pair' => null, 'reason' => null]))->assertSessionHasNoErrors();

        $this->get(route('trading.index'))->assertInertia(fn (Assert $page) => $page
            ->component('trading/Index')
            ->where('tradingAccounts.0.start_balance', 5000000)
            ->where('tradingAccounts.0.balance', 4652289 - 4550 + 10025)
            ->where('tradingAccounts.0.target_percent', 12)
            ->where('tradingAccounts.0.max_drawdown_percent', 12)
            ->has('trades', 2)
            ->where('trades.1.pair', 'XAUUSD')
        );
    }

    public function test_jurnal_bisa_diubah_dan_dihapus(): void
    {
        $id = $this->makeAccount();
        $this->post(route('trading.trades.store'), $this->trade($id));
        $trade = $this->user->trades()->first();

        $this->put(route('trading.trades.update', $trade), $this->trade($id, ['pnl' => 20000]))->assertSessionHasNoErrors();
        $this->assertSame(20000, $trade->fresh()->pnl);

        $this->delete(route('trading.trades.destroy', $trade));
        $this->assertSame(4652289, $this->user->tradingAccounts()->first()->balance());
    }

    public function test_ubah_saldo_dicatat_sebagai_penyesuaian_bila_jurnal_sudah_ada(): void
    {
        $id = $this->makeAccount();
        $payload = ['name' => 'Funding 50K', 'start_balance' => 5000000, 'target_percent' => null];

        // Belum ada jurnal: saldo pembuka yang diperbaiki.
        $this->put(route('trading.accounts.update', $id), [...$payload, 'balance' => 4700000])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->user->trades()->count());

        $this->post(route('trading.trades.store'), $this->trade($id, ['pnl' => 1000]));
        $this->put(route('trading.accounts.update', $id), [...$payload, 'balance' => 4690000])->assertSessionHasNoErrors();

        $adjustment = $this->user->trades()->whereNull('side')->sole();
        $this->assertSame(-11000, $adjustment->pnl);
        $this->assertSame(4690000, $this->user->tradingAccounts()->first()->balance());
        $this->put(route('trading.trades.update', $adjustment), $this->trade($id))->assertNotFound();
    }

    public function test_batas_persen_bisa_diubah_dan_dikosongkan(): void
    {
        $id = $this->makeAccount();
        $payload = ['name' => 'Funding 50K', 'start_balance' => 5000000, 'balance' => 4652289];

        $this->put(route('trading.accounts.update', $id), [...$payload, 'target_percent' => 8.5, 'max_drawdown_percent' => 10])->assertSessionHasNoErrors();
        $account = $this->user->tradingAccounts()->first();
        $this->assertSame([8.5, 10.0], [$account->target_percent, $account->max_drawdown_percent]);

        $this->put(route('trading.accounts.update', $id), [...$payload, 'target_percent' => null, 'max_drawdown_percent' => null])->assertSessionHasNoErrors();
        $this->assertNull($account->fresh()->max_drawdown_percent);
        $this->put(route('trading.accounts.update', $id), [...$payload, 'max_drawdown_percent' => 101])->assertSessionHasErrors('max_drawdown_percent');
    }

    public function test_trading_tidak_masuk_total_saldo_rupiah(): void
    {
        $this->makeAccount();
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->has('accounts', 0));
    }

    public function test_evaluasi_wajib_untuk_loss_opsional_untuk_profit(): void
    {
        $id = $this->makeAccount();
        $this->post(route('trading.trades.store'), $this->trade($id, ['evaluation' => ' ']))->assertSessionHasErrors('evaluation');
        $this->post(route('trading.trades.store'), $this->trade($id, ['pnl' => 5000, 'evaluation' => null]))->assertSessionHasNoErrors();
        $this->post(route('trading.trades.store'), $this->trade($id))->assertSessionHasNoErrors();

        $this->get(route('trading.index'))->assertInertia(fn (Assert $page) => $page
            ->has('trades', 2)
            ->where('trades.0.evaluation', 'Tunggu konfirmasi')
            ->where('trades.1.evaluation', null)
        );
    }

    public function test_validasi_jurnal(): void
    {
        $id = $this->makeAccount();
        $this->post(route('trading.trades.store'), $this->trade($id, ['side' => 'hold', 'pnl' => 'abc', 'traded_on' => now()->addWeek()->toDateString()]))
            ->assertSessionHasErrors(['side', 'pnl', 'traded_on']);
        $this->assertSame(0, $this->user->trades()->count());
    }

    public function test_checklist_disiplin_satu_tanda_per_hari(): void
    {
        $day = now()->toDateString();
        $this->put(route('trading.discipline'), ['day' => $day, 'disciplined' => true])->assertSessionHasNoErrors();
        $this->put(route('trading.discipline'), ['day' => $day, 'disciplined' => false])->assertSessionHasNoErrors();
        $this->assertSame(1, $this->user->disciplineDays()->count());
        $this->get(route('trading.index'))->assertInertia(fn (Assert $page) => $page->where("discipline.{$day}", false));

        $this->put(route('trading.discipline'), ['day' => $day, 'disciplined' => null])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->user->disciplineDays()->count());
    }

    public function test_data_trading_orang_lain_tidak_bisa_disentuh(): void
    {
        $id = $this->makeAccount();
        $this->post(route('trading.trades.store'), $this->trade($id));
        $trade = $this->user->trades()->first();

        $this->actingAs(User::factory()->create());
        $this->delete(route('trading.accounts.destroy', $id))->assertNotFound();
        $this->put(route('trading.trades.update', $trade), $this->trade($id))->assertNotFound();
        $this->delete(route('trading.trades.destroy', $trade))->assertNotFound();
        $this->post(route('trading.trades.store'), $this->trade($id))->assertSessionHasErrors('trading_account_id');
        $this->get(route('trading.index'))->assertInertia(fn (Assert $page) => $page->has('trades', 0)->has('tradingAccounts', 0));
    }
}
