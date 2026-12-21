<?php
/**
 * Run with: OMEKA_DIR=/path/to/omeka php tests/configuration.php
 *
 * Uses Omeka classes, in-memory options, and a temporary configuration file.
 * Run as an unprivileged user to include real file-permission failures.
 * No database connection or application bootstrap resources are needed.
 */
$omekaDir = getenv('OMEKA_DIR') ?: dirname(__DIR__, 3);
if (!is_file($omekaDir . '/bootstrap.php')) {
    fwrite(STDERR, "Set OMEKA_DIR to an Omeka Classic installation.\n");
    exit(1);
}
require $omekaDir . '/bootstrap.php';
require dirname(__DIR__) . '/BackendLogsPlugin.php';
set_error_handler(function ($severity, $message, $file, $line) {
    if (error_reporting() & $severity) {
        throw new ErrorException($message, 0, $severity, $file, $line);
    }
    return false;
});

// Keep settings writes entirely in memory, away from the real options table.
function __($message, ...$args) { return $args ? vsprintf($message, $args) : $message; }
function get_option($name) { return $GLOBALS['storedOptions'][$name]; }
function set_option($name, $value) {
    $GLOBALS['optionWrites'][$name] = $value;
    $GLOBALS['storedOptions'][$name] = $value;
}
function get_user_roles() { return ['super' => 'Super User', 'admin' => 'Admin']; }

// Simulate a file that passes stat checks but cannot be opened, without a timing race.
class BackendLogsFailedReadStream
{
    public $context;

    public function url_stat($path, $flags) { return ['mode' => 0100444, 'size' => 0]; }
    public function stream_open($path, $mode, $options, &$openedPath) {
        ++$GLOBALS['failedReadAttempts'];
        return false;
    }
}

$checks = 0;
function check($condition, $message)
{
    global $checks;
    if (!$condition) {
        throw new RuntimeException($message);
    }
    ++$checks;
}

// The hooks under test do not need the database obtained by the normal constructor.
$plugin = (new ReflectionClass('BackendLogsPlugin'))->newInstanceWithoutConstructor();
$checkSetting = Closure::bind(function ($path, $needle, $antiNeedle = '') {
    return $this->checkLogSetting($path, $needle, $antiNeedle);
}, $plugin, 'BackendLogsPlugin');
$configFile = tempnam(sys_get_temp_dir(), 'belogs-config-');
$wrapperRegistered = false;

try {
    $savedPaths = ['omekaLogFile' => $configFile, 'apacheErrorLogFile' => $configFile . '-other.log'];
    $baseline = [
        'belogs_logPaths' => json_encode($savedPaths),
        'belogs_rolesACL' => json_encode(['super' => true, 'admin' => true]),
    ];

    // Omitted fields preserve saved paths; supplied paths are trimmed without checking existence.
    foreach ([
        [[], $savedPaths],
        [['omekaLogFile' => '  ' . $configFile . '-future.log  '],
            ['omekaLogFile' => $configFile . '-future.log', 'apacheErrorLogFile' => $savedPaths['apacheErrorLogFile']]],
        [['omekaLogFile' => '  '], ['omekaLogFile' => '', 'apacheErrorLogFile' => $savedPaths['apacheErrorLogFile']]],
        [['unconfiguredLog' => ['invalid']], $savedPaths],
    ] as $case) {
        $storedOptions = $baseline;
        $optionWrites = [];
        $plugin->hookConfig(['post' => $case[0] + ['belogs-rolesACL' => []]]);
        check(json_decode($storedOptions['belogs_logPaths'], true) === $case[1], 'Submitted paths were not saved or preserved correctly.');
    }

    // A bad later field must prevent saving the earlier valid field or any other option.
    foreach ([null, [], ['invalid'], 123, false, new stdClass, "\0path", "path\0", "path\0name", "\xB1"] as $path) {
        $storedOptions = $baseline;
        $optionWrites = [];
        try {
            $plugin->hookConfig(['post' => [
                'omekaLogFile' => $configFile . '-changed.log',
                'apacheErrorLogFile' => $path,
                'belogs-rolesACL' => [],
            ]]);
            throw new RuntimeException('An invalid submitted path was accepted.');
        } catch (Omeka_Validate_Exception $e) {
            check($storedOptions === $baseline && $optionWrites === [], 'Invalid paths partially changed saved options.');
            check($e->getMessage() !== '', 'Invalid paths must provide a validation message.');
        }
    }

    // Ordinary diagnostic matches, excluded lines, and empty files retain their behavior.
    foreach ([
        ["feature = true\n", 'feature = true', '', true],
        ["feature = false\n", 'feature = true', '', false],
        ["#feature = true\n", 'feature = true', '#feature = true', false],
        ['', 'feature = true', '', false],
    ] as $case) {
        file_put_contents($configFile, $case[0]);
        check($checkSetting($configFile, $case[1], $case[2]) === $case[3], 'Incorrect diagnostic match result.');
    }
    check($checkSetting($configFile . '-missing', 'feature') === false, 'A missing diagnostic file must return false.');
    check($checkSetting(sys_get_temp_dir(), 'feature') === false, 'A directory must not be read as a diagnostic file.');

    chmod($configFile, 0000);
    clearstatcache();
    if (!is_readable($configFile)) {
        check($checkSetting($configFile, 'feature') === false, 'An unreadable diagnostic file must return false.');
    } else {
        fwrite(STDERR, "Skipping unreadable-file check: run as an unprivileged user to test file permissions.\n");
    }
    chmod($configFile, 0600);

    $wrapperRegistered = stream_wrapper_register('belogs-failed-read', 'BackendLogsFailedReadStream');
    check($wrapperRegistered, 'Failed to register the diagnostic read-failure fixture.');
    $failedReadAttempts = 0;
    $failedPath = 'belogs-failed-read://configuration';
    check(is_file($failedPath) && is_readable($failedPath), 'Read-failure fixture must pass the preliminary checks.');
    check($checkSetting($failedPath, 'feature', '#feature') === false, 'A failed diagnostic read must return false without warnings.');
    check($failedReadAttempts === 1, 'The failed diagnostic read was not exercised.');
} finally {
    if ($wrapperRegistered) {
        stream_wrapper_unregister('belogs-failed-read');
    }
    chmod($configFile, 0600);
    unlink($configFile);
}

echo "Passed $checks configuration checks on Omeka " . OMEKA_VERSION . ".\n";
