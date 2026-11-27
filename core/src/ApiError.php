<?php
namespace HikashopAutomation;

/** An error to answer with: its message goes into the JSON body, its code is the HTTP status. */
final class ApiError extends \RuntimeException {

	/** @var string */
	private $errorCode = 'invalid_request';

	public static function because($message, $status = 400, $code = 'invalid_request') {
		$e            = new self((string) $message, (int) $status);
		$e->errorCode = (string) $code;
		return $e;
	}

	/** Stop the request with an error. Built here and thrown whole, so its text only reaches the JSON body. */
	public static function raise($message, $status = 400, $code = 'invalid_request') {
		$error = self::because($message, $status, $code);
		throw $error;
	}

	public static function notFound($what) {
		self::raise($what . ' not found.', 404, 'not_found');
	}

	public function body() {
		return array(
			'error' => array(
				'code'    => $this->errorCode,
				'message' => $this->getMessage(),
			),
		);
	}

	public function status() {
		$code = (int) $this->getCode();
		return ( $code >= 400 && $code < 600 ) ? $code : 400;
	}
}
