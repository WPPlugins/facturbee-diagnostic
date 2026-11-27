<?php
/**
 * Lecture de la boutique : réglages, plugins actifs, commandes récentes.
 *
 * Tout passe par les fonctions de WordPress et de WooCommerce (compatibles
 * avec le stockage HPOS). Cette classe ne fait que lire.
 */

namespace FacturBee\Diagnostic;

defined( 'ABSPATH' ) || exit;

class Shop_Reader {

	/** Statuts WooCommerce qui correspondent à une vente encaissée. */
	const PAID_STATUSES = array( 'wc-processing', 'wc-completed' );

	/** Nombre maximal de commandes (et de remboursements) lus par analyse. */
	const MAX_ORDERS = 500;

	const PAGE_SIZE = 100;

	/** Dossier du plugin WooCommerce PDF Invoices & Packing Slips. */
	const WCPDF = 'woocommerce-pdf-invoices-packing-slips';

	/** Dossier du plugin => nom affiché, pour les plugins de factures reconnus. */
	const INVOICE_PLUGINS = array(
		'woocommerce-pdf-invoices-packing-slips'            => 'PDF Invoices & Packing Slips for WooCommerce',
		'woocommerce-pdf-ips-pro'                           => 'PDF Invoices & Packing Slips for WooCommerce – Professional',
		'print-invoices-packing-slip-labels-for-woocommerce' => 'PDF Invoices, Packing Slips and Credit Notes (WebToffee)',
		'woocommerce-pdf-invoices'                          => 'Invoices for WooCommerce',
		'yith-woocommerce-pdf-invoice'                      => 'YITH WooCommerce PDF Invoices & Packing Slips',
		'yith-woocommerce-pdf-invoice-premium'              => 'YITH WooCommerce PDF Invoices & Packing Slips Premium',
	);

	/** Champs de commande où les plugins courants rangent un numéro de TVA ou un SIRET. */
	const BUSINESS_META_KEYS = array(
		'_billing_vat_number',
		'_billing_vat',
		'_billing_eu_vat_number',
		'_vat_number',
		'_billing_siret',
		'_billing_siren',
	);

	/**
	 * Identité du vendeur telle qu'elle est renseignée dans la boutique.
	 *
	 * WooCommerce n'a pas de champ pour la raison sociale ni pour le SIREN :
	 * ils sont lus dans les réglages de PDF Invoices & Packing Slips quand ce
	 * plugin est actif.
	 *
	 * @return array{name:string, name_source:string, address:string, postcode:string, city:string, country:string, company_id:string, has_id_field:bool}
	 */
	public static function seller(): array {
		$seller = array(
			'name'         => '',
			'name_source'  => '',
			'address'      => trim( (string) get_option( 'woocommerce_store_address', '' ) ),
			'postcode'     => trim( (string) get_option( 'woocommerce_store_postcode', '' ) ),
			'city'         => trim( (string) get_option( 'woocommerce_store_city', '' ) ),
			'country'      => self::base_country(),
			'company_id'   => '',
			'has_id_field' => false,
		);

		if ( self::is_plugin_active( self::WCPDF ) ) {
			$general = get_option( 'wpo_wcpdf_settings_general', array() );
			$general = is_array( $general ) ? $general : array();

			$seller['has_id_field'] = true;
			$seller['name']         = self::first_text( isset( $general['shop_name'] ) ? $general['shop_name'] : '' );
			$seller['name_source']  = '' === $seller['name'] ? '' : 'invoices';

			// Le numéro d'immatriculation, ou à défaut le numéro de TVA.
			foreach ( array( 'coc_number', 'vat_number' ) as $key ) {
				$value = self::first_text( isset( $general[ $key ] ) ? $general[ $key ] : '' );

				if ( '' !== $value ) {
					$seller['company_id'] = $value;
					break;
				}
			}

			// L'adresse des factures complète celle de WooCommerce si besoin.
			$fallbacks = array(
				'address'  => 'shop_address_line_1',
				'postcode' => 'shop_address_postcode',
				'city'     => 'shop_address_city',
			);

			foreach ( $fallbacks as $field => $key ) {
				if ( '' === $seller[ $field ] && isset( $general[ $key ] ) ) {
					$seller[ $field ] = self::first_text( $general[ $key ] );
				}
			}
		}

		if ( '' === $seller['name'] ) {
			$seller['name']        = trim( (string) get_bloginfo( 'name' ) );
			$seller['name_source'] = '' === $seller['name'] ? '' : 'site';
		}

		return $seller;
	}

	public static function base_country(): string {
		$location = wc_get_base_location();
		return isset( $location['country'] ) ? (string) $location['country'] : '';
	}

	/**
	 * Configuration des taxes de WooCommerce.
	 *
	 * @return array{enabled:bool, has_rates:bool}
	 */
	public static function taxes(): array {
		$enabled   = wc_tax_enabled();
		$has_rates = false;

		if ( $enabled ) {
			foreach ( array_merge( array( '' ), \WC_Tax::get_tax_class_slugs() ) as $class ) {
				if ( ! empty( \WC_Tax::get_rates_for_tax_class( $class ) ) ) {
					$has_rates = true;
					break;
				}
			}
		}

		return array(
			'enabled'   => $enabled,
			'has_rates' => $has_rates,
		);
	}

	/**
	 * Plugins de factures reconnus et actifs.
	 *
	 * @return string[] Dossier du plugin => nom affiché.
	 */
	public static function invoice_plugins(): array {
		$found = array();

		foreach ( self::INVOICE_PLUGINS as $folder => $label ) {
			if ( self::is_plugin_active( $folder ) ) {
				$found[ $folder ] = $label;
			}
		}

		return $found;
	}

	/**
	 * Lit les ventes encaissées et les remboursements des derniers jours.
	 *
	 * @param int $days Nombre de jours analysés.
	 * @return array{
	 *     since:string, orders:int, truncated:bool, b2c:int, b2b:int, abroad:int,
	 *     invoices:array<int,array{number:int, label:string, year:string}>,
	 *     without_invoice:int, refunds:int, refunds_truncated:bool
	 * }
	 */
	public static function sales( int $days ): array {
		$since = ( new \DateTimeImmutable( 'now', wp_timezone() ) )->modify( '-' . $days . ' days' )->format( 'Y-m-d' );
		$base  = self::base_country();
		$wcpdf = self::is_plugin_active( self::WCPDF );
		$stats = array(
			'since'             => $since,
			'orders'            => 0,
			'truncated'         => false,
			'b2c'               => 0,
			'b2b'               => 0,
			'abroad'            => 0,
			'invoices'          => array(),
			'without_invoice'   => 0,
			'refunds'           => 0,
			'refunds_truncated' => false,
		);

		for ( $page = 1; $stats['orders'] < self::MAX_ORDERS; $page++ ) {
			$orders = wc_get_orders(
				array(
					'type'         => 'shop_order',
					'status'       => self::PAID_STATUSES,
					'date_created' => '>=' . $since,
					'orderby'      => 'date',
					'order'        => 'DESC',
					'limit'        => self::PAGE_SIZE,
					'paged'        => $page,
				)
			);

			foreach ( $orders as $order ) {
				++$stats['orders'];

				if ( self::is_business( $order ) ) {
					++$stats['b2b'];
				} else {
					++$stats['b2c'];
				}

				$country = (string) $order->get_billing_country();

				if ( '' !== $country && '' !== $base && $country !== $base ) {
					++$stats['abroad'];
				}

				if ( $wcpdf ) {
					$invoice = self::invoice_number( $order );

					if ( null === $invoice ) {
						++$stats['without_invoice'];
					} else {
						$stats['invoices'][] = $invoice;
					}
				}
			}

			if ( count( $orders ) < self::PAGE_SIZE ) {
				break;
			}
		}

		// Arrivé au plafond : il reste peut-être des commandes plus anciennes.
		$stats['truncated'] = $stats['orders'] >= self::MAX_ORDERS;

		$refunds = wc_get_orders(
			array(
				'type'         => 'shop_order_refund',
				'date_created' => '>=' . $since,
				'limit'        => self::MAX_ORDERS,
				'return'       => 'ids',
			)
		);

		$stats['refunds']           = count( $refunds );
		$stats['refunds_truncated'] = $stats['refunds'] >= self::MAX_ORDERS;

		return $stats;
	}

	/**
	 * Une commande avec un nom de société, un numéro de TVA ou un SIRET est
	 * comptée comme une vente à un professionnel. C'est un indice, pas une
	 * certitude : une association peut avoir un nom sans être un professionnel.
	 */
	private static function is_business( \WC_Order $order ): bool {
		if ( '' !== trim( (string) $order->get_billing_company() ) ) {
			return true;
		}

		foreach ( self::BUSINESS_META_KEYS as $key ) {
			$value = $order->get_meta( $key, true );

			if ( is_scalar( $value ) && '' !== trim( (string) $value ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Numéro de facture posé sur la commande par PDF Invoices & Packing Slips.
	 *
	 * @return array{number:int, label:string, year:string}|null
	 */
	private static function invoice_number( \WC_Order $order ) {
		$data   = $order->get_meta( '_wcpdf_invoice_number_data', true );
		$number = is_array( $data ) && isset( $data['number'] ) && is_numeric( $data['number'] ) ? (int) $data['number'] : 0;
		$label  = is_array( $data ) && isset( $data['formatted_number'] ) && is_scalar( $data['formatted_number'] ) ? (string) $data['formatted_number'] : '';

		if ( '' === $label ) {
			$plain = $order->get_meta( '_wcpdf_invoice_number', true );
			$label = is_scalar( $plain ) ? (string) $plain : '';
		}

		if ( $number <= 0 && ctype_digit( $label ) ) {
			$number = (int) $label;
		}

		if ( $number <= 0 ) {
			return null;
		}

		// La numérotation peut repartir de 1 chaque année : les factures sont
		// donc comparées année par année.
		$timestamp = (int) $order->get_meta( '_wcpdf_invoice_date', true );
		$created   = $order->get_date_created();
		$year      = $timestamp > 0 ? wp_date( 'Y', $timestamp ) : ( $created ? $created->date( 'Y' ) : '' );

		return array(
			'number' => $number,
			'label'  => '' === $label ? (string) $number : $label,
			'year'   => (string) $year,
		);
	}

	private static function is_plugin_active( string $folder ): bool {
		$active = (array) get_option( 'active_plugins', array() );

		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}

		foreach ( $active as $plugin ) {
			if ( 0 === strpos( (string) $plugin, $folder . '/' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Certains réglages sont enregistrés par langue (tableau) : on retient le
	 * premier texte non vide.
	 *
	 * @param mixed $value Texte ou tableau de textes.
	 */
	private static function first_text( $value ): string {
		if ( is_array( $value ) ) {
			foreach ( $value as $item ) {
				$text = self::first_text( $item );

				if ( '' !== $text ) {
					return $text;
				}
			}

			return '';
		}

		return is_scalar( $value ) ? trim( wp_strip_all_tags( (string) $value ) ) : '';
	}
}
