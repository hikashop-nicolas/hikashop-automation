<?php
namespace HikashopAutomation\Controller;

use HikashopAutomation\ApiError;
use HikashopAutomation\Controller;

/** Coupons: listing and search by code, create. */
class Coupons extends Controller {

	/** GET coupons ?code= &limit &offset (newest first) */
	public function index() {
		list($limit, $offset) = $this->request->page();
		$where                = array( "discount_type = 'coupon'" );
		if ($this->request->has('code')) {
			$where[] = 'discount_code = ' . $this->q($this->request->str('code'));
		}
		$db = $this->db();
		$db->setQuery('SELECT discount_id FROM ' . hikashop_table('discount') . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY discount_id DESC', $offset, $limit);
		$out = array();
		foreach ((array) $db->loadColumn() as $id) {
			$c = $this->out->coupon((int) $id);
			if ($c) {
				$out[] = $c;
			}
		}
		return $out;
	}

	/**
	 * POST coupons {code?, kind: percent|flat, value, starts_at?, ends_at?, quota?,
	 * minimum_order?, published?}. Without a code, one is generated.
	 */
	public function create() {
		$db   = $this->db();
		$code = $this->request->str('code');
		if ('' === $code) {
			do {
				$code = strtoupper(substr(bin2hex(random_bytes(6)), 0, 10));
				$db->setQuery('SELECT discount_id FROM ' . hikashop_table('discount') . ' WHERE discount_code = ' . $this->q($code));
			} while ((int) $db->loadResult() > 0);
		} else {
			$db->setQuery('SELECT discount_id FROM ' . hikashop_table('discount') . ' WHERE discount_code = ' . $this->q($code));
			if ((int) $db->loadResult() > 0) {
				ApiError::raise('A coupon or discount already uses the code ' . $code . '.', 409, 'code_taken');
			}
		}
		$kind  = 'flat' === strtolower($this->request->str('kind', 'percent')) ? 'flat' : 'percent';
		$value = (float) str_replace(',', '.', (string) $this->request->get('value', 0));
		if ($value <= 0 || ( 'percent' === $kind && $value > 100 )) {
			ApiError::raise('The value must be more than 0 (and at most 100 for a percentage).', 400, 'invalid_value');
		}
		$d                          = new \stdClass();
		$d->discount_type           = 'coupon';
		$d->discount_code           = $code;
		$d->discount_flat_amount    = 'flat' === $kind ? $value : 0;
		$d->discount_percent_amount = 'percent' === $kind ? $value : 0;
		$d->discount_currency_id    = $this->out->mainCurrencyId();
		$d->discount_start          = $this->timestamp($this->request->get('starts_at'));
		$d->discount_end            = $this->timestamp($this->request->get('ends_at'));
		$d->discount_quota          = max(0, $this->request->int('quota'));
		$d->discount_minimum_order  = max(0, (float) $this->request->get('minimum_order', 0));
		$d->discount_published      = $this->request->bool('published', true) ? 1 : 0;
		$id                         = (int) hikashop_get('class.discount')->save($d);
		if ($id <= 0) {
			ApiError::raise('The coupon could not be created.', 500, 'save_failed');
		}
		$out            = $this->out->coupon($id);
		$out['_status'] = 201;
		return $out;
	}
}
