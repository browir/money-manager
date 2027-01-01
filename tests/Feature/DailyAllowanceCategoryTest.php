<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DailyAllowanceCategoryTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $override = []): array
    {
        return $override + ['name' => 'Tagihan', 'type' => 'expense', 'icon' => 'receipt', 'color' => 'ink', 'budget' => 600000];
    }

    public function test_kategori_di_luar_jatah_harian_tetap_punya_anggaran(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('categories.store'), $this->payload(['daily' => false]))->assertSessionHasNoErrors();

        $category = $user->categories()->firstOrFail();
        $this->assertFalse($category->daily);
        $this->assertSame(600000, $category->budget);

        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('categories.0.daily', false)
            ->where('categories.0.budget', 600000));

        // Simpan tanpa menyebut penanda: pilihan lama tidak berubah.
        $this->put(route('categories.update', $category), $this->payload(['budget' => 700000]));
        $this->assertFalse($category->fresh()->daily);

        $this->put(route('categories.update', $category), $this->payload(['daily' => true]));
        $this->assertTrue($category->fresh()->daily);
    }

    public function test_kategori_baru_masuk_jatah_harian_secara_bawaan(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('categories.store'), $this->payload(['name' => 'Kopi']));

        $this->assertTrue($user->categories()->firstOrFail()->daily);
    }

    public function test_migrasi_mengembalikan_tagihan_ke_jatah_harian(): void
    {
        $migration = require database_path('migrations/2027_01_01_000100_add_daily_to_categories_table.php');
        $migration->down();
        $user = User::factory()->create();
        foreach (['Tagihan', 'Makan & Minum', 'Pulsa & Internet'] as $i => $name) {
            DB::table('categories')->insert(['user_id' => $user->id, 'sort' => $i, 'name' => $name] + $this->payload());
        }

        $migration->up();

        $this->assertSame(['Makan & Minum'], $user->categories()->where('daily', true)->pluck('name')->all());

        (require database_path('migrations/2027_01_01_000200_include_bills_in_daily_allowance.php'))->up();

        $this->assertSame(0, $user->categories()->where('daily', false)->count());
    }
}
