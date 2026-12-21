<?php
    queue_css_file('belogs');
    $title = $this->clearAll ? __('Clear All Logs?') : __('Clear Log?');
    echo head(['bodyclass' => 'BackendLogs clear-confirm', 'title' => html_escape($title)]);
    echo flash();
    $action = $this->clearAll ? 'clear-logs' : 'clear-log';
    $cancelUrl = $this->clearAll
        ? url('backend-logs')
        : url('backend-logs/index/view?log=' . rawurlencode($this->logName));
?>

<?php if ($this->clearAll): ?>
    <p><?php echo __('This will permanently clear all configured logs. This cannot be undone.'); ?></p>
<?php else: ?>
    <p><?php echo html_escape(__('This will permanently clear the log "%s". This cannot be undone.', $this->backendLogsLogLabel($this->logName))); ?></p>
<?php endif; ?>

<form method="post" action="<?php echo html_escape(url('backend-logs/index/' . $action)); ?>">
    <?php echo $this->csrf; ?>
    <input type="hidden" name="confirm" value="1">
    <?php if (!$this->clearAll): ?>
        <input type="hidden" name="log" value="<?php echo html_escape($this->logName); ?>">
    <?php endif; ?>
    <button type="submit" class="red"><?php echo $this->clearAll ? __('Yes, clear all logs') : __('Yes, clear this log'); ?></button>
    <a class="button" href="<?php echo html_escape($cancelUrl); ?>"><?php echo __('Cancel'); ?></a>
</form>

<?php echo foot(); ?>
