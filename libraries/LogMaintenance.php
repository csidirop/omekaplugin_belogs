<?php
/**
 * Maintenance for paused application logs on a local filesystem.
 *
 * Writers must be stopped before use: advisory locks cannot stop writers that
 * do not acquire locks, including Omeka's default log writer.
 */
class BackendLogs_LogMaintenance
{
    /**
     * Keep the last physical lines, or clear the file when $maxLines is zero.
     * The original is replaced only after the new file is completely written.
     */
    public function trim($filePath, $maxLines): void
    {
        if (!is_int($maxLines) || $maxLines < 0) {
            throw new InvalidArgumentException('The line limit must be a non-negative integer.');
        }
        if (!is_string($filePath) || $filePath === '' || strpos($filePath, "\0") !== false
            || strpos($filePath, '://') !== false || is_link($filePath)) {
            throw new InvalidArgumentException('Maintenance requires a local regular file, not a stream or symbolic link.');
        }

        clearstatcache(true, $filePath);
        $path = realpath($filePath);
        if ($path === false || !is_file($path)) {
            throw new RuntimeException('Log file does not exist or is not a regular file.');
        }
        if (!is_readable($path) || !is_writable($path)) {
            throw new RuntimeException('Log file must be readable and writable.');
        }
        if (!is_writable(dirname($path))) {
            throw new RuntimeException('The log directory must be writable to prepare a safe replacement.');
        }

        $source = @fopen($path, 'r+b');
        if ($source === false) {
            throw new RuntimeException('Unable to open the log file for maintenance.');
        }
        $temporary = null;
        $output = null;
        try {
            if (!@flock($source, LOCK_EX | LOCK_NB)) {
                throw new RuntimeException('Log file is busy; no changes were made. Try again after writers have stopped.');
            }
            $original = fstat($source);
            if ($original === false || ($original['mode'] & 0170000) !== 0100000) {
                throw new RuntimeException('Unable to inspect the regular log file.');
            }
            $this->assertUnchanged($path, $original);

            $lines = [];
            if ($maxLines > 0) {
                while (($line = $this->readLine($source)) !== false) {
                    $lines[] = $line;
                    if (count($lines) > $maxLines) {
                        array_shift($lines);
                    }
                }
                if (!feof($source)) {
                    throw new RuntimeException('Failed to read the log file; no changes were made.');
                }
            }
            $contents = implode('', $lines);

            // tempnam creates a private file; reject its fallback to another directory.
            $temporary = @tempnam(dirname($path), '.belogs-');
            if ($temporary === false) {
                $temporary = null;
                throw new RuntimeException('Unable to create a replacement log file.');
            }
            if (dirname($temporary) !== dirname($path)) {
                throw new RuntimeException('Unable to create a replacement in the log directory.');
            }
            $output = @fopen($temporary, 'r+b');
            if ($output === false) {
                $output = null;
                throw new RuntimeException('Unable to open the replacement log file.');
            }
            $offset = 0;
            $length = strlen($contents);
            while ($offset < $length) {
                $written = $this->writeChunk($output, substr($contents, $offset, 8192));
                if ($written === false || $written <= 0) {
                    throw new RuntimeException('Failed to write the replacement; the original log is unchanged.');
                }
                $offset += $written;
            }
            if (!$this->flushFile($output)) {
                throw new RuntimeException('Failed to flush the replacement; the original log is unchanged.');
            }
            $replacement = fstat($output);
            if ($replacement === false || $replacement['size'] !== $length) {
                throw new RuntimeException('The replacement is incomplete; the original log is unchanged.');
            }
            if (($replacement['uid'] !== $original['uid'] && !@chown($temporary, $original['uid']))
                || ($replacement['gid'] !== $original['gid'] && !@chgrp($temporary, $original['gid']))
                || !@chmod($temporary, $original['mode'] & 0777)) {
                throw new RuntimeException('Unable to preserve log ownership and permissions; the original log is unchanged.');
            }
            $closed = @fclose($output);
            $output = null;
            if (!$closed) {
                throw new RuntimeException('Failed to close the replacement; the original log is unchanged.');
            }

            // Detect rotation or observed writes while preparing the replacement.
            // This check does not replace the requirement to pause all writers.
            $this->assertUnchanged($path, $original);
            if (!$this->replaceFile($temporary, $path)) {
                throw new RuntimeException('Failed to replace the log file; the original log is unchanged.');
            }
            $temporary = null;
            clearstatcache(true, $path);
        } finally {
            if (is_resource($output)) {
                fclose($output);
            }
            if ($temporary !== null) {
                @unlink($temporary);
            }
            // Closing the old inode also releases its lock after replacement.
            fclose($source);
        }
    }

    private function assertUnchanged($path, array $original): void
    {
        clearstatcache(true, $path);
        $current = @stat($path);
        foreach (['dev', 'ino', 'size', 'mtime', 'ctime', 'mode', 'uid', 'gid'] as $field) {
            if ($current === false || $current[$field] !== $original[$field]) {
                throw new RuntimeException('Log file changed or rotated during maintenance; no replacement was made. Pause writers and try again.');
            }
        }
    }

    protected function readLine($handle)
    {
        return @fgets($handle);
    }

    protected function writeChunk($handle, $contents)
    {
        return @fwrite($handle, $contents);
    }

    protected function flushFile($handle): bool
    {
        return @fflush($handle) && (!function_exists('fsync') || @fsync($handle));
    }

    protected function replaceFile($temporary, $path): bool
    {
        return @rename($temporary, $path);
    }
}
