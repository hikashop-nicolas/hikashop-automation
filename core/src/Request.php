<?php
namespace HikashopAutomation;

/** One API call: method, path under /hikashop-automation/v1, headers, and query + JSON body merged. */
class Request {
	public $method = 'GET';
	public $path = '';
	public $params = array();
	private $headers = array();

	public function __construct($method, $path, array $headers, array $params) {
		foreach ($headers as $name => $value) {
			$this->headers[ strtolower(str_replace('_', '-', (string) $name)) ] = is_array($value) ? reset($value) : $value;
		}
		$override     = $this->header('X-HTTP-Method-Override');
		$this->method = strtoupper(! empty($override) ? (string) $override : (string) $method);
		$this->path   = trim((string) $path, '/');
		unset($params['option'], $params['Itemid'], $params['lang'], $params['rest_route'], $params['hka']);
		$this->params = $params;
	}

	public function get($key, $fallback = null) {
		return ( array_key_exists($key, $this->params) && null !== $this->params[ $key ] && '' !== $this->params[ $key ] ) ? $this->params[ $key ] : $fallback;
	}

	public function has($key) {
		return null !== $this->get($key);
	}

	public function str($key, $fallback = '') {
		$v = $this->get($key);
		return is_scalar($v) ? trim((string) $v) : $fallback;
	}

	public function int($key, $fallback = 0) {
		$v = $this->get($key);
		return is_numeric($v) ? (int) $v : $fallback;
	}

	/** A yes/no field as sent by Zapier, Make or n8n (true, "true", "yes", 1...). */
	public function bool($key, $fallback = false) {
		$v = $this->get($key);
		if (null === $v) {
			return $fallback;
		}
		if (is_bool($v)) {
			return $v;
		}
		return in_array(strtolower(trim((string) $v)), array( '1', 'true', 'yes', 'on', 'y' ), true);
	}

	public function setParam($key, $value) {
		$this->params[ $key ] = $value;
	}

	public function header($name) {
		$name = strtolower((string) $name);
		return isset($this->headers[ $name ]) ? $this->headers[ $name ] : null;
	}

	/** limit (1 to 100, default 25) and offset of a listing. */
	public function page() {
		$limit = $this->int('limit', 25);
		return array( max(1, min(100, $limit)), max(0, $this->int('offset', 0)) );
	}
}
