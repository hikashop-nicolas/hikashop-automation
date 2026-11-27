<?php
/**
 * The REST route, the HikaShop event listeners, the cron, and the plugin's lifecycle.
 *
 * @package HikashopAutomation
 */

namespace HikashopAutomation\WordPress;

use HikashopAutomation\ApiError;
use HikashopAutomation\Auth;
use HikashopAutomation\Listener;
use HikashopAutomation\Request;
use HikashopAutomation\Router;
use HikashopAutomation\Schema;

/**
 * The app calls https://<site>/wp-json/hikashop-automation/v1/...; /hikashop-automation/v1/...
 * reaches the same route through a rewrite rule, and ?rest_route= works without pretty permalinks.
 */
class Plugin {

	const OPTION         = 'hikashop_automation_settings';
	const REST_NAMESPACE = 'hikashop-automation/v1';
	const CRON           = 'hikashop_automation_cron';

	/** Hook the plugin into WordPress. */
	public static function boot() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_route' ) );
		add_action( 'init', array( __CLASS__, 'add_rewrite_rule' ) );
		add_filter( 'cron_schedules', array( __CLASS__, 'cron_schedules' ) );
		add_action( self::CRON, array( __CLASS__, 'cron' ) );

		// HikaShop for WordPress fires each of its events as a WordPress action of the same name.
		$events = array(
			'onAfterOrderCreate'    => 'orderCreated',
			'onAfterOrderUpdate'    => 'orderUpdated',
			'onAfterUserCreate'     => 'userCreated',
			'onAfterProductCreate'  => 'productCreated',
			'onAfterProductUpdate'  => 'productUpdated',
			'onAfterDiscountCreate' => 'discountCreated',
		);
		foreach ( $events as $event => $method ) {
			add_action(
				$event,
				function ( $element ) use ( $method ) {
					if ( function_exists( 'hikashop_get' ) ) {
						( new Listener( new WordPress_Platform() ) )->$method( $element );
					}
				},
				10,
				1
			);
		}
		add_action( 'onHikashopCronTrigger', array( __CLASS__, 'cron' ), 10, 0 );
	}

	/** The route under hikashop-automation/v1; the core sorts the paths out. */
	public static function register_route() {
		register_rest_route(
			self::REST_NAMESPACE,
			'/(?P<hka>.+)',
			array(
				'methods'             => array( 'GET', 'POST', 'PUT', 'PATCH', 'DELETE' ),
				'callback'            => array( __CLASS__, 'serve' ),
				'permission_callback' => array( __CLASS__, 'authorize' ),
			)
		);
	}

	/** /hikashop-automation/v1/... reaches the same route. */
	public static function add_rewrite_rule() {
		add_rewrite_rule( '^hikashop-automation/v1/(.+)$', 'index.php?rest_route=/' . self::REST_NAMESPACE . '/$matches[1]', 'top' );
	}

	/**
	 * Only callers with the API key of the settings.
	 *
	 * @param \WP_REST_Request $request The call.
	 * @return true|\WP_Error
	 */
	public static function authorize( $request ) {
		$call = new Request( $request->get_method(), '', $request->get_headers(), array() );
		try {
			Auth::authenticate( $call, new WordPress_Platform() );
			return true;
		} catch ( ApiError $e ) {
			return new \WP_Error( 'unauthorized', $e->getMessage(), array( 'status' => 401 ) );
		}
	}

	/**
	 * Hand the call to the core.
	 *
	 * @param \WP_REST_Request $request The call.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function serve( $request ) {
		if ( ! function_exists( 'hikashop_get' ) ) {
			return new \WP_Error( 'hikashop_missing', 'HikaShop is not active on this site.', array( 'status' => 503 ) );
		}
		$body   = $request->get_json_params();
		$params = array_merge( (array) $request->get_query_params(), is_array( $body ) ? $body : (array) $request->get_body_params() );
		$call   = new Request( $request->get_method(), (string) $request['hka'], $request->get_headers(), $params );

		// Whatever HikaShop prints before WordPress answers (a mail in debug mode) would break the JSON.
		$level = ob_get_level();
		ob_start();
		add_filter(
			'rest_pre_serve_request',
			function ( $served ) use ( $level ) {
				while ( ob_get_level() > $level ) {
					ob_end_clean();
				}
				return $served;
			},
			0
		);
		list( $status, $answer ) = Router::handle( new WordPress_Platform(), $call );
		return new \WP_REST_Response( $answer, $status );
	}

	/**
	 * Every 5 minutes.
	 *
	 * @param array $schedules WordPress's schedules.
	 */
	public static function cron_schedules( $schedules ) {
		$schedules['hikashop_automation_5min'] = array(
			'interval' => 300,
			'display'  => 'Every 5 minutes',
		);
		return $schedules;
	}

	/** Retries and the low-stock sweep. */
	public static function cron() {
		if ( function_exists( 'hikashop_get' ) ) {
			( new Listener( new WordPress_Platform() ) )->cron();
		}
	}

	/** First activation: the tables, a key, the rewrite rule and the cron. */
	public static function activate() {
		Schema::install( new Schema_Runner() );
		$settings = get_option( self::OPTION, array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}
		if ( empty( $settings['api_key'] ) || strlen( (string) $settings['api_key'] ) < 20 ) {
			$settings['api_key'] = Auth::newKey();
		}
		$settings += array(
			'low_stock_threshold' => 5,
			'allow_local_urls'    => '0',
		);
		update_option( self::OPTION, $settings, false );
		self::add_rewrite_rule();
		flush_rewrite_rules();
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + 300, 'hikashop_automation_5min', self::CRON );
		}
	}

	/** The rewrite rule and the cron go with the plugin. */
	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON );
		flush_rewrite_rules();
	}
}

/**
 * Runs the core's schema SQL through dbDelta, so the tables can be made even before HikaShop is active.
 */
class Schema_Runner {
	/**
	 * The statement to run.
	 *
	 * @var string
	 */
	private $sql = '';

	/**
	 * Set the statement, in the shape dbDelta reads.
	 *
	 * @param string $sql With #__ as the table prefix.
	 */
	public function setQuery( $sql ) { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
		global $wpdb;
		$sql       = str_replace( array( '#__', 'IF NOT EXISTS ', '`', 'PRIMARY KEY (' ), array( $wpdb->prefix, '', '', 'PRIMARY KEY  (' ), (string) $sql );
		$this->sql = str_replace( 'DEFAULT CHARSET=utf8mb4', $wpdb->get_charset_collate(), $sql );
	}

	/** Create or update the table. */
	public function execute() {
		if ( false === strpos( $this->sql, 'CREATE TABLE' ) ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $this->sql );
	}
}
