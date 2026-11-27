<?php
namespace HikashopAutomation\Joomla;

use HikashopAutomation\Platform;
use HikashopAutomation\Request;
use HikashopAutomation\Serializer;
use Joomla\CMS\Factory;
use Joomla\CMS\Http\HttpFactory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Mail\MailHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\Registry\Registry;

/** The core's view of Joomla. */
class JoomlaPlatform implements Platform {
	/** @var Registry */
	private $params;

	public function __construct(Registry $params) {
		$this->params = $params;
	}

	public function request($path) {
		$input   = Factory::getApplication()->getInput();
		$headers = array();
		foreach ($input->server->getArray() as $name => $value) {
			if (0 === strpos($name, 'HTTP_')) {
				$headers[ substr($name, 5) ] = (string) $value;
			}
		}
		// Some hosts drop Authorization unless it is rewritten into REDIRECT_HTTP_AUTHORIZATION.
		$redirected = $input->server->getString('REDIRECT_HTTP_AUTHORIZATION', '');
		if ('' !== $redirected && empty($headers['AUTHORIZATION'])) {
			$headers['AUTHORIZATION'] = $redirected;
		}
		$params = $input->get->getArray();
		$body   = json_decode((string) file_get_contents('php://input'), true);
		$params = array_merge($params, is_array($body) ? $body : $input->post->getArray());
		return new Request($input->server->getString('REQUEST_METHOD', 'GET'), $path, $headers, $params);
	}

	public function send($status, $body) {
		$app = Factory::getApplication();
		while (ob_get_level() > 0) {
			ob_end_clean();
		}
		$app->setHeader('Status', (string) $status, true);
		$app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
		$app->setHeader('Cache-Control', 'no-store', true);
		$app->sendHeaders();
		echo json_encode($body);
		$app->close();
	}

	public function db() {
		return Factory::getDbo();
	}

	public function setting($key, $fallback = null) {
		return $this->params->get($key, $fallback);
	}

	public function version() {
		return '{__VERSION__}';
	}

	public function name() {
		return 'joomla';
	}

	public function siteName() {
		return (string) Factory::getApplication()->get('sitename');
	}

	public function siteUrl() {
		return rtrim(Uri::root(), '/') . '/';
	}

	public function adminUrl($ctrl, $id) {
		return $this->siteUrl() . 'administrator/index.php?option=com_hikashop&ctrl=' . rawurlencode($ctrl) . '&task=edit&cid[]=' . (int) $id;
	}

	public function httpPost($url, array $headers, $body, $timeout) {
		if (function_exists('curl_init')) {
			$lines = array();
			foreach ($headers as $k => $v) {
				$lines[] = $k . ': ' . $v;
			}
			$ch = curl_init($url);
			curl_setopt_array(
				$ch,
				array(
					CURLOPT_POST           => true,
					CURLOPT_POSTFIELDS     => $body,
					CURLOPT_HTTPHEADER     => $lines,
					CURLOPT_RETURNTRANSFER => true,
					CURLOPT_FOLLOWLOCATION => false,
					CURLOPT_TIMEOUT        => (int) $timeout,
					CURLOPT_CONNECTTIMEOUT => 5,
				)
			);
			curl_exec($ch);
			$status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
			$error  = (string) curl_error($ch);
			unset($ch);
			return array( $status, $error );
		}
		try {
			$response = HttpFactory::getHttp()->post($url, $body, $headers, $timeout);
			return array( (int) $response->code, '' );
		} catch (\Exception $e) {
			return array( 0, $e->getMessage() );
		}
	}

	public function isEmail($email) {
		return MailHelper::isEmailAddress((string) $email);
	}

	public function parseUrl($url) {
		return parse_url((string) $url);
	}

	public function plainText($html) {
		return strip_tags((string) $html);
	}

	/** The address the {__PLATFORM__} app calls. */
	public static function endpoint() {
		$sef = (bool) Factory::getApplication()->get('sef_rewrite');
		return rtrim(Uri::root(), '/') . ( $sef ? '' : '/index.php' ) . '/hikashop-automation/v1';
	}

	/** The settings page's top note: the API URL and the current subscriptions. */
	public static function settingsHtml(array $rows) {
		$h    = function ($s) {
			return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
		};
		$html = '<p>' . $h(Text::_('PLG_SYSTEM_HIKASHOPAUTOMATION_ENDPOINT_DESC')) . '</p><p><code style="user-select:all">' . $h(self::endpoint()) . '</code></p>';
		$html .= '<p><strong>' . $h(Text::_('PLG_SYSTEM_HIKASHOPAUTOMATION_WEBHOOKS')) . '</strong></p>';
		if (empty($rows)) {
			return $html . '<p>' . $h(Text::_('PLG_SYSTEM_HIKASHOPAUTOMATION_NO_WEBHOOKS')) . '</p>';
		}
		$html .= '<table class="table table-sm"><thead><tr><th>' . $h(Text::_('PLG_SYSTEM_HIKASHOPAUTOMATION_EVENT')) . '</th><th>URL</th><th>' . $h(Text::_('PLG_SYSTEM_HIKASHOPAUTOMATION_LAST_CALL')) . '</th><th>' . $h(Text::_('PLG_SYSTEM_HIKASHOPAUTOMATION_STATE')) . '</th></tr></thead><tbody>';
		foreach ($rows as $r) {
			$state = (int) $r->webhook_published === 1 ? Text::_('JENABLED') : Text::_('JDISABLED');
			if ((int) $r->webhook_failures > 0) {
				$state .= ' (' . (int) $r->webhook_failures . ' ' . Text::_('PLG_SYSTEM_HIKASHOPAUTOMATION_FAILURES') . ')';
			}
			$url   = (string) $r->webhook_url;
			$short = strlen($url) > 60 ? substr($url, 0, 57) . '...' : $url;
			$html .= '<tr><td>' . $h($r->webhook_event) . '</td><td><code>' . $h($short) . '</code></td><td>' . $h((string) Serializer::date($r->webhook_last_call)) . ( $r->webhook_last_status ? ' (HTTP ' . (int) $r->webhook_last_status . ')' : '' ) . '</td><td>' . $h($state) . '</td></tr>';
		}
		return $html . '</tbody></table>';
	}
}
