# BackendLogs Plugin for Omeka Classic

## Overview
**BackendLogs** is a plugin for [Omeka Classic](https://omeka.org/classic/) that allows backend users to access and read logs directly from the Omeka administration panel. This tool is designed to improve transparency and troubleshooting by providing easy access to log files without needing server access.

## Features
- View server logs directly from the Omeka backend
- Supports Omeka Classic logs aswell as apache2 logs

## Installation
Requires Omeka Classic 2.2.2 or later for session CSRF protection.

1. Clone or download this repository to your local system.
2. Upload the plugin folder to the `/plugins` directory of your Omeka Classic installation.
3. Install the plugin via the Omeka plugin panel.

## Configuration
1. After installation or at any time a superuser wants to configure it there is a handy configuration page
2. The page has three parts:
    1. Check Logging Configuration: Checks the configurations for the set logging configuration. The most common logging configurations are given as examples.
    2. Configure Log Paths: Allows you to set custom log paths.
    3. Configure Access Rights: restrict the access to the BE logs to specific roles (super is always set).

## Usage
1. After configuration, navigate to the **Backend Logs** section in the Omeka backend panel.
2. Clear, trim, and test operations submit protected POST forms. Clearing the application log opens a confirmation page; choose **Cancel** to return without clearing anything.

## Log maintenance

Only the configured Omeka application log (`omekaLogFile`) can be cleared or trimmed. Apache logs use server-managed rotation; the overview's maintenance actions exclude them. Configuring the Omeka path to alias a configured Apache file does not enable maintenance of that file.

Before clearing or trimming, pause **all** writers to the application log and acknowledge this in the form. For Omeka's built-in logger, disable both `log.errors` and `log.sql`, pause background jobs that write to the file, and allow existing requests to finish before proceeding. Restore logging after maintenance. The plugin cannot verify that writers are stopped: Omeka's default logger does not honor advisory file locks. Use server-managed rotation when logging must remain active.

Maintenance locks the original without truncating it, prepares a private replacement in the same directory, checks reads, writes and flushes, and preserves Unix ownership, group and permissions before replacing the original. The file and its directory must be writable, and the web process must be able to preserve ownership and group. Missing files, symbolic links and stream URLs are rejected. Contention and observed writes or rotation abort the operation. Failed preparation leaves the original intact; maintenance errors appear in the UI without being written back into the target log.

Trimming keeps the last 25 physical lines with their original blank lines, indentation and line endings, including an unterminated final line. It can cut an entry that spans the 25-line boundary. Clearing produces a zero-byte file.

## Regression checks

Run the filesystem checks as an unprivileged user:

```sh
php tests/maintenance.php
```

Run controller, CSRF and rendered-form checks against an Omeka installation with the PHP DOM extension:

```sh
OMEKA_DIR=/path/to/omeka php tests/security.php
```

Both suites use temporary log files. They do not connect to the database or modify configured application logs.

## Contributing

Contributions are welcome! Please feel free to submit a pull request or open an issue if you encounter a bug or have a feature request.

## TODOs and thoughts

- [x] Config the paths (-> done in #78956d6 )
- [x] Config the ACL (-> done in #b07d649 )
- [ ] Reverse: new to old messages
- [x] Overview strip lines
- [x] Tabs with var logs
- [x] Option to check if logs/reading is working (eg debug()) (-> done in #9ed3aa6)
- [x] Check if logging is active
- [x] Option to clear and/or trim logs (-> done in #5e85850 and #9ed3aa6 )
- [ ] Coloring?
- [x] Switch to POST for clear/trim/test


## License

This plugin is released under the [GPLv3 License](https://opensource.org/licenses/GPL-3.0). See the LICENSE file for details.
