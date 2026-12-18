<?php

namespace Tests\Feature\TradingBots;

use App\Models\BotOrderExecution;
use App\Models\BotPosition;
use App\Services\TradingBots\BotCloseFillProof;
use Tests\TestCase;

class BotScheduledCloseAccountingProofTest extends TestCase
{
    private function records(): array
    {
        $id = 'pslcl91b8ac3a540d1d2b7056caee23b';
        $exchangeId = '1496681706642931713';
        $position = new BotPosition();
        $position->forceFill([
            'id' => 109,
            'price_exit' => '2440.99000000',
            'pnl' => '-0.19714116',
            'close_status' => BotPosition::CLOSE_STATUS_SYNCED,
            'close_source' => BotPosition::CLOSE_SOURCE_SCHEDULED_ACTION,
            'close_client_order_id' => $id,
            'close_exchange_order_id' => $exchangeId,
            'closing_data' => ['final_sync' => ['data' => [
                'client_order_id' => $id,
                'exchange_order_id' => $exchangeId,
                'order_status' => 'FILLED',
                'executed_qty' => 0.03,
                'price_exit' => 2440.99,
                'net_pnl' => -0.19714116,
            ]]],
        ]);
        $execution = new BotOrderExecution();
        $execution->forceFill([
            'bot_position_id' => 109,
            'status' => BotOrderExecution::STATUS_COMPLETED,
            'requested_quantity' => '0.030000000000',
        ]);
        $proof = ['client_order_id' => $id, 'exchange_order_id' => $exchangeId,
            'executed_qty' => 0.03, 'net_pnl' => -0.31687436];
        $accounting = ['price_exit' => 2440.99,
            'exchange_window_net_pnl' => -0.31687436,
            'position_net_pnl' => -0.19714116];

        return [$position, $execution, $proof, $accounting];
    }

    public function test_it_accepts_position_scoped_realized_pnl_without_requiring_raw_history_window_pnl(): void
    {
        [$p, $e, $proof, $accounting] = $this->records();
        $this->assertTrue(BotCloseFillProof::matchesFinalizedPosition($p, $e, $proof, $accounting));
        $this->assertNotSame($accounting['position_net_pnl'], $proof['net_pnl']);
    }

    public function test_it_rejects_wrong_identity_quantity_and_missing_final_sync(): void
    {
        foreach (['close_client_order_id', 'close_exchange_order_id'] as $field) {
            [$p, $e, $proof, $accounting] = $this->records();
            $p->forceFill([$field => 'wrong']);
            $this->assertFalse(BotCloseFillProof::matchesFinalizedPosition($p, $e, $proof, $accounting));
        }

        foreach ([['requested_quantity', '0.02'], ['bot_position_id', 888], ['status', 'unknown']] as [$field, $value]) {
            [$p, $e, $proof, $accounting] = $this->records();
            $e->forceFill([$field => $value]);
            $this->assertFalse(BotCloseFillProof::matchesFinalizedPosition($p, $e, $proof, $accounting));
        }

        [$p, $e, $proof, $accounting] = $this->records();
        $p->forceFill(['closing_data' => null]);
        $this->assertFalse(BotCloseFillProof::matchesFinalizedPosition($p, $e, $proof, $accounting));
    }

    public function test_it_rejects_wrong_position_pnl_forged_final_sync_and_unverified_window_net(): void
    {
        [$p, $e, $proof, $accounting] = $this->records();
        $p->forceFill(['pnl' => '0.00000000']);
        $this->assertFalse(BotCloseFillProof::matchesFinalizedPosition($p, $e, $proof, $accounting));

        [$p, $e, $proof, $accounting] = $this->records();
        $closing = $p->closing_data;
        $closing['final_sync']['data']['net_pnl'] = -0.31687436;
        $p->forceFill(['closing_data' => $closing]);
        $this->assertFalse(BotCloseFillProof::matchesFinalizedPosition($p, $e, $proof, $accounting));

        [$p, $e, $proof, $accounting] = $this->records();
        $accounting['exchange_window_net_pnl'] = 0.0;
        $this->assertFalse(BotCloseFillProof::matchesFinalizedPosition($p, $e, $proof, $accounting));
    }
}
