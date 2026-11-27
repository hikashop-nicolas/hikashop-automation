<?php
/**
 * Plugin Check's code rules on each built WordPress package, with its own text
 * domain and prefixes (they differ per package). Run after build/build.php.
 */
$root = dirname(__DIR__);
$code = 0;
foreach (array('zapier' => 'Zapier', 'make' => 'Make', 'n8n' => 'N8n') as $n => $N) {
	$dir = "$root/dist/wp/hikashop-$n";
	if (!is_dir($dir)) {
		continue;
	}
	$cmd = escapeshellarg("$root/vendor/bin/phpcs") . ' --standard=' . escapeshellarg("$root/build/plugin-check.xml")
		. ' --extensions=php -s --runtime-set text_domain hikashop-' . $n
		. ' --runtime-set prefixes ' . escapeshellarg("hikashop_$n,Hikashop$N,HIKASHOP_" . strtoupper($n)) . ' ' . escapeshellarg($dir);
	echo "== hikashop-$n\n";
	passthru($cmd, $rc);
	$code = max($code, $rc);
}
exit($code);
