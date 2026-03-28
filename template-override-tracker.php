<?php
/**
 * Plugin Name: Template Override Tracker
 * Description: Monitora templates WooCommerce sobrescritos no tema e sinaliza risco de incompatibilidade por versao.
 * Version: 0.2.0
 * Author: Prema
 * Requires at least: 6.4
 * Requires PHP: 8.1
 * Text Domain: template-override-tracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/includes/class-template-override-tracker-scanner.php';
require_once __DIR__ . '/includes/class-template-override-tracker.php';

new Prema_TemplateOverrideTracker_Plugin();
