<?php

namespace Tests\Feature\TradingBots;

use App\Models\Bot;
use App\Services\TradingBots\BotCopyAcceptService;
use App\Services\TradingBots\BotCreationService;
use App\Services\TradingBots\BotTermsAcceptance;
use Illuminate\Support\ViewErrorBag;
use Mockery;
use Tests\Concerns\UsesMinimalTradingBotSchema;
use Tests\TestCase;

class BotCreationConsentTest extends TestCase
{
    use UsesMinimalTradingBotSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMinimalTradingBotSchema();
    }

    public function test_both_creation_endpoints_reject_missing_or_declined_confirmation_before_creating_a_bot(): void
    {
        $user = $this->createSubscribedUser();
        $account = $this->createExchangeApiKey($user, $this->createExchange());
        $this->app->instance(BotCreationService::class, Mockery::mock(BotCreationService::class)->shouldNotReceive('createForUser')->getMock());
        $this->app->instance(BotCopyAcceptService::class, Mockery::mock(BotCopyAcceptService::class)->shouldNotReceive('acceptShare')->getMock());
        $this->actingAs($user);
        $payload = [
            'exchange_api_key_id' => $account->id, 'name' => 'Consent required',
            'symbol' => 'BTCUSDT', 'bot_type' => 'oneway', 'investment_type' => 'Fixed',
            'investment_value' => 25, 'leverage' => 5, 'margin_mode' => 'isolated',
        ];

        foreach ([route('user.bots.store'), route('copy-trade.accept', 'consent-check')] as $url) {
            foreach ([null, false, 0, 'false', 'off', 'no', []] as $confirmation) {
                $data = $payload + ['bot_terms_revision' => BotTermsAcceptance::currentRevision()];
                if ($confirmation !== null) {
                    $data['bot_terms_accepted'] = $confirmation;
                }
                $this->postJson($url, $data)->assertUnprocessable()->assertJsonValidationErrors('bot_terms_accepted');
                $this->assertSame(0, Bot::count());
            }

            $this->postJson($url, $payload + ['bot_terms_accepted' => '1'])
                ->assertUnprocessable()->assertJsonValidationErrors('bot_terms_revision');
            $this->postJson($url, $payload + ['bot_terms_accepted' => '1', 'bot_terms_revision' => str_repeat('0', 64)])
                ->assertUnprocessable()->assertJsonValidationErrors('bot_terms_revision');
            $this->assertSame(0, Bot::count());
        }
    }

    public function test_confirmation_is_not_reused_from_old_input_and_links_to_the_existing_terms_and_risks(): void
    {
        session()->flashInput(['bot_terms_accepted' => '1']);
        $html = view('user.bots.partials.risk-consent', ['errors' => new ViewErrorBag()])->render();
        $dom = new \DOMDocument();
        @$dom->loadHTML($html);
        $input = (new \DOMXPath($dom))->query('//input[@name="bot_terms_accepted"]')->item(0);
        $this->assertNotNull($input);
        $this->assertSame('hidden', $input->getAttribute('type'));
        $this->assertSame('', $input->getAttribute('value'));
        $confirmation = (new \DOMXPath($dom))->query('//input[@id="bot-risk-confirmation"]')->item(0);
        $this->assertTrue($confirmation->hasAttribute('required'));
        $this->assertFalse($confirmation->hasAttribute('checked'));
        $this->assertStringContainsString('name="bot_terms_revision" value="'.BotTermsAcceptance::currentRevision().'"', $html);
        $this->assertStringContainsString('modal-dialog-scrollable', $html);
        $this->assertStringContainsString('Agree and Create Bot', $html);
        $this->assertStringContainsString(route('terms'), $html);
        $this->assertStringContainsString(route('disclaimer'), $html);
        $this->assertStringContainsString('loss of capital', $html);
        $this->assertStringContainsString('System failures', $html);
    }
}
