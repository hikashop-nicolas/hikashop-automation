<?php
namespace HikashopAutomation;

/** The events an automation can subscribe to. */
class Events {

	public static function all() {
		return array(
			'order.created'        => array( 'New order', 'A customer placed an order, whatever its payment status.' ),
			'order.paid'           => array( 'Order paid', 'An order entered one of the statuses HikaShop counts as paid (the invoice statuses of the configuration).' ),
			'order.status_changed' => array( 'Order status changed', 'The status of an order changed. Optional filter: status, the new status.' ),
			'customer.created'     => array( 'New customer', 'A customer account was created (registration, guest checkout or backend).' ),
			'product.created'      => array( 'New product', 'A product was created.' ),
			'product.low_stock'    => array( 'Product low stock', 'The stock of a product fell to the low-stock threshold of the plugin settings or below.' ),
			'coupon.created'       => array( 'New coupon', 'A coupon was created.' ),
		);
	}

	public static function exists($event) {
		$all = self::all();
		return isset($all[ (string) $event ]);
	}

	/** The kind of record an event carries. */
	public static function resource($event) {
		return substr((string) $event, 0, (int) strpos((string) $event, '.'));
	}
}
