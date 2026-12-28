<?php
/**
 * Plugin deactivation handler.
 *
 * @package Bogofy\Core
 */

namespace Bogofy\Core;

/**
 * Class Deactivator
 *
 * Handles plugin deactivation tasks.
 */
class Deactivator {

	/**
	 * Deactivate the plugin.
	 *
	 * @return void
	 */
	public static function deactivate() {
		// Clear any scheduled events.
		wp_clear_scheduled_hook( 'bogo_daily_cleanup' );
		wp_clear_scheduled_hook( \Bogofy\Admin\ScheduleNotifier::CRON_HOOK );

		// Flush rewrite rules.
		flush_rewrite_rules();
	}
}
