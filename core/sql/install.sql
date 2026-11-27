CREATE TABLE IF NOT EXISTS `#__hikashop_automation_webhook` (
	`webhook_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
	`webhook_event` varchar(64) NOT NULL DEFAULT '',
	`webhook_url` varchar(2048) NOT NULL DEFAULT '',
	`webhook_secret` varchar(64) NOT NULL DEFAULT '',
	`webhook_filters` text NULL,
	`webhook_published` tinyint(1) NOT NULL DEFAULT 1,
	`webhook_created` int(10) unsigned NOT NULL DEFAULT 0,
	`webhook_last_call` int(10) unsigned NOT NULL DEFAULT 0,
	`webhook_last_status` int(10) NOT NULL DEFAULT 0,
	`webhook_failures` int(10) unsigned NOT NULL DEFAULT 0,
	PRIMARY KEY (`webhook_id`),
	KEY `webhook_event` (`webhook_event`)
) DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__hikashop_automation_queue` (
	`queue_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
	`queue_uid` varchar(40) NOT NULL DEFAULT '',
	`queue_webhook_id` int(10) unsigned NOT NULL DEFAULT 0,
	`queue_event` varchar(64) NOT NULL DEFAULT '',
	`queue_ref_id` int(10) unsigned NOT NULL DEFAULT 0,
	`queue_extra` text NULL,
	`queue_payload` mediumtext NULL,
	`queue_attempts` int(10) unsigned NOT NULL DEFAULT 0,
	`queue_next_try` int(10) unsigned NOT NULL DEFAULT 0,
	`queue_lock` int(10) unsigned NOT NULL DEFAULT 0,
	`queue_created` int(10) unsigned NOT NULL DEFAULT 0,
	`queue_last_error` varchar(255) NOT NULL DEFAULT '',
	PRIMARY KEY (`queue_id`),
	KEY `queue_next_try` (`queue_next_try`)
) DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `#__hikashop_automation_stock` (
	`stock_product_id` int(10) unsigned NOT NULL,
	`stock_notified` int(10) unsigned NOT NULL DEFAULT 0,
	PRIMARY KEY (`stock_product_id`)
) DEFAULT CHARSET=utf8mb4;
