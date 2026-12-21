<?php
    queue_css_file('belogs');
    queue_js_file('belogs');

    $head = array('bodyclass' => 'BackendLogs index','title' => html_escape(__('Backend Logs')));
    echo head($head);
    echo flash();
?>

<?php echo $this->partial('common/nav.php');?>

<h2><?php echo __('Overview'); ?></h2>
<p><?php echo __('View the configured Omeka and server logs.'); ?></p>

<div class="belogs-actions">
    <form method="post" action="<?php echo html_escape(url('backend-logs/index/clear-logs')); ?>">
        <?php echo $this->csrf; ?>
        <button type="submit" class="red"><?php echo __('Clear All Logs'); ?></button>
    </form>
    <form method="post" action="<?php echo html_escape(url('backend-logs/index/trim-logs')); ?>">
        <?php echo $this->csrf; ?>
        <button type="submit" class="red"><?php echo __('Trim Logs (to 25)'); ?></button>
    </form>
</div>

<div>
    <?php foreach ($this->logs as $logName => $log) : ?>
        <div class=set>
            <div class="title"><h3><?php echo html_escape($this->backendLogsLogLabel($logName)); ?></h3></div>
            <?php echo $this->partial('common/log-metadata.php', ['metadata' => $this->logMetadata[$logName]]); ?>
            <pre class='short'<?php if ($this->logMetadata[$logName]['loaded']): ?> data-belogs-scroll="newest"<?php endif; ?>> <?php echo $log ?></pre><br>
        </div>
    <?php endforeach; ?>
</div>

<?php
    echo foot();
?>
