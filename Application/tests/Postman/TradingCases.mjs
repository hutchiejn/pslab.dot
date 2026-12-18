const buy = 'BUY';
const sell = 'SELL';
const closeBuy = 'BUY reduce-only';
const closeSell = 'SELL reduce-only';

function adaptive(name, bot, previous, current, side, expected, overrides = {}) {
    const [previous_position, previous_position_size] = previous;
    const [current_position, current_position_size] = current;
    return {
        name, bot, format: 'adaptive', expected,
        fields: {
            previous_position, previous_position_size: String(previous_position_size),
            current_position, current_position_size: String(current_position_size),
            side, fill_price: '50000',
            contracts: String(previous_position === current_position || [previous_position, current_position].includes('flat')
                ? Math.abs(current_position_size - previous_position_size) || 1
                : previous_position_size + current_position_size),
            ...overrides,
        },
    };
}

function native(name, bot, action, position_type, expected, overrides = {}) {
    return { name, bot, format: 'native', fields: { action, position_type, ...overrides }, expected };
}

function strategy(name, message, side, expected) {
    return { name, bot: 'strategy', format: 'strategy', fields: { message, side }, expected };
}

const flat = ['flat', 0];
const long = ['long', 1];
const short = ['short', 1];
const long2 = ['long', 2];
const short2 = ['short', 2];
const terminal = (action, active, orders = [], extra = {}) => ({ action, active, orders, ...extra });
const rejected = (message, active = [], queued = false) => ({
    status: queued ? 202 : 422, final: 'failed', message, active, orders: [],
});

export const tradingCases = [
    adaptive('Open a long from flat', 'adaptive', flat, long, 'buy', terminal('open', ['long'], [buy], { remember: 'adaptive-long' })),
    adaptive('Replay a completed fill', 'adaptive', flat, long, 'buy', terminal('open', ['long'], [], { status: 200, replay: 'adaptive-long' })),
    adaptive('Reject a second flat-to-long fill while long', 'adaptive', flat, long, 'buy', rejected('previous Flat', ['long'], true)),
    adaptive('Scale into the same long', 'adaptive', long, long2, 'buy', terminal('open', ['long'], [buy], { scale: 1 })),
    adaptive('Reject a partial reduction', 'adaptive', long2, long, 'sell', rejected('partial position reductions', ['long'])),
    adaptive('Reject an unchanged position', 'adaptive', long2, long2, 'buy', rejected('did not change', ['long'])),
    adaptive('Close the full long and stay flat', 'adaptive', long2, flat, 'sell', terminal('close_only', [], [closeSell])),
    adaptive('Open a short from flat', 'adaptive_short', flat, short, 'sell', terminal('open', ['short'], [sell])),
    adaptive('Reject short scale-in when disabled', 'adaptive_short', short, short2, 'sell',
        rejected('already has an open position', ['short'], true)),
    adaptive('Reject a previous direction that disagrees with the bot', 'adaptive_short', long, flat, 'sell',
        rejected('position direction does not match', ['short'], true)),
    adaptive('Close the full short and stay flat', 'adaptive_short', short, flat, 'buy', terminal('close_only', [], [closeBuy])),
    adaptive('Reject a reversal on a one-way bot', 'adaptive_short', short, long, 'buy', rejected('only allowed for reversal bots', [], true)),
    adaptive('Open a reversal bot long', 'adaptive_reverse', flat, long, 'buy', terminal('open', ['long'], [buy])),
    adaptive('Reverse a long to short', 'adaptive_reverse', long, short2, 'sell', terminal('reverse', ['short'], [closeSell, sell])),
    adaptive('Reverse a short to long', 'adaptive_reverse', short2, long, 'buy', terminal('reverse', ['long'], [closeBuy, buy])),
    adaptive('Close a reversal bot to flat', 'adaptive_reverse', long, flat, 'sell', terminal('close_only', [], [closeSell])),
    adaptive('Reject the wrong order side', 'adaptive_reverse', flat, long, 'sell', rejected('Incorrect side')),
    adaptive('Reject inconsistent position sizes', 'adaptive_reverse', ['flat', 1], long, 'buy', rejected('inconsistent')),
    adaptive('Reject a mismatched symbol', 'adaptive_short', flat, short, 'sell', rejected('symbol does not match'), { symbol: 'BINANCE:ETHUSDT.P' }),
    adaptive('Reject an unresolved TradingView placeholder', 'adaptive_short', flat, short, 'sell', rejected('placeholders must be resolved'), { fill_price: 'UNRESOLVED_TRADINGVIEW_PRICE' }),
    adaptive('Open a Spot long', 'spot', flat, long, 'buy', terminal('open', ['long'], [buy])),
    adaptive('Close a Spot long', 'spot', long, flat, 'sell', terminal('close_only', [], [sell])),
    adaptive('Reject a Spot short', 'spot', flat, short, 'sell', rejected('Spot bots only accept', [], true)),
    adaptive('Open with one of two execution targets rejecting', 'partial', flat, long, 'buy',
        terminal('open', ['long'], [buy, 'BUY rejected'])),
    adaptive('Close the filled target without submitting to the flat target', 'partial', long, flat, 'sell',
        terminal('close_only', [], [closeSell])),
    adaptive('Copy a long entry to the follower', 'adaptive_copy', flat, long, 'buy',
        terminal('open', ['long'], [buy, buy], { copiers: ['long'] })),
    adaptive('Copy the full exit to the follower', 'adaptive_copy', long, flat, 'sell',
        terminal('close_only', [], [closeSell, closeSell], { copiers: [] })),

    native('Verify the webhook connection', 'native', 'test', undefined,
        terminal('test', [], [], { status: 200, verified: true })),
    native('Open a long without an explicit side', 'native', 'open', 'long', terminal('open', ['long'], [buy], { remember: 'native-long' })),
    native('Replay a completed native entry', 'native', 'open', 'long', terminal('open', ['long'], [], { status: 200, replay: 'native-long' })),
    native('Scale into a long', 'native', 'open', 'long', terminal('open', ['long'], [buy], { scale: 1 })),
    native('Reject a close with a conflicting side', 'native', 'close', 'long', rejected('Incorrect side', ['long']), { side: 'buy' }),
    native('Close a one-way long', 'native', 'close', 'long', terminal('close', [], [closeSell])),
    native('Reject a close while flat', 'native', 'close', 'long', rejected('No open position')),
    native('Open a short', 'native_short', 'open', 'short', terminal('open', ['short'], [sell])),
    native('Reject short scale-in when disabled', 'native_short', 'open', 'short', rejected('already has an open position', ['short'])),
    native('Reject close-only on a one-way bot', 'native_short', 'close_only', 'short', rejected('only allowed for reversal bots', ['short'])),
    native('Reject reverse on a one-way bot', 'native_short', 'reverse', 'short', rejected('only allowed for reversal bots', ['short'])),
    native('Close a one-way short', 'native_short', 'close', 'short', terminal('close', [], [closeBuy])),
    native('Open a reversal bot long', 'native_reverse', 'open', 'long', terminal('open', ['long'], [buy])),
    native('Reverse a long to short explicitly', 'native_reverse', 'reverse', 'long', terminal('reverse', ['short'], [closeSell, sell])),
    native('Close a short and auto-reopen long', 'native_reverse', 'close', 'short', terminal('close', ['long'], [closeBuy, buy])),
    native('Close a reversal bot without reopening', 'native_reverse', 'close_only', 'long', terminal('close_only', [], [closeSell])),
    native('Open a Spot long', 'spot_native', 'open', 'long', terminal('open', ['long'], [buy])),
    native('Close a Spot long', 'spot_native', 'close', 'long', terminal('close', [], [sell])),
    native('Reject a Spot short', 'spot_native', 'open', 'short', rejected('Spot bots only accept')),
    native('Reject a missing alert ID', 'native', 'open', 'long', rejected('Missing field: alert_id'), { alert_id: undefined }),
    native('Reject a mismatched webhook ID', 'native', 'open', 'long', rejected('Webhook ID does not match'), { webhook_id: 'different-synthetic-id' }),
    native('Copy a short entry to the follower', 'native_copy', 'open', 'short',
        terminal('open', ['short'], [sell, sell], { copiers: ['short'] })),
    native('Copy a short exit to the follower', 'native_copy', 'close', 'short',
        terminal('close', [], [closeBuy, closeBuy], { copiers: [] })),

    strategy('Open a long using the Pine alert message', 'Action: Long Entry', 'buy', terminal('open', ['long'], [buy])),
    strategy('Close a long using the Pine alert message', 'Action: Long Exit', 'sell', terminal('close', [], [closeSell])),
    strategy('Reject unsupported Pine alert text', 'Unrecognized signal', 'buy', rejected('Invalid action')),
];
