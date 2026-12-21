<?php
/**
 * // TODO
 *
 * @package BackendLogs
 * @copyright Copyright 2024, Christos Sidiropoulos
 * @license http://www.gnu.org/licenses/gpl-3.0.txt GPLv3 or any later version
 */
class BackendLogs_IndexController extends Omeka_Controller_AbstractActionController
{
    /**
     * Omeka needs the controller's indexAction function
     * 
     * @return void
     */
    public function indexAction(): void
    {
        $this->view->csrf = new Omeka_Form_SessionCsrf;
        foreach ((array)json_decode(get_option('belogs_logPaths')) as $option => $path) {
            $this->getLog($path, $option);
        }
    }

    /**
     * Reads the contents of a log file and appends it to the log contents array.
     *
     * This method checks if a specified log file exists. If the file exists, it reads
     * its contents and stores it in the `$this->view->logs` array under the provided
     * log name. If the file cannot be read or does not exist, an appropriate error message
     * is stored instead.
     *
     * @param string $filename The path to the log file to be read.
     * @param string $logName  The identifier or name for the log entry.
     * 
     * @return void
     */
    private function getLog($filename, $logName): void
    {
        if (!isset($this->view->logs) || !is_array($this->view->logs)) {
            $this->view->logs = [];
        }
        if (!isset($this->view->logMetadata) || !is_array($this->view->logMetadata)) {
            $this->view->logMetadata = [];
        }

        // Keep unavailable metadata distinct from a real zero-byte file or epoch timestamp.
        $metadata = ['size' => null, 'modified' => null, 'status' => __('Invalid path'), 'loaded' => false];
        $validPath = is_string($filename) && $filename !== '' && strpos($filename, "\0") === false;
        if ($validPath) {
            clearstatcache(true, $filename);
        }

        if (!$validPath) {
            $this->view->logs[$logName] = __('Invalid log file path.');
        } elseif (!file_exists($filename)) {
            $metadata['status'] = __('Missing');
            $this->view->logs[$logName] = __('Log file not found: ') . htmlspecialchars($filename);
        } elseif (!is_file($filename)) {
            $metadata['status'] = __('Not a regular file');
            $this->view->logs[$logName] = __('Log path is not a regular file: ') . htmlspecialchars($filename);
        } else {
            // Stat information may be available even when file contents cannot be read.
            $stat = @stat($filename);
            if ($stat !== false) {
                $metadata['size'] = $stat['size'];
                $metadata['modified'] = $stat['mtime'];
            }
            if (!is_readable($filename)) {
                $metadata['status'] = __('Not readable');
                $this->view->logs[$logName] = __('Log file is not readable: ') . htmlspecialchars($filename);
            } else {
                // Permissions or existence can change between the checks and the read.
                $logContents = @file_get_contents($filename);
                if ($logContents === false) {
                    $metadata['status'] = __('Read failed');
                    $this->view->logs[$logName] = __('Error reading the log file.');
                } else {
                    $metadata['status'] = __('Readable');
                    $metadata['loaded'] = true;
                    $this->view->logs[$logName] = htmlspecialchars($logContents);
                }
            }
        }

        $this->view->logMetadata[$logName] = $metadata;
    }

    /**
     * Display a configured log.
     */
    public function viewAction()
    {
        $logName = $this->getRequest()->getParam('log');
        $paths = (array)json_decode(get_option('belogs_logPaths'), true);
        if (!is_string($logName) || !array_key_exists($logName, $paths)) {
            throw new Omeka_Controller_Exception_404(__('Log not found.'));
        }

        $this->view->csrf = new Omeka_Form_SessionCsrf;
        $this->getLog($paths[$logName], $logName);
    }

    /**
     * Clears all logs
     * 
     * @return void
     */
    public function clearLogsAction(): void {
        if (!$this->validateLogRequest() || !$this->confirmLogClear(true)) {
            return;
        }

        $paths = (array)json_decode(get_option('belogs_logPaths'),true);
        foreach ($paths as $name => $path) {
            $this->trimLog($path, $name, 0,0);
        }

        $this->_helper->redirector('index', 'index');
    }

    /**
     * Clears a single given log
     * 
     * @return void
     */
    public function clearLogAction(): void {
        if (!$this->validateLogRequest()) {
            return;
        }

        $logName = $this->getPostedLogName();
        if (!$this->confirmLogClear(false, $logName)) {
            return;
        }
        
        $paths = (array)json_decode(get_option('belogs_logPaths'),true);
        $this->trimLog($paths[$logName], $logName, 0,0);

        $this->_helper->redirector('view','index',null,['log' => $logName]);
    }

    /**
     * Trims all logs
     * 
     * @return void
     */
    public function trimLogsAction(): void {
        if (!$this->validateLogRequest()) {
            return;
        }

        // $len = $this->getRequest()->getParam('len'); //TODO
        $paths = (array)json_decode(get_option('belogs_logPaths'),true);
        foreach ($paths as $name => $path) {
            $this->trimLog($path, $name, 25);
        }

        $this->_helper->redirector('index', 'index');
    }

    /**
     * Trims a single given log
     * 
     * @return void
     */
    public function trimLogAction(): void {
        if (!$this->validateLogRequest()) {
            return;
        }

        $logName = $this->getPostedLogName();
        
        $paths = (array)json_decode(get_option('belogs_logPaths'),true);
        $this->trimLog($paths[$logName], $logName, 25);

        $this->_helper->redirector('view','index',null,['log' => $logName]);
    }

    /**
     * Middleworker to call the trimLogToLength() function from the clear and trim actions.
     * 
     * @param mixed $path
     * @param mixed $name
     * @param mixed $maxLines
     * @param mixed $lenght
     * @return void
     */
    private function trimLog($path, $name, $maxLines, $lenght = null): void {
        if (($path) != '') {
            try {
                $this->trimLogToLength($path, $maxLines, $lenght);
                $this->_helper->flashMessenger((isset($lenght) ? 'Cleared: ' : 'Trimmed: ') . $name . ' ('. $path .')', 'success');
            } catch (Exception $e) {
                debug($msg = (isset($lenght) ? 'Not cleared: ' : 'Not trimmed: ') . $name . ' ('. $path . ') => ' .$e->getMessage());
                $this->_helper->flashMessenger($msg, 'error');
            }
        }
    }

    /**
     * Trims given file content to the specified lenght
     * 
     * @param string $filePath
     * @param int $maxLines
     * @param int $lenght use lenght = 0 to delete all lines
     * @throws \Exception
     * @return void
     */
    private function trimLogToLength($filePath, $maxLines, $lenght = null): void {
        // Check if the file exists:
        if (!file_exists($filePath)) {
            throw new Exception("Log file does not exist: $filePath");
        }

        // Read the file into an array of lines:
        $lines = file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            throw new Exception("Failed to read the log file.");
        }

        // Get only the last $maxLines lines:
        $trimmedLines = array_slice($lines, -$maxLines, $lenght);

        // Write the trimmed lines back to the file:
        $fileHandle = fopen($filePath, 'w');
        if (!$fileHandle) {
            throw new Exception("Failed to open the log file for writing.");
        }

        // Lock the file to avoid conflicts:
        if (!flock($fileHandle, LOCK_EX)) {
            fclose($fileHandle);
            throw new Exception("Unable to lock the file.");
        }

        // Write the trimmed lines to the file:
        fwrite($fileHandle, implode(PHP_EOL, $trimmedLines) . PHP_EOL);

        // Unlock and close the file:
        flock($fileHandle, LOCK_UN);
        fclose($fileHandle);
    }

    /**
     * Tests a single given log by adding an entry
     * 
     * @return void
     */
    public function testLogAction(): void {
        if (!$this->validateLogRequest()) {
            return;
        }

        $logName = $this->getPostedLogName();
        
        if($logName === "omekaLogFile") {
            // debug("TEST debug message: $logName");
            _log("TEST 1/6: debug message", Zend_Log::DEBUG);
            _log("TEST 2/6: info message", Zend_Log::INFO);
            _log("TEST 3/6: warning message", Zend_Log::WARN);
            _log("TEST 4/6: error message", Zend_Log::ERR);
            _log("TEST 5/6: critical message", Zend_Log::CRIT);
            _log("TEST 6/6: alert message", Zend_Log::ALERT);
        }

        if($logName == 'apacheErrorLogFile') {
            error_log("TEST apache error message");
        }

        $this->_helper->redirector('view', 'index', null, ['log' => $logName]);
    }

    /**
     * Reject unsafe requests before reading or modifying logs.
     */
    private function validateLogRequest(): bool
    {
        if (!$this->getRequest()->isPost()) {
            $this->getResponse()->setHeader('Allow', 'POST', true);
            $this->_forward('method-not-allowed', 'error', 'default');
            return false;
        }

        $post = $this->getRequest()->getPost();
        $csrf = new Omeka_Form_SessionCsrf;
        if (!isset($post['csrf_token']) || !is_string($post['csrf_token']) || !$csrf->isValid($post)) {
            throw new Omeka_Controller_Exception_403(__('Invalid security token. Reload the log page and try again.'));
        }

        return true;
    }

    /**
     * Accept log targets only from the protected POST body.
     */
    private function getPostedLogName(): string
    {
        $logName = $this->getRequest()->getPost('log');
        $paths = (array)json_decode(get_option('belogs_logPaths'), true);
        if (!is_string($logName) || !array_key_exists($logName, $paths)) {
            throw new Omeka_Controller_Exception_404(__('Log not found.'));
        }

        return $logName;
    }

    /**
     * Show a confirmation page before clearing either one log or all logs.
     */
    private function confirmLogClear($allLogs, $logName = null): bool
    {
        if ($this->getRequest()->getPost('confirm') === '1') {
            return true;
        }

        $this->view->csrf = new Omeka_Form_SessionCsrf;
        $this->view->clearAll = $allLogs;
        $this->view->logName = $logName;
        $this->render('clear-confirm');
        return false;
    }
}
?>
