# Binance SPOT API Error Fix - "Invalid API-key" (HTTP 401)

## 🔴 Error

```json
{
  "success": false,
  "event_id": 1,
  "status": "failed",
  "message": "Binance -2015: Invalid API-key, IP, or permissions for action. (HTTP 401)"
}
```

## 🔍 Root Cause

The error occurs because of a **mismatch between the API key type and the API endpoint**:

- **ExchangeApiKey.is_live = true** → Uses `https://api.binance.com` (LIVE API)
- **But you're using TESTNET API keys** → Only work on `https://testnet.binance.vision`

### Why This Happens

1. The `exchange_api_keys` table has `is_live` defaulting to `1` (true)
2. When you create an API key, it defaults to **live mode**
3. But if you're using **testnet API keys**, they won't work on the live endpoint
4. Binance returns error `-2015: Invalid API-key`

## ✅ Solution

You have **two options**:

### Option 1: Use Testnet Mode (Recommended for Testing)

Set `is_live = false` for your ExchangeApiKey:

```sql
-- Find your API key ID
SELECT id, name, is_live, exchange_id FROM exchange_api_keys;

-- Set to testnet mode
UPDATE exchange_api_keys SET is_live = 0 WHERE id = YOUR_API_KEY_ID;
```

**This will**:
- Use testnet endpoint: `https://testnet.binance.vision`
- Work with your testnet API keys
- Allow testing without real money

### Option 2: Use Live Mode (For Production)

If you want to use **live trading**, you need:

1. **Real Binance API keys** (not testnet)
2. **Spot trading enabled** on your Binance account
3. **IP whitelist** configured (if required)
4. **Sufficient permissions** on the API key

Then keep `is_live = true`:

```sql
-- Verify it's set to live mode
UPDATE exchange_api_keys SET is_live = 1 WHERE id = YOUR_API_KEY_ID;
```

## 🔧 How to Check Current Status

### Check Your API Key Configuration

```sql
SELECT 
    id,
    name,
    is_live,
    exchange_id,
    LEFT(key, 10) as key_preview,
    created_at
FROM exchange_api_keys
WHERE user_id = YOUR_USER_ID;
```

### Check Which Exchange

```sql
SELECT 
    eak.id,
    eak.name,
    eak.is_live,
    e.name as exchange_name,
    e.slug as exchange_slug
FROM exchange_api_keys eak
JOIN exchanges e ON eak.exchange_id = e.id
WHERE eak.user_id = YOUR_USER_ID;
```

## 📊 Understanding is_live Field

| is_live | Endpoint | API Keys Required |
|---------|----------|-------------------|
| `false` (0) | `https://testnet.binance.vision` | Testnet API keys |
| `true` (1) | `https://api.binance.com` | Live/Production API keys |

## 🎯 Quick Fix Steps

### For Testnet Testing:

1. **Update the API key to testnet mode**:
   ```sql
   UPDATE exchange_api_keys SET is_live = 0 WHERE id = YOUR_API_KEY_ID;
   ```

2. **Verify your testnet API keys are correct**:
   - Go to: https://testnet.binance.vision/
   - Get your testnet API key and secret
   - Update in the database if needed

3. **Test the connection**:
   - Go to `/user/exchange-accounts`
   - Click "Test Connection"
   - Should show success

4. **Try the webhook again**

### For Live Trading:

1. **Get real Binance API keys**:
   - Go to: https://www.binance.com/en/my/settings/api-management
   - Create new API key
   - Enable **Spot Trading** permission
   - Add IP whitelist if required

2. **Update the API key in database**:
   ```sql
   UPDATE exchange_api_keys 
   SET 
       is_live = 1,
       key = 'YOUR_LIVE_API_KEY',
       secret = 'YOUR_LIVE_SECRET_KEY'
   WHERE id = YOUR_API_KEY_ID;
   ```

3. **Test the connection**

4. **Try the webhook again**

## 🔐 Binance API Key Permissions

For **Spot Trading**, your API key needs:

- ✅ **Enable Reading** (required)
- ✅ **Enable Spot & Margin Trading** (required)
- ❌ **Enable Futures** (not needed for spot)
- ⚠️ **IP Whitelist** (optional but recommended)

## 🧪 Testing the Fix

### Test 1: Check API Key Mode
```sql
SELECT id, name, is_live FROM exchange_api_keys WHERE id = YOUR_API_KEY_ID;
```

Expected:
- `is_live = 0` for testnet
- `is_live = 1` for live

### Test 2: Test Connection in UI
1. Go to `/user/exchange-accounts`
2. Find your Binance Spot account
3. Click "Test Connection"
4. Should show: ✅ "Connection successful"

### Test 3: Send Webhook
```bash
curl -X POST https://pscriptlab.test/api/v1/bot/webhook/YOUR_WEBHOOK_TOKEN \
  -H "Content-Type: application/json" \
  -d '{
    "symbol": "BTCUSDT",
    "message": "buy",
    "side": "buy",
    "webhook_id": "YOUR_WEBHOOK_ID"
  }'
```

Expected:
```json
{
  "success": true,
  "event_id": 1,
  "status": "success",
  "message": "Order executed successfully"
}
```

## 📝 Common Mistakes

### Mistake 1: Using Testnet Keys on Live Endpoint
❌ `is_live = true` + testnet API keys = **Error -2015**

✅ Fix: Set `is_live = false`

### Mistake 2: Using Live Keys on Testnet Endpoint
❌ `is_live = false` + live API keys = **Error -2015**

✅ Fix: Set `is_live = true`

### Mistake 3: Wrong Exchange Selected
❌ Using Binance Futures keys for Binance Spot

✅ Fix: Create separate API keys for each exchange type

### Mistake 4: Missing Permissions
❌ API key without "Enable Spot & Margin Trading"

✅ Fix: Enable the permission in Binance API settings

## 🔄 Migration Script (If Needed)

If you have multiple API keys that need to be set to testnet:

```sql
-- Set all Binance Spot API keys to testnet mode
UPDATE exchange_api_keys 
SET is_live = 0 
WHERE exchange_id IN (
    SELECT id FROM exchanges WHERE slug LIKE '%spot%'
);

-- Or set specific user's keys to testnet
UPDATE exchange_api_keys 
SET is_live = 0 
WHERE user_id = YOUR_USER_ID;
```

## 📚 Related Files

- **Adapter**: `Application/app/Services/Exchanges/Adapters/BinanceSpotAdapter.php`
- **Model**: `Application/app/Models/ExchangeApiKey.php`
- **Settings**: `Application/app/Services/TradingBots/BotSettingsService.php`
- **Migration**: `Application/database/migrations/2026_04_13_034355_reshape_trading_bot_tables_to_spec.php`

## 🎯 Summary

**The fix is simple**: Make sure `is_live` matches your API key type!

- **Testnet keys** → `is_live = 0`
- **Live keys** → `is_live = 1`

Run this query to fix it:
```sql
UPDATE exchange_api_keys SET is_live = 0 WHERE id = YOUR_API_KEY_ID;
```

Then test again! 🚀
