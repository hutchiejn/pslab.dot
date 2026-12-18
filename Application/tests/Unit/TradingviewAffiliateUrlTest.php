<?php

namespace Tests\Unit;

use Tests\TestCase;

class TradingviewAffiliateUrlTest extends TestCase
{
    public function test_it_adds_affiliate_id_with_trailing_slash_for_chart_share_links(): void
    {
        $url = tradingviewAffiliateUrl('https://www.tradingview.com/chart/x9dVlIbM');

        $this->assertSame('https://www.tradingview.com/chart/x9dVlIbM/?aff_id=164521', $url);
    }

    public function test_it_adds_affiliate_id_with_trailing_slash_for_chart_root(): void
    {
        $url = tradingviewAffiliateUrl('https://www.tradingview.com/chart');

        $this->assertSame('https://www.tradingview.com/chart/?aff_id=164521', $url);
    }
}
