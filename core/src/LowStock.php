<?php
namespace HikashopAutomation;

/**
 * product.low_stock: fired once when a product's stock falls to the threshold
 * or below, and again only after it went back above it. HikaShop has no stock
 * event, so the products of orders and product saves are checked at the end of
 * the request, and a cron sweep catches the rest.
 */
class LowStock {
	/** @var Platform */
	private $platform;

	public function __construct(Platform $platform) {
		$this->platform = $platform;
	}

	public static function threshold(Platform $platform) {
		return max(0, (int) $platform->setting('low_stock_threshold', 5));
	}

	/** Check these products. */
	public function check(array $ids) {
		$ids = array_filter(array_map('intval', $ids));
		if (empty($ids) || ! Webhooks::instance($this->platform)->forEvent('product.low_stock')) {
			return;
		}
		$this->run(' AND p.product_id IN (' . implode(',', $ids) . ')');
	}

	/** Check every product (cron). */
	public function sweep() {
		if (! Webhooks::instance($this->platform)->forEvent('product.low_stock')) {
			return;
		}
		$this->run('');
	}

	private function run($where) {
		$db        = $this->platform->db();
		$threshold = self::threshold($this->platform);
		$stock     = '#__hikashop_automation_stock';
		// Products at or under the threshold, not notified yet.
		$db->setQuery(
			'SELECT p.product_id, p.product_quantity FROM ' . hikashop_table('product') . ' AS p LEFT JOIN ' . $stock . ' AS s ON s.stock_product_id = p.product_id'
			. ' WHERE s.stock_product_id IS NULL AND p.product_quantity >= 0 AND p.product_quantity <= ' . $threshold . " AND p.product_type IN ('main', 'variant')" . $where,
			0,
			200
		);
		foreach ((array) $db->loadObjectList() as $p) {
			$db->setQuery('INSERT IGNORE INTO ' . $stock . ' (stock_product_id, stock_notified) VALUES (' . (int) $p->product_id . ', ' . time() . ')');
			$db->execute();
			if ((int) $db->getAffectedRows() === 1) {
				Webhooks::instance($this->platform)->enqueue(
					'product.low_stock',
					(int) $p->product_id,
					array( 'threshold' => $threshold )
				);
			}
		}
		// Back above the threshold (or unlimited): may fire again next time.
		$db->setQuery(
			'DELETE s FROM ' . $stock . ' AS s INNER JOIN ' . hikashop_table('product') . ' AS p ON p.product_id = s.stock_product_id'
			. ' WHERE (p.product_quantity < 0 OR p.product_quantity > ' . $threshold . ')' . $where
		);
		$db->execute();
	}
}
