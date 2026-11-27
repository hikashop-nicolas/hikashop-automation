<?php
namespace HikashopAutomation;

/**
 * What the core asks of the CMS it runs in. The Joomla plugin and the WordPress
 * plugin each implement it; the core never names either of them.
 */
interface Platform {

	/** HikaShop's database object (setQuery, loadResult, quote, insertObject...). */
	public function db();

	/** A setting of the plugin, as saved in the CMS. */
	public function setting($key, $fallback = null);

	/** The plugin's version. */
	public function version();

	/** joomla or wordpress. */
	public function name();

	/** The site's name, for the connection label on the automation platform. */
	public function siteName();

	/** The site's base URL, ending with a slash. */
	public function siteUrl();

	/** The backend URL of a HikaShop record (ctrl order/user/product/discount). */
	public function adminUrl($ctrl, $id);

	/**
	 * POST a JSON body.
	 *
	 * @return array{0:int,1:string} The HTTP status (0 when the request failed) and an error text.
	 */
	public function httpPost($url, array $headers, $body, $timeout);

	/** Whether an email address is valid. */
	public function isEmail($email);

	/** parse_url, through the CMS's own helper when it has one. */
	public function parseUrl($url);

	/** HTML as plain text. */
	public function plainText($html);
}
