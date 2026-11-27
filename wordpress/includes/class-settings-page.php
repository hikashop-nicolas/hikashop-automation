<?php
/**
 * Settings > HikaShop Automation.
 *
 * @package HikashopAutomation
 */

namespace HikashopAutomation\WordPress;

use HikashopAutomation\Auth;
use HikashopAutomation\Serializer;
use HikashopAutomation\Webhooks;

/** The API URL and key to copy, the plugin's settings, and the active triggers. */
class Settings_Page {

	const PAGE = 'hikashop-automation';

	/** Hook the page into the admin. */
	public static function boot() {
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice_without_hikashop' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( HIKASHOP_AUTOMATION_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/** Under Settings. */
	public static function add_page() {
		add_options_page(
			__( 'HikaShop Automation', 'hikashop-automation' ),
			__( 'HikaShop Automation', 'hikashop-automation' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * A Settings link on the Plugins page.
	 *
	 * @param array $links The plugin's links.
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Settings', 'hikashop-automation' ) . '</a>' );
		return $links;
	}

	/** The option and its sanitizer. */
	public static function register() {
		register_setting(
			self::PAGE,
			Plugin::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => array(),
			)
		);
	}

	/**
	 * Keep the key unless a new one was asked for.
	 *
	 * @param mixed $input What the form sent.
	 */
	public static function sanitize( $input ) {
		$old = get_option( Plugin::OPTION, array() );
		$key = isset( $old['api_key'] ) ? (string) $old['api_key'] : '';
		if ( ! empty( $input['regenerate'] ) || strlen( $key ) < 20 ) {
			$key = Auth::newKey();
		}
		return array(
			'api_key'             => $key,
			'low_stock_threshold' => isset( $input['low_stock_threshold'] ) ? max( 0, absint( $input['low_stock_threshold'] ) ) : 5,
			'allow_local_urls'    => empty( $input['allow_local_urls'] ) ? '0' : '1',
		);
	}

	/** HikaShop must be active. */
	public static function notice_without_hikashop() {
		if ( function_exists( 'hikashop_get' ) || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p>' . esc_html__( 'HikaShop Automation needs HikaShop: install and activate HikaShop first.', 'hikashop-automation' ) . '</p></div>';
	}

	/** The page. */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings = get_option( Plugin::OPTION, array() );
		$key      = isset( $settings['api_key'] ) ? (string) $settings['api_key'] : '';
		$name     = Plugin::OPTION;
		$rows     = array();
		if ( function_exists( 'hikashop_get' ) ) {
			try {
				$rows = Webhooks::instance( new WordPress_Platform() )->all();
			} catch ( \Throwable $e ) {
				$rows = array();
			}
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'HikaShop Automation', 'hikashop-automation' ); ?></h1>
			<h2><?php esc_html_e( 'Connection', 'hikashop-automation' ); ?></h2>
			<p><?php esc_html_e( 'When {__PLATFORM__} asks for the API URL and the API key of your shop, copy these two values.', 'hikashop-automation' ); ?></p>
			<form method="post" action="options.php">
				<?php settings_fields( self::PAGE ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'API URL', 'hikashop-automation' ); ?></th>
						<td><input type="text" class="large-text code" readonly value="<?php echo esc_attr( WordPress_Platform::endpoint() ); ?>" onclick="this.select()"></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'API key', 'hikashop-automation' ); ?></th>
						<td>
							<input type="text" class="large-text code" readonly value="<?php echo esc_attr( $key ); ?>" onclick="this.select()">
							<p><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[regenerate]" value="1"> <?php esc_html_e( 'Make a new key on save (the current one stops working at once)', 'hikashop-automation' ); ?></label></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="hka-threshold"><?php esc_html_e( 'Low-stock threshold', 'hikashop-automation' ); ?></label></th>
						<td>
							<input type="number" min="0" id="hka-threshold" name="<?php echo esc_attr( $name ); ?>[low_stock_threshold]" value="<?php echo esc_attr( isset( $settings['low_stock_threshold'] ) ? (int) $settings['low_stock_threshold'] : 5 ); ?>">
							<p class="description"><?php esc_html_e( 'The Product low stock trigger fires when the stock of a product falls to this number or below.', 'hikashop-automation' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Allow local webhook URLs', 'hikashop-automation' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[allow_local_urls]" value="1" <?php checked( ! empty( $settings['allow_local_urls'] ) ); ?>> <?php esc_html_e( 'Only for a {__PLATFORM__} server on your own network (a private or local address).', 'hikashop-automation' ); ?></label>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
			<h2><?php esc_html_e( 'Active triggers', 'hikashop-automation' ); ?></h2>
			<?php if ( empty( $rows ) ) : ?>
				<p><?php esc_html_e( 'None yet. {__PLATFORM__} adds one here when you turn on an automation that starts from a HikaShop trigger.', 'hikashop-automation' ); ?></p>
			<?php else : ?>
				<table class="widefat striped">
					<thead><tr><th><?php esc_html_e( 'Event', 'hikashop-automation' ); ?></th><th>URL</th><th><?php esc_html_e( 'Last call', 'hikashop-automation' ); ?></th><th><?php esc_html_e( 'State', 'hikashop-automation' ); ?></th></tr></thead>
					<tbody>
					<?php foreach ( $rows as $r ) : ?>
						<tr>
							<td><?php echo esc_html( $r->webhook_event ); ?></td>
							<td><code><?php echo esc_html( strlen( $r->webhook_url ) > 60 ? substr( $r->webhook_url, 0, 57 ) . '...' : $r->webhook_url ); ?></code></td>
							<td><?php echo esc_html( (string) Serializer::date( $r->webhook_last_call ) . ( $r->webhook_last_status ? ' (HTTP ' . (int) $r->webhook_last_status . ')' : '' ) ); ?></td>
							<td><?php echo esc_html( ( 1 === (int) $r->webhook_published ? __( 'Enabled', 'hikashop-automation' ) : __( 'Disabled', 'hikashop-automation' ) ) . ( (int) $r->webhook_failures > 0 ? ' (' . (int) $r->webhook_failures . ' ' . __( 'failures', 'hikashop-automation' ) . ')' : '' ) ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}
}
