<?php
/** Run with: php tests/maintenance.php (as an unprivileged user). */
require dirname(__DIR__) . '/libraries/LogMaintenance.php';
error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
    if (error_reporting() & $severity) {
        throw new ErrorException($message, 0, $severity, $file, $line);
    }
    return false;
});

// Inject I/O failures without exhausting disk space or altering real logs.
class BackendLogsMaintenanceFault extends BackendLogs_LogMaintenance
{
    public $fault;
    public $beforeFlush;
    private $writes = 0;

    protected function readLine($handle)
    {
        return $this->fault === 'read' ? false : parent::readLine($handle);
    }

    protected function writeChunk($handle, $contents)
    {
        ++$this->writes;
        if ($this->fault === 'zero') { return 0; }
        if ($this->fault === 'write') { return false; }
        if ($this->fault === 'partial-failure' && $this->writes > 1) { return false; }
        if ($this->fault === 'partial' || $this->fault === 'partial-failure') {
            return parent::writeChunk($handle, substr($contents, 0, 3));
        }
        return parent::writeChunk($handle, $contents);
    }

    protected function flushFile($handle): bool
    {
        if ($this->beforeFlush) { ($this->beforeFlush)(); }
        return $this->fault === 'flush' ? false : parent::flushFile($handle);
    }

    protected function replaceFile($temporary, $path): bool
    {
        return $this->fault === 'rename' ? false : parent::replaceFile($temporary, $path);
    }
}

$checks = 0;
function maintenanceCheck($condition, $message)
{
    global $checks;
    if (!$condition) { throw new RuntimeException($message); }
    ++$checks;
}
function expectMaintenanceFailure($service, $path, $limit, $message, $expected = null)
{
    $before = file_get_contents($path);
    $stat = stat($path);
    try {
        $service->trim($path, $limit);
        throw new RuntimeException('Unexpected maintenance success.');
    } catch (Exception $e) {
        maintenanceCheck(strpos($e->getMessage(), $message) !== false, 'Unexpected failure: ' . $e->getMessage());
        maintenanceCheck(file_get_contents($path) === ($expected ?? $before), 'A failed operation damaged the original.');
        clearstatcache(true, $path);
        if ($expected === null) {
            maintenanceCheck(stat($path)['ino'] === $stat['ino'], 'A failed operation replaced the original inode.');
        }
        maintenanceCheck(glob(dirname($path) . '/.belogs-*') === [], 'Temporary replacement was not cleaned up.');
    }
}

$directory = sys_get_temp_dir() . '/belogs-maintenance-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
$path = $directory . '/application.log';
$service = new BackendLogs_LogMaintenance;
$original = "old entry\nnew entry\n  trace line\n\nend of trace\n";

try {
    foreach ([
        ["old\nnew\n  trace\n\nend\n", 4, "new\n  trace\n\nend\n"],
        ["old\r\nnew\r\n\r\nlast", 3, "new\r\n\r\nlast"],
        ["one\n\n", 1, "\n"],
        ["one\n", 25, "one\n"],
        ["one", 25, "one"],
        ['', 25, ''],
        ['', 0, ''],
        [$original, 0, ''],
        ["old\n" . str_repeat('x', 20000), 1, str_repeat('x', 20000)],
    ] as [$contents, $limit, $expected]) {
        file_put_contents($path, $contents);
        chmod($path, 0640);
        clearstatcache(true, $path);
        $stat = stat($path);
        $service->trim($path, $limit);
        clearstatcache(true, $path);
        $after = stat($path);
        maintenanceCheck(file_get_contents($path) === $expected, 'Trim did not preserve the exact retained bytes.');
        maintenanceCheck(($after['mode'] & 0777) === 0640 && $after['uid'] === $stat['uid'] && $after['gid'] === $stat['gid'],
            'Maintenance changed file ownership or permissions.');
        maintenanceCheck(glob($directory . '/.belogs-*') === [], 'Successful operation left a temporary file.');
    }

    foreach (['read', 'zero', 'write', 'partial-failure', 'flush', 'rename'] as $fault) {
        file_put_contents($path, $original);
        $faulty = new BackendLogsMaintenanceFault;
        $faulty->fault = $fault;
        expectMaintenanceFailure($faulty, $path, 4,
            $fault === 'read' ? 'read' : ($fault === 'flush' ? 'flush' : ($fault === 'rename' ? 'replace' : 'write')));
    }

    file_put_contents($path, $original);
    $partial = new BackendLogsMaintenanceFault;
    $partial->fault = 'partial';
    $partial->trim($path, 4);
    maintenanceCheck(file_get_contents($path) === "new entry\n  trace line\n\nend of trace\n", 'Short writes were not retried.');

    // A held lock must cause a prompt failure without truncating the original.
    foreach ([0, 4] as $limit) {
        file_put_contents($path, $original);
        $lock = fopen($path, 'r+b');
        flock($lock, LOCK_EX);
        try {
            $start = microtime(true);
            expectMaintenanceFailure($service, $path, $limit, 'busy');
            maintenanceCheck(microtime(true) - $start < 1, 'Lock contention blocked the request.');
        } finally {
            fclose($lock);
        }
        $service->trim($path, $limit);
        maintenanceCheck(file_get_contents($path) === ($limit === 0 ? '' : "new entry\n  trace line\n\nend of trace\n"),
            'Maintenance failed after the other lock was released.');
    }

    // Observable writes and external rotation must abort the pending replacement.
    file_put_contents($path, $original);
    $changed = new BackendLogsMaintenanceFault;
    $changed->beforeFlush = function () use ($path) { file_put_contents($path, "concurrent entry\n", FILE_APPEND); };
    expectMaintenanceFailure($changed, $path, 4, 'changed or rotated', $original . "concurrent entry\n");

    file_put_contents($path, $original);
    $rotated = new BackendLogsMaintenanceFault;
    $rotated->beforeFlush = function () use ($path) {
        rename($path, $path . '.rotated');
        file_put_contents($path, "replacement from server\n");
    };
    expectMaintenanceFailure($rotated, $path, 4, 'changed or rotated', "replacement from server\n");
    maintenanceCheck(file_get_contents($path . '.rotated') === $original, 'External rotation lost the original.');

    foreach ([-1, '25', null] as $limit) {
        expectMaintenanceFailure($service, $path, $limit, 'non-negative integer');
    }
    symlink($path, $directory . '/link.log');
    expectMaintenanceFailure($service, $directory . '/link.log', 0, 'symbolic link');
    foreach ([$directory, $directory . '/missing.log', 'php://memory'] as $invalidPath) {
        try {
            $service->trim($invalidPath, 0);
            throw new RuntimeException('Unexpected maintenance success.');
        } catch (Exception $e) {
            maintenanceCheck(strpos($e->getMessage(), 'regular file') !== false, 'Invalid path was not rejected.');
        }
    }
    maintenanceCheck(!file_exists($directory . '/missing.log'), 'Maintenance created a missing log file.');

    // Real permission failures must be exercised without root privileges.
    if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
        throw new RuntimeException('Run maintenance checks as an unprivileged user to verify permissions.');
    }
    foreach ([0000, 0400, 0200] as $mode) {
        chmod($path, $mode);
        try {
            $service->trim($path, 0);
            throw new RuntimeException('Unexpected maintenance success.');
        } catch (RuntimeException $e) {
            maintenanceCheck(strpos($e->getMessage(), 'readable and writable') !== false, 'Permission error was not reported.');
        } finally {
            chmod($path, 0640);
        }
        maintenanceCheck(file_get_contents($path) === "replacement from server\n", 'Permission failure changed the log.');
    }
    chmod($directory, 0500);
    try {
        expectMaintenanceFailure($service, $path, 0, 'directory must be writable');
    } finally {
        chmod($directory, 0700);
    }
} finally {
    chmod($directory, 0700);
    foreach (glob($directory . '/*') as $file) {
        if (!is_link($file)) { chmod($file, 0600); }
        unlink($file);
    }
    foreach (glob($directory . '/.belogs-*') as $file) { unlink($file); }
    rmdir($directory);
}

echo "Passed $checks file maintenance checks.\n";
