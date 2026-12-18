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
function get_option($name) { return json_encode($GLOBALS['testPaths']); }
function _log($message, $priority) {
    file_put_contents($GLOBALS['testPaths']['omekaLogFile'], $message . "\n", FILE_APPEND);
}
function debug($message) { throw new RuntimeException($message); }
function html_escape($value) { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
function url($path) { return '/admin/' . $path; }
function queue_css_file($name) {}
function head($options) { return '<h1>' . $options['title'] . '</h1>'; }
function foot() { return '<footer></footer>'; }
function flash() { return ''; }
function pagination_links() { return ''; }
function item_search_filters() { return ''; }
function nav($items, $name) { return ''; }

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
    public $messages = [];
    public function redirector(...$args) { $this->redirects[] = $args; }
    public function flashMessenger(...$args) { $this->messages[] = $args; }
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
                'csrf_token' => $token, 'log' => 'omekaLogFile', 'confirm' => '1', 'writers_paused' => '1',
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
            $post = ['log' => 'omekaLogFile', 'confirm' => '1', 'writers_paused' => '1'];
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
            'csrf_token' => $token, 'log' => 'omekaLogFile', 'confirm' => '1', 'writers_paused' => '1',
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
        check($xpath->query('//input[@name="writers_paused" and @value="1" and @required]')->length === 1,
            'Confirmation must require acknowledgment that writers are paused.');
        check($xpath->query('//a[text()="Cancel"]')->length === 1, 'Confirmation page missing Cancel.');
        if ($action === 'clearLog') {
            check($xpath->query('//input[@name="log" and @value="omekaLogFile"]')->length === 1, 'Confirmation lost its target.');
        }
        $controller = securityController('POST', $post + ['confirm' => '1', 'writers_paused' => '1']);
        $controller->{$action . 'Action'}();
        $after = snapshot();
        check($after['omekaLogFile'] === '', 'Confirmed clear did not clear the selected log to zero bytes.');
        check($after['apacheErrorLogFile'] === $before['apacheErrorLogFile'], 'Confirmed clear modified a server log.');
        check($controller->helpers->messages[0][1] === 'success', 'Confirmed clear did not report success.');
        check(count($controller->helpers->redirects) === 1, 'Confirmed clear did not redirect.');
    }

    foreach (['trimLog', 'trimLogs'] as $action) {
        resetLogs();
        $before = snapshot();
        $controller = securityController('POST', ['csrf_token' => $token, 'log' => 'omekaLogFile', 'writers_paused' => '1']);
        // A conflicting query/route target must not override the POST target.
        $controller->getRequest()->setParam('log', 'apacheErrorLogFile');
        $controller->{$action . 'Action'}();
        $after = snapshot();
        check(substr_count($after['omekaLogFile'], "\n") === 25 && strpos($after['omekaLogFile'], 'line 6') !== false,
            'Valid trim did not retain the last 25 lines.');
        check($after['apacheErrorLogFile'] === $before['apacheErrorLogFile'], 'Trim modified a server log.');
        check($controller->helpers->messages[0][1] === 'success', 'Valid trim did not report success.');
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
            $controller = securityController('POST', ['csrf_token' => $token, 'log' => $logName, 'confirm' => '1', 'writers_paused' => '1']);
            try {
                $controller->{$action . 'Action'}();
                throw new RuntimeException('Invalid log target accepted.');
            } catch (Omeka_Controller_Exception_404 $e) {
                check(snapshot() === $before, 'Invalid target changed a log.');
            }
        }
    }

    // A valid token is insufficient without the explicit paused-writer acknowledgment.
    foreach (['clearLog', 'clearLogs', 'trimLog', 'trimLogs'] as $action) {
        foreach ([null, '0', ['1']] as $paused) {
            resetLogs();
            $before = snapshot();
            $controller = securityController('POST', [
                'csrf_token' => $token, 'log' => 'omekaLogFile', 'confirm' => '1', 'writers_paused' => $paused,
            ]);
            try {
                $controller->{$action . 'Action'}();
                throw new RuntimeException('Maintenance accepted missing or malformed writer acknowledgment.');
            } catch (Omeka_Controller_Exception_403 $e) {
                check(snapshot() === $before && !$controller->helpers->messages, 'Unacknowledged maintenance changed a log or reported success.');
            }
        }
    }

    foreach (['clearLog', 'trimLog'] as $action) {
        resetLogs();
        $before = snapshot();
        $controller = securityController('POST', [
            'csrf_token' => $token, 'log' => 'apacheErrorLogFile', 'confirm' => '1', 'writers_paused' => '1',
        ]);
        try {
            $controller->{$action . 'Action'}();
            throw new RuntimeException('Server log maintenance was allowed.');
        } catch (Omeka_Controller_Exception_403 $e) {
            check(snapshot() === $before, 'Rejected server log maintenance changed a log.');
        }
    }

    // Configuring the Omeka key to point at a server log cannot bypass the policy.
    $applicationPath = $testPaths['omekaLogFile'];
    $aliasPath = $applicationPath . '.alias';
    link($testPaths['apacheErrorLogFile'], $aliasPath);
    try {
        foreach ([$testPaths['apacheErrorLogFile'], $aliasPath] as $alias) {
            $testPaths['omekaLogFile'] = $alias;
            $before = snapshot();
            $controller = securityController('POST', ['csrf_token' => $token, 'confirm' => '1', 'writers_paused' => '1']);
            $controller->clearLogsAction();
            check(snapshot() === $before && $controller->helpers->messages[0][1] === 'error', 'Server log alias bypassed the policy.');
        }
    } finally {
        $testPaths['omekaLogFile'] = $applicationPath;
        unlink($aliasPath);
    }

    // Maintenance errors must not be reported as success or written into logs.
    foreach (['clearLog', 'clearLogs', 'trimLog', 'trimLogs'] as $action) {
        resetLogs();
        $before = snapshot();
        $locks = [];
        foreach ($testPaths as $path) {
            $lock = fopen($path, 'r+b');
            flock($lock, LOCK_EX);
            $locks[] = $lock;
        }
        try {
            $controller = securityController('POST', [
                'csrf_token' => $token, 'log' => 'omekaLogFile', 'confirm' => '1', 'writers_paused' => '1',
            ]);
            $controller->{$action . 'Action'}();
            check(snapshot() === $before, 'Failed maintenance changed a log.');
            $statuses = array_column($controller->helpers->messages, 1);
            check($statuses && array_unique($statuses) === ['error'], 'Failed maintenance reported success.');
        } finally {
            foreach ($locks as $lock) { fclose($lock); }
        }
    }

    $applicationPath = $testPaths['omekaLogFile'];
    $testPaths['omekaLogFile'] = $applicationPath . '.missing';
    try {
        $controller = securityController('POST', ['csrf_token' => $token, 'log' => 'omekaLogFile', 'writers_paused' => '1']);
        $controller->trimLogAction();
        check(!file_exists($testPaths['omekaLogFile']) && $controller->helpers->messages[0][1] === 'error',
            'Missing application log was created or reported as a successful trim.');
    } finally {
        $testPaths['omekaLogFile'] = $applicationPath;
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
    check(formsIn($html)->query('//form//input[@name="writers_paused" and @required]')->length === 1,
        'Trimming must require acknowledgment that writers are paused.');

    $controller = securityController('GET', []);
    $controller->getRequest()->setParam('log', 'apacheErrorLogFile');
    $controller->viewAction();
    checkForms($controller->view->render('index/view.php'), ['test-log'], $token);
} finally {
    ini_set('error_log', $oldErrorLog);
    foreach ($testPaths as $path) {
        unlink($path);
    }
}

echo "Passed $checks security checks on Omeka " . OMEKA_VERSION . ".\n";
