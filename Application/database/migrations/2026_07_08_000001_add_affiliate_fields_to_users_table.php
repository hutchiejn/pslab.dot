<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'referral_code')) {
                $table->string('referral_code', 32)->nullable()->unique()->after('email');
            }

            if (!Schema::hasColumn('users', 'referrer_id')) {
                $table->unsignedBigInteger('referrer_id')->nullable()->after('referral_code');
                $table->foreign('referrer_id')->references('id')->on('users')->nullOnDelete();
            }

            if (!Schema::hasColumn('users', 'referred_at')) {
                $table->timestamp('referred_at')->nullable()->after('referrer_id');
            }

            if (!Schema::hasColumn('users', 'affiliate_commission_percentage')) {
                $table->decimal('affiliate_commission_percentage', 5, 2)->nullable()->after('referred_at');
            }
        });

        DB::table('users')
            ->whereNull('referral_code')
            ->orderBy('id')
            ->get(['id'])
            ->each(function ($user) {
                DB::table('users')
                    ->where('id', $user->id)
                    ->update([
                        'referral_code' => $this->generateUniqueCode(),
                    ]);
            });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'referrer_id')) {
                $table->dropForeign(['referrer_id']);
                $table->dropColumn('referrer_id');
            }

            if (Schema::hasColumn('users', 'referral_code')) {
                $table->dropUnique(['referral_code']);
                $table->dropColumn('referral_code');
            }

            if (Schema::hasColumn('users', 'referred_at')) {
                $table->dropColumn('referred_at');
            }

            if (Schema::hasColumn('users', 'affiliate_commission_percentage')) {
                $table->dropColumn('affiliate_commission_percentage');
            }
        });
    }

    protected function generateUniqueCode(int $length = 8): string
    {
        $alphabet = '23456789abcdefghjkmnpqrstuvwxyz';

        do {
            $code = '';

            for ($i = 0; $i < $length; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (DB::table('users')->where('referral_code', $code)->exists());

        return $code;
    }
};
