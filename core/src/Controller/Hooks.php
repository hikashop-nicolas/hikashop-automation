<?php
namespace HikashopAutomation\Controller;

use HikashopAutomation\ApiError;
use HikashopAutomation\Controller;
use HikashopAutomation\Events;
use HikashopAutomation\LowStock;
use HikashopAutomation\Webhooks;

/** Webhook subscriptions (REST hooks for Zapier, attach/detach for Make, webhookMethods for n8n) and samples. */
class Hooks extends Controller {

	public function events() {
		$out = array();
		foreach (Events::all() as $key => $e) {
			$out[] = array(
				'key'         => $key,
				'name'        => $e[0],
				'description' => $e[1],
			);
		}
		return $out;
	}

	public function index() {
		$out = array();
		foreach (Webhooks::instance($this->platform)->all() as $row) {
			$out[] = Webhooks::shape($row);
		}
		return $out;
	}

	public function show() {
		$row = Webhooks::instance($this->platform)->find($this->request->int('id'));
		if (! $row) {
			ApiError::notFound('Webhook');
		}
		return Webhooks::shape($row);
	}

	/** POST webhooks {event, url, filters?: {status}}: answers the subscription with its signing secret. */
	public function create() {
		$event = $this->request->str('event');
		$url   = $this->request->str('url');
		if ('' === $url) {
			$url = $this->request->str('target_url');
		}
		if ('' === $url) {
			ApiError::raise('A url is required.');
		}
		$filters = $this->request->get('filters', array());
		if (! is_array($filters)) {
			$filters = (array) json_decode((string) $filters, true);
		}
		if ($this->request->has('status')) {
			$filters['status'] = $this->request->str('status');
		}
		$clean = array();
		if (! empty($filters['status']) && is_scalar($filters['status'])) {
			$clean['status'] = (string) $filters['status'];
		}
		$row            = Webhooks::instance($this->platform)->subscribe($event, $url, $clean);
		$out            = Webhooks::shape($row, true);
		$out['_status'] = 201;
		return $out;
	}

	public function delete() {
		$hooks = Webhooks::instance($this->platform);
		$id    = $this->request->int('id');
		if (! $hooks->find($id)) {
			ApiError::notFound('Webhook');
		}
		$hooks->remove($id);
		return array(
			'id'      => $id,
			'deleted' => true,
		);
	}

	/** GET samples/{event}: up to 3 recent records in the exact shape of the webhook's data. */
	public function sample() {
		$event = (string) $this->request->get('key');
		if (! Events::exists($event)) {
			ApiError::raise('Unknown event: ' . $event, 404, 'not_found');
		}
		$db    = $this->db();
		$limit = max(1, min(10, $this->request->int('limit', 3)));
		switch ($event) {
			case 'order.created':
			case 'order.paid':
			case 'order.status_changed':
				$where = " WHERE order_type = 'sale'";
				if ('order.paid' === $event) {
					$paid = array();
					foreach (explode(',', (string) hikashop_config()->get('invoice_order_statuses', 'confirmed,shipped')) as $s) {
						$paid[] = $db->quote(trim($s));
					}
					$where .= ' AND order_status IN (' . implode(',', $paid) . ')';
				}
				$db->setQuery('SELECT order_id FROM ' . hikashop_table('order') . $where . ' ORDER BY order_id DESC', 0, $limit);
				break;
			case 'customer.created':
				$db->setQuery('SELECT user_id FROM ' . hikashop_table('user') . ' ORDER BY user_id DESC', 0, $limit);
				break;
			case 'product.created':
				$db->setQuery('SELECT product_id FROM ' . hikashop_table('product') . " WHERE product_type = 'main' ORDER BY product_id DESC", 0, $limit);
				break;
			case 'product.low_stock':
				$db->setQuery('SELECT product_id FROM ' . hikashop_table('product') . ' WHERE product_quantity >= 0 ORDER BY product_quantity ASC, product_id DESC', 0, $limit);
				break;
			default:
				$db->setQuery('SELECT discount_id FROM ' . hikashop_table('discount') . " WHERE discount_type = 'coupon' ORDER BY discount_id DESC", 0, $limit);
		}
		$hooks = Webhooks::instance($this->platform);
		$out   = array();
		foreach ((array) $db->loadColumn() as $id) {
			$extra = array(
				'previous_status' => 'created',
				'threshold'       => LowStock::threshold($this->platform),
			);
			$data  = $hooks->data($event, (int) $id, $extra);
			if (null !== $data) {
				$out[] = $data;
			}
		}
		return $out;
	}
}
