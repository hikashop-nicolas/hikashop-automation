<?php
/**
 * The core's view of WordPress.
 *
 * @package HikashopAutomation
 */

namespace HikashopAutomation\WordPress;

use HikashopAutomation\Platform;

/** HikaShop for WordPress brings its own database object; the rest goes through WordPress. */
class WordPress_Platform implements Platform {

	/** HikaShop's database object. */
	public function db() {
		return \WP_HikaFactory::getDbo();
	}

	/**
	 * A setting of the plugin.
	 *
	 * @param string $key      Its name.
	 * @param mixed  $fallback When it is not set.
	 */
	public function setting( $key, $fallback = null ) {
		$settings = get_option( Plugin::OPTION, array() );
		return isset( $settings[ $key ] ) ? $settings[ $key ] : $fallback;
	}

	/** The plugin's version. */
	public function version() {
		return HIKASHOP_AUTOMATION_VERSION;
	}

	/** The CMS. */
	public function name() {
		return 'wordpress';
	}

	/** The site's name. */
	public function siteName() {
		return (string) get_bloginfo( 'name' );
	}

	/** The site's URL. */
	public function siteUrl() {
		return trailingslashit( home_url() );
	}

	/**
	 * The backend URL of a HikaShop record.
	 *
	 * @param string $ctrl HikaShop controller.
	 * @param int    $id   Record id.
	 */
	public function adminUrl( $ctrl, $id ) {
		return admin_url( 'admin.php?page=hikashop&ctrl=' . rawurlencode( $ctrl ) . '&task=edit&cid=' . (int) $id );
	}

	/**
	 * POST a JSON body; private addresses are refused unless the settings allow local URLs.
	 *
	 * @param string $url     The address.
	 * @param array  $headers Request headers.
	 * @param string $body    The body.
	 * @param int    $timeout Seconds.
	 */
	public function httpPost( $url, array $headers, $body, $timeout ) {
		$args = array(
			'headers'     => $headers,
			'body'        => $body,
			'timeout'     => (int) $timeout,
			'redirection' => 0,
		);
		$response = $this->setting( 'allow_local_urls', '0' ) ? wp_remote_post( $url, $args ) : wp_safe_remote_post( $url, $args );
		if ( is_wp_error( $response ) ) {
			return array( 0, $response->get_error_message() );
		}
		return array( (int) wp_remote_retrieve_response_code( $response ), '' );
	}

	/**
	 * Whether an email address is valid.
	 *
	 * @param string $email The address.
	 */
	public function isEmail( $email ) {
		return (bool) is_email( (string) $email );
	}

	/**
	 * Split a URL.
	 *
	 * @param string $url The address.
	 */
	public function parseUrl( $url ) {
		return wp_parse_url( (string) $url );
	}

	/**
	 * HTML as plain text.
	 *
	 * @param string $html The HTML.
	 */
	public function plainText( $html ) {
		return wp_strip_all_tags( (string) $html );
	}

	/** The address the app calls. */
	public static function endpoint() {
		return get_option( 'permalink_structure' ) ? rest_url( Plugin::REST_NAMESPACE ) : add_query_arg( 'rest_route', '/' . Plugin::REST_NAMESPACE, home_url( '/' ) );
	}
}
