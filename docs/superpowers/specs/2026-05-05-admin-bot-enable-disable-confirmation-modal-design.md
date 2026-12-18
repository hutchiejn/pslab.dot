# Admin Bot Enable/Disable Confirmation Modal (Design)

Date: 2026-05-05

## Goal

Prevent accidental admin actions on **Admin > Trading Bots > Bots** where an admin can click **Enable** or **Disable** without realizing it, by requiring explicit confirmation before submitting the action.

The confirmation must apply to **both Enable and Disable**.

## Non-Goals

- No changes to bot business rules, state transitions, exchange execution logic, or webhook validation.
- No changes to the backend routes or controller behavior beyond what is required for UI confirmation.
- No "type to confirm" input (keeps the workflow fast).
- No position-management actions (enabling/disabling does not close positions).

## UX Design

### Trigger

In the bots list table (grouped by user), the Action column shows either:

- Enabled bot: `Disable` button
- Disabled bot: `Enable` button

When the admin clicks either button:

1. Do **not** submit the form immediately.
2. Open a **Bootstrap modal** asking for confirmation.
3. Only upon clicking the modal's confirm button should the original POST form be submitted.

### Modal Content (Minimum Viable Context)

Show enough identity details to help the admin confirm they selected the correct bot without adding clutter:

- Title:
  - Disable flow: `Confirm Disable Bot`
  - Enable flow: `Confirm Enable Bot`
- Bot name (primary line)
- Bot symbol + bot type (secondary line)
- User email (to reduce "wrong user" risk)
- Exchange API key name (to reduce "wrong account" risk)
- Action summary sentence:
  - Disable: "This will stop the bot from accepting new webhooks."
  - Enable: "This will allow the bot to accept webhooks again."
- Caution note (always shown):
  - "This does not close any open positions."

### Modal Buttons

- Cancel: `btn-secondary`, closes modal, does nothing.
- Confirm:
  - Disable: `btn-danger` labeled `Confirm Disable`
  - Enable: `btn-success` labeled `Confirm Enable`

Focus safety:

- Default focus should not make it easy to confirm accidentally via Enter.
- Confirmation should require an intentional click on the confirm button.

### Consistency

Use the existing Bootstrap modal pattern already present in the admin UI (e.g. admin 2FA enable/disable modals).

## Technical Design

### View Surface

Target view: `Application/resources/views/admin/bots/index.blade.php`

Approach:

1. Add a single reusable modal markup at the bottom of the page.
2. Change the existing Enable/Disable submit buttons to `type="button"` and attach:
   - action type (`enable` / `disable`)
   - bot identity fields for display (bot name, symbol, type, user email, exchange api key name)
   - a reference to the specific form to submit (via a generated `id` on the form or via DOM traversal)
3. Add a small script in the page `@push('scripts')` block that:
   - opens the modal on click
   - populates modal content from `data-*` attributes
   - stores a pointer to the intended form
   - submits the stored form only when confirm is clicked

### Backend

No backend changes required. The existing routes are used:

- `POST admin/trading-bots/bots/{bot}/pause` (Disable)
- `POST admin/trading-bots/bots/{bot}/resume` (Enable)

## Testing / Verification

Manual verification steps (admin UI):

1. Clicking Disable shows modal; Cancel leaves bot unchanged; Confirm disables bot.
2. Clicking Enable shows modal; Cancel leaves bot unchanged; Confirm enables bot.
3. Modal text matches the selected row (bot name, symbol, user email, exchange api key name).
4. No double submission (confirm click submits once).

## Rollout Notes

- This is a UI-only safeguard; it does not alter bot trading logic.
- If any admin scripts or automation depend on the previous button behavior, they should call the existing routes directly and are unaffected.

