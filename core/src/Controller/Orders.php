<?php
namespace HikashopAutomation\Controller;

use HikashopAutomation\ApiError;
use HikashopAutomation\Controller;

/** Orders: listing (newest first, for polling and searches), one order, status change. */
class Orders extends Controller {

	/** GET orders ?status=a,b &search=number-or-email &email= &number= &limit &offset */
	public function index() {
		list($limit, $offset) = $this->request->page();
		$db                   = $this->db();
		$where                = array( "o.order_type = 'sale'" );
		if ($this->request->has('status')) {
			$st = array();
			foreach (explode(',', $this->request->str('status')) as $s) {
				$st[] = $this->q(trim($s));
			}
			$where[] = 'o.order_status IN (' . implode(',', $st) . ')';
		}
		if ($this->request->has('number')) {
			$where[] = 'o.order_number = ' . $this->q($this->request->str('number'));
		}
		if ($this->request->has('email')) {
			$where[] = 'u.user_email = ' . $this->q($this->request->str('email'));
		}
		if ($this->request->has('search')) {
			$s       = $this->request->str('search');
			$where[] = '(o.order_number = ' . $this->q($s) . ' OR u.user_email = ' . $this->q($s) . ( ctype_digit($s) ? ' OR o.order_id = ' . (int) $s : '' ) . ')';
		}
		$db->setQuery(
			'SELECT o.order_id FROM ' . hikashop_table('order') . ' AS o LEFT JOIN ' . hikashop_table('user') . ' AS u ON u.user_id = o.order_user_id WHERE '
			. implode(' AND ', $where) . ' ORDER BY o.order_id DESC',
			$offset,
			$limit
		);
		$out = array();
		foreach ((array) $db->loadColumn() as $id) {
			$o = $this->out->order((int) $id);
			if ($o) {
				$out[] = $o;
			}
		}
		return $out;
	}

	public function show() {
		$o = $this->out->order($this->request->int('id'));
		if (! $o) {
			ApiError::notFound('Order');
		}
		return $o;
	}

	/** The published order statuses, for dropdowns. */
	public function statuses() {
		$db = $this->db();
		$db->setQuery('SELECT category_namekey FROM ' . hikashop_table('category') . " WHERE category_type = 'status' AND category_published = 1 AND category_namekey != 'status' ORDER BY category_ordering ASC");
		$out = array();
		foreach ((array) $db->loadColumn() as $ns) {
			$out[] = array(
				'id'   => (string) $ns,
				'name' => function_exists('hikashop_orderStatus') ? (string) hikashop_orderStatus($ns) : (string) $ns,
			);
		}
		return $out;
	}

	/** POST orders/{id}/status {status, notify, comment}: through the order class (history, stock, invoice, email). */
	public function status() {
		$id     = $this->request->int('id');
		$status = $this->request->str('status');
		if ('' === $status) {
			ApiError::raise('A status is required.');
		}
		$allowed = array();
		foreach ($this->statuses() as $s) {
			$allowed[] = $s['id'];
		}
		if (! in_array($status, $allowed, true)) {
			ApiError::raise('Unknown order status: ' . $status . '. Available: ' . implode(', ', $allowed), 400, 'invalid_status');
		}
		$orderClass = hikashop_get('class.order');
		$order      = $orderClass->get($id);
		if (empty($order) || 'sale' !== $order->order_type) {
			ApiError::notFound('Order');
		}
		if ($order->order_status !== $status) {
			$element                            = new \stdClass();
			$element->order_id                  = $id;
			$element->order_status              = $status;
			$element->history                   = new \stdClass();
			$element->history->history_notified = $this->request->bool('notify') ? 1 : 0;
			$element->history->history_type     = 'update';
			$comment                            = $this->request->str('comment');
			if ('' !== $comment) {
				$element->history->history_reason = $comment;
				$element->history->history_data   = $comment;
			}
			if (! $orderClass->save($element)) {
				ApiError::raise('The order could not be updated.', 500, 'save_failed');
			}
		}
		return $this->out->order($id);
	}
}
