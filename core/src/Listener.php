<?php
namespace HikashopAutomation;

/**
 * The HikaShop events the plugin listens to, turned into webhook deliveries.
 * Both adapters call these from their own event handlers. Nothing here may
 * break a checkout: every handler swallows its errors.
 */
class Listener {
	/** @var Platform */
	private $platform;

	public function __construct(Platform $platform) {
		$this->platform = $platform;
	}

	private function hooks() {
		return Webhooks::instance($this->platform);
	}

	private static function paidStatuses() {
		return array_filter(array_map('trim', explode(',', (string) hikashop_config()->get('invoice_order_statuses', 'confirmed,shipped'))));
	}

	public function orderCreated($order) {
		try {
			if (empty($order->order_id) || ( isset($order->order_type) && 'sale' !== $order->order_type )) {
				return;
			}
			$this->hooks()->enqueue('order.created', (int) $order->order_id);
			if (! empty($order->order_status) && in_array($order->order_status, self::paidStatuses(), true)) {
				$this->hooks()->enqueue('order.paid', (int) $order->order_id);
			}
			$this->hooks()->checkOrderStock((int) $order->order_id);
		} catch (\Throwable $e) {
			unset($e);
		}
	}

	public function orderUpdated($order) {
		try {
			if (empty($order->order_id) || empty($order->order_status) || ! isset($order->old->order_status)) {
				return;
			}
			$type = isset($order->old->order_type) ? $order->old->order_type : ( isset($order->order_type) ? $order->order_type : 'sale' );
			if ('sale' !== $type || $order->order_status === $order->old->order_status) {
				return;
			}
			$this->hooks()->enqueue(
				'order.status_changed',
				(int) $order->order_id,
				array(
					'status'          => (string) $order->order_status,
					'previous_status' => (string) $order->old->order_status,
				)
			);
			$paid = self::paidStatuses();
			if (in_array($order->order_status, $paid, true) && ! in_array($order->old->order_status, $paid, true)) {
				$this->hooks()->enqueue('order.paid', (int) $order->order_id);
			}
			$this->hooks()->checkOrderStock((int) $order->order_id);
		} catch (\Throwable $e) {
			unset($e);
		}
	}

	public function userCreated($user) {
		try {
			if (! empty($user->user_id)) {
				$this->hooks()->enqueue('customer.created', (int) $user->user_id);
			}
		} catch (\Throwable $e) {
			unset($e);
		}
	}

	public function productCreated($product) {
		try {
			if (! empty($product->product_id)) {
				if (empty($product->product_type) || 'main' === $product->product_type) {
					$this->hooks()->enqueue('product.created', (int) $product->product_id);
				}
				$this->hooks()->checkStock(array( (int) $product->product_id ));
			}
		} catch (\Throwable $e) {
			unset($e);
		}
	}

	public function productUpdated($product) {
		try {
			if (! empty($product->product_id)) {
				$this->hooks()->checkStock(array( (int) $product->product_id ));
			}
		} catch (\Throwable $e) {
			unset($e);
		}
	}

	public function discountCreated($discount) {
		try {
			if (! empty($discount->discount_type) && 'coupon' !== $discount->discount_type) {
				return;
			}
			$id = ! empty($discount->discount_id) ? (int) $discount->discount_id : 0;
			if (! $id && ! empty($discount->discount_code)) {
				// The discount class does not put the new id back on the object.
				$db = $this->platform->db();
				$db->setQuery('SELECT discount_id FROM ' . hikashop_table('discount') . ' WHERE discount_code = ' . $db->quote((string) $discount->discount_code));
				$id = (int) $db->loadResult();
			}
			if ($id) {
				$this->hooks()->enqueue('coupon.created', $id);
			}
		} catch (\Throwable $e) {
			unset($e);
		}
	}

	/** HikaShop's cron, and the WordPress cron: low-stock sweep and retries. */
	public function cron() {
		try {
			( new LowStock($this->platform) )->sweep();
			return $this->hooks()->flush(50, 40);
		} catch (\Throwable $e) {
			return array( 'error' => $e->getMessage() );
		}
	}
}
