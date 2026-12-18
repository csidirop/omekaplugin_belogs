<?php
    queue_css_file('belogs');
    $title = $this->clearAll ? __('Clear Application Log?') : __('Clear Log?');
    echo head(['bodyclass' => 'BackendLogs clear-confirm', 'title' => html_escape($title)]);
    echo flash();
    $action = $this->clearAll ? 'clear-logs' : 'clear-log';
    $cancelUrl = $this->clearAll
        ? url('backend-logs')
        : url('backend-logs/index/view?log=' . rawurlencode($this->logName));
?>

<?php if ($this->clearAll): ?>
    <p><?php echo __('This will permanently clear the configured Omeka application log. Apache logs are excluded. This cannot be undone.'); ?></p>
<?php else: ?>
    <p><?php echo html_escape(__('This will permanently clear the log "%s". This cannot be undone.', $this->logName)); ?></p>
<?php endif; ?>

<p><?php echo __('Pause all application log writers before continuing. Active writers can lose messages during maintenance.'); ?></p>

<form method="post" action="<?php echo html_escape(url('backend-logs/index/' . $action)); ?>">
    <?php echo $this->csrf; ?>
    <input type="hidden" name="confirm" value="1">
    <?php if (!$this->clearAll): ?>
        <input type="hidden" name="log" value="<?php echo html_escape($this->logName); ?>">
    <?php endif; ?>
    <label><input type="checkbox" name="writers_paused" value="1" required> <?php echo __('I have paused all application log writers.'); ?></label>
    <button type="submit" class="red"><?php echo __('Yes, clear this log'); ?></button>
    <a class="button" href="<?php echo html_escape($cancelUrl); ?>"><?php echo __('Cancel'); ?></a>
</form>

<?php echo foot(); ?>
