<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('failed_jobs')) {
            if (! Schema::hasColumn('failed_jobs', 'uuid')) {
                Schema::table('failed_jobs', function (Blueprint $table) {
                    $table->string('uuid')->nullable()->after('id');
                });

                DB::table('failed_jobs')
                    ->select('id')
                    ->whereNull('uuid')
                    ->chunkById(100, function ($jobs) {
                        foreach ($jobs as $job) {
                            DB::table('failed_jobs')
                                ->where('id', $job->id)
                                ->update(['uuid' => (string) Str::uuid()]);
                        }
                    });

                Schema::table('failed_jobs', function (Blueprint $table) {
                    $table->unique('uuid');
                });
            }

            return;
        }

        Schema::create('failed_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('uuid')->unique();
            $table->text('connection');
            $table->text('queue');
            $table->longText('payload');
            $table->longText('exception');
            $table->timestamp('failed_at')->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('failed_jobs');
    }
};
