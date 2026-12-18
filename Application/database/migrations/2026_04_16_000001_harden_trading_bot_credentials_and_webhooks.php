<?php

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exchange_api_keys', function (Blueprint $table) {
            $table->text('key')->change();
            $table->text('secret')->change();
        });

        Schema::table('bots', function (Blueprint $table) {
            $table->dropUnique('bots_webhook_url_unique');
        });

        Schema::table('bots', function (Blueprint $table) {
            $table->text('webhook_url')->nullable()->change();
            $table->string('webhook_token_hash', 64)->nullable()->after('webhook_url');
        });

        Schema::table('bot_webhook_events', function (Blueprint $table) {
            $table->text('webhook_token')->change();
        });

        $this->transformExchangeApiKeys(fn (?string $value) => $this->encryptValue($value));
        $this->transformBots(fn (?string $value) => $this->encryptValue($value));
        $this->transformWebhookEvents(fn (?string $value) => $this->encryptValue($value));

        Schema::table('bots', function (Blueprint $table) {
            $table->unique('webhook_token_hash', 'bots_webhook_token_hash_unique');
        });
    }

    public function down(): void
    {
        Schema::table('bots', function (Blueprint $table) {
            $table->dropUnique('bots_webhook_token_hash_unique');
        });

        $this->transformExchangeApiKeys(fn (?string $value) => $this->decryptValue($value));
        $this->transformBots(fn (?string $value) => $this->decryptValue($value));
        $this->transformWebhookEvents(fn (?string $value) => $this->decryptValue($value));

        Schema::table('bot_webhook_events', function (Blueprint $table) {
            $table->string('webhook_token', 96)->change();
        });

        Schema::table('bots', function (Blueprint $table) {
            $table->dropColumn('webhook_token_hash');
            $table->string('webhook_url', 96)->nullable()->change();
            $table->unique('webhook_url', 'bots_webhook_url_unique');
        });

        Schema::table('exchange_api_keys', function (Blueprint $table) {
            $table->string('key')->change();
            $table->string('secret')->change();
        });
    }

    protected function transformExchangeApiKeys(callable $transformer): void
    {
        DB::table('exchange_api_keys')
            ->orderBy('id')
            ->chunkById(100, function ($rows) use ($transformer) {
                foreach ($rows as $row) {
                    DB::table('exchange_api_keys')
                        ->where('id', $row->id)
                        ->update([
                            'key' => $transformer($row->key),
                            'secret' => $transformer($row->secret),
                        ]);
                }
            });
    }

    protected function transformBots(callable $transformer): void
    {
        DB::table('bots')
            ->orderBy('id')
            ->chunkById(100, function ($rows) use ($transformer) {
                foreach ($rows as $row) {
                    $token = $this->decryptValue($row->webhook_url);

                    DB::table('bots')
                        ->where('id', $row->id)
                        ->update([
                            'webhook_url' => $transformer($row->webhook_url),
                            'webhook_token_hash' => filled($token) ? hash('sha256', $token) : null,
                        ]);
                }
            });
    }

    protected function transformWebhookEvents(callable $transformer): void
    {
        DB::table('bot_webhook_events')
            ->orderBy('id')
            ->chunkById(100, function ($rows) use ($transformer) {
                foreach ($rows as $row) {
                    DB::table('bot_webhook_events')
                        ->where('id', $row->id)
                        ->update([
                            'webhook_token' => $transformer($row->webhook_token),
                        ]);
                }
            });
    }

    protected function encryptValue(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }

        try {
            Crypt::decryptString($value);

            return $value;
        } catch (DecryptException) {
            return Crypt::encryptString($value);
        }
    }

    protected function decryptValue(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }

        try {
            return Crypt::decryptString($value);
        } catch (DecryptException) {
            return $value;
        }
    }
};
