<?php
namespace HikashopAutomation;

/**
 * Webhook subscriptions and their delivery queue. HikaShop events only add
 * queue rows; the rows are sent once the page is done (shutdown), on HikaShop's
 * cron and at the end of API calls, with retries. A 410 answer removes the
 * subscription, as Zapier's REST hooks expect.
 */
class Webhooks {
	const MAX_ATTEMPTS = 5;
	const DISABLE_AFTER = 20;

	/** @var Webhooks|null */
	private static $instance;
	/** @var Platform */
	private $platform;
	private $cache = null;
	private $flush = false;
	private $hooked = false;
	private $stockCheck = array();
	private $orderCheck = array();

	public static function instance(Platform $platform) {
		if (null === self::$instance) {
			self::$instance = new self($platform);
		}
		return self::$instance;
	}

	private function __construct(Platform $platform) {
		$this->platform = $platform;
	}

	private function db() {
		return $this->platform->db();
	}

	private static function table($name) {
		return '#__hikashop_automation_' . $name;
	}

	// ---- subscriptions -------------------------------------------------

	public function all() {
		$db = $this->db();
		$db->setQuery('SELECT * FROM ' . self::table('webhook') . ' ORDER BY webhook_id ASC');
		return (array) $db->loadObjectList();
	}

	public function find($id) {
		$db = $this->db();
		$db->setQuery('SELECT * FROM ' . self::table('webhook') . ' WHERE webhook_id = ' . (int) $id);
		$row = $db->loadObject();
		return $row ? $row : null;
	}

	/** The published subscriptions of an event, read once per request. */
	public function forEvent($event) {
		if (null === $this->cache) {
			$this->cache = array();
			$db          = $this->db();
			$db->setQuery('SELECT * FROM ' . self::table('webhook') . ' WHERE webhook_published = 1');
			foreach ((array) $db->loadObjectList() as $row) {
				$this->cache[ $row->webhook_event ][] = $row;
			}
		}
		return isset($this->cache[ $event ]) ? $this->cache[ $event ] : array();
	}

	public function subscribe($event, $url, array $filters) {
		if (! Events::exists($event)) {
			ApiError::raise('Unknown event: ' . $event, 400, 'invalid_event');
		}
		$this->checkUrl($url);
		$secret = bin2hex(random_bytes(24));
		$db     = $this->db();
		$db->setQuery(
			'INSERT INTO ' . self::table('webhook') . ' (webhook_event, webhook_url, webhook_secret, webhook_filters, webhook_published, webhook_created) VALUES ('
			. $db->quote($event) . ', ' . $db->quote($url) . ', ' . $db->quote($secret) . ', ' . $db->quote(json_encode((object) $filters)) . ', 1, ' . time() . ')'
		);
		$db->execute();
		$this->cache = null;
		return $this->find((int) $db->insertid());
	}

	public function remove($id) {
		$db = $this->db();
		$db->setQuery('DELETE FROM ' . self::table('queue') . ' WHERE queue_webhook_id = ' . (int) $id);
		$db->execute();
		$db->setQuery('DELETE FROM ' . self::table('webhook') . ' WHERE webhook_id = ' . (int) $id);
		$db->execute();
		$this->cache = null;
	}

	/** What a subscription looks like through the API (the secret only when it was just created). */
	public static function shape($row, $withSecret = false) {
		$out = array(
			'id'          => (int) $row->webhook_id,
			'event'       => (string) $row->webhook_event,
			'url'         => (string) $row->webhook_url,
			'filters'     => json_decode((string) $row->webhook_filters, true) ?: new \stdClass(),
			'active'      => (int) $row->webhook_published === 1,
			'created_at'  => Serializer::date($row->webhook_created),
			'last_call'   => Serializer::date($row->webhook_last_call),
			'last_status' => (int) $row->webhook_last_status,
			'failures'    => (int) $row->webhook_failures,
		);
		if ($withSecret) {
			$out['secret'] = (string) $row->webhook_secret;
		}
		return $out;
	}

	/** http(s) only; no private, loopback or reserved address unless the settings allow local URLs. */
	public function checkUrl($url) {
		$parts = $this->platform->parseUrl((string) $url);
		if (empty($parts['scheme']) || empty($parts['host']) || ! in_array(strtolower($parts['scheme']), array( 'http', 'https' ), true)) {
			ApiError::raise('The webhook URL must be an http or https address.', 400, 'invalid_url');
		}
		if ($this->platform->setting('allow_local_urls', '0')) {
			return;
		}
		$host = trim($parts['host'], '[]');
		$ips  = filter_var($host, FILTER_VALIDATE_IP) ? array( $host ) : (array) gethostbynamel($host);
		if (empty($ips)) {
			ApiError::raise('The webhook host does not resolve: ' . $host, 400, 'invalid_url');
		}
		foreach ($ips as $ip) {
			if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
				ApiError::raise('The webhook URL points to a private or local address. Enable "Allow local webhook URLs" in the plugin settings to use one.', 400, 'invalid_url');
			}
		}
	}

	// ---- queue ---------------------------------------------------------

	/** Queue one delivery per matching subscription. $extra goes into the payload (previous_status...). */
	public function enqueue($event, $refId, array $extra = array()) {
		$subs = $this->forEvent($event);
		if (empty($subs)) {
			return;
		}
		$db = $this->db();
		foreach ($subs as $sub) {
			if (! $this->matches($sub, $extra)) {
				continue;
			}
			$db->setQuery(
				'INSERT INTO ' . self::table('queue') . ' (queue_uid, queue_webhook_id, queue_event, queue_ref_id, queue_extra, queue_next_try, queue_created) VALUES ('
				. $db->quote(bin2hex(random_bytes(16))) . ', ' . (int) $sub->webhook_id . ', ' . $db->quote($event) . ', ' . (int) $refId . ', '
				. $db->quote(json_encode($extra)) . ', 0, ' . time() . ')'
			);
			$db->execute();
		}
		$this->wantFlush();
	}

	private function matches($sub, array $extra) {
		$filters = json_decode((string) $sub->webhook_filters, true);
		if (! empty($filters['status']) && isset($extra['status'])) {
			$wanted = array_map('trim', explode(',', (string) $filters['status']));
			if (! in_array((string) $extra['status'], $wanted, true)) {
				return false;
			}
		}
		return true;
	}

	/** Send what is due once the request is over. */
	public function wantFlush() {
		$this->flush = true;
		$this->hookShutdown();
	}

	/** Check these products for low stock once the request is over (stock moves happen late in an order save). */
	public function checkStock(array $productIds) {
		foreach ($productIds as $id) {
			$this->stockCheck[ (int) $id ] = true;
		}
		$this->hookShutdown();
	}

	/** Check the products of an order for low stock once the request is over. */
	public function checkOrderStock($orderId) {
		$this->orderCheck[ (int) $orderId ] = true;
		$this->hookShutdown();
	}

	private function hookShutdown() {
		if (! $this->hooked) {
			$this->hooked = true;
			register_shutdown_function(array( $this, 'shutdown' ));
		}
	}

	/** End of the request: low-stock checks, then deliveries. Never lets an error out. */
	public function shutdown() {
		// Nothing printed from here on (a notice, a deprecation) may reach the page or the JSON already sent.
		ob_start();
		try {
			if (! empty($this->orderCheck)) {
				$db = $this->db();
				$db->setQuery('SELECT DISTINCT product_id FROM ' . hikashop_table('order_product') . ' WHERE order_id IN (' . implode(',', array_keys($this->orderCheck)) . ')');
				foreach ((array) $db->loadColumn() as $pid) {
					$this->stockCheck[ (int) $pid ] = true;
				}
				$this->orderCheck = array();
			}
			if (! empty($this->stockCheck)) {
				( new LowStock($this->platform) )->check(array_keys($this->stockCheck));
				$this->stockCheck = array();
			}
			if ($this->flush) {
				$this->flush = false;
				if (function_exists('fastcgi_finish_request')) {
					fastcgi_finish_request();
				}
				$this->flush(10, 20);
			}
		} catch (\Throwable $e) {
			// A delivery problem must never reach the page; the row stays queued.
			unset($e);
		}
		ob_end_clean();
	}

	/**
	 * Send due deliveries.
	 *
	 * @return array{sent:int,failed:int}
	 */
	public function flush($max = 25, $budget = 25) {
		$db    = $this->db();
		$start = microtime(true);
		$now   = time();
		$db->setQuery('SELECT * FROM ' . self::table('queue') . ' WHERE queue_next_try <= ' . $now . ' AND queue_lock < ' . ( $now - 120 ) . ' ORDER BY queue_id ASC', 0, (int) $max);
		$rows   = (array) $db->loadObjectList();
		$result = array(
			'sent'   => 0,
			'failed' => 0,
		);
		foreach ($rows as $row) {
			if (microtime(true) - $start > $budget) {
				break;
			}
			$db->setQuery('UPDATE ' . self::table('queue') . ' SET queue_lock = ' . time() . ' WHERE queue_id = ' . (int) $row->queue_id . ' AND queue_lock < ' . ( time() - 120 ));
			$db->execute();
			if ((int) $db->getAffectedRows() !== 1) {
				continue;
			}
			if ($this->deliver($row)) {
				$result['sent']++;
			} else {
				$result['failed']++;
			}
		}
		return $result;
	}

	private function deliver($row) {
		$db  = $this->db();
		$sub = $this->find($row->queue_webhook_id);
		if (! $sub || (int) $sub->webhook_published !== 1) {
			$this->drop($row);
			return false;
		}
		$payload = (string) $row->queue_payload;
		if ('' === $payload) {
			$payload = $this->build($row);
			if (null === $payload) {
				$this->drop($row); // the record is gone
				return false;
			}
			$db->setQuery('UPDATE ' . self::table('queue') . ' SET queue_payload = ' . $db->quote($payload) . ' WHERE queue_id = ' . (int) $row->queue_id);
			$db->execute();
		}
		$ts      = time();
		$headers = array(
			'Content-Type'          => 'application/json',
			'User-Agent'            => 'HikaShop Automation/' . $this->platform->version(),
			'X-HikaShop-Event'      => (string) $row->queue_event,
			'X-HikaShop-Delivery'   => (string) $row->queue_uid,
			'X-HikaShop-Webhook-Id' => (string) $sub->webhook_id,
			'X-HikaShop-Signature'  => 't=' . $ts . ',v1=' . hash_hmac('sha256', $ts . '.' . $payload, (string) $sub->webhook_secret),
		);
		list($status, $error) = $this->platform->httpPost((string) $sub->webhook_url, $headers, $payload, 10);

		if (410 === $status) {
			$this->remove((int) $sub->webhook_id);
			return false;
		}
		$ok = $status >= 200 && $status < 300;
		$db->setQuery(
			'UPDATE ' . self::table('webhook') . ' SET webhook_last_call = ' . $ts . ', webhook_last_status = ' . (int) $status
			. ', webhook_failures = ' . ( $ok ? '0' : 'webhook_failures + 1' ) . ' WHERE webhook_id = ' . (int) $sub->webhook_id
		);
		$db->execute();
		if ($ok) {
			$this->drop($row);
			return true;
		}
		$attempts = (int) $row->queue_attempts + 1;
		if ($attempts >= self::MAX_ATTEMPTS) {
			$this->drop($row);
		} else {
			$delays = array( 60, 300, 1800, 7200, 43200 );
			$db->setQuery(
				'UPDATE ' . self::table('queue') . ' SET queue_attempts = ' . $attempts . ', queue_lock = 0, queue_next_try = ' . ( time() + $delays[ $attempts - 1 ] )
				. ', queue_last_error = ' . $db->quote(substr(( $status ? 'HTTP ' . $status : '' ) . ' ' . $error, 0, 250)) . ' WHERE queue_id = ' . (int) $row->queue_id
			);
			$db->execute();
		}
		if ((int) $sub->webhook_failures + 1 >= self::DISABLE_AFTER) {
			$db->setQuery('UPDATE ' . self::table('webhook') . ' SET webhook_published = 0 WHERE webhook_id = ' . (int) $sub->webhook_id);
			$db->execute();
		}
		return false;
	}

	private function drop($row) {
		$db = $this->db();
		$db->setQuery('DELETE FROM ' . self::table('queue') . ' WHERE queue_id = ' . (int) $row->queue_id);
		$db->execute();
	}

	/** The JSON body of a delivery, null when its record no longer exists. */
	private function build($row) {
		$data = $this->data((string) $row->queue_event, (int) $row->queue_ref_id, (array) json_decode((string) $row->queue_extra, true));
		if (null === $data) {
			return null;
		}
		return json_encode(
			array(
				'id'         => (string) $row->queue_uid,
				'event'      => (string) $row->queue_event,
				'created_at' => Serializer::date($row->queue_created),
				'data'       => $data,
			)
		);
	}

	/** The record of an event, as listings show it, plus what the event adds. */
	public function data($event, $refId, array $extra) {
		$out = new Serializer($this->platform);
		switch (Events::resource($event)) {
			case 'order':
				$data = $out->order($refId);
				break;
			case 'customer':
				$data = $out->customer($refId);
				break;
			case 'product':
				$data = $out->product($refId);
				break;
			case 'coupon':
				$data = $out->coupon($refId);
				break;
			default:
				$data = null;
		}
		if (null === $data) {
			return null;
		}
		if ('order.status_changed' === $event) {
			$data['previous_status'] = isset($extra['previous_status']) ? (string) $extra['previous_status'] : '';
		}
		if ('product.low_stock' === $event) {
			$data['threshold'] = isset($extra['threshold']) ? (int) $extra['threshold'] : LowStock::threshold($this->platform);
		}
		return $data;
	}
}
