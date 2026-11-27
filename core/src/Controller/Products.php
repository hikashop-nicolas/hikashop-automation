<?php
namespace HikashopAutomation\Controller;

use HikashopAutomation\ApiError;
use HikashopAutomation\Controller;
use HikashopAutomation\LowStock;

/** Products: listing and search by SKU, one product, create, stock, price, categories. */
class Products extends Controller {

	/** GET products ?code= &search= &category_id= &low_stock=1 &limit &offset (newest first) */
	public function index() {
		list($limit, $offset) = $this->request->page();
		$where                = array();
		if ($this->request->has('code')) {
			$where[] = 'p.product_code = ' . $this->q($this->request->str('code'));
		} else {
			$where[] = "p.product_type = 'main'";
		}
		if ($this->request->has('search')) {
			$like    = $this->q('%' . $this->request->str('search') . '%');
			$where[] = '(p.product_name LIKE ' . $like . ' OR p.product_code LIKE ' . $like . ')';
		}
		if ($this->request->has('category_id')) {
			$where[] = 'p.product_id IN (SELECT pc.product_id FROM ' . hikashop_table('product_category') . ' AS pc WHERE pc.category_id = ' . $this->request->int('category_id') . ')';
		}
		if ($this->request->bool('low_stock')) {
			$where[] = 'p.product_quantity >= 0 AND p.product_quantity <= ' . LowStock::threshold($this->platform);
			$where[0] = "p.product_type IN ('main', 'variant')";
		}
		$db = $this->db();
		$db->setQuery('SELECT p.product_id FROM ' . hikashop_table('product') . ' AS p WHERE ' . implode(' AND ', $where) . ' ORDER BY p.product_id DESC', $offset, $limit);
		$out = array();
		foreach ((array) $db->loadColumn() as $id) {
			$p = $this->out->product((int) $id);
			if ($p) {
				$out[] = $p;
			}
		}
		return $out;
	}

	public function show() {
		$p = $this->out->product($this->request->int('id'));
		if (! $p) {
			ApiError::notFound('Product');
		}
		return $p;
	}

	/** GET categories: product categories, for dropdowns. */
	public function categories() {
		$db = $this->db();
		$db->setQuery('SELECT category_id, category_name, category_parent_id FROM ' . hikashop_table('category') . " WHERE category_type = 'product' AND category_parent_id > 0 ORDER BY category_left ASC", 0, 500);
		$out = array();
		foreach ((array) $db->loadObjectList() as $c) {
			$out[] = array(
				'id'        => (int) $c->category_id,
				'name'      => (string) $c->category_name,
				'parent_id' => (int) $c->category_parent_id,
			);
		}
		return $out;
	}

	/** POST products {name, code, price, stock, description, published, category_ids, weight} */
	public function create() {
		$name = $this->request->str('name');
		if ('' === $name) {
			ApiError::raise('A name is required.');
		}
		$db   = $this->db();
		$code = $this->request->str('code');
		if ('' !== $code) {
			$db->setQuery('SELECT product_id FROM ' . hikashop_table('product') . ' WHERE product_code = ' . $this->q($code));
			if ((int) $db->loadResult() > 0) {
				ApiError::raise('A product already uses the code ' . $code . '.', 409, 'code_taken');
			}
		} else {
			$code = $this->freeCode($name);
		}
		$el                      = new \stdClass();
		$el->product_type        = 'main';
		$el->product_name        = $name;
		$el->product_code        = $code;
		$el->product_published   = $this->request->bool('published', true) ? 1 : 0;
		$el->product_quantity    = $this->request->has('stock') ? max(-1, $this->request->int('stock', -1)) : -1;
		$el->product_description = (string) $this->request->get('description', '');
		if ($this->request->has('weight')) {
			$el->product_weight = (float) $this->request->get('weight');
		}
		$el->categories = $this->ids($this->request->get('category_ids', array()));
		$el->prices     = array();
		if ($this->request->has('price')) {
			$price = $this->priceValue();
			$po                     = new \stdClass();
			$po->price_value        = $price;
			$po->price_currency_id  = $this->out->mainCurrencyId();
			$po->price_min_quantity = 0;
			$po->price_access       = 'all';
			$el->prices[]           = $po;
		}
		$id = $this->save($el);
		if (! $id) {
			ApiError::raise('The product could not be created.', 500, 'save_failed');
		}
		$out            = $this->out->product($id);
		$out['_status'] = 201;
		return $out;
	}

	/** POST products/stock {product_id | code, stock, mode: set|add|subtract} */
	public function stock() {
		$p = $this->find();
		if (! $this->request->has('stock')) {
			ApiError::raise('A stock value is required.');
		}
		$db = $this->db();
		$db->setQuery('SELECT COUNT(*) FROM ' . hikashop_table('product') . ' WHERE product_parent_id = ' . (int) $p->product_id . " AND product_type = 'variant'");
		if ((int) $db->loadResult() > 0) {
			ApiError::raise('This product has variants: update the stock of each variant, by its own code.', 409, 'has_variants');
		}
		$value   = $this->request->int('stock');
		$mode    = strtolower($this->request->str('mode', 'set'));
		$current = (int) $p->product_quantity;
		if ('add' === $mode || 'subtract' === $mode) {
			if ($current < 0) {
				ApiError::raise('This product has unlimited stock: set a stock first.', 409, 'unlimited_stock');
			}
			$quantity = max(0, $current + ( 'add' === $mode ? $value : -$value ));
		} else {
			$quantity = max(-1, $value);
		}
		$el                   = new \stdClass();
		$el->product_id       = (int) $p->product_id;
		$el->product_type     = $p->product_type;
		$el->product_quantity = $quantity;
		$this->save($el);
		return $this->out->product((int) $p->product_id);
	}

	/** POST products/price {product_id | code, price}: the base price in the main currency, other prices kept. */
	public function price() {
		$p     = $this->find();
		$value = $this->priceValue();
		$main  = $this->out->mainCurrencyId();
		$db    = $this->db();
		$db->setQuery('SELECT * FROM ' . hikashop_table('price') . ' WHERE price_product_id = ' . (int) $p->product_id . ' ORDER BY price_id ASC');
		$rows  = (array) $db->loadObjectList();
		$found = false;
		foreach ($rows as $row) {
			$plain = ( ! isset($row->price_access) || in_array((string) $row->price_access, array( '', 'all' ), true) )
				&& empty($row->price_users) && empty($row->price_zone_id);
			if (! $found && (int) $row->price_currency_id === $main && (int) $row->price_min_quantity <= 1 && $plain) {
				$row->price_value = $value;
				$found            = true;
			}
		}
		if (! $found) {
			$po                     = new \stdClass();
			$po->price_value        = $value;
			$po->price_currency_id  = $main;
			$po->price_min_quantity = 0;
			$po->price_access       = 'all';
			$rows[]                 = $po;
		}
		$el               = new \stdClass();
		$el->product_id   = (int) $p->product_id;
		$el->product_type = $p->product_type;
		$el->prices       = $rows;
		$this->save($el);
		return $this->out->product((int) $p->product_id);
	}

	private function priceValue() {
		$raw = $this->request->get('price');
		if (! is_numeric(str_replace(',', '.', (string) $raw)) || (float) str_replace(',', '.', (string) $raw) < 0) {
			ApiError::raise('The price must be a number of 0 or more.', 400, 'invalid_price');
		}
		return (float) str_replace(',', '.', (string) $raw);
	}

	/** The product of product_id, or of code (variants included). */
	private function find() {
		$db = $this->db();
		if ($this->request->has('product_id')) {
			$db->setQuery('SELECT * FROM ' . hikashop_table('product') . ' WHERE product_id = ' . $this->request->int('product_id'));
		} elseif ($this->request->has('code')) {
			$db->setQuery('SELECT * FROM ' . hikashop_table('product') . ' WHERE product_code = ' . $this->q($this->request->str('code')));
		} else {
			ApiError::raise('Send product_id or code.');
		}
		$p = $db->loadObject();
		if (empty($p)) {
			ApiError::notFound('Product');
		}
		return $p;
	}

	/** Through the product class, so HikaShop's own events and checks run. */
	private function save($el) {
		$productClass = hikashop_get('class.product');
		if (! empty($el->product_name) && empty($el->product_id)) {
			$productClass->addAlias($el);
			if (! empty($el->alias)) {
				$el->product_alias = $el->alias;
			}
			unset($el->alias);
		}
		$id = (int) $productClass->save($el);
		if ($id <= 0) {
			return 0;
		}
		if (isset($el->categories)) {
			$productClass->updateCategories($el, $id);
		}
		if (isset($el->prices)) {
			$productClass->updatePrices($el, $id);
		}
		return $id;
	}

	/** A product code derived from the name, free in the shop (product_code is unique). */
	private function freeCode($name) {
		$base = strtolower(trim(preg_replace('#[^a-z0-9]+#i', '-', $name), '-'));
		if ('' === $base) {
			$base = 'product';
		}
		$db   = $this->db();
		$code = $base;
		for ($i = 2; $i < 1000; $i++) {
			$db->setQuery('SELECT product_id FROM ' . hikashop_table('product') . ' WHERE product_code = ' . $this->q($code));
			if ((int) $db->loadResult() <= 0) {
				return $code;
			}
			$code = $base . '-' . $i;
		}
		return $base . '-' . time();
	}
}
