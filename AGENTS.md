# Repository guide

This is an Omeka Classic plugin for viewing and maintaining backend logs.

- [BackendLogsPlugin.php](BackendLogsPlugin.php): plugin hooks, configuration, role permissions, and admin navigation.
- [IndexController.php](controllers/IndexController.php): log reading and clear, trim, and test actions.
- [config-form.php](views/admin/config-form.php): admin settings and logging diagnostics.
- [views/admin/index/](views/admin/index/): log overview, individual viewer, and clear confirmation templates.
- [nav.php](views/admin/common/nav.php): log navigation.
- [log-metadata.php](views/admin/common/log-metadata.php): file metadata shared by both viewers.
- [BackendLogsLogLabel.php](views/helpers/BackendLogsLogLabel.php): shared display labels for configured log keys.
- [belogs.css](views/admin/css/belogs.css): admin log viewer styles.
- [belogs.js](views/admin/javascripts/belogs.js): opens readable log panes at the newest entries.
- [security.php](tests/security.php): request protection and rendered-form regression checks.
- [configuration.php](tests/configuration.php): submitted-path validation and diagnostic read-failure checks.
- [plugin.ini](plugin.ini): plugin metadata and Omeka compatibility.
- [.gitattributes](.gitattributes): files excluded from release archives.
- [README.md](README.md): installation, usage, and configuration.
- [LICENSE.txt](LICENSE.txt): license terms.

## Validation

Run PHP syntax checks on changed PHP files. For changes to log actions or their
forms, run the regression checks against an Omeka Classic installation:

```sh
OMEKA_DIR=/path/to/omeka php tests/security.php
```

For changes to settings validation or diagnostic file reads, run:

```sh
OMEKA_DIR=/path/to/omeka php tests/configuration.php
```

Use temporary log files for tests. Do not clear, trim, or write test entries to
real application or server logs during validation. Preserve POST and CSRF
protection for actions that modify logs and escape log content in the viewer.

## Commits and pull requests

- One task per branch and pull request, created from `main`. No unrelated
  cosmetic changes.
- Add explanatory comments or documentation for new code, explaining its purpose
  and any non-obvious behavior.
- Never mention local instances or their URLs, paths, or configuration in code,
  documentation, commits, or pull requests.
- Commits are signed off (`git commit -s`). Work materially shaped by an AI
  tool also carries an `Assisted-by` trailer before the sign-off, and no
  `Co-Authored-By` for the tool:

  ```
  Assisted-by: <ModelName> <Version> (<Vendor>)
  Signed-off-by: Jane Doe <jane@example.org>
  ```

## Releases

Follow [Omeka's addon release instructions](https://omeka.org/s/docs/developer/register_an_addon/).
Update the version in `plugin.ini` before tagging a release. Create the release
ZIP with Git's `archive` command so `.gitattributes` exclusions are applied
(replace `<VERSION>` and `<TAG>` with the release version and tag):

```sh
git archive --format=zip --prefix=BackendLogs/ --output=BackendLogs-<VERSION>.zip <TAG>
```

The ZIP must contain a single top-level `BackendLogs/` directory matching the
registered addon directory. Attach this ZIP to the GitHub release instead of
using GitHub's automatically generated source archive.
