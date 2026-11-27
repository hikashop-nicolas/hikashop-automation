<?php
/**
 * A webhook receiver for tests: php -S 127.0.0.1:8099 tests/receiver.php
 * Appends every delivery to tests/received.jsonl with its headers and whether
 * the signature matches the secret in tests/secrets.json (written by smoke.php).
 * GET /?reset empties it; a URL ending in /gone answers 410.
 */
$log = __DIR__ . '/received.jsonl';
if (isset($_GET['reset'])) {
	file_put_contents($log, '');
	echo 'ok';
	return;
}
$body    = file_get_contents('php://input');
$headers = function_exists('getallheaders') ? getallheaders() : array();
$h       = array_change_key_case($headers, CASE_LOWER);
$secrets = is_file(__DIR__ . '/secrets.json') ? json_decode(file_get_contents(__DIR__ . '/secrets.json'), true) : array();
$id      = isset($h['x-hikashop-webhook-id']) ? $h['x-hikashop-webhook-id'] : '';
$valid   = null;
if (isset($secrets[ $id ], $h['x-hikashop-signature']) && preg_match('/t=(\d+),v1=([0-9a-f]+)/', $h['x-hikashop-signature'], $m)) {
	$valid = hash_equals(hash_hmac('sha256', $m[1] . '.' . $body, $secrets[ $id ]), $m[2]);
}
file_put_contents($log, json_encode(array('path' => $_SERVER['REQUEST_URI'], 'event' => isset($h['x-hikashop-event']) ? $h['x-hikashop-event'] : '', 'valid' => $valid, 'body' => json_decode($body, true))) . "\n", FILE_APPEND);
if (substr(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), -5) === '/gone') {
	http_response_code(410);
	return;
}
echo 'ok';
