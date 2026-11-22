# Private messages refinement

> Execution: implement directly in the current checkout, limited to the messages view, stylesheet and controller; preserve unrelated working changes. The user chose mockup 1 and requested implementation and fixes.

**Goal:** Refine the existing public private-message page into a restrained burgundy messenger with readable typography, clear selection, useful empty states and a usable mobile conversation view.

**Design:** Keep the desktop conversation list and message panel. Add a compact page heading, a labelled new-message action, a subtle burgundy selected row, solid outgoing bubbles and a clear send button. At widths up to 760px, show either the inbox or active conversation with an accessible back button. Keep a stacked no-JavaScript fallback. Respect the existing dark theme and reduced-motion setting.

**Architecture:** Existing PHP renders the initial interface. The existing messages controller keeps its API, polling, realtime and form contracts. Styling remains in `assets/css/messages-page.css`; no new libraries or backend behavior.

**Validation:** Render the real PHP view with isolated example data and real theme assets, intercept only the API transport, and exercise it with Playwright CLI. This avoids requiring account credentials or sending test messages to users.

## Tasks

- [x] Reproduce regressions in the actual rendered view: Turkish search, no-result state, mobile conversation navigation, menu persistence during unchanged polling, grouping across dates, stale user-search results and composition input.
- [x] Refine PHP markup, scoped styles and controller behavior. Preserve normal links and form fallbacks, existing deletion confirmations and presence privacy.
- [x] Run browser checks at desktop, tablet, 390px and 320px, light and dark; check long text, composer, new-message dialog and reduced motion. Save screenshots.
- [x] Run PHP/JavaScript syntax validation, relevant message regression tests and the asset build; review only this task's diff.

## Review focus

- A search for `ipek` must match `İpek`; no matching conversations must produce an explicit status.
- A conversation must not sit below a half-screen inbox on phones; back navigation must return to the list without discarding the draft.
- Unchanged polling must preserve focus, selection and open message menus.
- Consecutive messages from the same person on different days must not be visually grouped together.
- A delayed user-search response must not replace results for a newer query, and IME Enter must not send an unfinished message.

## Progress

- Inspected PHP rendering, JavaScript polling/rendering, responsive styles and site theme integration. Confirmed authenticated route redirects to login; use a test-only renderer, not an authentication bypass.
- Review found two mobile issues: hidden conversation reads and first-reveal scroll position. Fixed and verified with a 40-message regression. The bare inbox now waits for a conversation selection before marking messages read.
- Updated browser requirement received during execution: Microsoft Edge exclusively. Closed the previous session and reran all final checks in `messages-edge`, explicitly opened with `--browser msedge`.
- Final results: 9 behavior regressions and 17 visual checks passed in Edge. All 6 existing PHP regression files passed (405 checks), JavaScript/PHP syntax and `git diff --check` passed, `npm run build` passed. PHP test command explicitly enables the installed SQLite and mbstring extensions without changing php.ini. Installed the repository's locked npm dependencies with `npm ci` for the build.
- Final screenshots are in `output/playwright/messages-refinement/after-*.png`. The fixture uses the actual PHP messages view and theme CSS with an isolated example-data API; authenticated real-account messaging was not exercised.

## Reproduce browser verification

```powershell
& 'C:/laragon/bin/php/php-8.3.37-Win32-vs16-x64/php.exe' tests/fixtures/messages-page.php
& 'C:/laragon/bin/php/php-8.3.37-Win32-vs16-x64/php.exe' tests/fixtures/messages-page.php --empty
npx --yes --package @playwright/cli playwright-cli -s=messages-edge open http://localhost/turkmod/output/playwright/messages-refinement/fixture.html --browser msedge
npx --yes --package @playwright/cli playwright-cli -s=messages-edge --raw run-code --filename tests/messages-page-ui-checks.js
npx --yes --package @playwright/cli playwright-cli -s=messages-edge --raw run-code --filename tests/messages-page-visual-checks.js
```
