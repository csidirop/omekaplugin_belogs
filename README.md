# BackendLogs Plugin for Omeka Classic

## Overview
**BackendLogs** is a plugin for [Omeka Classic](https://omeka.org/classic/) that allows backend users to access and read logs directly from the Omeka administration panel. This tool is designed to improve transparency and troubleshooting by providing easy access to log files without needing server access.

## Features
- View server logs directly from the Omeka backend
- Supports Omeka Classic and Apache logs
- Readable log labels, file status, file sizes in KB/MB, and modification times in UTC
- Log panes open at the newest entries while preserving file order and multiline content
- POST and CSRF protection for clear, trim, and test operations, with confirmation before clearing

## Installation
Requires Omeka Classic 2.2.2 or later for session CSRF protection.

1. Download the packaged zip from the [GitHub releases page](https://github.com/csidirop/omekaplugin_belogs/releases).
2. Extract the archive and upload its `BackendLogs` folder to the `/plugins` directory of your Omeka Classic installation.
3. Install the plugin via the Omeka plugin panel.

## Upgrading

Replace the existing plugin files with the contents of the packaged release and run the plugin upgrade in Omeka.
After upgrading, reselect any additional roles that need log access. The current upgrade hook restores the default role selections, allowing superusers only.

## Configuration
1. After installation or at any time a superuser wants to configure it there is a handy configuration page
2. The page has three parts:
    1. Logging and Error Display: Describes the detected settings for browser error display and logging verbosity. These indicators do not confirm that logging is enabled or that messages are being written.
    2. Configure Log Paths: Allows you to set custom log paths and shows whether each file is readable, missing, or unavailable.
    3. Configure Access Rights: restrict the access to the BE logs to specific roles (super is always set).

## Usage
1. After configuration, navigate to the **Backend Logs** section in the Omeka backend panel.
2. Clear, trim, and test operations submit protected POST forms. Clearing a single log or all logs opens a confirmation page; choose **Cancel** to return without clearing anything.
3. Each viewer shows readability, file size, and last modification time on one line. With JavaScript enabled, readable log panes open at the bottom; scroll up to inspect earlier content.

## Screenshots

Example views with demonstration data.

### Log viewer

![Log viewer showing file metadata, maintenance controls, and multiline log entries](docs/screenshots/log-view.png)

### Configuration

![Configuration page showing logging diagnostics, log paths, and role access settings](docs/screenshots/configuration.png)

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

This plugin is released under the [GPLv3 License](https://opensource.org/licenses/GPL-3.0). See [LICENSE.txt](LICENSE.txt) for details.
