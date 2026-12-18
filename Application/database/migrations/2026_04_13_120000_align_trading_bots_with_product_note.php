<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('symbols')) {
            Schema::create('symbols', function (Blueprint $table) {
                $table->id();
                $table->foreignId('exchange_id')->constrained('exchanges')->cascadeOnDelete();
                $table->string('name', 30);
                $table->boolean('is_enabled')->default(true);
                $table->timestamps();

                $table->unique(['exchange_id', 'name']);
            });
        }

        if (!Schema::hasTable('bot_webhook_events')) {
            Schema::create('bot_webhook_events', function (Blueprint $table) {
                $table->id();
                $table->foreignId('bot_id')->constrained('bots')->cascadeOnDelete();
                $table->string('alert_id')->nullable();
                $table->string('webhook_token', 96);
                $table->string('webhook_id', 64)->nullable();
                $table->string('symbol', 30)->nullable();
                $table->string('action', 30)->nullable();
                $table->string('side', 20)->nullable();
                $table->json('payload')->nullable();
                $table->string('status', 30)->default('pending');
                $table->text('status_message')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->text('user_agent')->nullable();
                $table->timestamp('received_at')->nullable();
                $table->timestamp('processed_at')->nullable();
                $table->timestamps();

                $table->index(['bot_id', 'status']);
                $table->index(['status', 'created_at']);
            });
        }

        if (Schema::hasTable('bot_positions') && !Schema::hasColumn('bot_positions', 'close_source')) {
            Schema::table('bot_positions', function (Blueprint $table) {
                $table->string('close_source', 40)->nullable()->after('is_manual_close');
            });
        }

        if (Schema::hasTable('bots')) {
            $seenWebhookUrls = [];
            $seenWebhookIds = [];

            DB::table('bots')
                ->orderBy('id')
                ->get(['id', 'hash', 'webhook_url', 'webhook_id'])
                ->each(function ($bot) use (&$seenWebhookUrls, &$seenWebhookIds) {
                    $updates = [];

                    if (empty($bot->hash)) {
                        do {
                            $hash = Str::random(15);
                        } while (DB::table('bots')->where('hash', $hash)->exists());

                        $updates['hash'] = $hash;
                    }

                    if (empty($bot->webhook_url) || in_array($bot->webhook_url, $seenWebhookUrls, true)) {
                        do {
                            $webhookUrl = Str::random(32);
                        } while (in_array($webhookUrl, $seenWebhookUrls, true));

                        $updates['webhook_url'] = $webhookUrl;
                        $seenWebhookUrls[] = $webhookUrl;
                    } else {
                        $seenWebhookUrls[] = $bot->webhook_url;
                    }

                    if (empty($bot->webhook_id) || in_array($bot->webhook_id, $seenWebhookIds, true)) {
                        do {
                            $webhookId = Str::upper(Str::random(10));
                        } while (in_array($webhookId, $seenWebhookIds, true));

                        $updates['webhook_id'] = $webhookId;
                        $seenWebhookIds[] = $webhookId;
                    } else {
                        $seenWebhookIds[] = $bot->webhook_id;
                    }

                    if (!empty($updates)) {
                        DB::table('bots')->where('id', $bot->id)->update($updates);
                    }
                });

            Schema::table('bots', function (Blueprint $table) {
                $table->unique('webhook_url', 'bots_webhook_url_unique');
                $table->unique('webhook_id', 'bots_webhook_id_unique');
            });
        }

        $this->seedDefaultSymbols();
    }

    public function down(): void
    {
        if (Schema::hasTable('bots')) {
            try {
                Schema::table('bots', function (Blueprint $table) {
                    $table->dropUnique('bots_webhook_url_unique');
                    $table->dropUnique('bots_webhook_id_unique');
                });
            } catch (\Throwable $e) {
                // Ignore missing index errors during rollback.
            }
        }

        if (Schema::hasTable('bot_positions') && Schema::hasColumn('bot_positions', 'close_source')) {
            Schema::table('bot_positions', function (Blueprint $table) {
                $table->dropColumn('close_source');
            });
        }

        Schema::dropIfExists('bot_webhook_events');
        Schema::dropIfExists('symbols');
    }

    protected function seedDefaultSymbols(): void
    {
        if (!Schema::hasTable('exchanges') || !Schema::hasTable('symbols')) {
            return;
        }

        $exchangeId = DB::table('exchanges')->where('name', 'Binance')->value('id');

        if (!$exchangeId) {
            $exchangeId = DB::table('exchanges')->insertGetId([
                'name' => 'Binance',
                'description' => 'Binance Futures',
                'link' => 'https://binance.com',
                'logo_url' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $defaultSymbols = ['BTCUSDT', 'ETHUSDT', 'SOLUSDT'];
        $settingsRow = Schema::hasTable('settings')
            ? DB::table('settings')->where('key', 'trading_bots')->first()
            : null;

        if ($settingsRow && !empty($settingsRow->value)) {
            $decoded = json_decode($settingsRow->value, true);
            $configuredSymbols = collect(explode(',', (string) ($decoded['allowed_symbols'] ?? '')))
                ->map(fn ($symbol) => strtoupper(trim($symbol)))
                ->filter()
                ->values()
                ->all();

            if (!empty($configuredSymbols)) {
                $defaultSymbols = $configuredSymbols;
            }
        }

        foreach ($defaultSymbols as $symbol) {
            DB::table('symbols')->updateOrInsert(
                ['exchange_id' => $exchangeId, 'name' => $symbol],
                ['is_enabled' => true, 'updated_at' => now(), 'created_at' => now()]
            );
        }
    }
};
