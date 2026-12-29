<?php
if (!defined('WP_UNINSTALL_PLUGIN')) { exit; }
// Preserve articles and their source attribution. Remove plugin configuration and queue.
wp_clear_scheduled_hook('opennewsroom_scan_hourly');
foreach (['opennewsroom_settings','opennewsroom_queue','opennewsroom_status','opennewsroom_lock','opennewsroom_ai_daily','opennewsroom_source_health','opennewsroom_scan_history','opennewsroom_scan_cursor'] as $option) { delete_option($option); }
