<?php
namespace HikashopAutomation;

/**
 * Maps (method, path) to a controller action. A captured segment goes into the
 * request as 'id' when numeric, else as 'key'. handle() never exits: it returns
 * the HTTP status and the JSON body, and the platform sends them.
 */
class Router {

	private static function routes() {
		return array(
			array( 'GET', '#^me$#', 'Me', 'show' ),
			array( 'GET', '#^events$#', 'Hooks', 'events' ),
			array( 'GET', '#^webhooks$#', 'Hooks', 'index' ),
			array( 'POST', '#^webhooks$#', 'Hooks', 'create' ),
			array( 'GET', '#^webhooks/(\d+)$#', 'Hooks', 'show' ),
			array( 'DELETE', '#^webhooks/(\d+)$#', 'Hooks', 'delete' ),
			array( 'POST', '#^webhooks/(\d+)/delete$#', 'Hooks', 'delete' ),
			array( 'GET', '#^samples/([a-z_.]+)$#', 'Hooks', 'sample' ),
			array( 'GET', '#^orders$#', 'Orders', 'index' ),
			array( 'GET', '#^orders/(\d+)$#', 'Orders', 'show' ),
			array( 'POST', '#^orders/(\d+)/status$#', 'Orders', 'status' ),
			array( 'GET', '#^order-statuses$#', 'Orders', 'statuses' ),
			array( 'GET', '#^customers$#', 'Customers', 'index' ),
			array( 'GET', '#^customers/(\d+)$#', 'Customers', 'show' ),
			array( 'POST', '#^customers$#', 'Customers', 'upsert' ),
			array( 'GET', '#^products$#', 'Products', 'index' ),
			array( 'GET', '#^products/(\d+)$#', 'Products', 'show' ),
			array( 'POST', '#^products$#', 'Products', 'create' ),
			array( 'POST', '#^products/stock$#', 'Products', 'stock' ),
			array( 'POST', '#^products/price$#', 'Products', 'price' ),
			array( 'GET', '#^categories$#', 'Products', 'categories' ),
			array( 'GET', '#^coupons$#', 'Coupons', 'index' ),
			array( 'POST', '#^coupons$#', 'Coupons', 'create' ),
		);
	}

	/**
	 * Authenticate and dispatch one request.
	 *
	 * @return array{0:int,1:array} The HTTP status and the JSON body.
	 */
	public static function handle(Platform $platform, Request $request) {
		try {
			Auth::authenticate($request, $platform);
			$result = self::dispatch($platform, $request);
			return array( isset($result['_status']) ? (int) $result['_status'] : 200, self::clean($result) );
		} catch (ApiError $e) {
			return array( $e->status(), $e->body() );
		} catch (\Throwable $e) {
			$error = ApiError::because('The shop could not process this request: ' . $e->getMessage(), 500, 'server_error');
			return array( $error->status(), $error->body() );
		}
	}

	private static function clean($result) {
		if (is_array($result)) {
			unset($result['_status']);
		}
		return $result;
	}

	private static function dispatch(Platform $platform, Request $request) {
		foreach (self::routes() as $route) {
			list($method, $pattern, $name, $action) = $route;
			if ($request->method !== $method || ! preg_match($pattern, $request->path, $m)) {
				continue;
			}
			if (isset($m[1])) {
				if (ctype_digit($m[1])) {
					$request->setParam('id', (int) $m[1]);
				} else {
					$request->setParam('key', $m[1]);
				}
			}
			$class   = __NAMESPACE__ . '\\Controller\\' . $name;
			$handler = new $class($request, $platform);
			$result  = $handler->$action();
			// Deliveries waiting for a retry go out at the end of any API call.
			Webhooks::instance($platform)->wantFlush();
			return $result;
		}
		ApiError::raise('No route for ' . $request->method . ' ' . $request->path, 404, 'not_found');
	}
}
