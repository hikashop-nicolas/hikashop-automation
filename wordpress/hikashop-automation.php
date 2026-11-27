<?php
/**
 * Plugin Name:       HikaShop Automation
 * Plugin URI:        https://www.hikashop.com
 * Description:       Connects HikaShop to {__PLATFORM__}: instant triggers for orders, customers, products, low stock and coupons, and actions to create products, update stock and prices, change order statuses, create customers and coupons.
 * Version:           {__VERSION__}
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Hikari Software
 * Author URI:        https://www.hikashop.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       hikashop-automation
 *
 * @package HikashopAutomation
 */

define( 'HIKASHOP_AUTOMATION_VERSION', '{__VERSION__}' );
define( 'HIKASHOP_AUTOMATION_FILE', __FILE__ );

require_once __DIR__ . '/core/autoload.php';
require_once __DIR__ . '/includes/class-wordpress-platform.php';
require_once __DIR__ . '/includes/class-plugin.php';
require_once __DIR__ . '/includes/class-settings-page.php';

HikashopAutomation\WordPress\Plugin::boot();
HikashopAutomation\WordPress\Settings_Page::boot();

register_activation_hook( __FILE__, array( 'HikashopAutomation\WordPress\Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'HikashopAutomation\WordPress\Plugin', 'deactivate' ) );
