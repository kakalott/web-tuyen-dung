<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE interviews MODIFY COLUMN status ENUM('scheduled', 'cancelled', 'completed', 'no_show', 'expired') NOT NULL DEFAULT 'scheduled'");
        } else {
            Schema::table('interviews', function (Blueprint $table) {
                $table->enum('status', ['scheduled', 'cancelled', 'completed', 'no_show', 'expired'])
                    ->default('scheduled')
                    ->change();
            });
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("UPDATE interviews SET status = 'cancelled' WHERE status = 'expired'");
            DB::statement("ALTER TABLE interviews MODIFY COLUMN status ENUM('scheduled', 'cancelled', 'completed', 'no_show') NOT NULL DEFAULT 'scheduled'");
        } else {
            DB::table('interviews')->where('status', 'expired')->update(['status' => 'cancelled']);
            Schema::table('interviews', function (Blueprint $table) {
                $table->enum('status', ['scheduled', 'cancelled', 'completed', 'no_show'])
                    ->default('scheduled')
                    ->change();
            });
        }
    }
};
