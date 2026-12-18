<?php

namespace Database\Seeders;

use App\Models\BlogArticle;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class BlogArticleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        $adminId = DB::table('admins')->value('id');
        $categoryId = DB::table('blog_categories')->where('slug', 'tutorials')->value('id');

        BlogArticle::updateOrCreate(
            ['slug' => 'tradingview-integration-tutorial'],
            [
                'lang' => 'en',
                'admin_id' => $adminId,
                'category_id' => $categoryId,
                'title' => 'TradingView Integration Tutorial',
                'image' => 'images/tradingview-logo-dark.png',
                'short_description' => 'Learn how to build your own Pine Script strategy or indicator and connect it to Tradeless using the automation standards, safe Pine Script v6 examples, and TradingView alerts.',
                'views' => 0,
                'content' => $this->content(),
            ]
        );
    }

    private function content(): string
    {
        return <<<'HTML'
<h2>Build your own Pine Script strategy or indicator and connect it to Tradeless</h2>
<p>Learn the Tradeless automation standards, start from safe Pine Script v6 examples, configure TradingView alerts, and connect those alerts to your bot without replacing the existing Marketplace strategy format.</p>

<h3>1. What you are building</h3>
<p>Your Pine code decides when a signal exists. Tradeless validates the alert and sends the normalized action through the existing bot engine.</p>
<ol>
    <li>Create or adapt a Pine Script strategy or indicator.</li>
    <li>Make the signal follow the Tradeless action and direction standards below.</li>
    <li>Create the matching TradingView alert.</li>
    <li>Copy the private Webhook URL and template from your Tradeless bot Setup Guide.</li>
    <li>Run a connection test before allowing trading actions.</li>
</ol>

<h3>2. Pine Script basics you need</h3>
<p><strong>Strategy</strong> — Use <code>strategy()</code> when TradingView should simulate entries/exits and generate order-fill alerts. Tradeless's existing Strategy Message Template reads <code>@{{strategy.order.alert_message}}</code> and <code>@{{strategy.order.action}}</code>.</p>
<p><strong>Indicator</strong> — Use <code>indicator()</code> with <code>alertcondition()</code> when you want custom alert conditions without strategy orders. Connect those alerts with the optional <code>tradingview_native_v1</code> JSON format.</p>
<p>The examples use confirmed bars so the starter logic does not intentionally fire intrabar. Your production logic can be different, but understand the timing implications before automating it.</p>

<h3>3. Tradeless Automation Standards</h3>
<p>These rules are the integration contract your own Pine code and TradingView alerts must respect.</p>
<ul>
    <li><strong>Event identity</strong> — <code>alert_id</code> and <code>timestamp</code> are required. Duplicate protection uses the pair <code>alert_id + timestamp</code>.</li>
    <li><strong>Symbol</strong> — <code>symbol</code> must resolve to the bot's configured symbol. Common TradingView prefixes and a trailing <code>.P</code> are normalized before comparison.</li>
    <li><strong>Direction and action</strong> — Long Entry opens/increases long exposure when allowed. Short Entry is Futures-only. Exit direction must match the active position. Native <code>side</code> is optional, but if supplied it must agree with the action.</li>
    <li><strong>Scale-In</strong> — A repeated same-direction Entry can become Scale-In when the bot is eligible. Keep using the normal Entry signal; do not invent a separate external Scale-In command.</li>
    <li><strong>One-Way vs Reversal</strong> — One-Way bots use Entry/Exit. Reversal bots may auto-open the opposite side after a normal Exit; use <code>close_only</code> / <code>Exit Only</code> when you must close and remain flat.</li>
    <li><strong>Security and testing</strong> — Never publish a private Webhook URL or webhook ID in reusable Pine source. Connection test first. Do not begin integration testing with a live <code>open</code>, <code>close</code>, or <code>reverse</code> action.</li>
</ul>

<h3>4. Strategy starter — Pine Script v6</h3>
<p>A long-only EMA example for Spot/Futures One-Way showing where Tradeless action messages belong. Replace the EMA conditions with your own strategy logic.</p>
<pre><code>//@version=6
strategy("PSLAB EMA Starter - Long Only", overlay = true, pyramiding = 0)

int fastLength = input.int(9, "Fast EMA", minval = 1)
int slowLength = input.int(21, "Slow EMA", minval = 2)
float fastEma = ta.ema(close, fastLength)
float slowEma = ta.ema(close, slowLength)

bool longEntry = barstate.isconfirmed and ta.crossover(fastEma, slowEma) and strategy.position_size == 0
bool longExit = barstate.isconfirmed and ta.crossunder(fastEma, slowEma) and strategy.position_size > 0

if longEntry
    strategy.entry("Long", strategy.long, alert_message = "Action: Long Entry")

// Reversal bot + stay flat: change this alert message to "Action: Long Exit Only".
if longExit
    strategy.close("Long", alert_message = "Action: Long Exit")

plot(fastEma, "Fast EMA")
plot(slowEma, "Slow EMA")</code></pre>
<p><strong>Reversal bots</strong> — For a signal that should close and remain flat, use <code>Action: Long Exit Only</code> (or Short Exit Only). A normal Exit on a reversal bot can auto-open the opposite side after cooldown.</p>
<p><strong>Connect the strategy alert</strong></p>
<ol>
    <li>Add the strategy to the chart that matches your bot's exchange/symbol.</li>
    <li>Create a TradingView alert from the strategy and select <strong>Order fills only</strong>.</li>
    <li>Open Tradeless → Trading Bots → your parent bot → Setup Guide.</li>
    <li>Copy the private Webhook URL and the existing <strong>Strategy Message Template</strong>.</li>
    <li>After changing strategy code or Inputs, recreate the TradingView alert so the alert uses the updated strategy state.</li>
</ol>

<h3>5. Indicator starter — TradingView Native v1</h3>
<p>Use indicator alert conditions with explicit Native JSON. This keeps Tradeless credentials out of reusable Pine source.</p>
<pre><code>//@version=6
indicator("PSLAB EMA Alert Starter - Long Only", overlay = true)

int fastLength = input.int(9, "Fast EMA", minval = 1)
int slowLength = input.int(21, "Slow EMA", minval = 2)
float fastEma = ta.ema(close, fastLength)
float slowEma = ta.ema(close, slowLength)

bool longEntry = barstate.isconfirmed and ta.crossover(fastEma, slowEma)
bool longExit = barstate.isconfirmed and ta.crossunder(fastEma, slowEma)

alertcondition(longEntry, "PSLAB Long Entry", "PSLAB Long Entry")
alertcondition(longExit, "PSLAB Long Exit", "PSLAB Long Exit")

plot(fastEma, "Fast EMA")
plot(slowEma, "Slow EMA")</code></pre>
<p><strong>Native Long Entry example</strong></p>
<pre><code>{
  "format": "tradingview_native_v1",
  "alert_id": "native-long-entry-@{{timenow}}",
  "timestamp": "@{{timenow}}",
  "symbol": "@{{ticker}}",
  "action": "open",
  "position_type": "long",
  "webhook_id": "YOUR_BOT_WEBHOOK_ID"
}</code></pre>
<p><strong>Connect the indicator alerts</strong></p>
<ol>
    <li>Create separate TradingView alerts for <strong>PSLAB Long Entry</strong> and <strong>PSLAB Long Exit</strong>.</li>
    <li>Use <strong>Once Per Bar Close</strong> for this starter.</li>
    <li>Copy the bot's private Webhook URL and optional <strong>TradingView Native Template</strong> from Setup Guide.</li>
    <li>Entry: <code>action = open</code>, <code>position_type = long</code>.</li>
    <li>Exit: use <code>action = close</code> for Spot/Futures One-Way, or <code>action = close_only</code> for a Reversal bot when you want to stay flat.</li>
</ol>

<h3>6. Signal reference</h3>
<p>Keep the external signal simple. Tradeless owns the downstream bot state, Scale-In eligibility, reconciliation, and exchange execution rules.</p>
<table>
    <thead>
        <tr><th>Intent</th><th>Strategy message</th><th>Native action</th><th>Direction</th></tr>
    </thead>
    <tbody>
        <tr><td>Open Long</td><td><code>Action: Long Entry</code></td><td><code>open</code></td><td><code>long</code></td></tr>
        <tr><td>Open Short (Futures)</td><td><code>Action: Short Entry</code></td><td><code>open</code></td><td><code>short</code></td></tr>
        <tr><td>Close Long</td><td><code>Action: Long Exit</code></td><td><code>close</code></td><td><code>long</code></td></tr>
        <tr><td>Close Short</td><td><code>Action: Short Exit</code></td><td><code>close</code></td><td><code>short</code></td></tr>
        <tr><td>Close and stay flat (Reversal)</td><td><code>Action: Long/Short Exit Only</code></td><td><code>close_only</code></td><td>active direction</td></tr>
        <tr><td>Explicit reverse (Reversal)</td><td><code>Action: Long/Short Reverse</code></td><td><code>reverse</code></td><td>active direction</td></tr>
    </tbody>
</table>
<p>Spot bots are long-only. Short and reverse signals are rejected. A same-direction Entry while already positioned can become Scale-In only when the bot is eligible.</p>

<h3>7. Test safely before trading</h3>
<p>Prove the webhook connection without creating an exchange order. For Postman/manual testing, replace <code>CURRENT_ISO_TIMESTAMP</code>, <code>YOUR_BOT_SYMBOL</code>, and <code>YOUR_BOT_WEBHOOK_ID</code> with fresh values from your own bot. Do not paste private values into public documentation or reusable Pine code.</p>
<pre><code>{
  "format": "tradingview_native_v1",
  "alert_id": "native-connection-test-001",
  "timestamp": "CURRENT_ISO_TIMESTAMP",
  "symbol": "YOUR_BOT_SYMBOL",
  "action": "test",
  "webhook_id": "YOUR_BOT_WEBHOOK_ID"
}</code></pre>
<p><strong>Expected result</strong> — A successful connection test confirms the bot is ready to receive alerts. It must not open a position, Scale-In, close a position, or propagate a copy trade.</p>

<h3>8. Troubleshooting</h3>
<p>Most rejected alerts are contract or bot-state issues, not reasons to bypass validation.</p>
<ul>
    <li><strong>Webhook not found:</strong> copy the current private URL again. Rotating a token invalidates the previous URL immediately.</li>
    <li><strong>Symbol mismatch:</strong> use the chart for the same market/symbol as the bot.</li>
    <li><strong>Unsupported action/direction:</strong> check Spot vs Futures and One-Way vs Reversal rules.</li>
    <li><strong>Same-direction Entry rejected:</strong> verify whether Scale-In is configured and currently eligible.</li>
    <li><strong>Exit rejected:</strong> the exit must match an active position and the bot may still be reconciling exchange state.</li>
    <li><strong>Duplicate/replay:</strong> send a fresh timestamp and an event identity that reflects the TradingView event being delivered.</li>
</ul>
<p>Keep these as reference integration starters. When an approved sample arrives, publish it as the official Tradeless sample without changing the backwards-compatible webhook contracts established above.</p>
HTML;
    }
}
