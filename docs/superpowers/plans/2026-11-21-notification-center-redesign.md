# Notification Center: Olay × kanal Implementation Plan

> Execute inline using the existing checkout and preserve the user's existing changes. Test behavior before implementation and obtain an independent read-only review before completion.

**Goal:** Implement the approved Olay × kanal design and fix the welcome private-message settings save failure.
**Spec:** User approved the first design in `C:/Users/Mehmet/.codex/visualizations/2026/11/21/01a1ff14-e15a-7841-b2ef-cf72ecf05124/bildirim-merkezi-bes-tasarim.html`.
**Architecture:** Keep existing notification dispatch, content editors, manual composer, campaigns and history. Add one canonical event/channel control service and a consolidated rules view. Persist channel choices atomically without overwriting message content or unrelated settings. Keep technical settings separate.
**Stack:** Existing PHP/PDO, admin CSS and JavaScript helpers; SQLite regressions and local MySQL/browser verification.

## Constraints
- No new dependency or schema migration.
- Preserve saved text, sender account and all existing channel preferences on initial display.
- Unsupported channels display a dash. All channels off pauses the event and preserves its content.
- Preserve account/security, administrator and event email distinctions internally.
- Private-message sender remains searchable by username.
- Do not send real test emails/messages or remove existing notification history during validation.

## Tasks
- [x] Reproduce and repair settings metadata/value cache invalidation. Verify missing newly defined keys hydrate from stored values; welcome settings survive readback/reload.
- [x] Test and implement event/channel catalog, validation, and atomic persistence for welcome, account email, admin registration/email and event templates. Reject unknown rows/channels, malformed values and invalid enabled copy/sender before any writes.
- [x] Implement the approved automatic notifications table, focused content editing links/panels, clear navigation and infrastructure grouping. Remove duplicate per-template master/channel switches from normal flow.
- [x] Verify SQLite regressions, changed PHP/JS, local MySQL saves/reloads, browser controls, history/composer/campaign access; independent review and full PHP lint.

## Review focus
- Stale compiled PHP/OPcache metadata must not cause a successful database write to report failure.
- Existing disabled event must remain disabled even when its stored channel flags are nonzero.
- Saving one event or content editor must preserve its other channel and unrelated templates/settings.
- All-off → enable-again must preserve template copy; errors must not partially save matrix values.
- Account email global switch, event group switches and queue state must be visible when they prevent delivery.

## Findings
- Web PHP 8.6 returned old Notifications module metadata (42 config keys, missing all three welcome PM keys); forced invalidation of that file exposed current keys.
- Database already contains the user's intended welcome PM settings. Avoid replacing their text or account with defaults.
- Independent review findings addressed: copy writes now update only selected-channel columns, never flags; focused editors retain defaults/test actions; retention has an explicit separate cleanup action.
- Browser unchanged textarea saves preserve stored newline bytes. Proven baseline-copy hash restored after investigating CRLF transport during QA.
- Automated regression groups: controls 81, atomic store 18, cache 6, editor actions/defaults 175, retention 53, welcome PM 57 (390 total).
- Local MySQL before/after verification: channel version, template-copy hash, settings-copy hash, notification count, message count and welcome PM enabled value all match original baseline (6 additional checks).
- Browser: matrix save, PM disable/save/reload and enable/save, sender/copy save, account HTML and event-channel content saves, infrastructure save, search, manual templates/composer, campaigns and history verified. Existing user PM selection remains enabled.
- No test delivery sent to real members; no history purge executed. Temporary diagnostics removed.
