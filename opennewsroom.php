<?php
/**
 * Plugin Name: OpenNewsroom
 * Description: Source monitoring and evidence-first editorial drafts for independent WordPress newsrooms.
 * Plugin URI: https://github.com/Sanderschxs/OpenNewsroom
 * Version: 0.3.0
 * License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: OpenNewsroom contributors
 * License: GPL-2.0-or-later
 * Text Domain: opennewsroom
 */
if (!defined('ABSPATH')) { exit; }

require_once __DIR__ . '/includes/class-core.php';
require_once __DIR__ . '/includes/class-providers.php';
require_once __DIR__ . '/includes/class-editorial.php';
require_once __DIR__ . '/includes/class-admin.php';
require_once __DIR__ . '/includes/class-plugin.php';

register_activation_hook(__FILE__, ['OpenNewsroom\\Plugin', 'activate']);
register_deactivation_hook(__FILE__, ['OpenNewsroom\\Plugin', 'deactivate']);
OpenNewsroom\Plugin::boot();
