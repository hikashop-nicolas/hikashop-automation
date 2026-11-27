<?php
/**
 * HikaShop Automation, the Joomla plugin.
 *
 * Answers the {__PLATFORM__} app at https://<site>/hikashop-automation/v1/...
 * (caught in onAfterInitialise, before SEF or language redirects) and turns
 * HikaShop events into webhook deliveries.
 */

use HikashopAutomation\Auth;
use HikashopAutomation\Joomla\JoomlaPlatform;
use HikashopAutomation\Listener;
use HikashopAutomation\Router;
use HikashopAutomation\Webhooks;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Registry\Registry;

class PlgSystemHikashopautomation extends CMSPlugin {
	/** Load the plugin's language for its settings page. */
	protected $autoloadLanguage = true;

	const PREFIX = '/hikashop-automation/v1';

	/** @var JoomlaPlatform|null */
	private $platform;

	private function boot() {
		if (null !== $this->platform) {
			return $this->platform;
		}
		$helper = JPATH_ADMINISTRATOR . '/components/com_hikashop/helpers/helper.php';
		if (! is_file($helper)) {
			return null;
		}
		require_once $helper;
		require_once __DIR__ . '/core/autoload.php';
		require_once __DIR__ . '/src/JoomlaPlatform.php';
		$this->platform = new JoomlaPlatform($this->params);
		return $this->platform;
	}

	public function onAfterInitialise() {
		$app  = Factory::getApplication();
		$path = (string) parse_url((string) $app->getInput()->server->getString('REQUEST_URI', ''), PHP_URL_PATH);
		$pos  = strpos($path, self::PREFIX);
		if (false === $pos) {
			return;
		}
		$rest = substr($path, $pos + strlen(self::PREFIX));
		if ('' !== $rest && '/' !== $rest[0]) {
			return;
		}
		$platform = $this->boot();
		if (! $platform) {
			return;
		}
		$request = $platform->request(rawurldecode(trim($rest, '/')));
		list($status, $body) = Router::handle($platform, $request);
		$platform->send($status, $body);
	}

	public function onAfterOrderCreate(&$order, &$send_email) {
		if ($this->boot()) {
			( new Listener($this->platform) )->orderCreated($order);
		}
	}

	public function onAfterOrderUpdate(&$order, &$send_email) {
		if ($this->boot()) {
			( new Listener($this->platform) )->orderUpdated($order);
		}
	}

	public function onAfterUserCreate(&$element) {
		if ($this->boot()) {
			( new Listener($this->platform) )->userCreated($element);
		}
	}

	public function onAfterProductCreate(&$element) {
		if ($this->boot()) {
			( new Listener($this->platform) )->productCreated($element);
		}
	}

	public function onAfterProductUpdate(&$element) {
		if ($this->boot()) {
			( new Listener($this->platform) )->productUpdated($element);
		}
	}

	public function onAfterDiscountCreate(&$element) {
		if ($this->boot()) {
			( new Listener($this->platform) )->discountCreated($element);
		}
	}

	public function onHikashopCronTrigger(&$messages) {
		if ($this->boot()) {
			$r = ( new Listener($this->platform) )->cron();
			if (! empty($r['sent']) || ! empty($r['failed'])) {
				$messages[] = 'HikaShop Automation: ' . (int) $r['sent'] . ' webhook(s) sent, ' . (int) $r['failed'] . ' failed';
			}
		}
	}

	/** The settings page shows the API URL and the subscriptions. */
	public function onContentPrepareForm($form, $data) {
		if (! $form || 'com_plugins.plugin' !== $form->getName()) {
			return;
		}
		$element = is_object($data) ? ( isset($data->element) ? $data->element : '' ) : ( isset($data['element']) ? $data['element'] : '' );
		if ('hikashopautomation' !== $element || ! $this->boot()) {
			return;
		}
		$rows = array();
		try {
			$rows = Webhooks::instance($this->platform)->all();
		} catch (\Throwable $e) {
			unset($e);
		}
		$form->setFieldAttribute('endpoint_note', 'description', JoomlaPlatform::settingsHtml($rows), 'params');
	}

	/** An empty API key gets a new one on save. */
	public function onExtensionBeforeSave($context, $table, $isNew) {
		if ('com_plugins.plugin' !== $context || ! isset($table->element) || 'hikashopautomation' !== $table->element) {
			return;
		}
		$params = new Registry($table->params);
		if (strlen((string) $params->get('api_key', '')) < 20) {
			require_once __DIR__ . '/core/autoload.php';
			$params->set('api_key', Auth::newKey());
			$table->params = $params->toString();
		}
	}
}
