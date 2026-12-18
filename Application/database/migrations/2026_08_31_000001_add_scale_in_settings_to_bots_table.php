<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bots', function (Blueprint $table) {
            $table->boolean('scale_in_enabled')->default(true)->after('margin_mode');
            $table->string('scale_in_mode', 20)->default('fixed')->after('scale_in_enabled');
            $table->decimal('scale_in_value', 20, 8)->default(0)->after('scale_in_mode');
            $table->unsignedSmallInteger('max_scale_ins')->default(0)->after('scale_in_value');
            $table->decimal('max_position_margin', 20, 8)->nullable()->after('max_scale_ins');
            $table->decimal('scale_in_min_distance_percent', 8, 4)->default(0)->after('max_position_margin');
            $table->unsignedInteger('scale_in_cooldown_minutes')->default(0)->after('scale_in_min_distance_percent');
        });
    }

    public function down(): void
    {
        Schema::table('bots', function (Blueprint $table) {
            $table->dropColumn([
                'scale_in_enabled',
                'scale_in_mode',
                'scale_in_value',
                'max_scale_ins',
                'max_position_margin',
                'scale_in_min_distance_percent',
                'scale_in_cooldown_minutes',
            ]);
        });
    }
};
