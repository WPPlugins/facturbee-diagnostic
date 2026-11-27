<?php
/**
 * Plugin Name: FacturBee Diagnostic
 * Description: Analyse en lecture seule : votre boutique WooCommerce est-elle prête pour la facture électronique et l’e-reporting de septembre 2027 ?
 * Version: 1.0.0
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * Author: FacturBee
 * Author URI: https://facturbee.fr/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: facturbee-diagnostic
 * WC requires at least: 8.2
 * WC tested up to: 11.3
 *
 * Ce plugin ne fait que lire : il n'enregistre aucun réglage, ne modifie
 * aucune commande et n'appelle aucun service extérieur.
 */

defined( 'ABSPATH' ) || exit;

define( 'FACTURBEE_DIAGNOSTIC_VERSION', '1.0.0' );
define( 'FACTURBEE_DIAGNOSTIC_FILE', __FILE__ );

// Compatibilité avec le stockage des commandes HPOS de WooCommerce.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

if ( is_admin() ) {
	require_once __DIR__ . '/includes/class-shop-reader.php';
	require_once __DIR__ . '/includes/class-diagnostic.php';
	require_once __DIR__ . '/includes/class-admin.php';

	FacturBee\Diagnostic\Admin::init();
}
