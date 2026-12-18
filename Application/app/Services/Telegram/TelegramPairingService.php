<?php

namespace App\Services\Telegram;

use App\Models\TelegramConnection;
use App\Models\TelegramPairingToken;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class TelegramPairingService
{
    public function __construct(private TelegramConfigurationService $configuration)
    {
    }

    public function isAvailable(): bool
    {
        return $this->configuration->isAvailable() && $this->botUsername() !== null;
    }

    public function shouldPromptConnection(User $user): bool
    {
        return $this->isAvailable()
            && $user->bots()->exists()
            && !($user->telegramConnection?->is_active ?? false);
    }

    public function createPairingLink(User $user): string
    {
        $username = $this->botUsername();

        if (!$this->isAvailable() || $username === null) {
            throw new RuntimeException('Telegram connection is not configured.');
        }

        $rawToken = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $ttlMinutes = $this->configuration->pairingTtlMinutes();

        DB::transaction(function () use ($user, $rawToken, $ttlMinutes) {
            TelegramPairingToken::query()->updateOrCreate(
                ['user_id' => $user->getKey()],
                [
                    'token_hash' => hash('sha256', $rawToken),
                    'expires_at' => now()->addMinutes($ttlMinutes),
                    'consumed_at' => null,
                ]
            );
        });

        return sprintf('https://t.me/%s?start=%s', $username, $rawToken);
    }

    public function consume(
        string $rawToken,
        int $telegramUserId,
        int $telegramChatId,
        ?string $telegramUsername
    ): ?TelegramConnection {
        if (!preg_match('/^[A-Za-z0-9_-]{43}$/D', $rawToken)
            || $telegramUserId <= 0
            || $telegramChatId <= 0
            || $telegramUserId !== $telegramChatId) {
            return null;
        }

        try {
            return DB::transaction(function () use ($rawToken, $telegramUserId, $telegramChatId, $telegramUsername) {
                $pairingToken = TelegramPairingToken::query()
                    ->where('token_hash', hash('sha256', $rawToken))
                    ->lockForUpdate()
                    ->first();

                if (!$pairingToken
                    || $pairingToken->consumed_at
                    || $pairingToken->expires_at->lessThanOrEqualTo(now())) {
                    return null;
                }

                $identityConnection = TelegramConnection::query()
                    ->where(function ($query) use ($telegramUserId, $telegramChatId) {
                        $query->where('telegram_user_id', $telegramUserId)
                            ->orWhere('telegram_chat_id', $telegramChatId);
                    })
                    ->lockForUpdate()
                    ->first();

                if ($identityConnection && (int) $identityConnection->user_id !== (int) $pairingToken->user_id) {
                    return null;
                }

                $connection = TelegramConnection::query()
                    ->where('user_id', $pairingToken->user_id)
                    ->lockForUpdate()
                    ->first() ?? new TelegramConnection(['user_id' => $pairingToken->user_id]);

                $connectedAt = now();
                $connection->forceFill([
                    'telegram_user_id' => $telegramUserId,
                    'telegram_chat_id' => $telegramChatId,
                    'telegram_username' => $this->normalizeTelegramUsername($telegramUsername),
                    'is_active' => true,
                    'connected_at' => $connectedAt,
                    'last_verified_at' => $connectedAt,
                    'disconnected_at' => null,
                    'disabled_at' => null,
                    'disabled_reason' => null,
                ])->save();

                $pairingToken->forceFill(['consumed_at' => $connectedAt])->save();

                return $connection;
            });
        } catch (QueryException $exception) {
            if (in_array((string) $exception->getCode(), ['23000', '23505'], true)) {
                return null;
            }

            throw $exception;
        }
    }

    public function disconnect(User $user): void
    {
        DB::transaction(function () use ($user) {
            TelegramPairingToken::query()->where('user_id', $user->getKey())->delete();

            $connection = TelegramConnection::query()
                ->where('user_id', $user->getKey())
                ->lockForUpdate()
                ->first();

            if (!$connection) {
                return;
            }

            $connection->forceFill([
                'telegram_user_id' => null,
                'telegram_chat_id' => null,
                'telegram_username' => null,
                'is_active' => false,
                'disconnected_at' => now(),
                'disabled_at' => null,
                'disabled_reason' => null,
            ])->save();
        });
    }

    protected function botUsername(): ?string
    {
        $username = $this->configuration->botUsername() ?? '';

        if (!preg_match('/^[A-Za-z][A-Za-z0-9_]{1,28}[Bb][Oo][Tt]$/D', $username)) {
            return null;
        }

        return $username;
    }

    protected function normalizeTelegramUsername(?string $username): ?string
    {
        $username = ltrim(trim((string) $username), '@');

        if ($username === '' || !preg_match('/^[A-Za-z0-9_]{1,64}$/D', $username)) {
            return null;
        }

        return $username;
    }
}
