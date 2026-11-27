<?php
namespace HikashopAutomation;

/** The API key of the settings, sent as X-Api-Key or Authorization: Bearer, compared in constant time. */
class Auth {

	public static function authenticate(Request $request, Platform $platform) {
		$expected = (string) $platform->setting('api_key', '');
		$sent     = (string) $request->header('X-Api-Key');
		if ('' === $sent) {
			$bearer = (string) $request->header('Authorization');
			if (0 === stripos($bearer, 'Bearer ')) {
				$sent = trim(substr($bearer, 7));
			}
		}
		if (strlen($expected) < 20 || '' === $sent || ! hash_equals($expected, $sent)) {
			ApiError::raise('A valid API key is required. Copy it from the plugin settings in your HikaShop site.', 401, 'unauthorized');
		}
	}

	/** A new random key. */
	public static function newKey() {
		return 'hka_' . bin2hex(random_bytes(20));
	}
}
