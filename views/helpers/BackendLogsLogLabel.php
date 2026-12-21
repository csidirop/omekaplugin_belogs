<?php
/**
 * Shared display labels keep configured keys stable in links and form submissions.
 */
class BackendLogs_View_Helper_BackendLogsLogLabel extends Zend_View_Helper_Abstract
{
    /**
     * Return plain text; templates must escape custom names when rendering HTML.
     */
    public function backendLogsLogLabel($logName): string
    {
        $labels = [
            'omekaLogFile' => __('Omeka application log'),
            'apacheErrorLogFile' => __('Apache error log'),
            'apacheAccessLogFile' => __('Apache access log'),
            'apacheOtherVHALogFile' => __('Apache virtual host access log'),
        ];

        return $labels[$logName] ?? (string)$logName;
    }
}
