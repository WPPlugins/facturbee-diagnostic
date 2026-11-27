<?php
/**
 * Les contrôles du diagnostic.
 *
 * Chaque contrôle rend un statut (prêt, à vérifier, à corriger), une phrase
 * de résumé et quelques précisions. Les règles citées (dates, rythmes de
 * transmission, mentions de facture) viennent des pages officielles listées
 * dans Admin::sources().
 */

namespace FacturBee\Diagnostic;

defined( 'ABSPATH' ) || exit;

class Diagnostic {

	const READY = 'ready';
	const CHECK = 'check';
	const FIX   = 'fix';

	/** Date d'entrée en vigueur pour les PME, TPE et micro-entreprises. */
	const DEADLINE = '2027-09-01';

	/**
	 * Lance tous les contrôles.
	 *
	 * @param int $days Nombre de jours de ventes analysés.
	 * @return array{sales:array, checks:array<int,array{id:string, title:string, status:string, summary:string, details:string[]}>}
	 */
	public static function run( int $days ): array {
		$sales   = Shop_Reader::sales( $days );
		$plugins = Shop_Reader::invoice_plugins();

		return array(
			'sales'  => $sales,
			'checks' => array(
				self::check_seller( Shop_Reader::seller() ),
				self::check_taxes( Shop_Reader::taxes() ),
				self::check_invoices( $plugins, $sales ),
				self::check_customers( $sales ),
				self::check_refunds( $sales ),
			),
		);
	}

	/**
	 * Nombre de jours avant l'échéance, ou 0 si elle est passée.
	 */
	public static function days_left(): int {
		$zone     = wp_timezone();
		$today    = new \DateTimeImmutable( 'today', $zone );
		$deadline = new \DateTimeImmutable( self::DEADLINE, $zone );

		return $today < $deadline ? (int) $today->diff( $deadline )->days : 0;
	}

	private static function check_seller( array $seller ): array {
		$status  = self::READY;
		$details = array();

		// Raison sociale.
		if ( '' === $seller['name'] ) {
			$status    = self::FIX;
			$details[] = __( 'Nom de l’entreprise : aucun nom n’est renseigné.', 'facturbee-diagnostic' );
		} elseif ( 'invoices' === $seller['name_source'] ) {
			/* translators: %s: company name. */
			$details[] = sprintf( __( 'Nom de l’entreprise : « %s », lu dans les réglages de vos factures.', 'facturbee-diagnostic' ), $seller['name'] );
		} else {
			$status = self::worst( $status, self::CHECK );
			/* translators: %s: site title. */
			$details[] = sprintf( __( 'Nom de l’entreprise : seul le titre du site (« %s ») est renseigné. Vérifiez que vos factures portent bien le nom complet de votre entreprise.', 'facturbee-diagnostic' ), $seller['name'] );
		}

		// Adresse.
		if ( '' === $seller['address'] || '' === $seller['postcode'] || '' === $seller['city'] ) {
			$status    = self::FIX;
			$details[] = __( 'Adresse : elle est incomplète. Renseignez la rue, le code postal et la ville dans WooCommerce > Réglages > Général.', 'facturbee-diagnostic' );
		} else {
			/* translators: 1: street, 2: postcode, 3: city. */
			$details[] = sprintf( __( 'Adresse : %1$s, %2$s %3$s.', 'facturbee-diagnostic' ), $seller['address'], $seller['postcode'], $seller['city'] );
		}

		// Numéro d'identification.
		$digits = preg_replace( '/\D/', '', $seller['company_id'] );

		if ( '' !== $seller['company_id'] ) {
			$looks_valid = in_array( strlen( $digits ), array( 9, 14 ), true ) || ( 0 === stripos( $seller['company_id'], 'FR' ) && 11 === strlen( $digits ) );

			if ( $looks_valid ) {
				/* translators: %s: company identification number. */
				$details[] = sprintf( __( 'Numéro d’identification : %s, lu dans les réglages de vos factures.', 'facturbee-diagnostic' ), $seller['company_id'] );
			} else {
				$status = self::worst( $status, self::CHECK );
				/* translators: %s: company identification number. */
				$details[] = sprintf( __( 'Numéro d’identification : « %s » ne ressemble ni à un SIREN (9 chiffres) ni à un SIRET (14 chiffres). Vérifiez-le dans les réglages de vos factures.', 'facturbee-diagnostic' ), $seller['company_id'] );
			}
		} elseif ( $seller['has_id_field'] ) {
			$status    = self::FIX;
			$details[] = __( 'Numéro d’identification : aucun SIREN ou SIRET n’est renseigné dans les réglages de vos factures.', 'facturbee-diagnostic' );
		} else {
			$status    = self::worst( $status, self::CHECK );
			$details[] = __( 'Numéro d’identification : WooCommerce n’a pas de champ pour le SIREN ou le SIRET. Nous n’avons donc pas pu le lire : vérifiez qu’il figure sur vos factures.', 'facturbee-diagnostic' );
		}

		// Pays.
		if ( 'FR' !== $seller['country'] ) {
			$status    = self::worst( $status, self::CHECK );
			$details[] = __( 'Pays : votre boutique n’est pas déclarée en France dans WooCommerce. La facture électronique concerne les entreprises établies en France ; une entreprise établie à l’étranger peut seulement être soumise à l’e-reporting. Vérifiez ce réglage.', 'facturbee-diagnostic' );
		}

		$details[] = __( 'À savoir : une facture doit porter le nom complet, l’adresse et le numéro d’identification du vendeur. Le SIREN du vendeur fait aussi partie des données transmises en e-reporting.', 'facturbee-diagnostic' );

		$summaries = array(
			self::READY => __( 'Le nom, l’adresse et le numéro d’identification de votre entreprise sont renseignés.', 'facturbee-diagnostic' ),
			self::CHECK => __( 'Une partie de l’identité de votre entreprise n’a pas pu être confirmée.', 'facturbee-diagnostic' ),
			self::FIX   => __( 'Il manque une information sur votre entreprise.', 'facturbee-diagnostic' ),
		);

		return self::check( 'seller', __( 'Identité du vendeur', 'facturbee-diagnostic' ), $status, $summaries[ $status ], $details );
	}

	private static function check_taxes( array $taxes ): array {
		$title = __( 'Régime de TVA et rythme de transmission', 'facturbee-diagnostic' );

		if ( ! $taxes['enabled'] ) {
			return self::check(
				'taxes',
				$title,
				self::CHECK,
				__( 'Les taxes sont désactivées dans WooCommerce : vous êtes probablement en franchise en base de TVA. Confirmez-le.', 'facturbee-diagnostic' ),
				array(
					__( 'En franchise en base, vous êtes aussi concerné par la réforme, même si vous facturez sans TVA.', 'facturbee-diagnostic' ),
					__( 'Rythme de l’e-reporting en franchise en base : une transmission tous les deux mois civils (janvier-février, mars-avril, etc.), au plus tard entre le 25 et le 30 du mois qui suit la période.', 'facturbee-diagnostic' ),
					__( 'Vos factures doivent porter la mention « TVA non applicable, art. 293 B du code général des impôts » ou, avec le nouveau code prévu au 1er janvier 2027, « TVA non applicable, article L. 233-3 du CIBS ».', 'facturbee-diagnostic' ),
					__( 'Si vous facturez en réalité la TVA, ce contrôle se trompe : c’est alors la configuration des taxes de WooCommerce qui est à revoir.', 'facturbee-diagnostic' ),
				)
			);
		}

		$rhythm = array(
			__( 'Régime réel normal mensuel : trois transmissions par mois (du 1er au 10, du 11 au 20, du 21 à la fin du mois), chacune dans les dix jours qui suivent la période.', 'facturbee-diagnostic' ),
			__( 'Régime réel normal trimestriel : une transmission par mois, avant le 10 du mois suivant.', 'facturbee-diagnostic' ),
			__( 'Le régime simplifié de TVA est supprimé au 1er janvier 2027 et remplacé par le régime réel normal.', 'facturbee-diagnostic' ),
			__( 'WooCommerce ne dit pas lequel de ces régimes est le vôtre : demandez-le à votre expert-comptable ou à votre service des impôts, puis indiquez-le à votre plateforme agréée.', 'facturbee-diagnostic' ),
		);

		if ( ! $taxes['has_rates'] ) {
			return self::check(
				'taxes',
				$title,
				self::FIX,
				__( 'Les taxes sont activées dans WooCommerce, mais aucun taux de TVA n’est défini.', 'facturbee-diagnostic' ),
				array_merge(
					array(
						__( 'Sans taux, vos commandes n’indiquent aucune TVA. Ajoutez vos taux dans WooCommerce > Réglages > TVA, ou désactivez les taxes si vous êtes en franchise en base.', 'facturbee-diagnostic' ),
					),
					$rhythm
				)
			);
		}

		return self::check(
			'taxes',
			$title,
			self::CHECK,
			__( 'Les taxes sont activées dans WooCommerce : vous facturez la TVA. Le rythme de transmission dépend de votre régime, à confirmer.', 'facturbee-diagnostic' ),
			$rhythm
		);
	}

	private static function check_invoices( array $plugins, array $sales ): array {
		$title = __( 'Factures et numérotation', 'facturbee-diagnostic' );
		$rule  = __( 'À savoir : chaque facture doit porter un numéro unique, dans une suite chronologique et continue.', 'facturbee-diagnostic' );

		if ( empty( $plugins ) ) {
			return self::check(
				'invoices',
				$title,
				self::CHECK,
				__( 'Aucun plugin de factures connu n’est actif sur votre boutique.', 'facturbee-diagnostic' ),
				array(
					__( 'Pour une vente à distance, la facture est obligatoire même quand le client est un particulier. WooCommerce seul ne produit pas de factures numérotées.', 'facturbee-diagnostic' ),
					__( 'Si vous établissez vos factures avec un autre outil (logiciel de facturation, autre plugin), ce contrôle ne peut pas le voir : vérifiez simplement que chaque vente a sa facture.', 'facturbee-diagnostic' ),
					$rule,
				)
			);
		}

		/* translators: %s: list of plugin names. */
		$found = sprintf( __( 'Plugin de factures actif : %s.', 'facturbee-diagnostic' ), implode( ', ', $plugins ) );

		if ( ! isset( $plugins[ Shop_Reader::WCPDF ] ) ) {
			return self::check(
				'invoices',
				$title,
				self::CHECK,
				__( 'Un plugin de factures est actif, mais nous ne savons pas lire sa numérotation.', 'facturbee-diagnostic' ),
				array(
					$found,
					__( 'Vérifiez dans ce plugin que les numéros de vos factures se suivent sans trou ni doublon.', 'facturbee-diagnostic' ),
					$rule,
				)
			);
		}

		$details = array( $found );

		if ( 0 === $sales['orders'] ) {
			$details[] = $rule;

			return self::check(
				'invoices',
				$title,
				self::CHECK,
				__( 'Un plugin de factures est actif, mais aucune vente récente ne permet de contrôler la numérotation.', 'facturbee-diagnostic' ),
				$details
			);
		}

		$analysis = self::analyse_numbers( $sales['invoices'] );
		$status   = self::READY;

		if ( ! empty( $analysis['duplicates'] ) ) {
			$status = self::FIX;
			/* translators: %s: list of invoice numbers. */
			$details[] = sprintf( __( 'Numéros utilisés plusieurs fois : %s.', 'facturbee-diagnostic' ), self::short_list( $analysis['duplicates'] ) );
		}

		if ( $analysis['missing'] > 0 ) {
			$status    = self::worst( $status, self::CHECK );
			$details[] = sprintf(
				/* translators: 1: number of missing invoice numbers, 2: examples of missing numbers. */
				_n(
					'%1$s numéro manque dans la suite : %2$s. Il peut appartenir à une commande plus ancienne, annulée ou supprimée : vérifiez-le.',
					'%1$s numéros manquent dans la suite, par exemple : %2$s. Ils peuvent appartenir à des commandes plus anciennes, annulées ou supprimées : vérifiez-les.',
					$analysis['missing'],
					'facturbee-diagnostic'
				),
				number_format_i18n( $analysis['missing'] ),
				self::short_list( $analysis['examples'] )
			);
		}

		if ( $sales['without_invoice'] > 0 ) {
			$status    = self::worst( $status, self::CHECK );
			$details[] = sprintf(
				/* translators: %s: number of orders. */
				_n(
					'%s commande payée n’a pas encore de numéro de facture.',
					'%s commandes payées n’ont pas encore de numéro de facture.',
					$sales['without_invoice'],
					'facturbee-diagnostic'
				),
				number_format_i18n( $sales['without_invoice'] )
			);
		}

		if ( empty( $sales['invoices'] ) ) {
			$summary = __( 'Aucune de vos ventes récentes n’a de facture numérotée.', 'facturbee-diagnostic' );
		} elseif ( self::FIX === $status ) {
			$summary = __( 'Des factures récentes portent le même numéro.', 'facturbee-diagnostic' );
		} elseif ( self::CHECK === $status ) {
			$summary = __( 'La numérotation de vos factures récentes est à vérifier.', 'facturbee-diagnostic' );
		} else {
			$summary = sprintf(
				/* translators: %s: number of invoices. */
				_n(
					'%s facture récente, numérotée sans trou ni doublon.',
					'%s factures récentes, numérotées sans trou ni doublon.',
					count( $sales['invoices'] ),
					'facturbee-diagnostic'
				),
				number_format_i18n( count( $sales['invoices'] ) )
			);
		}

		$details[] = $rule;

		return self::check( 'invoices', $title, $status, $summary, $details );
	}

	private static function check_customers( array $sales ): array {
		$title = __( 'Particuliers ou professionnels : vos obligations', 'facturbee-diagnostic' );

		if ( 0 === $sales['orders'] ) {
			return self::check(
				'customers',
				$title,
				self::CHECK,
				__( 'Aucune vente encaissée sur la période : impossible de dire quelles obligations vous concernent.', 'facturbee-diagnostic' ),
				array(
					__( 'Ventes à des particuliers : elles relèvent de l’e-reporting.', 'facturbee-diagnostic' ),
					__( 'Ventes à des professionnels établis en France : elles relèvent de la facture électronique.', 'facturbee-diagnostic' ),
				)
			);
		}

		$share_b2c = (int) round( 100 * $sales['b2c'] / $sales['orders'] );
		$details   = array(
			sprintf(
				/* translators: 1: number of orders, 2: percentage. */
				__( 'Ventes à des particuliers : %1$s (%2$s %%).', 'facturbee-diagnostic' ),
				number_format_i18n( $sales['b2c'] ),
				number_format_i18n( $share_b2c )
			),
			sprintf(
				/* translators: 1: number of orders, 2: percentage. */
				__( 'Ventes à des professionnels : %1$s (%2$s %%). Nous comptons ici les commandes qui portent un nom de société, un numéro de TVA ou un SIRET : c’est un indice, pas une certitude.', 'facturbee-diagnostic' ),
				number_format_i18n( $sales['b2b'] ),
				number_format_i18n( 100 - $share_b2c )
			),
		);

		if ( $sales['b2c'] > 0 ) {
			$details[] = __( 'E-reporting : les montants de vos ventes aux particuliers, cumulés par jour et par taux de TVA, devront être transmis à l’administration par une plateforme agréée. Seuls des totaux par jour sont transmis : la fiche officielle ne prévoit ni nom ni adresse de client.', 'facturbee-diagnostic' );
		}

		if ( $sales['b2b'] > 0 ) {
			$details[] = __( 'Facture électronique : vos factures à des professionnels établis en France devront être émises par une plateforme agréée, et porter notamment le numéro SIREN de votre client.', 'facturbee-diagnostic' );
		}

		if ( $sales['abroad'] > 0 ) {
			$details[] = sprintf(
				/* translators: %s: number of orders. */
				_n(
					'%s commande a une adresse de facturation dans un autre pays que celui de votre boutique. Les ventes à l’étranger suivent des règles particulières : parlez-en à votre expert-comptable.',
					'%s commandes ont une adresse de facturation dans un autre pays que celui de votre boutique. Les ventes à l’étranger suivent des règles particulières : parlez-en à votre expert-comptable.',
					$sales['abroad'],
					'facturbee-diagnostic'
				),
				number_format_i18n( $sales['abroad'] )
			);
		}

		$details[] = __( 'Si vous vendez des prestations de services, des données de paiement sont aussi à transmettre, sauf si vous avez opté pour le paiement de la TVA d’après les débits.', 'facturbee-diagnostic' );

		if ( $sales['b2c'] > 0 && $sales['b2b'] > 0 ) {
			$summary = __( 'Vous vendez à des particuliers et à des professionnels : votre boutique relève à la fois de l’e-reporting et de la facture électronique.', 'facturbee-diagnostic' );
		} elseif ( $sales['b2b'] > 0 ) {
			$summary = __( 'Vous vendez à des professionnels : votre boutique relève de la facture électronique.', 'facturbee-diagnostic' );
		} else {
			$summary = __( 'Vous vendez à des particuliers : votre boutique relève de l’e-reporting.', 'facturbee-diagnostic' );
		}

		return self::check( 'customers', $title, self::CHECK, $summary, $details );
	}

	private static function check_refunds( array $sales ): array {
		$title = __( 'Remboursements', 'facturbee-diagnostic' );

		if ( 0 === $sales['refunds'] ) {
			return self::check(
				'refunds',
				$title,
				self::READY,
				__( 'Aucun remboursement sur la période : rien à signaler.', 'facturbee-diagnostic' ),
				array()
			);
		}

		$count = number_format_i18n( $sales['refunds'] );

		if ( $sales['refunds_truncated'] ) {
			/* translators: %s: number of refunds. */
			$summary = sprintf( __( 'Au moins %s remboursements sur la période : un point d’attention.', 'facturbee-diagnostic' ), $count );
		} else {
			$summary = sprintf(
				/* translators: %s: number of refunds. */
				_n(
					'%s remboursement sur la période : un point d’attention.',
					'%s remboursements sur la période : un point d’attention.',
					$sales['refunds'],
					'facturbee-diagnostic'
				),
				$count
			);
		}

		return self::check(
			'refunds',
			$title,
			self::CHECK,
			$summary,
			array(
				__( 'Un remboursement modifie le montant d’une vente déjà enregistrée, parfois plusieurs jours après.', 'facturbee-diagnostic' ),
				__( 'Vérifiez comment votre plugin de factures traite un remboursement, et demandez à votre plateforme agréée ou à votre expert-comptable comment le déclarer.', 'facturbee-diagnostic' ),
			)
		);
	}

	/**
	 * Cherche les doublons et les trous dans les numéros de facture, année
	 * par année.
	 *
	 * @param array<int,array{number:int, label:string, year:string}> $invoices Factures lues.
	 * @return array{duplicates:string[], missing:int, examples:string[]}
	 */
	private static function analyse_numbers( array $invoices ): array {
		$by_year    = array();
		$duplicates = array();
		$missing    = 0;
		$examples   = array();

		foreach ( $invoices as $invoice ) {
			if ( isset( $by_year[ $invoice['year'] ][ $invoice['number'] ] ) ) {
				$duplicates[ $invoice['label'] ] = $invoice['label'];
			}

			$by_year[ $invoice['year'] ][ $invoice['number'] ] = true;
		}

		foreach ( $by_year as $numbers ) {
			$numbers = array_keys( $numbers );
			$count   = count( $numbers );
			$min     = min( $numbers );
			$max     = max( $numbers );

			$missing += ( $max - $min + 1 ) - $count;

			if ( ( $max - $min + 1 ) === $count ) {
				continue;
			}

			$present = array_flip( $numbers );

			for ( $number = $min; $number <= $max && count( $examples ) < 5; $number++ ) {
				if ( ! isset( $present[ $number ] ) ) {
					$examples[] = (string) $number;
				}
			}
		}

		return array(
			'duplicates' => array_values( $duplicates ),
			'missing'    => $missing,
			'examples'   => $examples,
		);
	}

	/**
	 * @param string[] $items Éléments à lister (cinq au plus sont affichés).
	 */
	private static function short_list( array $items ): string {
		$text = implode( ', ', array_slice( $items, 0, 5 ) );
		return count( $items ) > 5 ? $text . '…' : $text;
	}

	/**
	 * Rend le plus grave de deux statuts.
	 */
	private static function worst( string $a, string $b ): string {
		$rank = array(
			self::READY => 0,
			self::CHECK => 1,
			self::FIX   => 2,
		);

		return $rank[ $a ] >= $rank[ $b ] ? $a : $b;
	}

	private static function check( string $id, string $title, string $status, string $summary, array $details ): array {
		return compact( 'id', 'title', 'status', 'summary', 'details' );
	}
}
