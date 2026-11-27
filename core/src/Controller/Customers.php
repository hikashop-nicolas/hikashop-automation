<?php
namespace HikashopAutomation\Controller;

use HikashopAutomation\ApiError;
use HikashopAutomation\Controller;

/** Customers: listing and search by email, one customer, create-or-update by email. */
class Customers extends Controller {

	/** GET customers ?email= &search= &limit &offset (newest first) */
	public function index() {
		list($limit, $offset) = $this->request->page();
		$where                = array( '1 = 1' );
		if ($this->request->has('email')) {
			$where[] = 'u.user_email = ' . $this->q($this->request->str('email'));
		}
		if ($this->request->has('search')) {
			$like    = $this->q('%' . $this->request->str('search') . '%');
			$where[] = '(u.user_email LIKE ' . $like . ' OR u.user_id IN (SELECT a.address_user_id FROM ' . hikashop_table('address') . ' AS a WHERE a.address_firstname LIKE ' . $like . ' OR a.address_lastname LIKE ' . $like . '))';
		}
		$db = $this->db();
		$db->setQuery('SELECT u.user_id FROM ' . hikashop_table('user') . ' AS u WHERE ' . implode(' AND ', $where) . ' ORDER BY u.user_id DESC', $offset, $limit);
		$out = array();
		foreach ((array) $db->loadColumn() as $id) {
			$c = $this->out->customer((int) $id);
			if ($c) {
				$out[] = $c;
			}
		}
		return $out;
	}

	public function show() {
		$c = $this->out->customer($this->request->int('id'));
		if (! $c) {
			ApiError::notFound('Customer');
		}
		return $c;
	}

	/**
	 * POST customers {email, first_name, last_name, company, street, street2, post_code, city,
	 * state, country, phone, vat_number}: finds the customer by email or creates a guest
	 * customer, then fills the default billing address with the fields sent.
	 */
	public function upsert() {
		$email = $this->request->str('email');
		if (! $this->platform->isEmail($email)) {
			ApiError::raise('A valid email address is required.', 400, 'invalid_email');
		}
		$db = $this->db();
		$db->setQuery('SELECT user_id FROM ' . hikashop_table('user') . ' WHERE user_email = ' . $this->q($email));
		$uid     = (int) $db->loadResult();
		$created = false;
		if ($uid <= 0) {
			$u             = new \stdClass();
			$u->user_email = $email;
			$uid           = (int) hikashop_get('class.user')->save($u, true);
			if ($uid <= 0) {
				ApiError::raise('The customer could not be created.', 500, 'save_failed');
			}
			$created = true;
		}

		$map  = array(
			'first_name' => 'address_firstname',
			'last_name'  => 'address_lastname',
			'company'    => 'address_company',
			'street'     => 'address_street',
			'street2'    => 'address_street2',
			'post_code'  => 'address_post_code',
			'city'       => 'address_city',
			'phone'      => 'address_telephone',
			'vat_number' => 'address_vat',
		);
		$addr = new \stdClass();
		$any  = false;
		foreach ($map as $in => $col) {
			if ($this->request->has($in)) {
				$addr->$col = $this->request->str($in);
				$any        = true;
			}
		}
		if ($this->request->has('country')) {
			$addr->address_country = $this->zone($this->request->str('country'), 'country', '');
			$any                   = true;
			if ($this->request->has('state')) {
				$addr->address_state = $this->zone($this->request->str('state'), 'state', $addr->address_country);
			}
		}
		if ($any) {
			$db->setQuery('SELECT address_id FROM ' . hikashop_table('address') . ' WHERE address_user_id = ' . $uid . ' AND address_published = 1 ORDER BY address_default DESC, address_id ASC', 0, 1);
			$aid = (int) $db->loadResult();
			if ($aid > 0) {
				$addr->address_id = $aid;
			} else {
				$addr->address_default = 1;
			}
			$addr->address_user_id = $uid;
			$addr->address_type    = 'billing';
			$addr->skip_user_check = true;
			hikashop_get('class.address')->save($addr, 0, 'billing');
		}

		$out            = $this->out->customer($uid);
		$out['created'] = $created;
		if ($created) {
			$out['_status'] = 201;
		}
		return $out;
	}

	/** A zone namekey from an ISO code or a name. */
	private function zone($value, $type, $countryNamekey) {
		$db   = $this->db();
		$v    = $this->q($value);
		$sql  = 'SELECT z.zone_namekey FROM ' . hikashop_table('zone') . ' AS z';
		$cond = 'z.zone_type = ' . $this->q($type) . ' AND (z.zone_code_2 = ' . $v . ' OR z.zone_code_3 = ' . $v . ' OR z.zone_name_english = ' . $v . ' OR z.zone_name = ' . $v . ' OR z.zone_namekey = ' . $v . ')';
		if ('' !== $countryNamekey) {
			$sql  .= ' INNER JOIN ' . hikashop_table('zone_link') . ' AS l ON l.zone_child_namekey = z.zone_namekey';
			$cond .= ' AND l.zone_parent_namekey = ' . $this->q($countryNamekey);
		}
		$db->setQuery($sql . ' WHERE ' . $cond, 0, 1);
		$namekey = (string) $db->loadResult();
		if ('' === $namekey) {
			ApiError::raise('Unknown ' . $type . ': ' . $value . '. Send an ISO code (FR, US...) or the English name.', 400, 'invalid_' . $type);
		}
		return $namekey;
	}
}
