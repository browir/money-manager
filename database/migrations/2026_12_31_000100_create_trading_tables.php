<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Trading dicatat terpisah dari akun rupiah: semua nominal dalam sen USD
        // dan tidak pernah ikut dijumlahkan ke total saldo.
        Schema::create('trading_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->bigInteger('start_balance'); // balance awal dari broker, dasar target & drawdown
            $table->bigInteger('opening_balance'); // saldo saat mulai dicatat di Sisih
            $table->decimal('target_percent', 5, 2)->nullable(); // mis. 12 = target fase 1
            $table->timestamps();
        });

        Schema::create('trades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('trading_account_id')->constrained()->cascadeOnDelete();
            $table->string('side', 8)->nullable(); // buy | sell | null = penyesuaian saldo
            $table->bigInteger('pnl'); // + profit, - loss
            $table->string('pair', 20)->nullable();
            $table->string('reason', 500)->nullable();
            $table->date('traded_on');
            $table->timestamps();

            $table->index(['user_id', 'traded_on']);
        });

        // Checklist harian "hari ini disiplin?". Hari tanpa baris = belum diisi.
        Schema::create('discipline_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->boolean('disciplined');
            $table->timestamps();

            $table->unique(['user_id', 'day']);
        });

        // Supabase: tutup akses Data API seperti tabel lain (lihat enable_row_level_security).
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE "trading_accounts" ENABLE ROW LEVEL SECURITY');
            DB::statement('ALTER TABLE "trades" ENABLE ROW LEVEL SECURITY');
            DB::statement('ALTER TABLE "discipline_days" ENABLE ROW LEVEL SECURITY');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('discipline_days');
        Schema::dropIfExists('trades');
        Schema::dropIfExists('trading_accounts');
    }
};
