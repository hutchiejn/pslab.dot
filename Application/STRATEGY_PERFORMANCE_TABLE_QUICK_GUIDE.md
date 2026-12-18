# Strategy Performance Table - Quick Access Control Guide

## 🎯 Purpose

Hide the **Strategy Performance Table** tool from specific users for testing on live site.

## ⚡ Quick Setup (2 Steps)

### Step 1: Edit `.env`
```env
STRATEGY_PERFORMANCE_TABLE_EMAILS=your@email.com
```

### Step 2: Test
- Login with `your@email.com` → ✅ See tool on `/tools` page
- Login with other email → ❌ Tool hidden, direct access = 404

---

## 📋 Common Scenarios

### Scenario 1: Testing on Live Site (Only You)
```env
STRATEGY_PERFORMANCE_TABLE_EMAILS=youremail@example.com
```

### Scenario 2: Beta Testing (Multiple Users)
```env
STRATEGY_PERFORMANCE_TABLE_EMAILS=admin@example.com,tester1@example.com,tester2@example.com
```

### Scenario 3: Public Launch (Everyone)
```env
STRATEGY_PERFORMANCE_TABLE_EMAILS=
```

---

## ✅ What Happens

### When Restricted (emails set):
- ❌ Tool card **hidden** from `/tools` page for non-allowed users
- ❌ Direct access to `/tools/strategy-performance-table` returns **404**
- ❌ Calculate endpoint returns **404**
- ✅ Allowed users see and access normally

### When Not Restricted (empty):
- ✅ Everyone sees the tool card
- ✅ Everyone can access the tool
- ✅ Works normally

---

## 🔍 Quick Test

1. **Set restriction**:
   ```env
   STRATEGY_PERFORMANCE_TABLE_EMAILS=your@email.com
   ```

2. **Clear cache**:
   ```bash
   cd Application
   php artisan config:clear
   ```

3. **Test in browser**:
   - Visit `https://pscriptlab.test/tools`
   - Login with your email → Should see tool
   - Login with different email → Should NOT see tool

4. **Launch publicly**:
   ```env
   STRATEGY_PERFORMANCE_TABLE_EMAILS=
   ```

---

## 🛠️ Troubleshooting

### Tool still visible to everyone?
```bash
# Check .env
cat Application/.env | grep STRATEGY_PERFORMANCE_TABLE_EMAILS

# Clear cache
php artisan config:clear

# Restart server
```

### Getting 404 with correct email?
- Check email spelling (case-sensitive)
- Remove extra spaces
- Ensure user is logged in

---

## 📚 Full Documentation

See `Application/STRATEGY_PERFORMANCE_TABLE_ACCESS.md` for complete details.

---

## 💡 Pro Tip

Use this for:
- ✅ Testing new features on live site
- ✅ Beta testing with selected users
- ✅ Gradual rollout
- ✅ Hiding incomplete features

**Remember**: Clear the variable when ready to launch! 🚀
