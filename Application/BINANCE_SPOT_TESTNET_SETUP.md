# Binance Spot Testnet Setup Guide

## 🔴 Current Issue

Your Binance Spot testnet API keys are **invalid**. Error: `-2015: Invalid API-key, IP, or permissions for action`

## ✅ Solution: Get New Testnet API Keys

### Step 1: Access Binance Spot Testnet

Go to: **https://testnet.binance.vision/**

### Step 2: Create/Login to Testnet Account

- If you don't have an account, register
- If you have an account, login

### Step 3: Generate API Keys

1. Click on your **profile/account** icon
2. Go to **"API Management"** or **"API Keys"**
3. Click **"Create API"** or **"Generate HMAC_SHA256 Key"**
4. **Copy both**:
   - API Key (public key)
   - Secret Key (private key)
5. **Save them securely** - you won't be able to see the secret again!

### Step 4: Update in Database

```sql
-- Update your existing API key
UPDATE exchange_api_keys 
SET 
    key = 'YOUR_NEW_TESTNET_API_KEY_HERE',
    secret = 'YOUR_NEW_TESTNET_SECRET_KEY_HERE'
WHERE id = 1;
```

Or via Laravel Tinker:

```bash
cd Application
php artisan tinker
```

```php
$apiKey = App\Models\ExchangeApiKey::find(1);
$apiKey->key = 'YOUR_NEW_TESTNET_API_KEY_HERE';
$apiKey->secret = 'YOUR_NEW_TESTNET_SECRET_KEY_HERE';
$apiKey->save();
```

### Step 5: Test Connection

1. Go to: `https://pscriptlab.test/user/exchange-accounts`
2. Find your "SPOT" account
3. Click **"Test"** button
4. Should show: ✅ **"Connection successful"**

### Step 6: Test Webhook

Send a test webhook:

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

Should return:
```json
{
  "success": true,
  "event_id": 1,
  "status": "success"
}
```

## 🔍 Why Your Current Keys Don't Work

Your current keys:
- **Key**: `mdrkTJJglt4KbNqGHHd5oxZ8vU5moXaICn6dS7U2QJmbGGnVDXG148zPrjHQge4u`
- **Secret**: `FDsr2HETB83cohfmBsLy6sjayF9mGgoNPQxeaWWCDmx94M9UB7T5UCBNqDdZHDbb`

These keys are **not recognized** by Binance Spot Testnet API. Possible reasons:

1. ❌ **Wrong testnet**: These might be from Binance Futures testnet (different from Spot testnet)
2. ❌ **Expired**: Testnet keys can expire
3. ❌ **Revoked**: Keys might have been deleted/revoked
4. ❌ **Invalid format**: Not actual Binance keys

## 📊 Binance Testnet Types

Binance has **different testnets** for different products:

| Product | Testnet URL | API Keys |
|---------|-------------|----------|
| **Spot** | https://testnet.binance.vision/ | Spot testnet keys |
| **Futures** | https://testnet.binancefuture.com/ | Futures testnet keys |

**Important**: Spot testnet keys ≠ Futures testnet keys!

## ✅ Verification Checklist

After getting new keys:

- [ ] Keys are from **https://testnet.binance.vision/** (Spot testnet)
- [ ] Both API key and Secret key are copied correctly
- [ ] No extra spaces or line breaks
- [ ] Updated in database with `id = 1`
- [ ] `is_live = 0` (testnet mode)
- [ ] `exchange_id = 3` (Binance Spot)
- [ ] Test connection shows success
- [ ] Webhook test works

## 🧪 Quick Test Script

Run this to verify your new keys:

```bash
cd Application
php test-spot-api.php
```

Expected output:
```
Test 2: Account Endpoint (/api/v3/account)
-------------------------------------------
HTTP Code: 200
Response: {"makerCommission":0,"takerCommission":0,"buyerCommission":0,...}
```

## 🔐 API Key Permissions

For Spot testnet, your API key needs:

- ✅ **Enable Reading** (required)
- ✅ **Enable Spot & Margin Trading** (required)
- ❌ **Enable Futures** (not needed)
- ❌ **Enable Withdrawals** (not needed)

## 📝 Common Mistakes

### Mistake 1: Using Futures Testnet Keys for Spot
❌ Futures testnet keys don't work on Spot testnet

✅ Get keys from https://testnet.binance.vision/

### Mistake 2: Using Live Keys on Testnet
❌ Live API keys don't work on testnet

✅ Use testnet-specific keys

### Mistake 3: Copying Keys Incorrectly
❌ Extra spaces, line breaks, or partial keys

✅ Copy the entire key exactly as shown

## 🎯 Summary

1. Go to: https://testnet.binance.vision/
2. Generate new API keys
3. Update in database:
   ```sql
   UPDATE exchange_api_keys 
   SET key = 'NEW_KEY', secret = 'NEW_SECRET' 
   WHERE id = 1;
   ```
4. Test connection
5. Try webhook again

Your configuration is correct (`is_live = 0`, correct exchange, correct endpoint). You just need **valid testnet API keys**! 🚀
