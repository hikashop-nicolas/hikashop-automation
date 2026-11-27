<?php
namespace HikashopAutomation;

/** What every controller gets: the request, the platform and the serializer. */
abstract class Controller {
	/** @var Request */
	protected $request;
	/** @var Platform */
	protected $platform;
	/** @var Serializer */
	protected $out;

	public function __construct(Request $request, Platform $platform) {
		$this->request  = $request;
		$this->platform = $platform;
		$this->out      = new Serializer($platform);
	}

	protected function db() {
		return $this->platform->db();
	}

	protected function q($value) {
		return $this->db()->quote((string) $value);
	}

	/** The list of ids of a comma list or an array. */
	protected function ids($value) {
		if (is_string($value)) {
			$value = explode(',', $value);
		}
		$out = array();
		foreach ((array) $value as $v) {
			if ((int) $v > 0) {
				$out[] = (int) $v;
			}
		}
		return array_values(array_unique($out));
	}

	/** A date sent as ISO 8601 or a Unix timestamp, as a timestamp (0 when empty). */
	protected function timestamp($value) {
		if (null === $value || '' === $value) {
			return 0;
		}
		if (is_numeric($value)) {
			return (int) $value;
		}
		$t = strtotime((string) $value);
		if (false === $t) {
			ApiError::raise('Not a date: ' . $value);
		}
		return $t;
	}
}
