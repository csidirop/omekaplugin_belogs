<?php
/**
 * // TODO
 *
 * @package BackendLogs
 * @copyright Copyright 2024, Christos Sidiropoulos
 * @license http://www.gnu.org/licenses/gpl-3.0.txt GPLv3 or any later version
 */
require_once dirname(__DIR__) . '/libraries/LogMaintenance.php';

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
        $this->view->maintenanceLogs = $this->getMaintainableLogs();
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
        if (file_exists($filename)) {
            $logContents = file_get_contents($filename);
            if (!isset($this->view->logs) || !is_array($this->view->logs)) {
                $this->view->logs = [];
            }
            if ($logContents === false) {
                $this->view->logs[$logName] = "Error reading the log file.";
            } else {
                $this->view->logs[$logName] = htmlspecialchars($logContents);
            }
        } else {
            $this->view->logs[$logName] = "Log file not found: " . htmlspecialchars($filename);
        }
    }

    /**
     * Browse the imports.
     */
    public function viewAction()
    {
        $this->view->csrf = new Omeka_Form_SessionCsrf;
        $this->view->maintenanceLogs = $this->getMaintainableLogs();
        $logName = $this->getRequest()->getParam('log');
        $filename = ((array)json_decode(get_option('belogs_logPaths')))[$logName] ;
        $this->getLog($filename, $logName);
    }

    /**
     * Clears application logs eligible for maintenance; server logs are excluded.
     * 
     * @return void
     */
    public function clearLogsAction(): void {
        if (!$this->validateLogRequest() || !$this->confirmLogClear(true)) {
            return;
        }
        $this->requirePausedWriters();

        $paths = $this->getMaintainableLogs();
        foreach ($paths as $name => $path) {
            $this->trimLog($path, $name, 0);
        }
        if (!$paths) {
            $this->_helper->flashMessenger(__('No application log is configured for maintenance.'), 'error');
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

        $logName = $this->getPostedMaintenanceLogName();
        if (!$this->confirmLogClear(false, $logName)) {
            return;
        }
        $this->requirePausedWriters();
        
        $paths = (array)json_decode(get_option('belogs_logPaths'),true);
        $this->trimLog($paths[$logName], $logName, 0);

        $this->_helper->redirector('view','index',null,['log' => $logName]);
    }

    /**
     * Trims application logs eligible for maintenance; server logs are excluded.
     * 
     * @return void
     */
    public function trimLogsAction(): void {
        if (!$this->validateLogRequest()) {
            return;
        }
        $this->requirePausedWriters();

        $paths = $this->getMaintainableLogs();
        foreach ($paths as $name => $path) {
            $this->trimLog($path, $name, 25);
        }
        if (!$paths) {
            $this->_helper->flashMessenger(__('No application log is configured for maintenance.'), 'error');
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

        $this->requirePausedWriters();
        $logName = $this->getPostedMaintenanceLogName();
        
        $paths = (array)json_decode(get_option('belogs_logPaths'),true);
        $this->trimLog($paths[$logName], $logName, 25);

        $this->_helper->redirector('view','index',null,['log' => $logName]);
    }

    /**
     * Report success only after the replacement has completed.
     */
    private function trimLog($path, $name, $maxLines): void
    {
        try {
            $maintenance = new BackendLogs_LogMaintenance;
            $maintenance->trim($path, $maxLines);
            $this->_helper->flashMessenger(($maxLines === 0 ? __('Cleared: ') : __('Trimmed: ')) . $name, 'success');
        } catch (Exception $e) {
            // Do not write a maintenance failure back into the log being maintained.
            $this->_helper->flashMessenger(
                ($maxLines === 0 ? __('Not cleared: ') : __('Not trimmed: ')) . $name . ' — ' . $e->getMessage(),
                'error'
            );
        }
    }

    /**
     * Only the configured Omeka application log may be maintained here.
     * Exclude paths that alias configured Apache logs, including hard links.
     */
    private function getMaintainableLogs(): array
    {
        $paths = (array)json_decode(get_option('belogs_logPaths'), true);
        $path = $paths['omekaLogFile'] ?? null;
        if (!is_string($path) || $path === '' || strpos($path, "\0") !== false || strpos($path, '://') !== false) {
            return [];
        }
        $resolved = realpath($path);
        if ($resolved !== false && strpos($resolved, '/var/log/apache2/') === 0) {
            return [];
        }
        $applicationStat = @stat($path);
        foreach (['apacheErrorLogFile', 'apacheAccessLogFile', 'apacheOtherVHALogFile'] as $name) {
            $serverPath = $paths[$name] ?? null;
            if (!is_string($serverPath) || $serverPath === '' || strpos($serverPath, "\0") !== false || strpos($serverPath, '://') !== false) {
                continue;
            }
            $serverStat = @stat($serverPath);
            if ($path === $serverPath || ($applicationStat !== false && $serverStat !== false
                && $applicationStat['dev'] === $serverStat['dev'] && $applicationStat['ino'] === $serverStat['ino'])) {
                return [];
            }
        }

        return ['omekaLogFile' => $path];
    }

    private function getPostedMaintenanceLogName(): string
    {
        $logName = $this->getPostedLogName();
        if (!array_key_exists($logName, $this->getMaintainableLogs())) {
            throw new Omeka_Controller_Exception_403(__('Server logs cannot be cleared or trimmed here. Use server log rotation.'));
        }
        return $logName;
    }

    private function requirePausedWriters(): void
    {
        if ($this->getRequest()->getPost('writers_paused') !== '1') {
            throw new Omeka_Controller_Exception_403(__('Pause all application log writers and confirm this before clearing or trimming logs.'));
        }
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
