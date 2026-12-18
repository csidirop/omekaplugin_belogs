<?php
    queue_css_file('belogs');

    $head = array('bodyclass' => 'BackendLogs index','title' => html_escape(__('Backend Logs')));
    echo head($head);
    echo flash();
?>

<div class="pagination"><?php echo pagination_links(); ?></div>
<?php echo $this->partial('common/nav.php');?>

<h2>Overview</h2>
<p>Here you can view various omeka related logs.</p>

<p><?php echo __('Apache logs are managed by server log rotation. Pause all application log writers before clearing or trimming the Omeka log.'); ?></p>

<?php if ($this->maintenanceLogs): ?>
<div class="belogs-actions">
    <form method="post" action="<?php echo html_escape(url('backend-logs/index/clear-logs')); ?>">
        <?php echo $this->csrf; ?>
        <button type="submit" class="red"><?php echo __('Clear Application Log'); ?></button>
    </form>
    <form method="post" action="<?php echo html_escape(url('backend-logs/index/trim-logs')); ?>">
        <?php echo $this->csrf; ?>
        <label><input type="checkbox" name="writers_paused" value="1" required> <?php echo __('I have paused all application log writers.'); ?></label>
        <button type="submit" class="red"><?php echo __('Trim Application Log (to 25 lines)'); ?></button>
    </form>
</div>
<?php endif; ?>

<div>
    <?php foreach ($this->logs as $logName => $log) : ?>
        <div class=set>
            <div class="title"><h3>Logtype: <?php echo $logName ?> : </h3></div>
            <pre class='short'> <?php echo $log ?></pre><br>
        </div>
    <?php endforeach; ?>
</div>

<div class="search-filters"><?php echo item_search_filters();?></div>

<div class="pagination"><?php echo pagination_links(); ?></div>

<?php
    echo foot();
?>
