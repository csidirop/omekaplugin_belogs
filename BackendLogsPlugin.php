<?php
/**
 * @package BackendLogs
 * @copyright Copyright 2024, Christos Sidiropoulos
 * @license http://www.gnu.org/licenses/gpl-3.0.txt GPLv3 or any later version
 */
class BackendLogsPlugin extends Omeka_Plugin_AbstractPlugin
{
    protected $_hooks = [
        'install',
        'uninstall',
        'config',
        'config_form',
        'define_acl',
        'upgrade'
    ];

    protected $_filters = [
        'admin_navigation_main',
    ];

    protected $_options = [
        'belogs_logPaths' => [
            'omekaLogFile' => '/app/application/logs/errors.log',
            'apacheErrorLogFile' => '/var/log/apache2/error.log',
            'apacheAccessLogFile' => '/var/log/apache2/access.log',
            'apacheOtherVHALogFile' => '/var/log/apache2/other_vhosts_access.log',
        ]
    ];

    /**
     *  Hooks in the proccess of installing the plugin.
     */
    public function hookInstall(): void
    {
        // Add default values to plugin options as 'belogs_logPaths' array:
        set_option('belogs_logPaths', json_encode($this->_options['belogs_logPaths']));
        set_option('belogs_rolesACL', json_encode($this->generateRolesArray()));
    }

    /**
     *  Hooks in the proccess of uninstalling the plugin.
     */
    public function hookUninstall(): void
    {
        // Remove default plugin options:
        delete_option('belogs_logPaths');
        delete_option('belogs_rolesACL');
        delete_option('belogs_settingCheck');
    }

    /**
     * Upgrade routine
     * 
     * @param array $args
     */
    public function hookUpgrade($args): void {
        $oldVersion = $args['old_version'];
        $newVersion = $args['new_version'];
        
        set_option('belogs_rolesACL', json_encode($this->generateRolesArray()));
    }

    /**
     * Display the configuration form.
     */
    public function hookConfigForm(): void
    {
        $this->checkLogSettings();
        include 'views/admin/config-form.php';
    }

    /**
     * Process the configuration form submission.
     *
     * @throws Omeka_Validate_Exception When a submitted path cannot be saved safely.
     */
    public function hookConfig($args): void
    {
        // Validate every supplied path before saving. Omitted fields keep their saved values.
        $logPaths = json_decode(get_option('belogs_logPaths'), true);
        foreach ($logPaths as $option => $path) {
            if (!array_key_exists($option, $args['post'])) {
                continue;
            }
            if (!is_string($args['post'][$option]) || strpos($args['post'][$option], "\0") !== false) {
                throw new Omeka_Validate_Exception(__('Enter a valid file path for "%s".', $option));
            }
            $logPaths[$option] = trim($args['post'][$option]);
        }

        // Invalid text must not replace the saved configuration with failed JSON output.
        $encodedPaths = json_encode($logPaths);
        if ($encodedPaths === false) {
            throw new Omeka_Validate_Exception(__('Log paths must contain valid UTF-8 text.'));
        }
        set_option('belogs_logPaths', $encodedPaths);

        // Set ACL:
        $rolesArr = $this->generateRolesArray();
        foreach ($args['post']['belogs-rolesACL'] as $option) {
            $rolesArr[$option] = true;
        }
        set_option("belogs_rolesACL", json_encode($rolesArr));
    }

    /**
     * Define the plugin's Access Control List.
     * 
     * @param array $args
     */
    public function hookDefineAcl($args): void
    {
        $acl = $args['acl']; // get the Zend_Acl
        $acl->addResource('BackendLogs_Index');

        // Allow only specific users the view to the logs:
        $trueKeys = array_keys(array_filter(json_decode(get_option("belogs_rolesACL"),true )));

        $acl->allow($trueKeys, array('BackendLogs_Index'));
        $acl->deny(null, array('BackendLogs_Index'));
    }

    /**
     * Add the BackendLogs link to the admin main navigation.
     * 
     * @param array Navigation array.
     * @return array Filtered navigation array.
     */
    public function filterAdminNavigationMain($nav): array
    {
        $nav[] = array(
            'label' => __('Backend Logs'),
            'uri' => url('backend-logs'),
            'resource' => 'BackendLogs_Index',
            'privilege' => 'index'
        );
        return $nav;
    }

    /**
     * Generates an array of roles for the plugin's Access Control List.
     *
     * @return array
     */
    private function generateRolesArray(): array
    {
        // Create an array with the role names as keys and a value indicating whether they are enabled or not. (default = false)
        $rolesArr = array_fill_keys(array_keys(get_user_roles()), false);
        $rolesArr['super'] = true; // super user is
        return $rolesArr;
    }

    /**
     * Runs `checkLogSetting()` for every given setting that need to be checked and saves it as option.
     * 
     * @return void
     */
    private function checkLogSettings(): void {
        $belog_settingCheck = [
            'belogs_setting1' => $this->checkLogSetting('/app/.htaccess', 'SetEnv APPLICATION_ENV development', '#SetEnv APPLICATION_ENV development'),
            'belogs_setting2'=> $this->checkLogSetting('/app/application/config/config.ini', 'debug.exceptions = true', ';debug.exceptions = true'),
            'belogs_setting3'=> $this->checkLogSetting('/app/application/config/config.ini', 'log.priority = Zend_Log::DEBUG')
        ];
        set_option('belogs_settingCheck', json_encode($belog_settingCheck));
    }

    /**
     * Reads and checks the given configs for given settings and returns true if they are set or false otherwise.
     * 
     * @param mixed $filePath
     * @param mixed $needle
     * @param mixed $antiNeedle
     * @return bool
     */
    private function checkLogSetting($filePath, $needle, $antiNeedle = ''): bool {
        // Return false if the file does not exist or cannot be read
        if (!is_file($filePath) || !is_readable($filePath)) {
            return false;
        }

        // A file can become unavailable after the checks above; report a failed check.
        $fileContents = @file_get_contents($filePath);
        if ($fileContents === false) {
            return false;
        }
        if (!empty($antiNeedle) && (strpos($fileContents, $antiNeedle) !== false)) {
            return false;
        }

        return strpos($fileContents, $needle) !== false;
    }
}
