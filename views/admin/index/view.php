<?php
    queue_css_file('belogs');
    queue_js_file('belogs');

    $head = array('bodyclass' => 'BackendLogs index','title' => html_escape(__('Backend Logs')));
    echo head($head);
    echo flash();
?>

<?php echo $this->partial('common/nav.php');?>

<h2><?php echo __('Log viewer'); ?></h2>

<div>
    <?php foreach ($this->logs as $logName => $log) : ?>
        <div class="belogs-actions">
            <form method="post" action="<?php echo html_escape(url('backend-logs/index/clear-log')); ?>">
                <?php echo $this->csrf; ?>
                <input type="hidden" name="log" value="<?php echo html_escape($logName); ?>">
                <button type="submit" class="red"><?php echo __('Clear Log'); ?></button>
            </form>
            <form method="post" action="<?php echo html_escape(url('backend-logs/index/trim-log')); ?>">
                <?php echo $this->csrf; ?>
                <input type="hidden" name="log" value="<?php echo html_escape($logName); ?>">
                <button type="submit" class="red"><?php echo __('Trim Log (to 25)'); ?></button>
            </form>
            <?php if ($logName === "omekaLogFile" || $logName === "apacheErrorLogFile") : ?>
                <form method="post" action="<?php echo html_escape(url('backend-logs/index/test-log')); ?>">
                    <?php echo $this->csrf; ?>
                    <input type="hidden" name="log" value="<?php echo html_escape($logName); ?>">
                    <button type="submit" class="blue"><?php echo __('Test logging'); ?></button>
                </form>
            <?php endif ?>
        </div>

        <div>
            <div class="title"><h3><?php echo html_escape($this->backendLogsLogLabel($logName)); ?></h3></div>
            <?php echo $this->partial('common/log-metadata.php', ['metadata' => $this->logMetadata[$logName]]); ?>
            <pre class='full'<?php if ($this->logMetadata[$logName]['loaded']): ?> data-belogs-scroll="newest"<?php endif; ?>> <?php echo $log ?></pre><br>
        </div>
    <?php endforeach; ?>
</div>

<?php echo foot(); ?>
