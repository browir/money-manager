<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trading_accounts', function (Blueprint $table) {
            // Persen dari balance awal, mis. 12 = akun gagal bila turun 12%.
            $table->decimal('max_drawdown_percent', 5, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('trading_accounts', function (Blueprint $table) {
            $table->dropColumn('max_drawdown_percent');
        });
    }
};
