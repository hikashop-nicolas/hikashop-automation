<?php
/**
 * Every route over HTTP against a shop with one of the plugins installed, with
 * webhooks delivered to tests/receiver.php. Writes products, a customer, a
 * coupon and an order status: run it on a test shop only. The plugin's "Allow
 * local webhook URLs" setting must be on.
 *
 *   php -S 127.0.0.1:8099 tests/receiver.php &
 *   php tests/smoke.php <api url> <key> [receiver url]
 */
if ($argc < 3) {
	fwrite(STDERR, "usage: php tests/smoke.php <api url> <key> [http://127.0.0.1:8099]\n");
	exit(2);
}
$base     = rtrim($argv[1], '/');
$key      = $argv[2];
$receiver = rtrim(isset($argv[3]) ? $argv[3] : 'http://127.0.0.1:8099', '/');
$run      = substr((string) time(), -6);
$failed   = 0;
$passed   = 0;

function call($method, $path, $body = null, $auth = true) {
	global $base, $key;
	if (strpos($base, 'rest_route=') !== false) {
		$parts = explode('?', $path, 2);
		$url   = $base . '/' . $parts[0] . (isset($parts[1]) ? '&' . $parts[1] : '');
	} else {
		$url = $base . '/' . $path;
	}
	$h = array('Content-Type: application/json', 'Accept: application/json');
	if ($auth) {
		$h[] = 'X-Api-Key: ' . $key;
	}
	$ch = curl_init($url);
	curl_setopt_array($ch, array(CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $h, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60));
	if ($body !== null) {
		curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
	}
	$raw = (string) curl_exec($ch);
	return array((int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE), json_decode($raw, true), $raw);
}

function ok($name, $cond, $detail = '') {
	global $failed, $passed;
	if ($cond) {
		$passed++;
		echo "  PASS $name\n";
	} else {
		$failed++;
		echo "  FAIL $name  " . substr(is_string($detail) ? $detail : json_encode($detail), 0, 500) . "\n";
	}
}

function received($event = null) {
	$out = array();
	foreach (file(__DIR__ . '/received.jsonl', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: array() as $line) {
		$r = json_decode($line, true);
		if ($event === null || $r['event'] === $event) {
			$out[] = $r;
		}
	}
	return $out;
}

/** Wait for a delivery (they go out at the end of the request, or on the next API call). */
function waitFor($event, $match) {
	for ($i = 0; $i < 20; $i++) {
		foreach (received($event) as $r) {
			if ($match($r['body']['data'])) {
				return $r;
			}
		}
		usleep(250000);
		if ($i === 8) {
			call('GET', 'me'); // flushes due retries
		}
	}
	return null;
}

file_get_contents($receiver . '/?reset');

echo "auth\n";
list($s) = call('GET', 'me', null, false);
ok('no key: 401', $s === 401, $s);
list($s, $me) = call('GET', 'me');
ok('me', $s === 200 && !empty($me['site_name']) && in_array('order.paid', $me['events'], true), $me);
echo '  (' . $me['cms'] . ', HikaShop ' . $me['hikashop_version'] . ' ' . $me['hikashop_edition'] . ', plugin ' . $me['plugin_version'] . ")\n";
list($s) = call('GET', 'nowhere');
ok('unknown route: 404', $s === 404, $s);

echo "webhooks\n";
list($s, $events) = call('GET', 'events');
ok('events', $s === 200 && count($events) === 7, $events);
list($s, $bad) = call('POST', 'webhooks', array('event' => 'order.nope', 'url' => $receiver . '/x'));
ok('unknown event refused', $s === 400, $bad);
$secrets = array();
$hooks   = array();
foreach ($events as $e) {
	$body = array('event' => $e['key'], 'url' => $receiver . '/' . $e['key']);
	list($s, $h) = call('POST', 'webhooks', $body);
	ok('subscribe ' . $e['key'], $s === 201 && !empty($h['id']) && strlen($h['secret']) === 48, $h);
	$secrets[$h['id']]  = $h['secret'];
	$hooks[$e['key']]   = $h['id'];
}
list($s, $h) = call('POST', 'webhooks', array('event' => 'order.status_changed', 'url' => $receiver . '/filtered', 'filters' => array('status' => 'nostatus')));
$secrets[$h['id']] = $h['secret'];
$filtered          = $h['id'];
file_put_contents(__DIR__ . '/secrets.json', json_encode($secrets));
list($s, $list) = call('GET', 'webhooks');
ok('list', $s === 200 && count($list) >= 8 && !isset($list[0]['secret']), $list);
list($s, $one) = call('GET', 'webhooks/' . $hooks['order.paid']);
ok('get one', $s === 200 && $one['event'] === 'order.paid', $one);

echo "samples\n";
foreach ($events as $e) {
	list($s, $sample) = call('GET', 'samples/' . $e['key']);
	ok('sample ' . $e['key'], $s === 200 && is_array($sample), $sample);
}

echo "products\n";
$code = 'HKA-' . $run;
list($s, $p) = call('POST', 'products', array('name' => 'Automation test ' . $run, 'code' => $code, 'price' => '12.50', 'stock' => 10, 'description' => '<p>Made by the <b>smoke</b> test</p>'));
ok('create', $s === 201 && $p['code'] === $code && $p['price'] == 12.5 && $p['stock'] === 10 && $p['description'] === 'Made by the smoke test', $p);
$pid = isset($p['id']) ? $p['id'] : 0;
list($s, $dup) = call('POST', 'products', array('name' => 'dup', 'code' => $code));
ok('duplicate code: 409', $s === 409, $dup);
$r = waitFor('product.created', function ($d) use ($pid) { return $d['id'] === $pid; });
ok('webhook product.created, signed', $r && $r['valid'] === true && $r['body']['data']['code'] === $code, $r);
list($s, $found) = call('GET', 'products?code=' . $code);
ok('find by code', $s === 200 && count($found) === 1 && $found[0]['id'] === $pid, $found);
list($s, $p) = call('POST', 'products/stock', array('code' => $code, 'stock' => 3));
ok('stock set 3', $s === 200 && $p['stock'] === 3, $p);
$r = waitFor('product.low_stock', function ($d) use ($pid) { return $d['id'] === $pid; });
ok('webhook product.low_stock', $r && $r['body']['data']['stock'] === 3 && $r['body']['data']['threshold'] === 5, $r);
list($s, $p) = call('POST', 'products/stock', array('product_id' => $pid, 'stock' => 1, 'mode' => 'subtract'));
ok('stock subtract 1', $s === 200 && $p['stock'] === 2, $p);
usleep(500000);
ok('low_stock fires once', count(array_filter(received('product.low_stock'), function ($r) use ($pid) { return $r['body']['data']['id'] === $pid; })) === 1);
list($s, $p) = call('POST', 'products/stock', array('product_id' => $pid, 'stock' => 20, 'mode' => 'add'));
ok('stock add 20', $s === 200 && $p['stock'] === 22, $p);
list($s, $p) = call('POST', 'products/price', array('code' => $code, 'price' => 15));
ok('price 15', $s === 200 && $p['price'] == 15, $p);
list($s, $miss) = call('POST', 'products/stock', array('code' => 'NOPE-' . $run, 'stock' => 1));
ok('unknown code: 404', $s === 404, $miss);
list($s, $cats) = call('GET', 'categories');
ok('categories', $s === 200 && is_array($cats), $cats);

echo "customers\n";
$email = 'hka' . $run . '@example.com';
list($s, $c) = call('POST', 'customers', array('email' => $email, 'first_name' => 'Ada', 'last_name' => 'Test', 'city' => 'Lyon', 'country' => 'FR'));
ok('create', $s === 201 && $c['created'] === true && $c['first_name'] === 'Ada' && $c['address']['country_code'] === 'FR', $c);
$cid = isset($c['id']) ? $c['id'] : 0;
list($s, $c) = call('POST', 'customers', array('email' => $email, 'city' => 'Paris'));
ok('update by email', $s === 200 && $c['created'] === false && $c['id'] === $cid && $c['address']['city'] === 'Paris' && $c['first_name'] === 'Ada', $c);
$r = waitFor('customer.created', function ($d) use ($cid) { return $d['id'] === $cid; });
ok('webhook customer.created', $r !== null, $r);
list($s, $found) = call('GET', 'customers?email=' . urlencode($email));
ok('find by email', $s === 200 && count($found) === 1, $found);
list($s, $bad) = call('POST', 'customers', array('email' => 'not-an-email'));
ok('bad email: 400', $s === 400, $bad);

echo "coupons\n";
list($s, $cp) = call('POST', 'coupons', array('code' => 'HKA' . $run, 'kind' => 'percent', 'value' => 10, 'ends_at' => gmdate('Y-m-d', time() + 86400 * 30)));
ok('create', $s === 201 && $cp['code'] === 'HKA' . $run && $cp['value'] == 10 && $cp['ends_at'] !== null, $cp);
$r = waitFor('coupon.created', function ($d) use ($cp) { return isset($cp['id']) && $d['id'] === $cp['id']; });
ok('webhook coupon.created', $r !== null, $r);
list($s, $cp2) = call('POST', 'coupons', array('kind' => 'flat', 'value' => 5));
ok('create with a generated code', $s === 201 && strlen($cp2['code']) === 10 && $cp2['kind'] === 'flat', $cp2);
list($s, $found) = call('GET', 'coupons?code=HKA' . $run);
ok('find by code', $s === 200 && count($found) === 1, $found);

echo "orders\n";
list($s, $orders) = call('GET', 'orders?limit=2');
ok('list', $s === 200 && is_array($orders), $orders);
if (!empty($orders)) {
	$o = $orders[0];
	ok('order shape', isset($o['number'], $o['items'], $o['total'], $o['currency']) && $o['created_at'] !== null, $o);
	list($s, $one) = call('GET', 'orders/' . $o['id']);
	ok('get one', $s === 200 && $one['id'] === $o['id'], $one);
	list($s, $found) = call('GET', 'orders?search=' . urlencode($o['number']));
	ok('search by number', $s === 200 && count($found) >= 1 && $found[0]['id'] === $o['id'], $found);
	list($s, $statuses) = call('GET', 'order-statuses');
	ok('statuses', $s === 200 && count($statuses) >= 3, $statuses);
	$target = $o['status'] === 'confirmed' ? 'shipped' : 'confirmed';
	list($s, $after) = call('POST', 'orders/' . $o['id'] . '/status', array('status' => $target, 'notify' => false, 'comment' => 'smoke test'));
	ok('status -> ' . $target, $s === 200 && $after['status'] === $target, $after);
	$r = waitFor('order.status_changed', function ($d) use ($o, $target) { return $d['id'] === $o['id'] && $d['status'] === $target; });
	ok('webhook order.status_changed with previous_status', $r && $r['body']['data']['previous_status'] === $o['status'] && $r['valid'] === true, $r);
	ok('status filter skips other statuses', count(array_filter(received(), function ($r) { return $r['path'] === '/filtered'; })) === 0);
	list($s, $bad) = call('POST', 'orders/' . $o['id'] . '/status', array('status' => 'nostatus'));
	ok('unknown status: 400', $s === 400, $bad);
	call('POST', 'orders/' . $o['id'] . '/status', array('status' => $o['status']));
}

echo "410 and cleanup\n";
list($s, $gone) = call('POST', 'webhooks', array('event' => 'coupon.created', 'url' => $receiver . '/gone'));
call('POST', 'coupons', array('kind' => 'percent', 'value' => 1));
usleep(800000);
list($s) = call('GET', 'webhooks/' . $gone['id']);
ok('a 410 answer removes the subscription', $s === 404, $s);
foreach (array_merge(array_values($hooks), array($filtered)) as $id) {
	list($s) = call('DELETE', 'webhooks/' . $id);
	if ($s !== 200) {
		ok('delete ' . $id, false, $s);
	}
}
list($s, $list) = call('GET', 'webhooks');
ok('all deleted', $s === 200 && count($list) === 0, $list);
ok('every delivery signed', count(array_filter(received(), function ($r) { return $r['path'] !== '/gone' && $r['valid'] !== true; })) === 0);

echo "\n$passed passed, $failed failed\n";
exit($failed ? 1 : 0);
