<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasIndex('exchange_api_keys', 'exchange_api_keys_scope_unique')) {
            Schema::table('exchange_api_keys', function (Blueprint $table) {
                $table->unique(
                    ['user_id', 'exchange_id', 'is_live', 'account_scope_hash'],
                    'exchange_api_keys_scope_unique'
                );
            });
        }

        if (!$this->hasTargetEmailKeyColumn()) {
            Schema::table('bot_shares', function (Blueprint $table) {
                $column = $table->string('target_email_key', 255)->nullable();

                DB::getDriverName() === 'sqlite'
                    ? $column->virtualAs("IFNULL(email, '')")
                    : $column->storedAs("IFNULL(email, '')");
            });
        }

        $this->mergeDuplicateBotShares();

        if (!Schema::hasIndex('bot_shares', 'bot_shares_target_unique')) {
            Schema::table('bot_shares', function (Blueprint $table) {
                $table->unique(
                    ['parent_bot_id', 'owner_user_id', 'source', 'target_email_key'],
                    'bot_shares_target_unique'
                );
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('bot_shares', 'bot_shares_target_unique')) {
            Schema::table('bot_shares', function (Blueprint $table) {
                $table->dropUnique('bot_shares_target_unique');
            });
        }

        if ($this->hasTargetEmailKeyColumn()) {
            Schema::table('bot_shares', function (Blueprint $table) {
                $table->dropColumn('target_email_key');
            });
        }

        if (Schema::hasIndex('exchange_api_keys', 'exchange_api_keys_scope_unique')) {
            Schema::table('exchange_api_keys', function (Blueprint $table) {
                $table->dropUnique('exchange_api_keys_scope_unique');
            });
        }
    }

    protected function mergeDuplicateBotShares(): void
    {
    
        $groups = DB::table('bot_shares')
            ->selectRaw('MIN(id) AS keeper_id, parent_bot_id, owner_user_id, source, target_email_key')
            ->groupBy('parent_bot_id', 'owner_user_id', 'source', 'target_email_key')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($groups as $group) {
            DB::transaction(function () use ($group): void {
                $duplicateIds = DB::table('bot_shares')
                    ->where('parent_bot_id', $group->parent_bot_id)
                    ->where('owner_user_id', $group->owner_user_id)
                    ->where('source', $group->source)
                    ->where('target_email_key', $group->target_email_key)
                    ->where('id', '<>', $group->keeper_id)
                    ->pluck('id');

                if ($duplicateIds->isEmpty()) {
                    return;
                }

                DB::table('bots')->whereIn('share_id', $duplicateIds)->update([
                    'share_id' => $group->keeper_id,
                ]);
                DB::table('bot_copiers')->whereIn('share_id', $duplicateIds)->update([
                    'share_id' => $group->keeper_id,
                ]);
                DB::table('bot_shares')->whereIn('id', $duplicateIds)->delete();
            });
        }
    }

    protected function hasTargetEmailKeyColumn(): bool
    {
        if (Schema::hasColumn('bot_shares', 'target_email_key')) {
            return true;
        }

        return DB::getDriverName() === 'sqlite'
            && collect(DB::select("PRAGMA table_xinfo('bot_shares')"))
                ->contains(fn ($column) => $column->name === 'target_email_key');
    }
};
