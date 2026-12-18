# Strategy Performance Table - Access Control

## Overview

The Strategy Performance Table tool can be restricted to specific email addresses. When restricted:
- The tool card is **hidden** from the `/tools` page
- Direct access to `/tools/strategy-performance-table` returns **404**
- The calculate endpoint is also protected

## Configuration

### Environment Variable

Set `STRATEGY_PERFORMANCE_TABLE_EMAILS` in your `.env` file:

```env
# Allow specific emails (comma-separated)
STRATEGY_PERFORMANCE_TABLE_EMAILS=admin@example.com,test@example.com

# Allow all users (no restriction)
STRATEGY_PERFORMANCE_TABLE_EMAILS=
```

## How It Works

### When Restriction is Active (emails are set)

1. **Tools Listing Page** (`/tools`)
   - Strategy Performance Table card is **hidden**
   - Other tools remain visible
   - No indication that the tool exists

2. **Direct Access** (`/tools/strategy-performance-table`)
   - Returns **404** for non-allowed users
   - Works normally for allowed users

3. **Calculate Endpoint** (`/tools/strategy-performance-table/calculate`)
   - Returns **404** for non-allowed users
   - Processes requests for allowed users

### When No Restriction (empty or not set)

- All users can see and access the tool
- Works as normal

## Usage Examples

### Example 1: Testing on Live Site
```env
# Only you can access
STRATEGY_PERFORMANCE_TABLE_EMAILS=youremail@example.com
```

### Example 2: Beta Testing with Team
```env
# Multiple testers
STRATEGY_PERFORMANCE_TABLE_EMAILS=admin@example.com,tester1@example.com,tester2@example.com
```

### Example 3: Public Launch
```env
# Everyone can access
STRATEGY_PERFORMANCE_TABLE_EMAILS=
```

## Implementation Details

### Helper Function
```php
canAccessStrategyPerformanceTable(): bool
```

### Protected Routes
- `GET /tools/strategy-performance-table`
- `POST /tools/strategy-performance-table/calculate`

### Protected Views
- Tools listing page (`resources/views/tools.blade.php`)

### Controller Methods
- `GlobalController@strategyPerformanceTable()`
- `GlobalController@strategyPerformanceTableCalculate()`

## Testing

1. **Set restriction** in `.env`:
   ```env
   STRATEGY_PERFORMANCE_TABLE_EMAILS=your@email.com
   ```

2. **Test as allowed user**:
   - Login with `your@email.com`
   - Visit `/tools` - should see the tool card
   - Visit `/tools/strategy-performance-table` - should work

3. **Test as non-allowed user**:
   - Login with different email
   - Visit `/tools` - should NOT see the tool card
   - Visit `/tools/strategy-performance-table` - should get 404

4. **Remove restriction**:
   ```env
   STRATEGY_PERFORMANCE_TABLE_EMAILS=
   ```
   - All users should see and access the tool

## Notes

- Email matching is **case-sensitive** and **exact**
- Whitespace around emails is automatically trimmed
- Returns **404** (not 403) to hide the tool's existence
- Guest users are denied access when restrictions are active
- No database changes required
- Works independently from other access controls

## Comparison with Other Access Controls

| Feature | BOT_SHOW_ONLY_EMAIL | STRATEGY_PERFORMANCE_TABLE_EMAILS |
|---------|---------------------|-----------------------------------|
| Scope | Bot pages only | Strategy Performance Table only |
| Multiple Emails | No (single) | Yes (comma-separated) |
| Hides from Listing | No | Yes (from /tools page) |
| Purpose | Bot testing | Tool-specific access control |

## Quick Reference

```env
# In .env
STRATEGY_PERFORMANCE_TABLE_EMAILS=your@email.com

# Multiple emails
STRATEGY_PERFORMANCE_TABLE_EMAILS=admin@example.com,test@example.com,beta@example.com

# No restriction (public)
STRATEGY_PERFORMANCE_TABLE_EMAILS=
```

## Troubleshooting

### Tool still visible to everyone?
- Check `.env` has the correct variable name
- Restart server after changing `.env`
- Clear cache: `php artisan config:clear`

### Getting 404 even with correct email?
- Verify email spelling (case-sensitive)
- Check for extra spaces
- Ensure user is logged in (guests are denied)

### Want to make it public again?
```env
STRATEGY_PERFORMANCE_TABLE_EMAILS=
```
