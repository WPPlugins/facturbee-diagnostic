<?php
/**
 * Page « Diagnostic 2027 » du menu WooCommerce.
 *
 * La page ne fait qu'afficher : aucun réglage n'est enregistré.
 */

namespace FacturBee\Diagnostic;

defined( 'ABSPATH' ) || exit;

class Admin {

	const PAGE       = 'facturbee-diagnostic';
	const CAPABILITY = 'manage_woocommerce';
	const NONCE      = 'facturbee_diagnostic_period';
	const WAITLIST   = 'https://facturbee.fr/?utm_source=plugin-diagnostic&utm_medium=plugin#liste';

	/** Périodes proposées, en jours. */
	const PERIODS        = array( 30, 90, 365 );
	const DEFAULT_PERIOD = 90;

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( FACTURBEE_DIAGNOSTIC_FILE ), array( __CLASS__, 'action_links' ) );
	}

	public static function menu(): void {
		add_submenu_page(
			'woocommerce',
			__( 'FacturBee Diagnostic', 'facturbee-diagnostic' ),
			__( 'Diagnostic 2027', 'facturbee-diagnostic' ),
			self::CAPABILITY,
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	public static function assets( string $hook ): void {
		if ( 'woocommerce_page_' . self::PAGE !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'facturbee-diagnostic',
			plugins_url( 'assets/admin.css', FACTURBEE_DIAGNOSTIC_FILE ),
			array(),
			FACTURBEE_DIAGNOSTIC_VERSION
		);
	}

	public static function action_links( array $links ): array {
		array_unshift(
			$links,
			sprintf( '<a href="%s">%s</a>', esc_url( self::url() ), esc_html__( 'Voir le diagnostic', 'facturbee-diagnostic' ) )
		);

		return $links;
	}

	public static function url(): string {
		return add_query_arg( array( 'page' => self::PAGE ), admin_url( 'admin.php' ) );
	}

	/**
	 * Période choisie dans le formulaire, ou la période par défaut.
	 */
	private static function period(): int {
		if ( ! isset( $_GET['periode'], $_GET['_wpnonce'] ) ) {
			return self::DEFAULT_PERIOD;
		}

		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), self::NONCE ) ) {
			return self::DEFAULT_PERIOD;
		}

		$days = absint( wp_unslash( $_GET['periode'] ) );

		return in_array( $days, self::PERIODS, true ) ? $days : self::DEFAULT_PERIOD;
	}

	private static function period_label( int $days ): string {
		if ( 365 === $days ) {
			return __( 'Les 12 derniers mois', 'facturbee-diagnostic' );
		}

		/* translators: %s: number of days. */
		return sprintf( __( 'Les %s derniers jours', 'facturbee-diagnostic' ), number_format_i18n( $days ) );
	}

	/**
	 * Libellés des statuts.
	 *
	 * @return array<string,string>
	 */
	private static function status_labels(): array {
		return array(
			Diagnostic::READY => __( 'Prêt', 'facturbee-diagnostic' ),
			Diagnostic::CHECK => __( 'À vérifier', 'facturbee-diagnostic' ),
			Diagnostic::FIX   => __( 'À corriger', 'facturbee-diagnostic' ),
		);
	}

	/**
	 * Pages officielles d'où viennent les règles citées dans le rapport.
	 *
	 * @return array<string,string> Adresse => libellé.
	 */
	private static function sources(): array {
		return array(
			'https://www.impots.gouv.fr/professionnel/je-passe-la-facturation-electronique' => __( 'impots.gouv.fr : je passe à la facturation électronique', 'facturbee-diagnostic' ),
			'https://www.impots.gouv.fr/professionnel/questions/franchise-en-base-micro-entrepreneur-ou-auto-entrepreneur-suis-je-concerne' => __( 'impots.gouv.fr : franchise en base, micro-entrepreneur, suis-je concerné ?', 'facturbee-diagnostic' ),
			'https://www.impots.gouv.fr/e-reporting-tableau-des-frequences-et-delais-de-transmission' => __( 'impots.gouv.fr : fréquences et délais de transmission de l’e-reporting', 'facturbee-diagnostic' ),
			'https://www.impots.gouv.fr/actualite/le-regime-simplifie-dimposition-la-tva-est-supprime-compter-du-1er-janvier-2027' => __( 'impots.gouv.fr : suppression du régime simplifié de TVA au 1er janvier 2027', 'facturbee-diagnostic' ),
			'https://www.economie.gouv.fr/entreprises/factures-mentions-obligatoires' => __( 'economie.gouv.fr : mentions obligatoires d’une facture', 'facturbee-diagnostic' ),
			'https://www.impots.gouv.fr/je-consulte-la-liste-des-plateformes-agreees' => __( 'impots.gouv.fr : liste des plateformes agréées', 'facturbee-diagnostic' ),
		);
	}

	public static function render(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'Vous n’avez pas les droits nécessaires pour voir cette page.', 'facturbee-diagnostic' ), 403 );
		}

		$days      = self::period();
		$report    = Diagnostic::run( $days );
		$sales     = $report['sales'];
		$labels    = self::status_labels();
		$counts    = array_count_values( array_column( $report['checks'], 'status' ) );
		$days_left = Diagnostic::days_left();
		?>
		<div class="wrap facturbee-diagnostic">
			<h1><?php esc_html_e( 'Votre boutique est-elle prête pour le 1er septembre 2027 ?', 'facturbee-diagnostic' ); ?></h1>

			<p class="fbd-lead">
				<?php esc_html_e( 'À partir du 1er septembre 2027, les petites et moyennes entreprises et les micro-entreprises devront émettre leurs factures entre professionnels au format électronique, et transmettre à l’administration les données de leurs ventes aux particuliers (e-reporting), en passant par une plateforme agréée. Les entreprises en franchise en base de TVA sont aussi concernées.', 'facturbee-diagnostic' ); ?>
			</p>

			<p class="fbd-scope">
				<?php esc_html_e( 'Ce sont les règles en vigueur au 25 novembre 2026. Le projet de loi de finances pour 2027, en cours d’examen au Parlement, pourrait les modifier, notamment pour les entreprises en franchise en base de TVA.', 'facturbee-diagnostic' ); ?>
			</p>

			<?php if ( $days_left > 0 ) : ?>
				<p class="fbd-countdown">
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: number of days. */
							_n( 'Il reste %s jour avant cette échéance.', 'Il reste %s jours avant cette échéance.', $days_left, 'facturbee-diagnostic' ),
							number_format_i18n( $days_left )
						)
					);
					?>
				</p>
			<?php endif; ?>

			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="fbd-period">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>">
				<?php wp_nonce_field( self::NONCE, '_wpnonce', false ); ?>
				<label for="fbd-periode"><?php esc_html_e( 'Ventes analysées :', 'facturbee-diagnostic' ); ?></label>
				<select name="periode" id="fbd-periode">
					<?php foreach ( self::PERIODS as $option ) : ?>
						<option value="<?php echo esc_attr( (string) $option ); ?>" <?php selected( $days, $option ); ?>><?php echo esc_html( self::period_label( $option ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php submit_button( __( 'Relancer le diagnostic', 'facturbee-diagnostic' ), 'secondary', '', false ); ?>
			</form>

			<p class="fbd-scope">
				<?php
				if ( 0 === (int) $sales['orders'] ) {
					// Phrase à part : sans traduction chargée, _n() accorde zéro au pluriel.
					echo esc_html(
						sprintf(
							/* translators: %s: date. */
							__( 'Aucune commande encaissée depuis le %s.', 'facturbee-diagnostic' ),
							self::format_day( $sales['since'] )
						)
					);
				} else {
					echo esc_html(
						sprintf(
							/* translators: 1: number of orders, 2: date. */
							_n(
								'%1$s commande encaissée lue depuis le %2$s.',
								'%1$s commandes encaissées lues depuis le %2$s.',
								$sales['orders'],
								'facturbee-diagnostic'
							),
							number_format_i18n( $sales['orders'] ),
							self::format_day( $sales['since'] )
						)
					);
				}

				if ( $sales['truncated'] ) {
					echo ' ';
					echo esc_html(
						sprintf(
							/* translators: %s: maximum number of orders. */
							__( 'Pour rester rapide, l’analyse s’arrête aux %s commandes les plus récentes.', 'facturbee-diagnostic' ),
							number_format_i18n( Shop_Reader::MAX_ORDERS )
						)
					);
				}

				echo ' ';
				?>
				<?php esc_html_e( 'Ce diagnostic ne fait que lire votre boutique : il ne modifie rien et n’envoie aucune donnée.', 'facturbee-diagnostic' ); ?>
			</p>

			<ul class="fbd-summary">
				<?php foreach ( $labels as $status => $label ) : ?>
					<li class="fbd-status fbd-status-<?php echo esc_attr( $status ); ?>">
						<strong><?php echo esc_html( number_format_i18n( isset( $counts[ $status ] ) ? $counts[ $status ] : 0 ) ); ?></strong>
						<?php echo esc_html( $label ); ?>
					</li>
				<?php endforeach; ?>
			</ul>

			<div class="fbd-checks">
				<?php foreach ( $report['checks'] as $check ) : ?>
					<section class="fbd-check fbd-check-<?php echo esc_attr( $check['status'] ); ?>">
						<header>
							<h2><?php echo esc_html( $check['title'] ); ?></h2>
							<span class="fbd-status fbd-status-<?php echo esc_attr( $check['status'] ); ?>"><?php echo esc_html( $labels[ $check['status'] ] ); ?></span>
						</header>
						<p class="fbd-check-summary"><?php echo esc_html( $check['summary'] ); ?></p>
						<?php if ( ! empty( $check['details'] ) ) : ?>
							<ul>
								<?php foreach ( $check['details'] as $detail ) : ?>
									<li><?php echo esc_html( $detail ); ?></li>
								<?php endforeach; ?>
							</ul>
						<?php endif; ?>
					</section>
				<?php endforeach; ?>
			</div>

			<div class="fbd-notice">
				<h2><?php esc_html_e( 'Une indication, pas un avis fiscal', 'facturbee-diagnostic' ); ?></h2>
				<p><?php esc_html_e( 'Ce rapport se fonde uniquement sur ce que votre boutique permet de lire. Il ne remplace ni votre expert-comptable ni l’administration fiscale, et ne garantit pas votre conformité. En cas de doute, les pages officielles ci-dessous font foi.', 'facturbee-diagnostic' ); ?></p>
				<ul>
					<?php foreach ( self::sources() as $url => $label ) : ?>
						<li><a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $label ); ?></a></li>
					<?php endforeach; ?>
				</ul>
			</div>

			<aside class="fbd-waitlist">
				<p>
					<strong><?php esc_html_e( 'Et pour la suite ?', 'facturbee-diagnostic' ); ?></strong>
					<?php esc_html_e( 'Nous préparons FacturBee, un plugin qui transmettra automatiquement vos ventes WooCommerce à votre plateforme agréée. FacturBee n’est pas une plateforme agréée : il s’y connecte.', 'facturbee-diagnostic' ); ?>
					<a href="<?php echo esc_url( self::WAITLIST ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Rejoindre la liste d’attente sur facturbee.fr', 'facturbee-diagnostic' ); ?></a>
				</p>
			</aside>
		</div>
		<?php
	}

	private static function format_day( string $day ): string {
		$date = \DateTimeImmutable::createFromFormat( '!Y-m-d', $day, wp_timezone() );
		/* translators: date format, see https://www.php.net/manual/datetime.format.php */
		return $date ? wp_date( __( 'j F Y', 'facturbee-diagnostic' ), $date->getTimestamp() ) : $day;
	}
}
