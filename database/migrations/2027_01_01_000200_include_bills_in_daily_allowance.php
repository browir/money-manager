<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Anggaran bulanan pemilik sudah termasuk tagihan, jadi tagihan ikut jatah harian lagi. */
    public function up(): void
    {
        $this->bills()->update(['daily' => true]);
    }

    public function down(): void
    {
        $this->bills()->update(['daily' => false]);
    }

    private function bills()
    {
        return DB::table('categories')->where('type', 'expense')
            ->whereIn(DB::raw('LOWER(name)'), ['tagihan', 'pulsa & internet']);
    }
};
