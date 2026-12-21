<?php
    $view = get_view();
    // Text labels describe the same checks as the colors, including in screen readers.
    $diagnostics = (array)json_decode(get_option('belogs_settingCheck'), true);
?>

<h2><?= __('Logging and Error Display') ?></h2>
<p><?php echo __('Browser error display and file logging are configured separately. See the'); ?> <a href="https://omeka.org/classic/docs/Troubleshooting/Retrieving_Error_Messages/" target="_blank"><?php echo __('Omeka Classic Troubleshooting Guide'); ?></a>.</p>
<div class="field">
    <table id="table">
        <tbody>
            <tr>
                <td>
                    <div style="display: flex; align-items: center;"><label><?php echo __('Development error display: '); ?></label><span aria-hidden="true" class="indicator <?php echo !empty($diagnostics['belogs_setting1']) ? 'green' : 'red'; ?>"></span><span><?php echo !empty($diagnostics['belogs_setting1']) ? __('Detected') : __('Not detected'); ?></span></div>
                    <code>SetEnv APPLICATION_ENV development</code>
                </td>
                <td>
                    <div style="display: flex; align-items: center;"><label><?php echo __('403/404 exception details: '); ?></label><span aria-hidden="true" class="indicator <?php echo !empty($diagnostics['belogs_setting2']) ? 'green' : 'red'; ?>"></span><span><?php echo !empty($diagnostics['belogs_setting2']) ? __('Detected') : __('Not detected'); ?></span></div>
                    <code>debug.exceptions = true</code>
                </td>
                <td>
                    <div style="display: flex; align-items: center;"><label><?php echo __('DEBUG log verbosity: '); ?></label><span aria-hidden="true" class="indicator <?php echo !empty($diagnostics['belogs_setting3']) ? 'green' : 'red'; ?>"></span><span><?php echo !empty($diagnostics['belogs_setting3']) ? __('Detected') : __('Not detected'); ?></span></div>
                    <code>log.priority = Zend_Log::DEBUG</code>
                </td>
            </tr>
            <tr>
                <td>
                    <p class="explanation">
                        <?php echo __('Uncomment <code>#SetEnv APPLICATION_ENV development</code> in the root <code>.htaccess</code> file to display detailed errors in the browser during troubleshooting.'); ?>
                    </p>
                </td>
                <td>
                    <p class="explanation">
                        <?php echo __('Set <code>debug.exceptions = true</code> in <code>application/config/config.ini</code> to show exception details for 403 and 404 errors during troubleshooting.'); ?>
                    </p>
                </td>
                <td>
                    <p class="explanation">
                        <?php echo __('Controls which message severities are recorded when logging is enabled. DEBUG includes debug messages and higher-severity messages. Other priority levels can also produce logs.'); ?>
                    </p>
                </td>
            </tr>
        </tbody>
    </table>
</div>

<p class="explanation"><?php echo __('Omeka file logging is enabled separately with <code>log.errors = true</code> in <code>application/config/config.ini</code> and requires a log file writable by the web server. Development error display is not required for logging. The indicators above check the listed configuration text; they do not verify that logging is enabled or that messages are being written.'); ?></p>

<h2><?= __('Configure Log Paths') ?></h2>

<?php foreach ((array)json_decode(get_option('belogs_logPaths')) as $option => $path):
    $readable = false;
    $validPath = is_string($path) && strpos($path, "\0") === false;
    if (!$validPath || $path === '') {
        $status = __('Invalid file path');
    } elseif (!file_exists($path)) {
        $status = __('File not found');
    } elseif (!is_file($path)) {
        $status = __('Path is not a regular file');
    } elseif (!is_readable($path)) {
        $status = __('File is not readable');
    } else {
        $readable = true;
        $status = __('File is readable');
    }
?>
    <div class="field">
        <div class="two columns alpha">
            <?php echo $view->formLabel($option, $view->backendLogsLogLabel($option)); ?>
            <div><p class="explanation" style="<?php echo $readable ? '' : 'color: darkred;'; ?>"><?php echo html_escape($status); ?></p></div>
        </div>
        <div class="inputs five columns omega">
            <p class="explanation">
                <?php echo __('Path to the file:'); ?>
            </p>
            <?php echo $view->formText($option, $validPath ? $path : ''); ?>
        </div>
    </div>
<?php endforeach; ?>

<h2><?= __('Configure Access Rights') ?></h2>
<div class="field">
    <div class="two columns alpha">
        <?php echo $view->formLabel('belogs-rolesACL', "Backend Logs Access"); ?>
    </div>
    <div class="inputs five columns omega">
        <p class="explanation"><?php echo __('Select userroles allowed to see the Logs'); ?></p>

        <table id="table">
            <thead>
                <tr>
                    <th class="boxes"><?php echo __('Role'); ?></th>
                    <th class="boxes"><?php echo __('Show Logs'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php
                    $userRoles = json_decode(get_option("belogs_rolesACL"));
                    
                    // display table content
                    foreach ($userRoles as $role=>$option) {
                        echo '<tr>';
                        echo '<td class="column-user">' . __($role) . '</td>';
                        if ($role != "super") {
                            echo '<td class="boxes">' . $view->formCheckbox('belogs-rolesACL[]', $role, ['id' => 'belogs-rolesACL-'.$role.'-id'],  $option ? [$role] : []) . '</td>';
                        } else { //disable the checkbox for the super user
                            echo '<td class="boxes">' . $view->formCheckbox('belogs-rolesACL[]', $role, ['id' => 'belogs-rolesACL-'.$role.'-id', 'disabled' => 'disabled'],  $option ? [$role] : []) . '</td>';
                        }
                        echo '</tr>';
                    }
                ?>
            </tbody>
        </table>
    </div>
</div>

<style>
    table .indicator {
        display: inline-block;
        width: 10px;
        height: 10px;
        border-radius: 50%;
        margin-right: 5px;
    }
    table .indicator.green {
        background-color: green;
    }
    table .indicator.orange {
        background-color: orange;
    }
    table .indicator.red {
        background-color: red;
    }
</style>
