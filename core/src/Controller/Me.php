<?php
namespace HikashopAutomation\Controller;

use HikashopAutomation\Controller;
use HikashopAutomation\Events;

/** GET me: the connection test of the automation platforms, and the label of the connection. */
class Me extends Controller {

	public function show() {
		$config = hikashop_config();
		return array(
			'site_name'         => $this->platform->siteName(),
			'site_url'          => $this->platform->siteUrl(),
			'cms'               => $this->platform->name(),
			'hikashop_version'  => (string) $config->get('version', ''),
			'hikashop_edition'  => (string) $config->get('level', ''),
			'plugin_version'    => $this->platform->version(),
			'currency'          => $this->out->currencyCode($this->out->mainCurrencyId()),
			'events'            => array_keys(Events::all()),
		);
	}
}
