<?php
namespace HikashopAutomation;

/**
 * The JSON shape of orders, customers, products and coupons. Listings, single
 * reads, samples and webhooks all use it, so an automation sees one shape.
 * Flat fields, ISO 8601 UTC dates, amounts as numbers, currency as a code.
 */
class Serializer {
	/** @var Platform */
	private $platform;
	private $currencies = array();
	private $zones = array();

	public function __construct(Platform $platform) {
		$this->platform = $platform;
	}

	private function db() {
		return $this->platform->db();
	}

	public static function date($ts) {
		$ts = (int) $ts;
		return $ts > 0 ? gmdate('Y-m-d\TH:i:s\Z', $ts) : null;
	}

	private static function money($v) {
		return round((float) $v, 2);
	}

	public function currencyCode($id) {
		$id = (int) $id;
		if (! isset($this->currencies[ $id ])) {
			$db = $this->db();
			$db->setQuery('SELECT currency_code FROM ' . hikashop_table('currency') . ' WHERE currency_id = ' . $id);
			$this->currencies[ $id ] = (string) $db->loadResult();
		}
		return $this->currencies[ $id ];
	}

	public function mainCurrencyId() {
		return (int) hikashop_config()->get('main_currency', 1);
	}

	/** Name and ISO code of a zone namekey (country_France_73). */
	private function zone($namekey) {
		$namekey = (string) $namekey;
		if ('' === $namekey) {
			return array( '', '' );
		}
		if (! isset($this->zones[ $namekey ])) {
			$db = $this->db();
			$db->setQuery('SELECT zone_name_english, zone_code_2, zone_code_3 FROM ' . hikashop_table('zone') . ' WHERE zone_namekey = ' . $db->quote($namekey));
			$z                       = $db->loadObject();
			$this->zones[ $namekey ] = $z ? array( (string) $z->zone_name_english, (string) ( '' !== (string) $z->zone_code_2 ? $z->zone_code_2 : $z->zone_code_3 ) ) : array( $namekey, '' );
		}
		return $this->zones[ $namekey ];
	}

	public function address($id) {
		$id = (int) $id;
		if ($id <= 0) {
			return null;
		}
		$db = $this->db();
		$db->setQuery('SELECT * FROM ' . hikashop_table('address') . ' WHERE address_id = ' . $id);
		$a = $db->loadObject();
		return $a ? $this->addressOf($a) : null;
	}

	private function addressOf($a) {
		list($country, $countryCode) = $this->zone(isset($a->address_country) ? $a->address_country : '');
		list($state, $stateCode)     = $this->zone(isset($a->address_state) ? $a->address_state : '');
		$f                           = function ($k) use ($a) {
			return isset($a->$k) ? (string) $a->$k : '';
		};
		return array(
			'first_name'   => $f('address_firstname'),
			'last_name'    => $f('address_lastname'),
			'company'      => $f('address_company'),
			'street'       => $f('address_street'),
			'street2'      => $f('address_street2'),
			'post_code'    => $f('address_post_code'),
			'city'         => $f('address_city'),
			'state'        => $state,
			'state_code'   => $stateCode,
			'country'      => $country,
			'country_code' => $countryCode,
			'phone'        => $f('address_telephone'),
			'vat_number'   => $f('address_vat'),
		);
	}

	public function order($id) {
		$orderClass = hikashop_get('class.order');
		$o          = $orderClass->loadFullOrder((int) $id, false, false);
		if (empty($o) || empty($o->order_id)) {
			return null;
		}
		$currency = $this->currencyCode($o->order_currency_id);
		$items    = array();
		$subtotal = 0.0;
		foreach ((array) ( isset($o->products) ? $o->products : array() ) as $p) {
			$qty = isset($p->order_product_quantity) ? (int) $p->order_product_quantity : 0;
			if ($qty <= 0) {
				continue;
			}
			$price    = isset($p->order_product_price) ? (float) $p->order_product_price : 0;
			$tax      = isset($p->order_product_tax) ? (float) $p->order_product_tax : 0;
			$subtotal += ( $price + $tax ) * $qty;
			$items[]  = array(
				'product_id' => isset($p->product_id) ? (int) $p->product_id : 0,
				'code'       => isset($p->order_product_code) ? (string) $p->order_product_code : '',
				'name'       => isset($p->order_product_name) ? (string) $p->order_product_name : '',
				'quantity'   => $qty,
				'unit_price' => self::money($price),
				'unit_tax'   => self::money($tax),
				'total'      => self::money(( $price + $tax ) * $qty),
			);
		}
		$customer = null;
		if (! empty($o->order_user_id)) {
			$customer = array(
				'id'    => (int) $o->order_user_id,
				'email' => isset($o->customer->user_email) ? (string) $o->customer->user_email : '',
				'name'  => isset($o->customer->name) ? (string) $o->customer->name : '',
			);
		}
		$billing = $this->address(isset($o->order_billing_address_id) ? $o->order_billing_address_id : 0);
		if ($customer && '' === $customer['name'] && $billing) {
			$customer['name'] = trim($billing['first_name'] . ' ' . $billing['last_name']);
		}
		return array(
			'id'               => (int) $o->order_id,
			'number'           => (string) $o->order_number,
			'status'           => (string) $o->order_status,
			'status_name'      => function_exists('hikashop_orderStatus') ? (string) hikashop_orderStatus($o->order_status) : (string) $o->order_status,
			'created_at'       => self::date($o->order_created),
			'modified_at'      => self::date(isset($o->order_modified) ? $o->order_modified : 0),
			'currency'         => $currency,
			'total'            => self::money($o->order_full_price),
			'subtotal'         => self::money($subtotal),
			'discount'         => self::money(isset($o->order_discount_price) ? $o->order_discount_price : 0),
			'coupon_code'      => isset($o->order_discount_code) ? (string) $o->order_discount_code : '',
			'shipping'         => self::money(isset($o->order_shipping_price) ? $o->order_shipping_price : 0),
			'payment_fee'      => self::money(isset($o->order_payment_price) ? $o->order_payment_price : 0),
			'payment_method'   => isset($o->order_payment_method) ? (string) $o->order_payment_method : '',
			'shipping_method'  => isset($o->order_shipping_method) ? (string) $o->order_shipping_method : '',
			'invoice_number'   => isset($o->order_invoice_number) ? (string) $o->order_invoice_number : '',
			'customer'         => $customer,
			'billing_address'  => $billing,
			'shipping_address' => $this->address(isset($o->order_shipping_address_id) ? $o->order_shipping_address_id : 0),
			'items'            => $items,
			'item_count'       => count($items),
			'admin_url'        => $this->platform->adminUrl('order', (int) $o->order_id),
		);
	}

	public function customer($id) {
		$db = $this->db();
		$db->setQuery('SELECT * FROM ' . hikashop_table('user') . ' WHERE user_id = ' . (int) $id);
		$u = $db->loadObject();
		if (empty($u)) {
			return null;
		}
		$db->setQuery('SELECT * FROM ' . hikashop_table('address') . ' WHERE address_user_id = ' . (int) $u->user_id . ' AND address_published = 1 ORDER BY address_default DESC, address_id ASC', 0, 1);
		$a       = $db->loadObject();
		$address = $a ? $this->addressOf($a) : null;
		return array(
			'id'           => (int) $u->user_id,
			'email'        => (string) $u->user_email,
			'first_name'   => $address ? $address['first_name'] : '',
			'last_name'    => $address ? $address['last_name'] : '',
			'name'         => $address ? trim($address['first_name'] . ' ' . $address['last_name']) : '',
			'registered'   => (int) $u->user_cms_id > 0,
			'created_at'   => self::date($u->user_created),
			'order_count'  => isset($u->user_order_count) ? (int) $u->user_order_count : 0,
			'total_spent'  => isset($u->user_total_spent) ? self::money($u->user_total_spent) : 0,
			'address'      => $address,
			'admin_url'    => $this->platform->adminUrl('user', (int) $u->user_id),
		);
	}

	public function product($id) {
		$db = $this->db();
		$db->setQuery('SELECT * FROM ' . hikashop_table('product') . ' WHERE product_id = ' . (int) $id);
		$p = $db->loadObject();
		if (empty($p)) {
			return null;
		}
		$main = $this->mainCurrencyId();
		$db->setQuery('SELECT price_value FROM ' . hikashop_table('price') . ' WHERE price_product_id = ' . (int) $p->product_id . ' AND price_currency_id = ' . $main . ' AND price_min_quantity <= 1 ORDER BY price_value ASC', 0, 1);
		$price = $db->loadResult();
		$db->setQuery('SELECT c.category_id, c.category_name FROM ' . hikashop_table('product_category') . ' AS pc INNER JOIN ' . hikashop_table('category') . ' AS c ON c.category_id = pc.category_id WHERE pc.product_id = ' . (int) $p->product_id . ' ORDER BY pc.ordering ASC');
		$categories = array();
		foreach ((array) $db->loadObjectList() as $c) {
			$categories[] = (string) $c->category_name;
		}
		$imageRef = (int) $p->product_id;
		if ((int) $p->product_parent_id > 0) {
			$imageRef = (int) $p->product_parent_id;
		}
		$db->setQuery('SELECT file_path FROM ' . hikashop_table('file') . ' WHERE file_type = ' . $db->quote('product') . ' AND file_ref_id IN (' . (int) $p->product_id . ',' . $imageRef . ') ORDER BY file_ref_id = ' . (int) $p->product_id . ' DESC, file_ordering ASC', 0, 1);
		$image    = (string) $db->loadResult();
		$imageUrl = '';
		if ('' !== $image) {
			$imageUrl = preg_match('#^https?://#', $image) ? $image : $this->platform->siteUrl() . trim(str_replace('\\', '/', (string) hikashop_config()->get('uploadfolder', 'images/com_hikashop/upload/')), '/') . '/' . ltrim($image, '/');
		}
		$quantity = (int) $p->product_quantity;
		return array(
			'id'          => (int) $p->product_id,
			'code'        => (string) $p->product_code,
			'name'        => (string) $p->product_name,
			'description' => trim(html_entity_decode($this->platform->plainText((string) $p->product_description), ENT_QUOTES, 'UTF-8')),
			'price'       => null === $price ? null : self::money($price),
			'currency'    => $this->currencyCode($main),
			'stock'       => $quantity < 0 ? null : $quantity,
			'unlimited'   => $quantity < 0,
			'published'   => (int) $p->product_published === 1,
			'parent_id'   => (int) $p->product_parent_id,
			'weight'      => (float) $p->product_weight,
			'categories'  => $categories,
			'image_url'   => $imageUrl,
			'created_at'  => self::date($p->product_created),
			'modified_at' => self::date(isset($p->product_modified) ? $p->product_modified : 0),
			'admin_url'   => $this->platform->adminUrl('product', (int) $p->product_id),
		);
	}

	public function coupon($id) {
		$db = $this->db();
		$db->setQuery('SELECT * FROM ' . hikashop_table('discount') . ' WHERE discount_id = ' . (int) $id);
		$d = $db->loadObject();
		if (empty($d)) {
			return null;
		}
		$flat = (float) $d->discount_flat_amount > 0;
		return array(
			'id'            => (int) $d->discount_id,
			'code'          => (string) $d->discount_code,
			'type'          => (string) $d->discount_type,
			'kind'          => $flat ? 'flat' : 'percent',
			'value'         => $flat ? self::money($d->discount_flat_amount) : (float) $d->discount_percent_amount,
			'currency'      => $flat ? $this->currencyCode($d->discount_currency_id) : '',
			'starts_at'     => self::date($d->discount_start),
			'ends_at'       => self::date($d->discount_end),
			'quota'         => (int) $d->discount_quota,
			'used'          => (int) $d->discount_used_times,
			'minimum_order' => self::money($d->discount_minimum_order),
			'published'     => (int) $d->discount_published === 1,
			'admin_url'     => $this->platform->adminUrl('discount', (int) $d->discount_id),
		);
	}
}
