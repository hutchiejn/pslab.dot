
<style>
#botScheduleActionModal .modal-dialog {
    max-width: 720px;
    margin-top: 1rem;
    margin-bottom: 1rem;
}
#botScheduleActionModal .modal-content {
    max-height: calc(100dvh - 2rem);
    overflow: hidden;
}
#botScheduleActionModal .modal-body {
    min-height: 0;
    padding: 18px 20px 16px !important;
    overflow-y: auto;
    overscroll-behavior: contain;
}
#botScheduleActionModal .modal-header,
#botScheduleActionModal .modal-footer {
    flex-shrink: 0;
}
#botScheduleActionModal .modal-footer {
    padding: 12px 20px !important;
    background: var(--bot-surface-strong, #201731) !important;
    border-top: 1px solid var(--bot-border, rgba(148,163,184,.2));
}
#botScheduleActionModal .bot-schedule-intro {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px 14px;
    background: var(--bot-surface-strong, #201731);
    border: 1px solid var(--bot-border, rgba(148,163,184,.2));
    border-radius: 10px;
    margin-bottom: 16px;
}
#botScheduleActionModal .bot-schedule-intro-icon {
    display: grid;
    place-items: center;
    height: 34px;
    width: 34px;
    flex: 0 0 34px;
    border-radius: 9px;
    color: #c4b5fd;
    background: rgba(139,92,246,.14);
}
#botScheduleActionModal .bot-schedule-intro-title {
    font-size: .86rem;
    font-weight: 700;
    color: var(--bot-text, #fff);
}
#botScheduleActionModal .bot-schedule-step {
    padding: 0 0 16px;
    margin: 0 0 16px;
    border-bottom: 1px solid var(--bot-border, rgba(148,163,184,.16));
}
#botScheduleActionModal .bot-schedule-step-heading {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 12px;
}
#botScheduleActionModal .bot-schedule-step-number {
    display: grid;
    place-items: center;
    width: 26px;
    height: 26px;
    flex: 0 0 26px;
    border: 1px solid rgba(168,85,247,.3);
    border-radius: 8px;
    background: rgba(139,92,246,.13);
    color: #d8b4fe;
    font-weight: 800;
    font-size: .75rem;
}
#botScheduleActionModal .bot-schedule-step-heading h6 {
    margin: 0;
    font-size: .88rem;
    font-weight: 700;
    color: var(--bot-text, #fff);
}
#botScheduleActionModal .bot-schedule-step-heading p {
    margin: 2px 0 0;
    font-size: .74rem;
    line-height: 1.35;
    color: var(--bot-muted, #b2a9c2);
}
#botScheduleActionModal .bot-schedule-account-panel {
    border: 1px solid var(--bot-border, rgba(148,163,184,.2));
    border-radius: 10px;
    padding: 14px;
    background: var(--bot-surface-strong, #201731);
}
#botScheduleActionModal .bot-schedule-account-select-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 8px;
    margin-bottom: 8px;
}
#botScheduleActionModal .bot-schedule-count {
    border: 1px solid rgba(139,92,246,.28);
    color: #dbc5ff;
    background: rgba(139,92,246,.12);
    padding: 3px 9px;
    border-radius: 999px;
    font-size: .72rem;
    font-weight: 700;
    white-space: nowrap;
}
#botScheduleActionModal .bot-schedule-scope-hint,
#botScheduleActionModal .bot-schedule-position-note,
#botScheduleActionModal .bot-schedule-price-note,
#botScheduleActionModal .bot-schedule-disclaimer {
    font-size: .75rem;
    line-height: 1.5;
}
#botScheduleActionModal .bot-schedule-scope-hint {
    margin: 8px 0 0;
}
#botScheduleActionModal .bot-schedule-position-note {
    padding-top: 9px;
    border-top: 1px dashed var(--bot-border, rgba(148,163,184,.2));
}
#botScheduleActionModal .bot-schedule-target-choices {
    margin-top: 12px;
    padding-top: 12px;
    border-top: 1px solid var(--bot-border, rgba(148,163,184,.18));
}
#botScheduleActionModal .bot-schedule-target-tools {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 10px;
}
#botScheduleActionModal .bot-schedule-target-tools .form-control {
    flex: 1;
    min-width: 0;
}
#botScheduleActionModal .bot-schedule-quick-actions {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-shrink: 0;
}
#botScheduleActionModal .bot-schedule-text-action {
    background: transparent;
    border: none;
    padding: 4px 0;
    font-size: .77rem;
    font-weight: 600;
    color: #c4b5fd;
    cursor: pointer;
}
#botScheduleActionModal .bot-schedule-text-action:hover,
#botScheduleActionModal .bot-schedule-text-action:focus-visible {
    color: #fff;
    text-decoration: underline;
}
#botScheduleActionModal .bot-schedule-target-list {
    display: grid;
    gap: 6px;
    max-height: 176px;
    overflow-y: auto;
    padding-right: 4px;
    overscroll-behavior: contain;
}
#botScheduleActionModal .bot-schedule-target-item {
    display: flex;
    align-items: center;
    gap: 10px;
    min-width: 0;
    padding: 9px 11px;
    border: 1px solid var(--bot-border, rgba(148,163,184,.2));
    border-radius: 8px;
    background: rgba(255,255,255,.025);
    cursor: pointer;
    font-size: .82rem;
}
#botScheduleActionModal .bot-schedule-target-item:has(input:checked) {
    border-color: rgba(168,85,247,.6);
    background: rgba(139,92,246,.12);
}
#botScheduleActionModal .bot-schedule-target-item .form-check-input {
    flex: 0 0 auto;
    margin: 0;
}
#botScheduleActionModal .bot-schedule-target-info {
    display: grid;
    min-width: 0;
    flex: 1;
    gap: 2px;
}
#botScheduleActionModal .bot-schedule-target-info strong {
    overflow-wrap: anywhere;
    font-size: .79rem;
    font-weight: 700;
    color: var(--bot-text, #fff);
}
#botScheduleActionModal .bot-schedule-target-info small {
    overflow-wrap: anywhere;
    color: var(--bot-muted, #b2a9c2);
    font-size: .72rem;
}
#botScheduleActionModal .bot-schedule-env {
    border-radius: 5px;
    padding: 3px 7px;
    background: rgba(34,197,94,.09);
    color: #6ee7b7;
    font-size: .67rem;
    font-weight: 700;
}
#botScheduleActionModal .bot-schedule-env.is-live {
    background: rgba(245,158,11,.14);
    color: #fcd34d;
}
#botScheduleActionModal .bot-schedule-live-warning {
    display: flex;
    gap: 9px;
    align-items: flex-start;
    padding: 9px 11px;
    border: 1px solid rgba(245,158,11,.3);
    border-radius: 7px;
    background: rgba(245,158,11,.08);
    color: #fcd34d;
    line-height: 1.45;
    font-size: .75rem;
}
#botScheduleActionModal .bot-schedule-live-warning.d-none {
    display: none;
}
#botScheduleActionModal .bot-scheduled-preview {
    padding: 12px 14px;
    border-radius: 9px;
}
#botScheduleActionModal .bot-schedule-protection-row {
    margin-bottom: 12px;
}
#botScheduleActionModal .bot-schedule-sticky-actions {
    display: flex;
    align-items: center;
    justify-content: space-between;
    width: 100%;
    gap: 16px;
}
#botScheduleActionModal .bot-schedule-footer-context {
    font-size: .74rem;
    color: var(--bot-muted, #b2a9c2);
    line-height: 1.35;
}
#botScheduleActionModal .bot-schedule-footer-buttons {
    display: flex;
    gap: 8px;
    flex: 0 0 auto;
}
@media (max-width: 575.98px) {
    #botScheduleActionModal .modal-dialog {
        margin: 8px;
        max-width: calc(100% - 16px);
    }
    #botScheduleActionModal .modal-content {
        max-height: calc(100dvh - 16px);
    }
    #botScheduleActionModal .modal-body {
        padding: 12px 14px !important;
    }
    #botScheduleActionModal .modal-footer {
        padding: 10px 14px !important;
    }
    #botScheduleActionModal .bot-schedule-step {
        padding-bottom: 14px;
        margin-bottom: 14px;
    }
    #botScheduleActionModal .bot-schedule-target-tools,
    #botScheduleActionModal .bot-schedule-sticky-actions {
        flex-wrap: wrap;
    }
    #botScheduleActionModal .bot-schedule-footer-buttons {
        display: grid;
        grid-template-columns: 1fr 1fr;
        width: 100%;
    }
    #botScheduleActionModal .bot-schedule-footer-buttons .btn {
        padding-left: 7px !important;
        padding-right: 7px !important;
    }
    #botScheduleActionModal .bot-schedule-protection-row .bot-scheduled-protection-summary,
    #botScheduleActionModal .bot-scheduled-protection-preview {
        grid-template-columns: 1fr;
    }
}


/*
 * Schedule Action modal — authenticated LIGHT theme.
 * The modal is rendered by x-modal with theme="dark" for the existing
 * bot-ui structure, but the dashboard changes its visual surface based on
 * html[data-theme]. The base rules above deliberately remain unchanged so
 * the dark experience is identical. This scoped section corrects dark-only
 * chip, link, field and subpanel colors on light pages.
 */
html[data-theme="light"] body.dash #botScheduleActionModal {
    --bot-text: #172033;
    --bot-muted: #56647b;
    --bot-border: #dce1ea;
    --bot-surface-strong: #f8f9fc;
    color-scheme: light;
}
html[data-theme="light"] body.dash #botScheduleActionModal .modal-content {
    color: #172033 !important;
}
html[data-theme="light"] body.dash #botScheduleActionModal .modal-footer {
    background: #ffffff !important;
    border-top-color: #dce1ea !important;
}
html[data-theme="light"] body.dash #botScheduleActionModal .bot-schedule-intro {
    background: #f8f6ff;
    border-color: #e7def8;
}
html[data-theme="light"] body.dash #botScheduleActionModal .bot-schedule-intro-icon {
    background: #ebe2fd;
    color: #6530ab;
}
html[data-theme="light"] body.dash #botScheduleActionModal .bot-schedule-intro-title,
html[data-theme="light"] body.dash #botScheduleActionModal .bot-schedule-step-heading h6,
html[data-theme="light"] body.dash #botScheduleActionModal .bot-schedule-target-info strong {
    color: #172033;
}
html[data-theme="light"] body.dash #botScheduleActionModal .bot-schedule-step-number {
    background: #efe7ff;
    border-color: #dac6ff;
    color: #6530ab;
}
html[data-theme="light"] body.dash #botScheduleActionModal .bot-schedule-account-panel {
    background: #f8f9fc;
    border-color: #dce1ea;
}
html[data-theme="light"] body.dash #botScheduleActionModal .bot-schedule-count {
    background: #ede5ff;
    border-color: #d5c0ff;
    color: #5626a0;
}
html[data-theme="light"] body.dash #botScheduleActionModal .bot-schedule-step-heading p,
html[data-theme="light"] body.dash #botScheduleActionModal .bot-schedule-scope-hint,
html[data-theme="light"] body.dash #botScheduleActionModal .bot-schedule-position-note,
html[data-theme="light"] body.dash #botScheduleActionModal .bot-schedule-price-note,
html[data-theme="light"] body.dash #botScheduleActionModal .bot-schedule-disclaimer,
html[data-theme="light"] body.dash #botScheduleActionModal .bot-schedule-footer-context,
html[data-theme="light"] body.dash #botScheduleActionModal .bot-schedule-target-info small,
html[data-theme="light"] body.dash #botScheduleActionModal .bot-scheduled-field-guidance,
html[data-theme="light"] body.dash #botScheduleActionModal .bot-muted {
    color: #56647b !important;
}
html[data-theme="light"] body.dash #botScheduleActionModal .bot-schedule-target-choices,
html[data-theme="light"] body.dash #botScheduleActionModal .bot-schedule-position-note,
html[data-theme="light"] body.dash #botScheduleActionModal .bot-schedule-step {
    border-color: #dce1ea;
}
html[data-theme="light"] body.dash #botScheduleActionModal .form-select,
html[data-theme="light"] body.dash #botScheduleActionModal .form-control,
html[data-theme="light"] body.dash #botScheduleActionModal .input-group-text {
    background-color: #ffffff !important;
    color: #172033 !important;
    border-color: #cbd3df !important;
    -webkit-text-fill-color: #172033;
    color-scheme: light;
}
html[data-theme="light"] body.dash #botScheduleActionModal .input-group-text {
    background-color: #f1f4f9 !important;
}
html[data-theme="light"] body.dash #botScheduleActionModal .form-control::placeholder {
    color: #6b778c !important;
    opacity: 1;
    -webkit-text-fill-color: #6b778c;
}
html[data-theme="light"] body.dash #botScheduleActionModal .form-select:focus,
html[data-theme="light"] body.dash #botScheduleActionModal .form-control:focus,
html[data-theme="light"] body.dash #botScheduleActionModal .bot-schedule-text-action:focus-visible {
    border-color: #8554da !important;
    box-shadow: 0 0 0 3px rgba(124, 58, 237, .15) !important;
    outline-offset: 2px;
}
html[data-theme="light"] body.dash #botScheduleActionModal .bot-schedule-text-action {
    color: #602aa6;
}
html[data-theme="light"] body.dash #botScheduleActionModal .bot-schedule-text-action:hover,
html[data-theme="light"] body.dash #botScheduleActionModal .bot-schedule-text-action:focus-visible {
    color: #431478;
}
html[data-theme="light"] body.dash #botScheduleActionModal .bot-schedule-target-item {
    background: #ffffff;
    border-color: #dce1ea;
    color: #172033;
}
html[data-theme="light"] body.dash #botScheduleActionModal .bot-schedule-target-item:hover {
    background: #faf7ff;
    border-color: #bca1ee;
}
html[data-theme="light"] body.dash #botScheduleActionModal .bot-schedule-target-item:has(input:checked) {
    background: #f1ebff;
    border-color: #9162d7;
}
html[data-theme="light"] body.dash #botScheduleActionModal .bot-schedule-target-item .form-check-input:checked,
html[data-theme="light"] body.dash #botScheduleActionModal .bot-scheduled-protection .form-check-input:checked {
    background-color: #7634c6;
    border-color: #7634c6;
}
html[data-theme="light"] body.dash #botScheduleActionModal .bot-schedule-env.is-testnet {
    background: #dcfce7;
    color: #146c43;
}
html[data-theme="light"] body.dash #botScheduleActionModal .bot-schedule-env.is-live {
    background: #fef3c7;
    color: #92400e;
}
html[data-theme="light"] body.dash #botScheduleActionModal .bot-schedule-live-warning {
    background: #fffbeb;
    border-color: #f3ce7a;
    color: #92400e;
}
html[data-theme="light"] body.dash #botScheduleActionModal .bot-subpanel,
html[data-theme="light"] body.dash #botScheduleActionModal .bot-scheduled-protection {
    background: #f8f9fc !important;
    border-color: #dce1ea !important;
    color: #172033 !important;
}
html[data-theme="light"] body.dash #botScheduleActionModal .bot-scheduled-preview,
html[data-theme="light"] body.dash #botScheduleActionModal .bot-scheduled-protection-preview {
    background: #eaf5ff !important;
    border: 1px solid #a9d7f7 !important;
    color: #194675 !important;
}
html[data-theme="light"] body.dash #botScheduleActionModal .bot-scheduled-preview strong,
html[data-theme="light"] body.dash #botScheduleActionModal .bot-scheduled-protection-preview strong {
    color: #155caa !important;
}
html[data-theme="light"] body.dash #botScheduleActionModal .bot-scheduled-preview [data-scheduled-preview-text],
html[data-theme="light"] body.dash #botScheduleActionModal .bot-scheduled-protection-preview [data-scheduled-sl-tp-preview] {
    color: #194675 !important;
}
</style>
<?php /**PATH C:\ProgramData\envkit\projects\pscriptlab\Application\resources\views\user\bots\partials\scheduled-action-modal-styles.blade.php ENDPATH**/ ?>