<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            // false = alokasi terpisah (mis. tagihan): anggarannya tidak ikut jatah harian.
            $table->boolean('daily')->default(true)->after('urgent');
        });

        DB::table('categories')->where('type', 'expense')
            ->whereIn(DB::raw('LOWER(name)'), ['tagihan', 'pulsa & internet'])
            ->update(['daily' => false]);
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn('daily');
        });
    }
};
