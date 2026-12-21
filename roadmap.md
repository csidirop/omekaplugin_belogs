# BackendLogs roadmap

This roadmap captures the repository review from 2026-12-17. Prioritize safe log maintenance, reliable configuration, and bounded file reads before adding viewer features.

## 1. Protect actions that modify logs

- [x] Replace GET links for clear, trim, and test operations with POST forms.
- [x] Require and validate CSRF tokens for each operation.
- [x] Require confirmation before clearing a log or all logs.
- [x] Reject unsupported request methods before touching any files.

**Reason:** These actions currently run through ordinary links without CSRF validation. Following a URL while authenticated can modify or erase logs.

**Relevant files:** `controllers/IndexController.php`, `views/admin/index/index.php`, `views/admin/index/view.php`.

**Validation:** GET requests and POST requests with missing or invalid tokens must leave files unchanged. Authorized POST requests with valid tokens must perform only the requested operation.

**Completed 2026-12-17:** Added session CSRF validation, method rejection, and a separate confirmation page for clearing that works without JavaScript. Single-log mutations accept only configured log names from the POST body. Regression checks in `tests/security.php` use real Omeka CSRF forms and temporary files. Omeka's minimum version is now 2.2.2, which provides the session CSRF form.

## 2. Make file maintenance reliable

- [x] Avoid opening files in truncating mode before acquiring a lock.
- [x] Check file readability and writability and report failures accurately.
- [x] Check write results and handle partial writes or failures.
- [x] Preserve blank lines and multiline log content when trimming.
- [x] Clear files to zero bytes rather than leaving a newline.
- [x] Prefer server-managed log rotation for Apache logs. Define which application logs the plugin may safely maintain, accounting for concurrent writers that do not honor advisory locks.

**Reason:** The current trim routine opens files with `w` before locking, so a failed lock can still leave a truncated file. It also removes blank lines and does not check the write result.

**Relevant files:** `libraries/LogMaintenance.php`, `controllers/IndexController.php`, and the maintenance forms in `views/admin/index/`.

**Validation:** Use temporary files to verify trimming, empty files, multiline entries, permission failures, write failures, and contention. Failure paths must not silently erase content or report success.

**File safety completed 2026-12-17:** Replaced in-place truncation with a fully written and flushed temporary replacement under a nonblocking lock. Retained bytes, Unix ownership and permissions are preserved; clear operations produce zero bytes. Failed preparation leaves the original intact. Filesystem fault and permission checks are in `tests/maintenance.php`; controller error-reporting checks extend `tests/security.php`. Writers must be paused before using the replacement routine.

**Workflow completed 2026-12-18:** Apache logs are excluded from maintenance, including configured path aliases. Omeka application log maintenance requires explicit acknowledgment that all writers are paused, because Omeka's logger does not honor advisory locks. Observed concurrent writes or rotation cause an abort. Controller policy and rendered-form checks are in `tests/security.php`.

## 3. Bound log reads

- [ ] Read a configurable tail of each file instead of loading the entire file.
- [ ] Enforce both line and byte limits, including for unusually long lines.
- [ ] Give the overview a small preview and the individual viewer a larger bounded view.
- [ ] Show when output has been limited.
- [ ] Consider pagination or a separately authorized, streamed download for older content.

**Reason:** The overview currently reads and escapes every entire log. CSS limits the visible height but does not reduce server memory use or response size. The local access log was approximately 9 MB at review time.

**Relevant file:** `controllers/IndexController.php`, especially `indexAction()` and `getLog()`.

**Validation:** Large files and very long lines must produce bounded output and memory usage while still showing the latest content.

## 4. Separate viewing and maintenance permissions

- [ ] Define distinct privileges for reading logs and modifying them.
- [ ] Make the configuration UI describe those permissions explicitly.
- [ ] Restrict maintenance to superusers by default.
- [ ] Enforce privileges on controller actions as well as navigation and buttons.

**Reason:** Roles granted “Show Logs” currently receive access to every action on the controller, including clearing all logs.

**Relevant files:** `BackendLogsPlugin.php`, `controllers/IndexController.php`, `views/admin/config-form.php`.

**Validation:** A viewer must be able to read permitted logs but must be denied direct requests to clear, trim, or test actions. Roles without access must be denied log reads.

## 5. Preserve and validate configuration

- [ ] Preserve saved role permissions during upgrades and add defaults only for newly introduced settings or roles.
- [ ] Handle an absent optional-role selection as an empty selection.
- [ ] Validate submitted roles against known roles and keep superuser access enabled.
- [x] Validate log names against configured keys before looking up paths; return a controlled response for missing, unknown, or malformed names.
- [ ] Handle missing or malformed stored JSON without warnings or fatal errors.
- [x] Validate configured paths when saving settings.
- [x] Distinguish missing files from unreadable files in settings and the viewer.
- [ ] Base logging diagnostics on effective configuration where available, including whether error logging is enabled, rather than only matching literal configuration text.
- [x] Handle diagnostic file-read failures without warnings or invalid string operations.
- [x] Distinguish logging availability from development/debug display settings in the diagnostics UI.

**Reason:** Upgrades currently reset role permissions. Unknown log names and missing optional-role submissions trigger undefined-key warnings. Literal configuration checks can also misrepresent logging status.

**Relevant files:** `BackendLogsPlugin.php`, `controllers/IndexController.php`, `views/admin/config-form.php`.

**Validation:** Cover upgrades with existing permissions, no optional roles selected, invalid role names, malformed stored options, invalid log parameters, and missing or unreadable files.

**Log-name validation completed 2026-12-21:** The individual viewer now rejects missing, unknown, and malformed log names with a controlled 404 before looking up a path. POST actions already validate their targets. Regression checks in `tests/security.php` cover invalid viewer targets and verify that valid names display only the selected log with escaped content.

**File-status display completed 2026-12-21:** Settings now distinguish readable files, unreadable files, missing files, directories, and invalid path values. Both log viewers show controlled errors for unavailable files, preserve escaping, and accept empty logs. Regression checks render the configuration form and viewers using temporary files; running as the web-server user also verifies real permission failures. Validation when saving paths remains pending.

**Diagnostics wording completed 2026-12-21:** Replaced generic setting labels with descriptions of development error display, 403/404 exception details, and DEBUG log verbosity. The form explains that Omeka file logging depends on `log.errors` and a writable log file, independently of browser error display, and that existing indicators do not verify successful logging. Diagnostic checks remain unchanged; checking effective configuration is still pending.

**Submitted paths and diagnostic read failures completed 2026-12-21:** Configuration saves preserve omitted path fields, trim supplied strings, and reject non-string values, NUL bytes, or invalid UTF-8 before writing any options. Empty paths and paths to files that do not yet exist remain allowed. Diagnostics reject directories and return false for failed reads, including files that become unavailable after preliminary checks. Regression checks in `tests/configuration.php` use in-memory options, temporary files, and a simulated read failure; the command is documented in `AGENTS.md`.

## 6. Improve the viewer

- [x] Open log panes at the newest entries while preserving file order and multiline content.
- [ ] Provide a clear ordering control that preserves multiline entries.
- [ ] Add search and severity filtering within the loaded content, clearly indicating the search scope.
- [x] Replace internal keys such as `apacheOtherVHALogFile` with readable labels.
- [x] Display file size, last modification time, and readability status.
- [ ] Add severity highlighting while keeping all log content safely escaped.
- [x] Remove unused item-search and pagination elements unless backed by actual log pagination.
- [x] Complete the individual log template with the standard footer.
- [x] Make status indicators understandable without relying on color alone.

**Relevant files:** `views/admin/index/index.php`, `views/admin/index/view.php`, `views/admin/common/nav.php`, `views/admin/config-form.php`, `views/admin/css/belogs.css`.

**UI cleanup completed 2026-12-21:** A shared view helper provides readable log labels in navigation, viewer headings, settings, and clear confirmations while preserving configured keys in links and POST forms. Diagnostic indicators include visible "Detected" or "Not detected" text, with decorative colors hidden from screen readers. Removed unused item-search and pagination placeholders and restored the individual viewer footer. Regression checks cover custom-label escaping and unchanged form targets alongside existing request-protection tests.

**Metadata and newest-entry display completed 2026-12-21:** Both viewers display file size in KB or MB, modification time with an explicit UTC timezone, and readability status on one line. Missing metadata is shown as unavailable; zero-byte files and epoch timestamps retain their actual values. Readable log panes scroll to the end without reordering entries or moving the page; error messages remain at the top. PHP checks cover metadata and unavailable files, and browser checks verify scrolling before and after DOM readiness with unchanged multiline content. Ordering controls remain pending.

## 7. Add focused regression checks

- [ ] Add a lightweight test setup for the safety and reliability behavior described above.
- [ ] Run PHP syntax checks and the regression suite in CI.
- [ ] Document supported PHP and Omeka versions and verify the declared compatibility.

Prioritize request protection, permission boundaries, configuration migration, bounded reads, and failure-safe file maintenance.

## Related Docker improvements

These changes belong to the separate `omeka-docker/kotzebue` setup:

- [ ] Pin the Omeka base image and MariaDB image to intentional versions instead of `latest`.
- [ ] Add a database health check and make web startup depend on database readiness.

## Review baseline

- All plugin PHP files passed syntax checks.
- Temporary-file checks reproduced blank-line removal during trimming and a one-byte file after clearing.
- Isolated checks reproduced permission resets on upgrade and warnings for an unknown log name or an absent optional-role field.
- The live site at `http://localhost:8201/kotzebue/` responded successfully. The admin log route redirected unauthenticated requests to login; the authenticated UI was not reviewed.
- No production log files were cleared or trimmed during the review.
