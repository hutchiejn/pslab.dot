<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $sqlite = Schema::getConnection()->getDriverName() === 'sqlite';

        Schema::table('symbols', function (Blueprint $table) use ($sqlite) {
            $table->string('symbol', 30)->after('name')->nullable($sqlite);
            $table->integer('quantity_decimal')->default(0)->after('symbol');
            $table->decimal('quantity_min', 18, 8)->default(0)->after('quantity_decimal');
            $table->integer('price_decimal')->default(0)->after('quantity_min');
            $table->string('logo_url')->nullable()->after('price_decimal');
        });

        if ($sqlite) {
            DB::table('symbols')->whereNull('symbol')->update(['symbol' => DB::raw('"name"')]);
            Schema::table('symbols', fn (Blueprint $table) => $table->string('symbol', 30)->change());
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('symbols', function (Blueprint $table) {
            $table->dropColumn(['symbol', 'quantity_decimal', 'quantity_min', 'price_decimal', 'logo_url']);
        });
    }
};
