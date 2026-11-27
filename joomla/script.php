<?php
/**
 * Installer script: creates the tables and a first API key, drops the tables on uninstall.
 */

use HikashopAutomation\Auth;
use HikashopAutomation\Schema;
use Joomla\CMS\Factory;
use Joomla\Registry\Registry;

class PlgSystemHikashopautomationInstallerScript {

	public function postflight($type, $parent) {
		if ('uninstall' === $type) {
			return true;
		}
		require_once __DIR__ . '/core/autoload.php';
		$db = Factory::getDbo();
		Schema::install($db);
		$query = $db->getQuery(true)
			->select(array( 'extension_id', 'params' ))
			->from('#__extensions')
			->where('type = ' . $db->quote('plugin'))
			->where('folder = ' . $db->quote('system'))
			->where('element = ' . $db->quote('hikashopautomation'));
		$db->setQuery($query);
		$ext = $db->loadObject();
		if ($ext) {
			$params = new Registry($ext->params);
			$fields = array();
			if (strlen((string) $params->get('api_key', '')) < 20) {
				$params->set('api_key', Auth::newKey());
				$fields[] = 'params = ' . $db->quote($params->toString());
			}
			if ('install' === $type) {
				$fields[] = 'enabled = 1';
			}
			if ($fields) {
				$db->setQuery('UPDATE #__extensions SET ' . implode(', ', $fields) . ' WHERE extension_id = ' . (int) $ext->extension_id);
				$db->execute();
			}
		}
		return true;
	}

	public function uninstall($parent) {
		require_once JPATH_PLUGINS . '/system/hikashopautomation/core/autoload.php';
		Schema::uninstall(Factory::getDbo());
		return true;
	}
}
