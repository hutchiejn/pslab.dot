# Admin Bot Enable/Disable Confirmation Modal Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Require a Bootstrap confirmation modal before Admin can enable or disable a trading bot from **Admin > Trading Bots > Bots**.

**Architecture:** Keep backend routes/controllers unchanged. Convert the Enable/Disable buttons to open a single reusable Bootstrap modal that submits the original POST form only when the admin confirms.

**Tech Stack:** Laravel 10 Blade, Bootstrap 5 (bundle), vanilla JS.

---

## File Structure

**Modify**
- `Application/resources/views/admin/bots/index.blade.php` (add modal markup, change action buttons, add JS)

No new PHP services/controllers/routes are required.

---

### Task 1: Implement Modal Markup + Wire Buttons

**Files:**
- Modify: `Application/resources/views/admin/bots/index.blade.php`

- [ ] **Step 1: Add stable form ids to enable/disable forms**

Update each per-bot form to include a stable `id` so JS can submit it later:

```blade
<form id="bot-toggle-form-{{ $bot->id }}" action="..." method="POST" class="d-inline">
    @csrf
    <button type="button" ... data-form-id="bot-toggle-form-{{ $bot->id }}">...</button>
</form>
```

- [ ] **Step 2: Convert Enable/Disable buttons to `type="button"` and add `data-*` for modal content**

On the action button, add:
- `data-action` = `enable` or `disable`
- `data-form-id` = form id created above
- `data-bot-name`
- `data-bot-symbol`
- `data-bot-type`
- `data-user-email`
- `data-exchange-name` (exchange API key display name, or `-`)

Example:

```blade
<button
  type="button"
  class="btn btn-sm btn-warning js-bot-toggle"
  data-action="disable"
  data-form-id="bot-toggle-form-{{ $bot->id }}"
  data-bot-name="{{ $bot->name }}"
  data-bot-symbol="{{ $bot->symbol }}"
  data-bot-type="{{ ucfirst($bot->bot_type) }}"
  data-user-email="{{ $user->email }}"
  data-exchange-name="{{ optional($bot->exchangeApiKey)->name ?: '-' }}"
>
  {{ admin_lang('Disable') }}
</button>
```

- [ ] **Step 3: Add a single Bootstrap modal at the bottom of the page**

Add one modal (outside the table loop) with:
- Title element id: `botToggleModalLabel`
- Summary line element id: `botToggleModalSummary`
- Bot identity element id: `botToggleModalBot`
- User element id: `botToggleModalUser`
- Exchange element id: `botToggleModalExchange`
- Caution element (static): “This does not close any open positions.”
- Cancel button id: `botToggleModalCancel`
- Confirm button id: `botToggleModalConfirm`

Use Bootstrap’s centered modal pattern (match existing admin 2FA modals).

- [ ] **Step 4: Add JS in `@push('scripts')` to open modal, fill content, and submit on confirm**

Implementation outline:

```js
let pendingFormId = null;
let pendingAction = null;

document.addEventListener('click', function (event) {
  const btn = event.target.closest('.js-bot-toggle');
  if (!btn) return;

  pendingFormId = btn.getAttribute('data-form-id');
  pendingAction = btn.getAttribute('data-action');

  // Populate modal text
  // Set confirm button label + class based on action
  // Show modal
});

confirmBtn.addEventListener('click', function () {
  if (!pendingFormId) return;
  const form = document.getElementById(pendingFormId);
  if (form) form.submit();
});

modalEl.addEventListener('shown.bs.modal', function () {
  cancelBtn.focus(); // safer default focus
});
```

Make sure:
- Confirm button requires explicit click (no auto-submit)
- Cancel closes modal and clears pending state
- Multiple rapid clicks do not double-submit (disable confirm after click until modal hides)

- [ ] **Step 5: Manual verification**

In admin UI:
1. Click Disable on an enabled bot: modal opens, Cancel does nothing, Confirm disables.
2. Click Enable on a disabled bot: modal opens, Cancel does nothing, Confirm enables.
3. Verify modal shows bot name, symbol/type, user email, exchange API key name.

- [ ] **Step 6: Commit**

```bash
cd c:\laragon\www\pscriptlab
"C:\Program Files\Git\cmd\git.exe" add Application/resources/views/admin/bots/index.blade.php
"C:\Program Files\Git\cmd\git.exe" commit -m "feat(admin): confirm modal for bot enable/disable actions"
```

---

## Self-Review (Plan)

- Spec coverage: modal is Bootstrap-based, required for both enable/disable, shows identity details, confirms before POST submit.
- No placeholders: all file paths and steps are explicit.

