<?php
/**
 * Builds the three plugins from one source, each for Joomla and WordPress:
 *   dist/plg_system_hikashop{zapier,make,n8n}.zip   Joomla
 *   dist/hikashop-{zapier,make,n8n}.zip             WordPress
 *   dist/plg_system_hikashop{...}.xml               Joomla update files
 *   dist/SHA256SUMS
 *
 * Each package gets its own copy of the core under its own namespace, route,
 * tables, option and slug (the "automation" names of the source are replaced),
 * so two of them on one site never clash.
 *
 *   php build/build.php [zapier|make|n8n ...]
 */

$root    = dirname(__DIR__);
$version = trim(file_get_contents($root . '/VERSION'));
$date    = gmdate('Y-m-d');
$repo    = 'hikashop-nicolas/hikashop-automation';

if (!preg_match('/^\d+\.\d+\.\d+$/', $version)) {
	fwrite(STDERR, "VERSION is not x.y.z: $version\n");
	exit(1);
}

$packages = array(
	'zapier' => array('platform' => 'Zapier', 'Name' => 'Zapier', 'name' => 'zapier'),
	'make'   => array('platform' => 'Make', 'Name' => 'Make', 'name' => 'make'),
	'n8n'    => array('platform' => 'n8n', 'Name' => 'N8n', 'name' => 'n8n'),
);
$only = array_slice($argv, 1);
if ($only) {
	$packages = array_intersect_key($packages, array_flip($only));
}

/** The source's "automation" names, as this package's names. Longest first. */
function renames(array $p) {
	$n = $p['name'];
	return array(
		'HikaShop Automation' => 'HikaShop for ' . $p['platform'],
		'HikashopAutomation'  => 'Hikashop' . $p['Name'],
		'HIKASHOPAUTOMATION'  => 'HIKASHOP' . strtoupper($n),
		'Hikashopautomation'  => 'Hikashop' . $n,
		'hikashopautomation'  => 'hikashop' . $n,
		'HIKASHOP_AUTOMATION' => 'HIKASHOP_' . strtoupper($n),
		'hikashop_automation' => 'hikashop_' . $n,
		'hikashop-automation' => 'hikashop-' . $n,
		'{__PLATFORM__}'      => $p['platform'],
	);
}

/** Insert the guard after the opening tag, the file's docblock, namespace and use lines. */
function guarded($php, $guard, $name) {
	if (strpos($php, 'WP_UNINSTALL_PLUGIN') !== false) {
		return $php;
	}
	$tokens = token_get_all($php);
	$offset = 0;
	$after  = 0;
	$depth  = 0;
	$code   = false;
	foreach ($tokens as $t) {
		$text = is_array($t) ? $t[1] : $t;
		$id   = is_array($t) ? $t[0] : null;
		$offset += strlen($text);
		if (in_array($id, array(T_OPEN_TAG, T_WHITESPACE, T_DOC_COMMENT, T_COMMENT), true)) {
			if ($id !== T_WHITESPACE && !$code) {
				$after = $offset;
			}
			continue;
		}
		if ($id === T_NAMESPACE || $id === T_USE || $depth > 0) {
			$code  = true;
			$depth = ($text === ';') ? 0 : 1;
			if ($text === ';') {
				$after = $offset;
			}
			continue;
		}
		break;
	}
	if ($after === 0) {
		fwrite(STDERR, "no place for the guard in $name\n");
		exit(1);
	}
	return substr($php, 0, $after) . "\n\n" . $guard . "\n" . substr($php, $after);
}

function licensed($php, $version, $title) {
	$notice = "/**\n * @package   $title\n * @version   $version\n * @copyright (C) 2026 Hikari Software\n * @license   GNU General Public License version 2 or later; see LICENSE.txt\n */\n";
	return preg_replace('/^<\?php\s*\n/', "<?php\n" . $notice, $php, 1);
}

function files($dir) {
	$out = array();
	$it  = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
	foreach ($it as $f) {
		$out[] = $f->getPathname();
	}
	sort($out);
	return $out;
}

function rrmdir($dir) {
	if (!is_dir($dir)) {
		return;
	}
	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) {
		$f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
	}
	rmdir($dir);
}

@mkdir($root . '/dist');
rrmdir($root . '/dist/wp');
$sums = '';
foreach ($packages as $key => $p) {
	$map    = renames($p);
	$title  = 'HikaShop for ' . $p['platform'];
	$builds = array(
		'joomla' => array(
			'zip'    => 'plg_system_hikashop' . $p['name'] . '.zip',
			'folder' => '',
			'guard'  => "\\defined('_JEXEC') or die;",
			'parts'  => array('joomla' => '', 'core' => 'core', 'LICENSE.txt' => 'LICENSE.txt'),
		),
		'wordpress' => array(
			'zip'    => 'hikashop-' . $p['name'] . '.zip',
			'folder' => 'hikashop-' . $p['name'] . '/',
			'guard'  => "defined( 'ABSPATH' ) || exit;",
			'parts'  => array('wordpress' => '', 'core' => 'core', 'LICENSE.txt' => 'LICENSE.txt'),
		),
	);
	foreach ($builds as $cms => $b) {
		$zipPath = $root . '/dist/' . $b['zip'];
		@unlink($zipPath);
		$zip = new ZipArchive();
		if ($zip->open($zipPath, ZipArchive::CREATE) !== true) {
			fwrite(STDERR, "cannot write $zipPath\n");
			exit(1);
		}
		$count = 0;
		foreach ($b['parts'] as $src => $dest) {
			$srcPath = $root . '/' . $src;
			$list    = is_dir($srcPath) ? files($srcPath) : array($srcPath);
			foreach ($list as $file) {
				$rel  = is_dir($srcPath) ? substr($file, strlen($srcPath) + 1) : '';
				$path = $b['folder'] . ltrim($dest . ($rel !== '' ? ($dest !== '' ? '/' : '') . $rel : ''), '/');
				$path = strtr($path, $map);
				$body = file_get_contents($file);
				$body = str_replace(array('{__VERSION__}', '{__DATE__}', '{__REPO__}'), array($version, $date, $repo), $body);
				$body = strtr($body, $map);
				if (substr($file, -4) === '.php') {
					$body = licensed($body, $version, $title);
					$body = guarded($body, $b['guard'], $file);
				}
				$zip->addFromString($path, $body);
				if ($cms === 'wordpress') {
					$out = $root . '/dist/wp/' . $path;
					@mkdir(dirname($out), 0777, true);
					file_put_contents($out, $body);
				}
				$count++;
			}
		}
		$zip->close();
		printf("%s: %d files\n", $b['zip'], $count);
		$sums .= hash_file('sha256', $zipPath) . '  ' . $b['zip'] . "\n";
	}

	$element = 'hikashop' . $p['name'];
	$jzip    = 'plg_system_' . $element . '.zip';
	$xml     = <<<XML
<?xml version="1.0" encoding="utf-8"?>
<updates>
	<update>
		<name>System - $title</name>
		<description>$title</description>
		<element>$element</element>
		<type>plugin</type>
		<folder>system</folder>
		<client>site</client>
		<version>$version</version>
		<infourl title="$title">https://github.com/$repo/releases/tag/v$version</infourl>
		<downloads>
			<downloadurl type="full" format="zip">https://github.com/$repo/releases/download/v$version/$jzip</downloadurl>
		</downloads>
		<sha256>%SHA%</sha256>
		<tags>
			<tag>stable</tag>
		</tags>
		<targetplatform name="joomla" version="(4|5|6)\..*" />
		<php_minimum>7.4</php_minimum>
	</update>
</updates>

XML;
	$xmlName = 'plg_system_' . $element . '.xml';
	file_put_contents($root . '/dist/' . $xmlName, str_replace('%SHA%', hash_file('sha256', $root . '/dist/' . $jzip), $xml));
	$sums .= hash_file('sha256', $root . '/dist/' . $xmlName) . '  ' . $xmlName . "\n";
}
file_put_contents($root . '/dist/SHA256SUMS', $sums);
echo "version $version\n";
