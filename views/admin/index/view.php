<?php
    queue_css_file('belogs');

    $head = array('bodyclass' => 'BackendLogs index','title' => html_escape(__('Backend Logs')));
    echo head($head);
    echo flash();
?>

<?php echo $this->partial('common/nav.php');?>

<h2>Logview</h2>

<div>
    <!-- <?php // if (!isset($this->logs)) {  $this->_helper->redirector('index', 'index'); }; ?> -->
    <?php foreach ($this->logs as $logName => $log) : ?> <!-- There should be only on element in the array -->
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
            <div class="title"><h3>Logtype: <?php echo $logName ?> : </h3></div>
            <pre class='full'> <?php echo $log ?></pre><br>
        </div>
    <?php endforeach; ?>
</div>
