<?php
    // Both viewers use the same metadata display; timestamps include an explicit timezone.
    $metadata = $this->metadata;
    $size = __('Unavailable');
    if ($metadata['size'] !== null) {
        // Decimal KB/MB keep sizes compact; three KB decimals distinguish even a one-byte file.
        $size = $metadata['size'] >= 1000000
            ? __('%s MB', number_format($metadata['size'] / 1000000, 2))
            : __('%s KB', number_format($metadata['size'] / 1000, 3));
    }
?>
<p class="belogs-file-metadata">
    <span>
        <strong><?php echo __('Readability:'); ?></strong>
        <span><?php echo html_escape($metadata['status']); ?></span>
    </span>
    <span>
        <strong><?php echo __('File size:'); ?></strong>
        <span><?php echo html_escape($size); ?></span>
    </span>
    <span>
        <strong><?php echo __('Last modified:'); ?></strong>
        <span>
            <?php if ($metadata['modified'] === null): ?>
                <?php echo __('Unavailable'); ?>
            <?php else: ?>
                <time datetime="<?php echo html_escape(gmdate('c', $metadata['modified'])); ?>"><?php echo html_escape(gmdate('Y-m-d H:i:s', $metadata['modified']) . ' UTC'); ?></time>
            <?php endif; ?>
        </span>
    </span>
</p>
