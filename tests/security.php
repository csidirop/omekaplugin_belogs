<?php
/**
 * Run with: OMEKA_DIR=/path/to/omeka php tests/security.php
 *
 * Uses real Omeka CSRF forms and Zend requests/views, with temporary log files.
 * No database connection, login, or application bootstrap resources are needed.
 */
$omekaDir = getenv('OMEKA_DIR') ?: dirname(__DIR__, 3);
if (!is_file($omekaDir . '/bootstrap.php')) {
    fwrite(STDERR, "Set OMEKA_DIR to an Omeka Classic installation.\n");
    exit(1);
}
require $omekaDir . '/bootstrap.php';
require dirname(__DIR__) . '/controllers/IndexController.php';
set_error_handler(function ($severity, $message, $file, $line) {
    if (error_reporting() & $severity) {
        throw new ErrorException($message, 0, $severity, $file, $line);
    }
    return false;
});

// Isolate application services from the real database and logs.
function __($message, ...$args) { return $args ? vsprintf($message, $args) : $message; }
function get_option($name) {
    $options = [
        'belogs_logPaths' => $GLOBALS['testPaths'],
        'belogs_rolesACL' => ['super' => true],
        'belogs_settingCheck' => ['belogs_setting1' => false, 'belogs_setting2' => false, 'belogs_setting3' => false],
    ];
    return json_encode($options[$name]);
}
function get_view() { return $GLOBALS['testConfigView']; }
function _log($message, $priority) {
    file_put_contents($GLOBALS['testPaths']['omekaLogFile'], $message . "\n", FILE_APPEND);
}
function debug($message) { throw new RuntimeException($message); }
function html_escape($value) { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
function url($path) { return '/admin/' . $path; }
function queue_css_file($name) {}
function queue_js_file($name) {}
function head($options) { return '<h1>' . $options['title'] . '</h1>'; }
function foot() { return '<footer></footer>'; }
function flash() { return ''; }
function pagination_links() { return ''; }
function item_search_filters() { return ''; }
function nav($items, $name) { $GLOBALS['testNavigation'] = $items; return ''; }

class BackendLogsSecurityRequest extends Zend_Controller_Request_Http
{
    private $testMethod;
    private $testPost;

    public function __construct($method, array $post)
    {
        $this->testMethod = $method;
        $this->testPost = $post;
    }

    public function getMethod() { return $this->testMethod; }
    public function getPost($key = null, $default = null)
    {
        return $key === null ? $this->testPost : ($this->testPost[$key] ?? $default);
    }
}

class BackendLogsSecurityHelpers
{
    public $redirects = [];
    public function redirector(...$args) { $this->redirects[] = $args; }
    public function flashMessenger(...$args) {}
}

class BackendLogsSecurityController extends BackendLogs_IndexController
{
    public $rendered;
    public $helpers;

    public function __construct(Zend_Controller_Request_Abstract $request, Zend_Controller_Response_Abstract $response, array $invokeArgs = [])
    {
        $this->setRequest($request);
        $this->setResponse($response);
        $this->view = new Zend_View(['scriptPath' => dirname(__DIR__) . '/views/admin']);
        // Omeka registers plugin helpers automatically; this isolated view needs the same path.
        $this->view->addHelperPath(dirname(__DIR__) . '/views/helpers', 'BackendLogs_View_Helper');
        Zend_Controller_Action_HelperBroker::getStaticHelper('viewRenderer')->setView($this->view);
        $this->_helper = $this->helpers = new BackendLogsSecurityHelpers;
    }

    public function render($action = null, $name = null, $noController = false)
    {
        $this->rendered = $this->view->render('index/' . $action . '.php');
    }
}

$checks = 0;
function securityController($method, array $post)
{
    return new BackendLogsSecurityController(new BackendLogsSecurityRequest($method, $post), new Zend_Controller_Response_Http);
}

function check($condition, $message)
{
    global $checks;
    if (!$condition) {
        throw new RuntimeException($message);
    }
    ++$checks;
}
function snapshot()
{
    return array_map('file_get_contents', $GLOBALS['testPaths']);
}
function resetLogs()
{
    foreach ($GLOBALS['testPaths'] as $name => $path) {
        file_put_contents($path, implode("\n", array_map(function ($line) use ($name) {
            return $name . ': line ' . $line;
        }, range(1, 30))) . "\n");
    }
}
function formsIn($html)
{
    $document = new DOMDocument;
    $previous = libxml_use_internal_errors(true);
    $document->loadHTML('<!doctype html><html><body>' . $html . '</body></html>');
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    return new DOMXPath($document);
}
function checkForms($html, array $actions, $token)
{
    $xpath = formsIn($html);
    check($xpath->query('//form')->length === count($actions), 'Unexpected form count.');
    foreach ($actions as $action) {
        $form = $xpath->query('//form[@action="/admin/backend-logs/index/' . $action . '"]')->item(0);
        check($form !== null && $form->getAttribute('method') === 'post', $action . ' must use POST.');
        $csrf = $xpath->query('.//input[@name="csrf_token"]', $form)->item(0);
        check($csrf !== null && $csrf->getAttribute('value') === $token, $action . ' needs the session token.');
    }
    check($xpath->query('//a[contains(@href,"clear-log") or contains(@href,"trim-log") or contains(@href,"test-log")]')->length === 0,
        'Mutation actions must not be links.');
}

$testPaths = [
    'omekaLogFile' => tempnam(sys_get_temp_dir(), 'belogs-security-'),
    'apacheErrorLogFile' => tempnam(sys_get_temp_dir(), 'belogs-security-'),
];
$oldErrorLog = ini_get('error_log');
ini_set('error_log', $testPaths['apacheErrorLogFile']);
Zend_Session::$_unitTestEnabled = true;

try {
    $csrf = new Omeka_Form_SessionCsrf;
    $token = $csrf->getElement('csrf_token')->getToken();
    $actions = ['clearLogs', 'clearLog', 'trimLogs', 'trimLog', 'testLog'];

    // Even a valid token and confirmation cannot authorize another HTTP method.
    foreach ($actions as $action) {
        foreach (['GET', 'HEAD', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'] as $method) {
            resetLogs();
            $before = snapshot();
            $controller = securityController($method, [
                'csrf_token' => $token, 'log' => 'omekaLogFile', 'confirm' => '1',
            ]);
            $controller->{$action . 'Action'}();
            check($controller->getRequest()->getActionName() === 'method-not-allowed', "$action accepted $method.");
            check(in_array(['name' => 'Allow', 'value' => 'POST', 'replace' => true], $controller->getResponse()->getHeaders(), true),
                'Missing Allow: POST header.');
            check(snapshot() === $before && !$controller->helpers->redirects && $controller->rendered === null,
                "$action performed work on $method.");
        }

        foreach ([null, '', 'wrong-token', ['unexpected'], 123] as $invalidToken) {
            resetLogs();
            $before = snapshot();
            $post = ['log' => 'omekaLogFile', 'confirm' => '1'];
            if ($invalidToken !== null) {
                $post['csrf_token'] = $invalidToken;
            }
            $controller = securityController('POST', $post);
            $controller->getRequest()->setParam('csrf_token', $token);
            try {
                $controller->{$action . 'Action'}();
                throw new RuntimeException("$action accepted an invalid token.");
            } catch (Omeka_Controller_Exception_403 $e) {
                check(snapshot() === $before && !$controller->helpers->redirects && $controller->rendered === null,
                    "$action performed work with an invalid token.");
            }
        }
    }

    // A token from a different session must fail, including on confirmed clears.
    $session = new Zend_Session_Namespace(Omeka_Form_Element_SessionCsrfToken::SESSION_NAME);
    $session->token = bin2hex(random_bytes(16));
    foreach ($actions as $action) {
        resetLogs();
        $before = snapshot();
        $controller = securityController('POST', [
            'csrf_token' => $token, 'log' => 'omekaLogFile', 'confirm' => '1',
        ]);
        try {
            $controller->{$action . 'Action'}();
            throw new RuntimeException("$action accepted another session's token.");
        } catch (Omeka_Controller_Exception_403 $e) {
            check(snapshot() === $before, 'Session mismatch changed a log.');
        }
    }
    $session->token = $token;

    // Clear operations render confirmation first; cancellation needs no mutation.
    foreach (['clearLog' => 'clear-log', 'clearLogs' => 'clear-logs'] as $action => $route) {
        resetLogs();
        $before = snapshot();
        $post = ['csrf_token' => $token, 'log' => 'omekaLogFile'];
        $controller = securityController('POST', $post);
        $controller->{$action . 'Action'}();
        check(snapshot() === $before && !$controller->helpers->redirects, 'Clear changed logs before confirmation.');
        checkForms($controller->rendered, [$route], $token);
        $xpath = formsIn($controller->rendered);
        check($xpath->query('//input[@name="confirm" and @value="1"]')->length === 1, 'Confirmation form missing marker.');
        check($xpath->query('//a[text()="Cancel"]')->length === 1, 'Confirmation page missing Cancel.');
        if ($action === 'clearLog') {
            check($xpath->query('//input[@name="log" and @value="omekaLogFile"]')->length === 1, 'Confirmation lost its target.');
        }
        $controller = securityController('POST', $post + ['confirm' => '1']);
        $controller->{$action . 'Action'}();
        $after = snapshot();
        check(strpos($after['omekaLogFile'], 'line ') === false, 'Confirmed clear did not clear the selected log.');
        check($action === 'clearLogs' ? strpos($after['apacheErrorLogFile'], 'line ') === false : $after['apacheErrorLogFile'] === $before['apacheErrorLogFile'],
            'Confirmed clear modified the wrong logs.');
        check(count($controller->helpers->redirects) === 1, 'Confirmed clear did not redirect.');
    }

    foreach (['trimLog', 'trimLogs'] as $action) {
        resetLogs();
        $before = snapshot();
        $controller = securityController('POST', ['csrf_token' => $token, 'log' => 'omekaLogFile']);
        // A conflicting query/route target must not override the POST target.
        $controller->getRequest()->setParam('log', 'apacheErrorLogFile');
        $controller->{$action . 'Action'}();
        $after = snapshot();
        check(substr_count($after['omekaLogFile'], "\n") === 25 && strpos($after['omekaLogFile'], 'line 6') !== false,
            'Valid trim did not retain the last 25 lines.');
        check($action === 'trimLogs' ? substr_count($after['apacheErrorLogFile'], "\n") === 25 : $after['apacheErrorLogFile'] === $before['apacheErrorLogFile'],
            'Trim modified the wrong logs.');
    }

    foreach (array_keys($testPaths) as $logName) {
        resetLogs();
        $before = snapshot();
        $controller = securityController('POST', ['csrf_token' => $token, 'log' => $logName]);
        $controller->testLogAction();
        $after = snapshot();
        check(strpos($after[$logName], 'TEST ') !== false, 'Valid logging test wrote no message.');
        $otherLog = $logName === 'omekaLogFile' ? 'apacheErrorLogFile' : 'omekaLogFile';
        check($after[$otherLog] === $before[$otherLog], 'Logging test modified the wrong log.');
    }

    foreach (['clearLog', 'trimLog', 'testLog'] as $action) {
        foreach ([null, 'unknown', ['omekaLogFile']] as $logName) {
            resetLogs();
            $before = snapshot();
            $controller = securityController('POST', ['csrf_token' => $token, 'log' => $logName, 'confirm' => '1']);
            try {
                $controller->{$action . 'Action'}();
                throw new RuntimeException('Invalid log target accepted.');
            } catch (Omeka_Controller_Exception_404 $e) {
                check(snapshot() === $before, 'Invalid target changed a log.');
            }
        }
    }

    // Viewer targets must be configured names, never arbitrary paths or malformed values.
    resetLogs();
    $before = snapshot();
    foreach ([null, '', 'unknown', '../application/logs/errors.log', $testPaths['omekaLogFile'], [], ['omekaLogFile'], 123, false] as $logName) {
        $controller = securityController('GET', []);
        $controller->getRequest()->setParam('log', $logName);
        try {
            $controller->viewAction();
            throw new RuntimeException('Invalid viewer log target accepted.');
        } catch (Omeka_Controller_Exception_404 $e) {
            check(!isset($controller->view->logs), 'Invalid viewer target exposed log content.');
            check(snapshot() === $before && !$controller->helpers->redirects && $controller->rendered === null,
                'Invalid viewer target changed logs, redirected, or rendered a page.');
        }
    }

    // Valid viewer targets still show only the selected log, with escaped content.
    foreach ($testPaths as $logName => $path) {
        resetLogs();
        file_put_contents($path, '<script>example</script> & log content' . "\n", FILE_APPEND);
        $before = snapshot();
        $modified = 946684800;
        touch($path, $modified);
        $controller = securityController('GET', []);
        $controller->getRequest()->setParam('log', $logName);
        $controller->viewAction();
        check($controller->view->logs === [$logName => htmlspecialchars($before[$logName])],
            'Viewer must show only the selected log and escape its content.');
        check($controller->view->logMetadata[$logName] === [
            'size' => strlen($before[$logName]), 'modified' => $modified, 'status' => 'Readable', 'loaded' => true,
        ], 'Readable log metadata must describe the selected file.');
        check(snapshot() === $before, 'Viewing a log changed its contents.');
    }

    // Render the actual viewer templates and inspect their form controls.
    resetLogs();
    $controller = securityController('GET', []);
    $controller->indexAction();
    checkForms($controller->view->render('index/index.php'), ['clear-logs', 'trim-logs'], $token);
    $controller = securityController('GET', []);
    $controller->getRequest()->setParam('log', 'omekaLogFile');
    $controller->viewAction();
    $html = $controller->view->render('index/view.php');
    checkForms($html, ['clear-log', 'trim-log', 'test-log'], $token);
    check(formsIn($html)->query('//form/input[@name="log" and @value="omekaLogFile"]')->length === 3,
        'Single-log forms must preserve their target.');

    // Display labels must not turn custom keys into HTML or change submitted targets.
    $originalPaths = $testPaths;
    try {
        $customName = 'Custom <script>alert("log")</script>';
        $testPaths[$customName] = $testPaths['omekaLogFile'];
        $before = snapshot();
        $controller = securityController('GET', []);
        $controller->indexAction();
        $html = $controller->view->render('index/index.php');
        check(strpos($html, html_escape($customName)) !== false && strpos($html, $customName) === false,
            'Custom overview labels must be escaped.');
        $customNavigation = end($GLOBALS['testNavigation']);
        check($customNavigation['label'] === $customName && $customNavigation['params']['log'] === $customName,
            'Custom navigation must preserve its label text and configured target.');
        $testConfigView = $controller->view;
        $html = $testConfigView->render('config-form.php');
        check(strpos($html, html_escape($customName)) !== false && strpos($html, $customName) === false,
            'Custom configuration labels must be escaped.');

        $controller = securityController('GET', []);
        $controller->getRequest()->setParam('log', $customName);
        $controller->viewAction();
        $html = $controller->view->render('index/view.php');
        check(strpos($html, $customName) === false, 'Custom viewer labels must be escaped.');
        checkForms($html, ['clear-log', 'trim-log'], $token);
        foreach (formsIn($html)->query('//input[@name="log"]') as $input) {
            check($input->getAttribute('value') === $customName, 'Display labels must not alter form targets.');
        }

        $controller = securityController('POST', ['csrf_token' => $token, 'log' => $customName]);
        $controller->clearLogAction();
        check(strpos($controller->rendered, html_escape($customName)) !== false && strpos($controller->rendered, $customName) === false,
            'Custom confirmation labels must be escaped.');
        check(snapshot() === $before, 'Rendering custom log labels must not change any logs.');
    } finally {
        $testPaths = $originalPaths;
    }

    // Status checks use real files and render the actual configuration form.
    $originalPaths = $testPaths;
    try {
        $readableContent = '<script>example</script> & log content';
        file_put_contents($originalPaths['omekaLogFile'], $readableContent);
        $modified = 946684800;
        touch($originalPaths['omekaLogFile'], $modified);
        touch($originalPaths['apacheErrorLogFile'], $modified);
        $readableMetadata = ['size' => strlen($readableContent), 'modified' => $modified, 'status' => 'Readable', 'loaded' => true];
        $unreadableSize = strlen(file_get_contents($originalPaths['apacheErrorLogFile']));
        $missingPath = $originalPaths['omekaLogFile'] . '-missing-<example>';
        $cases = [
            'readableLog' => [$originalPaths['omekaLogFile'], 'File is readable', '&lt;script&gt;example&lt;/script&gt; &amp; log content', $readableMetadata],
            'missingLog' => [$missingPath, 'File not found', 'Log file not found: ' . htmlspecialchars($missingPath),
                ['size' => null, 'modified' => null, 'status' => 'Missing', 'loaded' => false]],
            'directoryLog' => [sys_get_temp_dir(), 'Path is not a regular file', 'Log path is not a regular file: ' . htmlspecialchars(sys_get_temp_dir()),
                ['size' => null, 'modified' => null, 'status' => 'Not a regular file', 'loaded' => false]],
        ];
        foreach (['', null, 123, ['invalid'], "invalid\0path"] as $index => $path) {
            $cases['invalidLog' . $index] = [$path, 'Invalid file path', 'Invalid log file path.',
                ['size' => null, 'modified' => null, 'status' => 'Invalid path', 'loaded' => false]];
        }

        chmod($originalPaths['apacheErrorLogFile'], 0000);
        clearstatcache();
        if (!is_readable($originalPaths['apacheErrorLogFile'])) {
            $cases['unreadableLog'] = [$originalPaths['apacheErrorLogFile'], 'File is not readable',
                'Log file is not readable: ' . htmlspecialchars($originalPaths['apacheErrorLogFile']),
                ['size' => $unreadableSize, 'modified' => $modified, 'status' => 'Not readable', 'loaded' => false]];
        } else {
            fwrite(STDERR, "Skipping unreadable-file check: run as an unprivileged user to test file permissions.\n");
        }

        $testPaths = [];
        foreach ($cases as $logName => $case) {
            $testPaths[$logName] = $case[0];
        }
        $controller = securityController('GET', []);
        $controller->indexAction();
        $overviewLogs = $controller->view->logs;
        $overviewMetadata = $controller->view->logMetadata;
        $overviewHtml = $controller->view->render('index/index.php');
        check(formsIn($overviewHtml)->query('//pre[@data-belogs-scroll="newest"]')->length === 1,
            'Only successfully loaded logs may scroll to the newest entries.');
        $testConfigView = $controller->view;
        $xpath = formsIn($testConfigView->render('config-form.php'));
        foreach ($cases as $logName => $case) {
            check($overviewLogs[$logName] === $case[2], 'Incorrect overview file status for ' . $logName . '.');
            check($overviewMetadata[$logName] === $case[3], 'Incorrect overview metadata for ' . $logName . '.');
            $status = $xpath->query('//label[@for="' . $logName . '"]/following-sibling::div/p')->item(0);
            check($status !== null && trim($status->textContent) === $case[1],
                'Incorrect configuration file status for ' . $logName . ': ' . ($status === null ? 'missing' : trim($status->textContent)));
            $controller = securityController('GET', []);
            $controller->getRequest()->setParam('log', $logName);
            $controller->viewAction();
            check($controller->view->logs === [$logName => $case[2]], 'Incorrect individual viewer file status for ' . $logName . '.');
            check($controller->view->logMetadata[$logName] === $case[3], 'Incorrect viewer metadata for ' . $logName . '.');
            $viewer = formsIn($controller->view->render('index/view.php'));
            check($viewer->query('//pre[@data-belogs-scroll="newest"]')->length === ($case[3]['loaded'] ? 1 : 0),
                'Viewer scrolling must not hide a file error.');
            $time = $viewer->query('//time')->item(0);
            if ($case[3]['modified'] === null) {
                check($time === null && $viewer->query('//span[normalize-space(.)="Unavailable"]')->length === 2,
                    'Missing metadata must display unavailable values.');
            } else {
                check($time !== null && $time->getAttribute('datetime') === gmdate('c', $case[3]['modified']),
                    'Modification time must include an unambiguous timezone.');
            }
        }

        // An existing zero-byte log is readable and displays empty content.
        file_put_contents($originalPaths['omekaLogFile'], '');
        touch($originalPaths['omekaLogFile'], 0);
        $controller = securityController('GET', []);
        $controller->getRequest()->setParam('log', 'readableLog');
        $controller->viewAction();
        check($controller->view->logs === ['readableLog' => ''], 'Empty files must remain valid logs.');
        check($controller->view->logMetadata['readableLog'] === [
            'size' => 0, 'modified' => 0, 'status' => 'Readable', 'loaded' => true,
        ], 'Zero-byte files and epoch timestamps must not be treated as unavailable.');
        $viewer = formsIn($controller->view->render('index/view.php'));
        check($viewer->query('//span[normalize-space(.)="0.000 KB"]')->length === 1
            && $viewer->query('//time[@datetime="1970-01-01T00:00:00+00:00"]')->length === 1,
            'The viewer must display real zero-valued metadata.');
    } finally {
        chmod($originalPaths['apacheErrorLogFile'], 0600);
        $testPaths = $originalPaths;
    }
} finally {
    ini_set('error_log', $oldErrorLog);
    foreach ($testPaths as $path) {
        unlink($path);
    }
}

echo "Passed $checks security checks on Omeka " . OMEKA_VERSION . ".\n";
