<?php
namespace HikashopAutomation;

/** Creates and drops the plugin's tables from sql/install.sql and sql/uninstall.sql. */
class Schema {

	public static function install($db) {
		self::run($db, __DIR__ . '/../sql/install.sql');
	}

	public static function uninstall($db) {
		self::run($db, __DIR__ . '/../sql/uninstall.sql');
	}

	private static function run($db, $file) {
		foreach (explode(';', (string) file_get_contents($file)) as $sql) {
			if ('' !== trim($sql)) {
				$db->setQuery($sql);
				$db->execute();
			}
		}
	}
}
