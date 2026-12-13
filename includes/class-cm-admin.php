<?php
/**
 * Espace enseignant : parties, bilan, banque de questions, modules, imprévus, réglages.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CM_Admin {

	/** Jours passés dans la corbeille avant l'effacement définitif. */
	const BIN_DAYS = 30;

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_menu', array( __CLASS__, 'old_bank_pages' ), 999 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_cm_create', array( __CLASS__, 'create_partie' ) );
		add_action( 'admin_post_cm_end', array( __CLASS__, 'end_partie' ) );
		add_action( 'admin_post_cm_chrono', array( __CLASS__, 'chrono' ) );
		add_action( 'admin_post_cm_duos', array( __CLASS__, 'save_duos' ) );
		add_action( 'admin_post_cm_titre', array( __CLASS__, 'save_title' ) );
		add_action( 'admin_post_cm_relancer', array( __CLASS__, 'relancer' ) );
		add_action( 'admin_post_cm_reset', array( __CLASS__, 'reinitialiser' ) );
		add_action( 'admin_post_cm_trash', array( __CLASS__, 'trash' ) );
		add_action( 'admin_post_cm_couleurs', array( __CLASS__, 'save_colors' ) );
		add_action( 'admin_post_cm_restore', array( __CLASS__, 'restore' ) );
		add_action( 'admin_post_cm_purge', array( __CLASS__, 'purge' ) );
		add_action( 'admin_post_cm_print', array( __CLASS__, 'print_boards' ) );
		add_action( 'admin_notices', array( __CLASS__, 'bank_notice' ) );
		add_action( 'admin_post_cm_save_bank', array( __CLASS__, 'save_bank' ) );
		add_action( 'admin_post_cm_save_modules', array( __CLASS__, 'save_modules' ) );
		add_action( 'admin_post_cm_save_imprevus', array( __CLASS__, 'save_imprevus' ) );
		add_action( 'admin_post_cm_save_settings', array( __CLASS__, 'save_settings' ) );
		add_action( 'admin_post_cm_export', array( __CLASS__, 'export_csv' ) );
		add_action( 'admin_post_cm_export_bilan', array( __CLASS__, 'export_bilan' ) );
		add_action( 'admin_post_cm_import', array( __CLASS__, 'import_csv' ) );
	}

	private static function cap() {
		return 'logitour_teacher';
	}

	public static function menu() {
		$icon = 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="black" d="M2 11a8 8 0 0 1 16 0h-2.5a5.5 5.5 0 0 0-11 0zM10 11l4-4 1 1-4 4zM6 13h8v5H6z"/></svg>' );
		add_menu_page( 'LogiTour', 'LogiTour', self::cap(), 'logitour', array( __CLASS__, 'page_list' ), $icon, 31 );
		add_submenu_page( 'logitour', 'Mes parties de jeu', 'Mes parties de jeu', self::cap(), 'logitour', array( __CLASS__, 'page_list' ) );
		add_submenu_page( 'logitour', 'Nouvelle partie', 'Nouvelle partie', self::cap(), 'logitour-nouvelle', array( __CLASS__, 'page_parties' ) );
		add_submenu_page( 'logitour', 'Guide de l’enseignant', 'Guide de l’enseignant', self::cap(), 'logitour-guide', array( __CLASS__, 'page_guide' ) );
		add_submenu_page( 'logitour', 'Fiche des règles', 'Fiche des règles', self::cap(), 'logitour-regles', array( __CLASS__, 'page_rules' ) );
		if ( CM_DB::bank() ) {
			// La banque commune se gère dans LogiBanque.
			add_submenu_page( 'logitour', 'Banque de questions', 'Banque de questions ↗', 'logitour_admin', 'admin.php?page=logibanque' );
		} else {
			add_submenu_page( 'logitour', 'Banque de questions', 'Banque de questions', 'logitour_admin', 'logitour-banque', array( __CLASS__, 'page_bank' ) );
			add_submenu_page( 'logitour', 'Modules', 'Modules', 'logitour_admin', 'logitour-modules', array( __CLASS__, 'page_modules' ) );
		}
		add_submenu_page( 'logitour', 'Imprévus', 'Imprévus', 'logitour_admin', 'logitour-imprevus', array( __CLASS__, 'page_imprevus' ) );
		add_submenu_page( 'logitour', 'Réglages', 'Réglages', 'logitour_admin', 'logitour-reglages', array( __CLASS__, 'page_settings' ) );
	}

	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, 'logitour' ) ) {
			return;
		}
		wp_enqueue_style( 'cm-admin', CM_URL . 'assets/admin.css', array(), CM_VERSION );
		wp_enqueue_script( 'cm-qr', CM_URL . 'assets/qrcode.js', array(), CM_VERSION, true );
		wp_enqueue_script( 'cm-admin', CM_URL . 'assets/admin.js', array( 'cm-qr' ), CM_VERSION, true );
	}

	private static function check( $action, $cap = null ) {
		if ( ! current_user_can( $cap ? $cap : self::cap() ) ) {
			wp_die( 'Accès refusé.' );
		}
		check_admin_referer( $action );
	}

	/* ---------- Espace enseignant : dans l'administration ou sur une page du site (shortcode) ---------- */

	/** Adresse de la page qui porte le shortcode, quand l'espace enseignant y est affiché. */
	public static $front = '';

	/** Lien vers une vue de l'espace enseignant : parties, nouvelle, partie, guide. */
	public static function link( $view, $args = array() ) {
		if ( self::$front ) {
			return add_query_arg( array_merge( array( 'lt' => $view ), $args ), self::$front );
		}
		$pages = array( 'parties' => 'logitour', 'partie' => 'logitour', 'nouvelle' => 'logitour-nouvelle', 'guide' => 'logitour-guide' );
		return add_query_arg( array_merge( array( 'page' => $pages[ $view ] ?? 'logitour' ), $args ), admin_url( 'admin.php' ) );
	}

	private static function go_to( $view, $args = array() ) {
		if ( isset( $args['cm_msg'] ) ) {
			$args['cm_msg'] = rawurlencode( rawurldecode( $args['cm_msg'] ) );
		}
		wp_safe_redirect( self::link( $view, $args ) );
		exit;
	}

	/** Cible des formulaires : la page du shortcode elle-même, ou admin-post.php. */
	private static function post_url() {
		return self::$front ? self::$front : admin_url( 'admin-post.php' );
	}

	public static function print_url( $groupe ) {
		if ( self::$front ) {
			return wp_nonce_url( add_query_arg( array( 'lt' => 'imprimer', 'groupe' => $groupe ), self::$front ), 'cm_print' );
		}
		return wp_nonce_url( admin_url( 'admin-post.php?action=cm_print&groupe=' . $groupe ), 'cm_print' );
	}

	private static function export_url( $groupe ) {
		if ( self::$front ) {
			return wp_nonce_url( add_query_arg( array( 'lt' => 'export', 'groupe' => $groupe ), self::$front ), 'cm_export_bilan' );
		}
		return wp_nonce_url( admin_url( 'admin-post.php?action=cm_export_bilan&groupe=' . $groupe ), 'cm_export_bilan' );
	}

	/**
	 * Une partie n'est visible et modifiable que par l'enseignant qui l'a créée (et par les administrateurs).
	 */
	private static function can_manage( $p ) {
		return cm_is_admin() || ( (int) $p['auteur'] && (int) $p['auteur'] === get_current_user_id() );
	}

	/** Plateaux d'une partie, après contrôle du propriétaire. */
	private static function own_group( $groupe, $any_status = true ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . CM_DB::t( 'parties' ) . ' WHERE groupe = %s' . ( $any_status ? '' : " AND statut <> 'archive'" ) . ' ORDER BY table_no', $groupe ), ARRAY_A ); // phpcs:ignore
		if ( ! $rows || ! self::can_manage( $rows[0] ) ) {
			wp_die( 'Cette partie n’existe pas ou appartient à un autre enseignant.', 'LogiTour', array( 'response' => 403 ) );
		}
		return $rows;
	}

	private static function header( $title, $sub = '' ) {
		echo '<div class="wrap cm-wrap' . ( self::$front ? ' cm-front' : '' ) . '">';
		if ( self::$front ) {
			$cur  = sanitize_key( $_GET['lt'] ?? 'parties' ); // phpcs:ignore
			$tabs = array( 'parties' => 'Mes parties de jeu', 'nouvelle' => 'Nouvelle partie', 'guide' => 'Guide de l’enseignant' );
			echo '<nav class="cm-nav" aria-label="Espace enseignant LogiTour">';
			foreach ( $tabs as $k => $l ) {
				$on = $k === $cur || ( 'parties' === $k && 'partie' === $cur );
				echo '<a href="' . esc_url( self::link( $k ) ) . '"' . ( $on ? ' aria-current="page"' : '' ) . '>' . esc_html( $l ) . '</a>';
			}
			echo '<a href="' . esc_url( CM_Front::rules_url() ) . '" target="_blank" rel="noopener">Fiche des règles</a></nav>';
		}
		echo '<div class="cm-band"><img src="' . esc_url( CM_URL . 'assets/logo.svg' ) . '" alt="" width="40" height="40"><div><h1>' . esc_html( $title ) . '</h1>' . ( $sub ? '<p>' . esc_html( $sub ) . '</p>' : '' ) . '</div><a class="cm-app-link" href="' . esc_url( CM_Front::url() ) . '" target="_blank" rel="noopener">Ouvrir l’appli ↗</a></div><hr class="wp-header-end">';
		if ( ! CM_DB::bank() && ! CM_Sensei::active() ) {
			echo '<div class="notice notice-warning"><p>Sensei LMS n’est pas actif : l’appli affichera le titre des questions, sans les choix ni la réponse.</p></div>';
		}
		if ( isset( $_GET['cm_msg'] ) ) { // phpcs:ignore
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sanitize_text_field( wp_unslash( $_GET['cm_msg'] ) ) ) . '</p></div>'; // phpcs:ignore
		}
	}

	private static function zone_pill( $z ) {
		$zones = cm_zones();
		if ( ! isset( $zones[ $z ] ) ) {
			return '—';
		}
		return '<span class="cm-pill" style="background:' . esc_attr( $zones[ $z ]['color'] ) . '">' . esc_html( $zones[ $z ]['label'] ) . '</span>';
	}

	private static function matrix_table( $m, $warn = true ) {
		$zones = cm_zones();
		$html  = '<table class="cm-matrix"><thead><tr><th>Couleur</th><th>Charge 1</th><th>Charge 2</th><th>Charge 3</th><th>Charge 4</th><th>Total</th></tr></thead><tbody>';
		$low   = 0;
		$all   = 0;
		foreach ( $zones as $k => $z ) {
			$row   = $m[ $k ] ?? array( 1 => 0, 2 => 0, 3 => 0, 4 => 0 );
			$html .= '<tr><td><span class="cm-sw" style="background:' . esc_attr( $z['color'] ) . '"></span>' . esc_html( $z['label'] ) . '</td>';
			foreach ( array( 1, 2, 3, 4 ) as $n ) {
				$v     = (int) $row[ $n ];
				$bad   = $warn && $v < 6;
				$low  += $bad ? 1 : 0;
				$html .= '<td class="' . ( $bad ? 'low' : '' ) . '">' . number_format_i18n( $v ) . '</td>';
			}
			$sum   = array_sum( $row );
			$all  += $sum;
			$html .= '<td class="tot">' . number_format_i18n( $sum ) . '</td></tr>';
		}
		$html .= '</tbody></table>';
		return array( $html, $low, $all );
	}

	/* ---------- Parties ---------- */

	/**
	 * Toutes les parties créées : résultats, réimpression des plateaux et relance avec une autre classe.
	 */
	public static function page_list() {
		global $wpdb;
		if ( isset( $_GET['groupe'] ) ) { // phpcs:ignore
			self::page_groupe( sanitize_key( wp_unslash( $_GET['groupe'] ) ) ); // phpcs:ignore
			return;
		}
		self::header( 'Mes parties de jeu', 'Retrouvez vos parties : résultats des élèves, plateaux à réimprimer, relance avec une autre classe.' );
		$tp     = CM_DB::t( 'parties' );
		$tt     = CM_DB::t( 'tirages' );
		$qui    = cm_is_admin() ? sanitize_key( $_GET['qui'] ?? 'moi' ) : 'moi'; // phpcs:ignore
		$etat   = sanitize_key( $_GET['etat'] ?? '' ); // phpcs:ignore
		$search = sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) ); // phpcs:ignore
		$where  = array( '1=1' );
		$bin    = 'corbeille' === $etat;
		self::purge_old();
		$where[] = $bin ? 'p.supprime IS NOT NULL' : 'p.supprime IS NULL';
		// Chaque enseignant ne voit que ses parties ; un administrateur peut afficher toutes les parties.
		if ( ! cm_is_admin() ) {
			$where[] = $wpdb->prepare( 'p.auteur = %d', get_current_user_id() );
		} elseif ( 'moi' === $qui ) {
			$where[] = $wpdb->prepare( '(p.auteur = %d OR p.auteur = 0)', get_current_user_id() );
		}
		if ( $search ) {
			$like    = '%' . $wpdb->esc_like( $search ) . '%';
			$where[] = $wpdb->prepare( '(p.nom LIKE %s OR p.titre LIKE %s OR p.modules LIKE %s)', $like, $like, $like );
		}
		$now  = gmdate( 'Y-m-d H:i:s' );
		$have = '';
		if ( 'cours' === $etat ) {
			$have = $wpdb->prepare( " HAVING MIN(p.statut) = 'active' AND MAX(p.expires) > %s", $now );
		} elseif ( 'finies' === $etat ) {
			$have = $wpdb->prepare( " HAVING NOT (MIN(p.statut) = 'active' AND MAX(p.expires) > %s)", $now );
		}
		$base  = "FROM $tp p WHERE " . implode( ' AND ', $where ) . ' GROUP BY p.groupe' . $have;
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM (SELECT p.groupe $base) x" ); // phpcs:ignore
		$per   = 20;
		$paged = max( 1, (int) ( $_GET['paged'] ?? 1 ) ); // phpcs:ignore
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT p.groupe, MAX(p.supprime) AS supprime, MIN(p.nom) AS nom, MIN(p.titre) AS titre, MIN(p.annee) AS annee, MIN(p.orientations) AS orientations, MAX(p.maths) AS maths, MIN(p.modules) AS modules, MIN(p.duree) AS duree, MIN(p.created) AS created, MAX(p.expires) AS expires, COUNT(*) AS tables, MIN(p.statut) AS statut, MAX(p.auteur) AS auteur $base ORDER BY created DESC LIMIT %d OFFSET %d", $per, ( $paged - 1 ) * $per ), ARRAY_A ); // phpcs:ignore
		$stats = array();
		if ( $rows ) {
			$in    = "'" . implode( "','", array_map( 'esc_sql', wp_list_pluck( $rows, 'groupe' ) ) ) . "'";
			$stats = $wpdb->get_results( "SELECT p.groupe, SUM(t.verdict='juste') AS j, SUM(t.verdict IN ('juste','faux')) AS q, COUNT(DISTINCT t.duo_id) AS d FROM $tp p JOIN $tt t ON t.partie_id = p.id AND t.type = 'question' WHERE p.groupe IN ($in) GROUP BY p.groupe", OBJECT_K ); // phpcs:ignore
			$duos  = $wpdb->get_results( 'SELECT p.groupe, COUNT(d.id) AS n FROM ' . $tp . ' p JOIN ' . CM_DB::t( 'duos' ) . " d ON d.partie_id = p.id WHERE p.groupe IN ($in) GROUP BY p.groupe", OBJECT_K ); // phpcs:ignore
		}
		$url = admin_url( 'admin.php?page=logitour' );
		echo '<div class="cm-card"><div class="cm-card-head"><form method="get" class="cm-filters" style="margin:0" action="' . esc_url( self::$front ? self::$front : admin_url( 'admin.php' ) ) . '">' . ( self::$front ? '<input type="hidden" name="lt" value="parties">' : '<input type="hidden" name="page" value="logitour">' );
		if ( cm_is_admin() ) {
			echo '<select name="qui" aria-label="Auteur"><option value="moi"' . selected( $qui, 'moi', false ) . '>Mes parties</option><option value="tous"' . selected( $qui, 'tous', false ) . '>Toutes les parties (administrateur)</option></select>';
		}
		echo '<select name="etat" aria-label="État"><option value="">En cours et terminées</option><option value="cours"' . selected( $etat, 'cours', false ) . '>En cours</option><option value="finies"' . selected( $etat, 'finies', false ) . '>Terminées</option><option value="corbeille"' . selected( $etat, 'corbeille', false ) . '>Corbeille</option></select>';
		echo '<input type="search" name="s" value="' . esc_attr( $search ) . '" placeholder="Nom, titre ou module"><button class="button">Filtrer</button></form>';
		$nbin = self::bin_count();
		echo '<div class="cm-head-actions">' . ( $bin ? '<a class="button" href="' . esc_url( self::link( 'parties' ) ) . '">← Retour aux parties</a>' : '<a class="button cm-bin-link" href="' . esc_url( self::link( 'parties', array( 'etat' => 'corbeille' ) ) ) . '">' . self::icon_bin() . 'Corbeille' . ( $nbin ? ' (' . $nbin . ')' : '' ) . '</a>' ) . ' <a class="button button-primary cm-yellow" href="' . esc_url( self::link( 'nouvelle' ) ) . '">Nouvelle partie</a></div></div>'; // phpcs:ignore
		if ( $bin ) {
			echo '<p class="cm-bin-note">' . self::icon_bin() . 'Les parties supprimées restent ' . self::BIN_DAYS . ' jours dans la corbeille, puis sont effacées définitivement. Tant qu’elles y sont, leurs codes ne fonctionnent plus ; « Restaurer » les remet dans « Mes parties de jeu », avec leurs résultats.</p>'; // phpcs:ignore
		}
		if ( ! $rows ) {
			echo '<p class="cm-muted">' . ( $bin ? 'La corbeille est vide.' : 'Aucune partie' . ( $search || $etat ? ' pour ces filtres.' : ' pour le moment : créez-en une avec « Nouvelle partie ».' ) ) . '</p></div></div>';
			return;
		}
		echo '<table class="widefat striped cm-table cm-list"><thead><tr><th>Partie</th><th>Programme</th><th>Plateaux</th><th>Résultats</th><th>État</th><th>Actions</th></tr></thead><tbody>';
		foreach ( $rows as $g ) {
			$active = 'active' === $g['statut'] && strtotime( $g['expires'] . ' UTC' ) > time();
			$link   = self::link( 'partie', array( 'groupe' => $g['groupe'] ) );
			$print  = self::print_url( $g['groupe'] );
			$st     = $stats[ $g['groupe'] ] ?? null;
			$q      = (int) ( $st->q ?? 0 );
			$j      = (int) ( $st->j ?? 0 );
			$nd     = (int) ( $duos[ $g['groupe'] ]->n ?? 0 );
			$mods   = cm_modules_of( $g );
			$author = (int) $g['auteur'] ? get_userdata( (int) $g['auteur'] ) : null;
			echo '<tr><td><a href="' . esc_url( $link ) . '"><strong>' . esc_html( $g['nom'] ) . '</strong></a><br><span class="cm-muted">' . esc_html( $g['titre'] ) . '</span><br><span class="cm-muted" style="font-size:12px">' . esc_html( get_date_from_gmt( $g['created'], 'd.m.Y H:i' ) . ( $author ? ' · ' . $author->display_name : '' ) ) . '</span></td>';
			echo '<td>' . esc_html( cm_year_label( $g['annee'] ) ) . '<br><span class="cm-muted">' . esc_html( implode( ' + ', array_map( 'cm_orientation_label', explode( ',', $g['orientations'] ) ) ) . ( $g['maths'] ? ' + maths' : '' ) ) . '</span><br><span class="cm-muted">' . esc_html( $mods ? count( $mods ) . ' module' . ( count( $mods ) > 1 ? 's' : '' ) . ' : ' . implode( ', ', array_slice( $mods, 0, 6 ) ) . ( count( $mods ) > 6 ? '…' : '' ) : 'tous les modules' ) . '</span></td>';
			echo '<td>' . (int) $g['tables'] . '<br><span class="cm-muted">' . (int) $g['duree'] . ' min</span></td>';
			echo '<td>' . ( $q ? '<strong>' . round( 100 * $j / $q ) . ' %</strong> de réussite<br><span class="cm-muted">' . $j . ' juste' . ( $j > 1 ? 's' : '' ) . ' sur ' . $q . ' question' . ( $q > 1 ? 's' : '' ) . ( $nd ? ' · ' . $nd . ' duos' : '' ) . '</span>' : '<span class="cm-muted">Pas encore jouée</span>' ) . '</td>';
			$archived = 'archive' === $g['statut'];
			if ( $g['supprime'] ) {
				$left = max( 0, self::BIN_DAYS - (int) floor( ( time() - strtotime( $g['supprime'] . ' UTC' ) ) / DAY_IN_SECONDS ) );
				echo '<td><span class="cm-pill" style="background:#b04a34">Supprimée</span><br><span class="cm-muted" style="font-size:12px">le ' . esc_html( get_date_from_gmt( $g['supprime'], 'd.m.Y' ) ) . ' · effacée dans ' . $left . ' jour' . ( $left > 1 ? 's' : '' ) . '</span></td>';
				echo '<td class="cm-row-actions">' . self::restore_form( $g['groupe'] ) . self::purge_form( $g['groupe'], $g['nom'] ) . '</td></tr>'; // phpcs:ignore
				continue;
			}
			echo '<td>' . ( $archived ? '<span class="cm-pill" style="background:#8b95a1">Archivée</span><br><span class="cm-muted" style="font-size:12px">classe précédente</span>' : ( $active ? '<span class="cm-pill" style="background:#067030">En cours</span>' : '<span class="cm-pill" style="background:#5b6672">Terminée</span>' ) ) . '</td>';
			echo '<td class="cm-row-actions"><a class="button" href="' . esc_url( $link ) . '">Résultats</a>';
			if ( ! $archived ) {
				echo ' <a class="button" href="' . esc_url( $print ) . '" target="_blank" rel="noopener">Plateaux</a>';
				echo self::reset_form( $g['groupe'], $g['nom'], true ); // phpcs:ignore
			}
			echo '<details class="cm-relance"><summary class="button">Dupliquer</summary><form method="post" action="' . esc_url( self::post_url() ) . '">';
			wp_nonce_field( 'cm_relancer' );
			echo '<input type="hidden" name="action" value="cm_relancer"><input type="hidden" name="groupe" value="' . esc_attr( $g['groupe'] ) . '"><label>Nom de la nouvelle partie<input type="text" name="nom" value="' . esc_attr( $g['nom'] ) . ' – autre classe"></label><span class="cm-muted">Mêmes réglages, mais nouveaux codes : il faudra imprimer de nouveaux plateaux. Pour réutiliser les plateaux déjà imprimés, choisissez plutôt « Réinitialiser ».</span><button class="button button-primary">Créer la copie</button></form></details>' . self::trash_form( $g['groupe'], $active ) . '</td></tr>';
		}
		echo '</tbody></table>';
		$pages = (int) ceil( $total / $per );
		if ( $pages > 1 ) {
			echo '<div class="cm-pages">' . paginate_links( array( 'base' => add_query_arg( 'paged', '%#%' ), 'format' => '', 'current' => $paged, 'total' => $pages ) ) . '</div>'; // phpcs:ignore
		}
		echo '</div></div>';
	}

	/**
	 * Relance une partie avec une autre classe : mêmes réglages, nouveaux codes, résultats séparés.
	 */
	/**
	 * Réinitialise une partie pour une nouvelle classe : mêmes codes, donc mêmes plateaux imprimés.
	 * Les résultats de la classe précédente sont gardés dans une archive.
	 */
	/** Petit formulaire « Réinitialiser » : nom de la nouvelle classe, confirmation. */
	private static function reset_form( $groupe, $nom, $compact ) {
		$h  = '<details class="cm-relance"' . ( $compact ? '' : ' open' ) . '><summary class="button' . ( $compact ? '' : ' button-primary' ) . '">Réinitialiser</summary><form method="post" action="' . esc_url( self::post_url() ) . '">';
		$h .= wp_nonce_field( 'cm_reset', '_wpnonce', true, false );
		$h .= '<input type="hidden" name="action" value="cm_reset"><input type="hidden" name="groupe" value="' . esc_attr( $groupe ) . '"><label>Nom pour la nouvelle classe<input type="text" name="nom" value="' . esc_attr( $nom ) . '"></label>';
		$h .= '<span class="cm-muted">Mêmes codes et QR codes : les plateaux déjà imprimés resservent. Pions au Départ, duos et chrono remis à zéro ; les résultats actuels sont archivés.</span><button class="button button-primary">Réinitialiser la partie</button></form></details>';
		return $h;
	}

	/* ---------- Couleurs des cases (parties à modules choisis) ---------- */

	/** Couleur, couleur de remplacement et nombre de questions jouables des modules donnés. */
	private static function mods_info( $codes ) {
		global $wpdb;
		$s     = cm_settings();
		$extra = ( $s['include_context'] ? '' : ' AND q.contexte = 0' ) . ( $s['include_review'] ? '' : " AND q.statut <> 'a_revoir'" );
		$in    = "'" . implode( "','", array_map( 'esc_sql', $codes ) ) . "'";
		$z     = 'm.' . CM_DB::col( 'zone' );
		$z2    = 'm.' . CM_DB::col( 'zone2' );
		return (array) $wpdb->get_results( "SELECT m.code, m.titre, $z AS zone, $z2 AS zone2, COUNT(q.question_id) AS n FROM " . CM_DB::bm() . ' m LEFT JOIN ' . CM_DB::bq() . " q ON q.module = m.code AND q.statut <> 'exclu' AND q.doublon_de = 0$extra WHERE m.code IN ($in) GROUP BY m.code, m.titre, $z, $z2 ORDER BY m.code", ARRAY_A ); // phpcs:ignore
	}

	/** Répartition envoyée par le formulaire, complétée par la répartition automatique. */
	private static function colors_from_post( $mods, $force_auto = false ) {
		$info = self::mods_info( $mods );
		$auto = cm_auto_colors( $info );
		$post = (array) ( $_POST['couleurs'] ?? array() ); // phpcs:ignore
		$out  = array();
		foreach ( $auto as $code => $zone ) {
			$want         = sanitize_key( $post[ $code ] ?? '' );
			$out[ $code ] = ! $force_auto && in_array( $want, cm_pro_zones(), true ) ? $want : $zone;
		}
		return $out;
	}

	/** Tableau module → couleur (formulaire de la page d'une partie). */
	private static function colors_table( $p ) {
		$map  = cm_colors_of( $p );
		if ( ! $map ) {
			// Partie créée avant la 1.6 : on propose la répartition automatique, à enregistrer.
			$map = cm_auto_colors( self::mods_info( self::pro_mods( $p ) ) );
		}
		$info = self::mods_info( array_keys( $map ) );
		$zones = cm_zones();
		$tot  = array_fill_keys( cm_pro_zones(), 0 );
		$h    = '<table class="widefat cm-table cm-colors"><thead><tr><th>Module</th><th>Questions</th><th>Couleur dans cette partie</th></tr></thead><tbody>';
		foreach ( $info as $m ) {
			$cur = $map[ $m['code'] ] ?? $m['zone'];
			$tot[ $cur ] = ( $tot[ $cur ] ?? 0 ) + (int) $m['n'];
			$h .= '<tr><td><strong>' . esc_html( $m['code'] ) . '</strong> ' . esc_html( $m['titre'] ) . ( $cur !== $m['zone'] ? '<br><span class="cm-muted" style="font-size:12px">couleur d’origine : ' . esc_html( $zones[ $m['zone'] ]['label'] ?? $m['zone'] ) . '</span>' : '' ) . '</td><td>' . (int) $m['n'] . '</td><td><select name="couleurs[' . esc_attr( $m['code'] ) . ']" aria-label="Couleur de ' . esc_attr( $m['code'] ) . '">';
			foreach ( cm_pro_zones() as $z ) {
				$h .= '<option value="' . esc_attr( $z ) . '"' . selected( $cur, $z, false ) . '>' . esc_html( $zones[ $z ]['label'] ) . '</option>';
			}
			$h .= '</select></td></tr>';
		}
		$h .= '</tbody></table><div class="cm-color-sum">';
		foreach ( cm_pro_zones() as $z ) {
			$h .= '<span class="' . ( $tot[ $z ] ? '' : 'empty' ) . '"><i style="background:' . esc_attr( $zones[ $z ]['color'] ) . '"></i>' . esc_html( $zones[ $z ]['label'] ) . ' : ' . ( $tot[ $z ] ? (int) $tot[ $z ] . ' questions' : 'vide, pioche dans les autres couleurs' ) . '</span>';
		}
		return $h . '</div>';
	}

	/** Modules choisis d'une partie, sans les maths (qui gardent leur couleur). */
	private static function pro_mods( $p ) {
		global $wpdb;
		$mods = cm_modules_of( $p );
		if ( ! $mods ) {
			return array();
		}
		$math = $wpdb->get_col( 'SELECT code FROM ' . CM_DB::bm() . ' WHERE ' . CM_DB::col( 'zone' ) . " = 'maths'" ); // phpcs:ignore
		return array_values( array_diff( $mods, $math ) );
	}

	public static function save_colors() {
		global $wpdb;
		self::check( 'cm_couleurs' );
		$g    = sanitize_key( wp_unslash( $_POST['groupe'] ?? '' ) );
		$rows = self::own_group( $g );
		$mods = self::pro_mods( $rows[0] );
		if ( ! $mods ) {
			self::go_to( 'partie', array( 'groupe' => $g ) );
		}
		$map = self::colors_from_post( $mods, ! empty( $_POST['auto'] ) ); // phpcs:ignore
		$wpdb->update( CM_DB::t( 'parties' ), array( 'couleurs' => wp_json_encode( $map ) ), array( 'groupe' => $g ) );
		self::go_to( 'partie', array( 'groupe' => $g, 'cm_msg' => rawurlencode( 'Couleurs enregistrées. Si les plateaux sont déjà imprimés, réimprimez-les : la légende indique les modules de chaque couleur.' ) ) );
	}

	/** LogiBanque absente : LogiTour garde sa propre banque, mais l'administrateur est invité à installer LogiBanque. */
	public static function bank_notice() {
		if ( CM_DB::bank() || ! current_user_can( 'logitour_admin' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ( false === strpos( (string) $screen->id, 'logitour' ) && 'plugins' !== $screen->id && 'dashboard' !== $screen->id ) ) {
			return;
		}
		$active = function_exists( 'logibanque_ready' );
		echo '<div class="notice notice-warning"><p><strong>LogiTour</strong> lit ses questions dans <strong>LogiQ</strong>, la banque commune à tous les jeux de LogiProf. ' . ( $active ? 'LogiQ est active mais encore vide : ouvrez LogiQ › Importer / exporter.' : 'Installez et activez LogiQ (<a href="https://github.com/logiprof/logibanque/releases/latest" target="_blank" rel="noopener">télécharger logibanque.zip</a>) : elle reprend automatiquement les questions classées de LogiTour. En attendant, LogiTour utilise sa propre copie de la banque.' ) . '</p></div>';
	}

	/** Ancienne page Banque ou Modules ouverte alors que LogiBanque est active : on renvoie vers elle. */
	/** Anciens liens vers la banque ou les modules de LogiTour : on ouvre LogiBanque. */
	public static function old_bank_pages() {
		$page = sanitize_key( wp_unslash( $_GET['page'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( CM_DB::bank() && in_array( $page, array( 'logitour-banque', 'logitour-modules' ), true ) && 'admin.php' === ( $GLOBALS['pagenow'] ?? '' ) ) {
			wp_safe_redirect( admin_url( 'logitour-modules' === $page ? 'admin.php?page=lb-modules' : 'admin.php?page=logibanque' ) );
			exit;
		}
	}

	private static function bank_moved() {
		if ( ! CM_DB::bank() ) {
			return false;
		}
		self::header( 'Banque de questions', 'Elle est maintenant commune à tous les jeux' );
		echo '<div class="cm-card"><p>LogiTour utilise <b>LogiQ</b>, la banque de questions commune à tous les jeux de LogiProf. Questions, modules, domaines, charges et statuts se gèrent maintenant dans LogiQ, et chaque modification s’applique aussitôt à LogiTour et aux autres jeux.</p><p><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=logibanque' ) ) . '">Ouvrir LogiQ</a></p></div></div>';
		return true;
	}

	/* ---------- Corbeille ---------- */

	private static function icon_bin() {
		return '<svg class="cm-bin-ico" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18M8 6V4h8v2M6 6l1 14h10l1-14M10 11v6M14 11v6"/></svg>';
	}

	/** Nombre de parties dans la corbeille de l'enseignant (toutes pour un administrateur qui affiche tout). */
	private static function bin_count() {
		global $wpdb;
		$w = 'supprime IS NOT NULL';
		if ( ! cm_is_admin() ) {
			$w .= $wpdb->prepare( ' AND auteur = %d', get_current_user_id() );
		} elseif ( 'tous' !== sanitize_key( $_GET['qui'] ?? 'moi' ) ) { // phpcs:ignore
			$w .= $wpdb->prepare( ' AND (auteur = %d OR auteur = 0)', get_current_user_id() );
		}
		return (int) $wpdb->get_var( 'SELECT COUNT(DISTINCT groupe) FROM ' . CM_DB::t( 'parties' ) . ' WHERE ' . $w ); // phpcs:ignore
	}

	private static function group_form( $action, $groupe, $inner ) {
		return '<form method="post" action="' . esc_url( self::post_url() ) . '">' . wp_nonce_field( $action, '_wpnonce', true, false ) . '<input type="hidden" name="action" value="' . esc_attr( $action ) . '"><input type="hidden" name="groupe" value="' . esc_attr( $groupe ) . '">' . $inner . '</form>';
	}

	/** « Supprimer » : envoie la partie dans la corbeille, après confirmation. */
	private static function trash_form( $groupe, $active ) {
		$h  = '<details class="cm-relance cm-trash"><summary class="button cm-danger">Supprimer</summary>';
		$h .= self::group_form( 'cm_trash', $groupe, '<span><strong>Mettre cette partie à la corbeille ?</strong></span><span class="cm-muted">' . ( $active ? 'Elle est en cours : ses codes cesseront aussitôt de fonctionner. ' : '' ) . 'Vous pourrez la restaurer pendant ' . self::BIN_DAYS . ' jours, avec ses résultats.</span><button class="button button-primary cm-danger-fill">Mettre à la corbeille</button>' );
		return $h . '</details>';
	}

	private static function restore_form( $groupe ) {
		return self::group_form( 'cm_restore', $groupe, '<button class="button button-primary">Restaurer</button>' );
	}

	/** « Supprimer définitivement » : irréversible, on demande de confirmer. */
	private static function purge_form( $groupe, $nom ) {
		$h  = '<details class="cm-relance cm-trash"><summary class="button cm-danger">Supprimer définitivement</summary>';
		$h .= self::group_form( 'cm_purge', $groupe, '<span><strong>Effacer « ' . esc_html( $nom ) . ' » pour toujours ?</strong></span><span class="cm-muted">La partie, ses duos et ses résultats seront effacés. Impossible de revenir en arrière.</span><button class="button button-primary cm-danger-fill">Effacer définitivement</button>' );
		return $h . '</details>';
	}

	public static function trash() {
		global $wpdb;
		self::check( 'cm_trash' );
		$g = sanitize_key( wp_unslash( $_POST['groupe'] ?? '' ) );
		$rows = self::own_group( $g );
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . CM_DB::t( 'parties' ) . ' SET supprime = %s WHERE groupe = %s', gmdate( 'Y-m-d H:i:s' ), $g ) ); // phpcs:ignore
		self::go_to( 'parties', array( 'cm_msg' => rawurlencode( '« ' . $rows[0]['nom'] . ' » est dans la corbeille. Vous pouvez la restaurer pendant ' . self::BIN_DAYS . ' jours.' ) ) );
	}

	public static function restore() {
		global $wpdb;
		self::check( 'cm_restore' );
		$g = sanitize_key( wp_unslash( $_POST['groupe'] ?? '' ) );
		$rows = self::own_group( $g );
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . CM_DB::t( 'parties' ) . ' SET supprime = NULL WHERE groupe = %s', $g ) ); // phpcs:ignore
		$active = 'active' === $rows[0]['statut'] && strtotime( $rows[0]['expires'] . ' UTC' ) > time();
		self::go_to( 'partie', array( 'groupe' => $g, 'cm_msg' => rawurlencode( 'Partie restaurée.' . ( $active || 'archive' === $rows[0]['statut'] ? '' : ' Pour la rejouer, cliquez sur « Réinitialiser » : les mêmes plateaux resservent.' ) ) ) );
	}

	public static function purge() {
		self::check( 'cm_purge' );
		$g    = sanitize_key( wp_unslash( $_POST['groupe'] ?? '' ) );
		$rows = self::own_group( $g );
		if ( empty( $rows[0]['supprime'] ) ) {
			wp_die( 'Mettez d’abord la partie à la corbeille.', 'LogiTour', array( 'response' => 400 ) );
		}
		self::delete_groups( array( $g ) );
		self::go_to( 'parties', array( 'etat' => 'corbeille', 'cm_msg' => rawurlencode( '« ' . $rows[0]['nom'] . ' » a été effacée définitivement.' ) ) );
	}

	/** Efface les parties restées plus de BIN_DAYS jours dans la corbeille. */
	public static function purge_old() {
		global $wpdb;
		$limit = gmdate( 'Y-m-d H:i:s', time() - self::BIN_DAYS * DAY_IN_SECONDS );
		$old   = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT groupe FROM ' . CM_DB::t( 'parties' ) . ' WHERE supprime IS NOT NULL AND supprime < %s', $limit ) ); // phpcs:ignore
		if ( $old ) {
			self::delete_groups( $old );
		}
	}

	private static function delete_groups( $groupes ) {
		global $wpdb;
		$tp  = CM_DB::t( 'parties' );
		$gin = "'" . implode( "','", array_map( 'esc_sql', $groupes ) ) . "'";
		$ids = array_map( 'intval', $wpdb->get_col( "SELECT id FROM $tp WHERE groupe IN ($gin)" ) ); // phpcs:ignore
		if ( $ids ) {
			$in = implode( ',', $ids );
			$wpdb->query( 'DELETE FROM ' . CM_DB::t( 'tirages' ) . " WHERE partie_id IN ($in)" ); // phpcs:ignore
			$wpdb->query( 'DELETE FROM ' . CM_DB::t( 'duos' ) . " WHERE partie_id IN ($in)" ); // phpcs:ignore
			$wpdb->query( "DELETE FROM $tp WHERE id IN ($in)" ); // phpcs:ignore
		}
	}

	public static function reinitialiser() {
		global $wpdb;
		self::check( 'cm_reset' );
		$tp   = CM_DB::t( 'parties' );
		$g    = sanitize_key( wp_unslash( $_POST['groupe'] ?? '' ) );
		$rows = self::own_group( $g, false );
		if ( ! $rows ) {
			wp_die( 'Partie introuvable.' );
		}
		foreach ( $rows as $p ) {
			$other = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $tp WHERE code = %s AND groupe <> %s AND statut <> 'archive'", $p['code'], $g ) ); // phpcs:ignore
			if ( $other ) {
				self::go_to( 'partie', array( 'groupe' => $g, 'cm_msg' => rawurlencode( 'Le code ' . $p['code'] . ' est déjà utilisé par une autre partie : utilisez « Dupliquer » et imprimez de nouveaux plateaux.' ) ) );
				exit;
			}
		}
		$ids    = array_map( 'intval', wp_list_pluck( $rows, 'id' ) );
		$in     = implode( ',', $ids );
		$played = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . CM_DB::t( 'tirages' ) . " WHERE partie_id IN ($in)" ) + (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . CM_DB::t( 'duos' ) . " WHERE partie_id IN ($in)" ); // phpcs:ignore
		$arch   = '';
		if ( $played ) {
			$arch = strtolower( wp_generate_password( 12, false, false ) );
			foreach ( $rows as $p ) {
				$copy = $p;
				unset( $copy['id'] );
				$copy['groupe'] = $arch;
				$copy['statut'] = 'archive';
				$copy['token']  = bin2hex( random_bytes( 16 ) );
				$wpdb->insert( $tp, $copy );
				$aid = (int) $wpdb->insert_id;
				$wpdb->update( CM_DB::t( 'tirages' ), array( 'partie_id' => $aid ), array( 'partie_id' => $p['id'] ) );
				$wpdb->update( CM_DB::t( 'duos' ), array( 'partie_id' => $aid ), array( 'partie_id' => $p['id'] ) );
			}
		}
		$nom   = sanitize_text_field( wp_unslash( $_POST['nom'] ?? '' ) );
		$now   = time();
		$duree = cm_duree( $rows[0] );
		foreach ( $rows as $p ) {
			$wpdb->update(
				$tp,
				array(
					'nom'     => mb_substr( $nom ? $nom : $p['nom'], 0, 190 ),
					'token'   => bin2hex( random_bytes( 16 ) ),
					'debut'   => null,
					'tour'    => 0,
					'statut'  => 'active',
					'auteur'  => get_current_user_id(),
					'created' => gmdate( 'Y-m-d H:i:s', $now ),
					'expires' => gmdate( 'Y-m-d H:i:s', $now + max( 3600 * (int) cm_settings()['expire_h'], 60 * $duree + 3600 ) ),
				),
				array( 'id' => $p['id'] )
			);
		}
		$msg = 'Partie réinitialisée : mêmes codes, vous pouvez réutiliser les plateaux déjà imprimés.' . ( $arch ? ' Les résultats de la classe précédente sont gardés dans « Mes parties de jeu » (archivée).' : '' );
		self::go_to( 'partie', array( 'groupe' => $g, 'cm_msg' => rawurlencode( $msg ) ) );
		exit;
	}

	public static function relancer() {
		global $wpdb;
		self::check( 'cm_relancer' );
		$g   = sanitize_key( wp_unslash( $_POST['groupe'] ?? '' ) );
		$src = self::own_group( $g );
		if ( ! $src ) {
			wp_die( 'Partie introuvable.' );
		}
		$nom    = sanitize_text_field( wp_unslash( $_POST['nom'] ?? '' ) );
		$nom    = $nom ? $nom : $src[0]['nom'];
		$groupe = self::insert_game( $src[0], $nom, count( $src ) );
		self::go_to( 'partie', array( 'groupe' => $groupe, 'cm_msg' => rawurlencode( 'Nouvelle partie créée avec les mêmes réglages. Les QR codes ont changé : imprimez les nouveaux plateaux.' ) ) );
		exit;
	}

	/**
	 * Crée les plateaux d'une partie à partir de ses réglages. Renvoie l'identifiant du groupe.
	 */
	private static function insert_game( $cfg, $nom, $tables ) {
		global $wpdb;
		$groupe = strtolower( wp_generate_password( 12, false, false ) );
		$now    = time();
		$duree  = max( 10, min( 240, (int) ( $cfg['duree'] ?? 45 ) ) );
		for ( $i = 1; $i <= $tables; $i++ ) {
			$wpdb->insert(
				CM_DB::t( 'parties' ),
				array(
					'groupe'       => $groupe,
					'code'         => self::new_code(),
					'token'        => bin2hex( random_bytes( 16 ) ),
					'nom'          => mb_substr( $nom, 0, 190 ),
					'annee'        => $cfg['annee'],
					'orientations' => $cfg['orientations'],
					'maths'        => (int) $cfg['maths'],
					'table_no'     => $i,
					'duree'        => $duree,
					'qcm'          => (int) $cfg['qcm'],
					'langue'       => CM_I18N::clean( $cfg['langue'] ?? 'fr' ),
					'depart'       => (int) $cfg['depart'],
					'titre'        => mb_substr( (string) $cfg['titre'], 0, 190 ),
					'modules'      => (string) $cfg['modules'],
					'couleurs'     => (string) ( $cfg['couleurs'] ?? '' ),
					'auteur'       => get_current_user_id(),
					'created'      => gmdate( 'Y-m-d H:i:s', $now ),
					'expires'      => gmdate( 'Y-m-d H:i:s', $now + max( 3600 * (int) cm_settings()['expire_h'], 60 * $duree + 3600 ) ),
					'statut'       => 'active',
				)
			);
		}
		return $groupe;
	}

	public static function page_parties() {
		global $wpdb;
		self::header( 'Parties', 'Créez une partie pour une classe : une banque d’année, un code et un QR code par plateau, de 2 à 4 duos chacun.' );
		$data = self::matrix_data();
		echo '<div class="cm-cols"><div class="cm-card cm-form-card"><h2>Nouvelle partie</h2>';
		echo '<form method="post" action="' . esc_url( self::post_url() ) . '" id="cm-create">';
		wp_nonce_field( 'cm_create' );
		echo '<input type="hidden" name="action" value="cm_create">';
		echo '<p><label for="cm-nom">Nom</label><input id="cm-nom" name="nom" type="text" class="regular-text" placeholder="LOG2B – révision avant l’examen" required></p>';
		echo '<fieldset><legend>Langue de la partie</legend><div class="cm-seg">';
		foreach ( CM_I18N::LANGS as $v => $l ) {
			echo '<label><input type="radio" name="langue" value="' . esc_attr( $v ) . '"' . checked( $v, 'fr', false ) . '><span lang="' . esc_attr( $v ) . '">' . esc_html( $l ) . '</span></label>';
		}
		echo '</div><p class="description">Appli des élèves, questions, cartes Imprévu, plateaux A3 et fiche des règles dans cette langue. Une question pas encore traduite s’affiche en français.</p></fieldset>';
		echo '<fieldset><legend>Banque de questions</legend><div class="cm-seg">';
		foreach ( array( '1' => '1re année', '2' => '2e année', '3' => '3e année' ) as $v => $l ) {
			echo '<label><input type="checkbox" name="annee[]" value="' . esc_attr( $v ) . '"' . checked( $v, '1', false ) . '><span>' . esc_html( $l ) . '</span></label>';
		}
		echo '</div><p class="description">Une ou plusieurs années : cochez-en autant que vous voulez.</p></fieldset><fieldset><legend>Modules inclus</legend>';
		echo '<label class="cm-check"><input type="checkbox" name="orientations[]" value="tc" checked> Tronc commun</label>';
		echo '<label class="cm-check"><input type="checkbox" name="orientations[]" value="stockage"> Orientation stockage</label>';
		echo '<label class="cm-check"><input type="checkbox" name="maths" value="1" checked> Maths <span class="cm-muted">· commun aux 3 années</span></label></fieldset>';
		echo '<fieldset><legend>Modules travaillés</legend><div class="cm-seg"><label><input type="radio" name="mods_mode" value="tous" checked><span>Tous les modules</span></label><label><input type="radio" name="mods_mode" value="choix"><span>Choisir les modules</span></label></div>';
		echo '<div id="cm-mods" class="cm-mods" hidden><div class="cm-mods-tools"><button type="button" class="button-link" data-mods="all">Tout cocher</button> · <button type="button" class="button-link" data-mods="none">Tout décocher</button></div><div id="cm-mods-list"></div><div id="cm-colors" class="cm-colors-box" hidden></div></div></fieldset>';
		echo '<p><label for="cm-titre">Titre imprimé sur les plateaux</label><input id="cm-titre" name="titre" type="text" class="regular-text" maxlength="120"><span class="cm-muted" style="display:block;font-size:12px">Proposé d’après vos choix, modifiable.</span></p>';
		echo '<label class="cm-check"><input type="checkbox" name="courte" value="1"> Partie courte : les pions partent de la case 6</label>';
		echo '<fieldset><legend>Réponses</legend><label class="cm-check"><input type="checkbox" name="qcm" value="1"> Afficher les propositions de réponse (QCM)</label><span class="cm-muted" style="display:block;font-size:12px">Décoché : les questions à choix multiple deviennent des questions ouvertes, le duo répond sans voir de propositions.</span></fieldset>';
		echo '<div class="cm-row"><p><label for="cm-tables">Plateaux</label><input id="cm-tables" name="tables" type="number" min="1" max="12" value="3"><span class="cm-muted" style="display:block;font-size:12px">2 à 4 duos par plateau</span></p>';
		echo '<p><label for="cm-duree">Durée de la partie</label><input id="cm-duree" name="duree" type="number" min="10" max="240" step="5" value="' . (int) cm_settings()['window_min'] . '"> min<span class="cm-muted" style="display:block;font-size:12px">aucune question ne revient pendant la partie</span></p></div>';
		echo '<p><button class="button button-primary button-hero cm-yellow" type="submit">Créer la partie</button></p></form></div>';

		echo '<div class="cm-card cm-grow"><h2>Questions disponibles <span class="cm-muted" id="cm-mx-total"></span></h2><div id="cm-mx"></div>';
		echo '<div class="cm-warn" id="cm-mx-warn" hidden></div>';
		echo '<script type="application/json" id="cm-mx-data">' . wp_json_encode( $data ) . '</script></div></div>';

		echo '</div>';
	}

	/**
	 * Comptes par année, orientation, zone et niveau (pour l'aperçu en direct).
	 */
	private static function matrix_data() {
		global $wpdb;
		$s     = cm_settings();
		$where = array( "q.statut <> 'exclu'" );
		if ( ! $s['include_context'] ) {
			$where[] = 'q.contexte = 0';
		}
		if ( ! $s['include_review'] ) {
			$where[] = "q.statut <> 'a_revoir'";
		}
		$qz   = 'q.' . CM_DB::col( 'zone' );
		$qn   = 'q.' . CM_DB::col( 'niveau' );
		$rows = $wpdb->get_results( "SELECT m.code AS module, m.annee, m.orientation, $qz AS zone, $qn AS niveau, COUNT(*) AS n FROM " . CM_DB::bq() . ' q JOIN ' . CM_DB::bm() . ' m ON m.code = q.module WHERE ' . implode( ' AND ', $where ) . " AND q.doublon_de = 0 GROUP BY m.code, m.annee, m.orientation, $qz, $qn", ARRAY_A ); // phpcs:ignore
		$mods = $wpdb->get_results( 'SELECT code, titre, annee, orientation, ' . CM_DB::col( 'zone' ) . ' AS zone, ' . CM_DB::col( 'zone2' ) . ' AS zone2 FROM ' . CM_DB::bm() . ( CM_DB::bank() ? ' WHERE actif = 1' : '' ) . ' ORDER BY code', ARRAY_A ); // phpcs:ignore
		$zones = array();
		foreach ( cm_zones() as $k => $z ) {
			$zones[] = array( 'key' => $k, 'label' => $z['label'], 'color' => $z['color'] );
		}
		// Titre proposé dans la langue de la partie.
		$tl = array();
		foreach ( array_keys( CM_I18N::LANGS ) as $l ) {
			$tl[ $l ] = array(
				'y1'    => CM_I18N::year_label( '1', $l ),
				'y12'   => CM_I18N::year_label( '1,2', $l ),
				'y13'   => CM_I18N::year_label( '1,3', $l ),
				'y23'   => CM_I18N::year_label( '2,3', $l ),
				'y123'  => CM_I18N::year_label( '1,2,3', $l ),
				'y2'    => CM_I18N::year_label( '2', $l ),
				'y3'    => CM_I18N::year_label( '3', $l ),
				'prog'  => array( 'fr' => 'Programme de ', 'de' => 'Programm ', 'it' => 'Programma del ' )[ $l ],
				'maths' => array( 'fr' => ' + maths', 'de' => ' + Mathe', 'it' => ' + matematica' )[ $l ],
				'ors'   => array( 'tc' => CM_I18N::orientation_label( 'tc', $l ), 'stockage' => CM_I18N::orientation_label( 'stockage', $l ) ),
			);
		}
		return array( 'rows' => $rows, 'zones' => $zones, 'modules' => $mods, 'years' => array( '1' => '1re année', '2' => '2e année', '3' => '3e année' ), 'ors' => array( 'tc' => 'Tronc commun', 'stockage' => 'Orientation stockage' ), 'tl' => $tl );
	}

	private static function new_code() {
		global $wpdb;
		$letters = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
		for ( $i = 0; $i < 50; $i++ ) {
			$code = '';
			for ( $j = 0; $j < 4; $j++ ) {
				$code .= $letters[ random_int( 0, strlen( $letters ) - 1 ) ];
			}
			// Un code n'est jamais redonné : les plateaux imprimés restent valables quand on réinitialise une partie.
			$used = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . CM_DB::t( 'parties' ) . " WHERE code = %s AND statut <> 'archive'", $code ) ); // phpcs:ignore
			if ( ! $used ) {
				return $code;
			}
		}
		return $code;
	}

	public static function create_partie() {
		global $wpdb;
		self::check( 'cm_create' );
		$nom    = sanitize_text_field( wp_unslash( $_POST['nom'] ?? '' ) );
		$annee  = implode( ',', cm_years( implode( ',', array_map( 'sanitize_key', (array) ( $_POST['annee'] ?? array( '1' ) ) ) ) ) ); // phpcs:ignore
		$or     = array_intersect( array_map( 'sanitize_key', (array) ( $_POST['orientations'] ?? array() ) ), array( 'tc', 'stockage' ) );
		$or     = $or ? $or : array( 'tc' );
		$maths  = empty( $_POST['maths'] ) ? 0 : 1;
		$tables = max( 1, min( 12, (int) ( $_POST['tables'] ?? 1 ) ) );
		$qcm    = empty( $_POST['qcm'] ) ? 0 : 1;
		$langue = CM_I18N::clean( wp_unslash( $_POST['langue'] ?? 'fr' ) ); // phpcs:ignore
		$depart = empty( $_POST['courte'] ) ? 0 : 6;
		$duree  = max( 10, min( 240, (int) ( $_POST['duree'] ?? cm_settings()['window_min'] ) ) );
		// Modules choisis : seulement ceux qui appartiennent à la banque de la partie.
		$mods = array();
		if ( 'choix' === ( $_POST['mods_mode'] ?? '' ) ) { // phpcs:ignore
			$want  = array_map( 'sanitize_text_field', (array) ( $_POST['modules'] ?? array() ) ); // phpcs:ignore
			$avail = $wpdb->get_col( 'SELECT code FROM ' . CM_DB::bm() . ' m WHERE ' . CM_DB::bank_where( $annee, $or, $maths ) ); // phpcs:ignore
			$mods  = array_values( array_intersect( $want, $avail ) );
		}
		$titre = sanitize_text_field( wp_unslash( $_POST['titre'] ?? '' ) );
		$titre = $titre ? $titre : CM_I18N::default_title( $annee, $or, $maths, $langue );
		$couleurs = $mods ? self::colors_from_post( $mods ) : array();
		$groupe = self::insert_game(
			array(
				'annee'        => $annee,
				'orientations' => implode( ',', $or ),
				'maths'        => $maths,
				'duree'        => $duree,
				'qcm'          => $qcm,
				'langue'       => $langue,
				'depart'       => $depart,
				'titre'        => $titre,
				'modules'      => implode( ',', $mods ),
				'couleurs'     => $couleurs ? wp_json_encode( $couleurs ) : '',
			),
			$nom ? $nom : 'Partie du ' . wp_date( 'd.m.Y' ),
			$tables
		);
		self::go_to( 'partie', array( 'groupe' => $groupe ) );
		exit;
	}

	/** Légende du plateau : les modules de la couleur dans une partie à modules choisis, sinon le mot habituel. */
	private static function legend_of( $p, $zone, $word ) {
		$cm   = cm_color_modules( $p );
		$lang = CM_I18N::of( $p );
		if ( ! $cm ) {
			return CM_I18N::t( $word, $lang );
		}
		$c = wp_list_pluck( $cm[ $zone ] ?? array(), 'code' );
		if ( ! $c ) {
			return CM_I18N::t( 'autres modules', $lang );
		}
		$short = cm_codes_short( $c );
		return mb_strlen( $short ) > 26 ? cm_codes_short( array_slice( $c, 0, 2 ) ) . ' +' . ( count( $c ) - 2 ) : $short;
	}

	/** Titre imprimé d'une partie. */
	private static function title_of( $p ) {
		return ! empty( $p['titre'] ) ? $p['titre'] : CM_I18N::default_title( $p['annee'], explode( ',', $p['orientations'] ), (int) $p['maths'], CM_I18N::of( $p ) );
	}

	/** Ligne sous le titre : modules choisis, ou toute la banque. */
	private static function subtitle_of( $p ) {
		global $wpdb;
		$mods = cm_modules_of( $p );
		$lang = CM_I18N::of( $p );
		if ( ! $mods ) {
			return CM_I18N::t( 'Tous les modules de l’année', $lang ) . ( $p['maths'] ? CM_I18N::t( ', avec les mathématiques', $lang ) : '' ) . ' · ' . cm_duree( $p ) . CM_I18N::t( ' min de jeu', $lang );
		}
		$in     = "'" . implode( "','", array_map( 'esc_sql', $mods ) ) . "'";
		$titres = $wpdb->get_results( 'SELECT code, titre FROM ' . CM_DB::bm() . " WHERE code IN ($in) ORDER BY code", OBJECT_K ); // phpcs:ignore
		$parts  = array();
		foreach ( $mods as $c ) {
			$t       = isset( $titres[ $c ] ) ? $titres[ $c ]->titre : '';
			if ( $t && 'fr' !== $lang && CM_DB::bank() && function_exists( 'lb_module_titre' ) ) {
				$t = lb_module_titre( $c, $lang );
			}
			$parts[] = $t && count( $mods ) <= 3 ? $c . ' ' . $t : $c;
		}
		return implode( ' · ', $parts ) . ' · ' . cm_duree( $p ) . CM_I18N::t( ' min de jeu', $lang );
	}

	public static function save_title() {
		global $wpdb;
		self::check( 'cm_titre' );
		$g = sanitize_key( wp_unslash( $_POST['groupe'] ?? '' ) );
		self::own_group( $g );
		$t    = sanitize_text_field( wp_unslash( $_POST['titre'] ?? '' ) );
		$data = array( 'titre' => mb_substr( $t, 0, 190 ) );
		if ( isset( $_POST['langue'] ) ) {
			$data['langue'] = CM_I18N::clean( wp_unslash( $_POST['langue'] ) ); // phpcs:ignore
		}
		$wpdb->update( CM_DB::t( 'parties' ), $data, array( 'groupe' => $g ) );
		self::go_to( 'partie', array( 'groupe' => $g, 'cm_msg' => rawurlencode( 'Titre et langue enregistrés.' ) ) );
		exit;
	}

	/**
	 * Page d'impression : un plateau A3 paysage par table, identiques sauf le numéro et le QR code.
	 */
	public static function print_boards() {
		global $wpdb;
		if ( ! current_user_can( self::cap() ) ) {
			wp_die( 'Accès refusé.' );
		}
		check_admin_referer( 'cm_print' );
		$g      = sanitize_key( wp_unslash( $_GET['groupe'] ?? '' ) );
		$tables = self::own_group( $g );
		if ( ! $tables ) {
			wp_die( 'Partie introuvable.' );
		}
		$tpl   = CM_I18N::template( 'plateau-a3', CM_I18N::of( $tables[0] ) );
		$titre = self::title_of( $tables[0] );
		$len   = mb_strlen( $titre );
		$size  = $len <= 42 ? 30 : ( $len <= 56 ? 25 : ( $len <= 72 ? 21 : 18 ) );
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		echo '<!DOCTYPE html><html lang="' . esc_attr( CM_I18N::of( $tables[0] ) ) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' . esc_html( 'Plateaux LogiTour – ' . $tables[0]['nom'] ) . '</title><meta name="robots" content="noindex">';
		echo '<link rel="preconnect" href="https://fonts.googleapis.com"><link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">';
		echo '<style>
@page { size: A3 landscape; margin: 0; }
* { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
body { margin: 0; background: #5b6672; font-family: Poppins, system-ui, sans-serif; }
.bar { position: sticky; top: 0; z-index: 5; display: flex; align-items: center; gap: 16px; flex-wrap: wrap; padding: 12px 20px; background: #313a45; color: #fff; font-size: 14px; }
.bar b { font-size: 16px; }
.bar button { border: 0; border-radius: 22px; background: #f5c400; color: #313a45; font: inherit; font-weight: 700; padding: 10px 22px; cursor: pointer; }
.bar span { color: #d9ddd6; }
.sheet { width: 1587px; height: 1123px; margin: 24px auto; box-shadow: 0 10px 30px rgba(0,0,0,.35); transform-origin: top left; }
.lt-qr svg { width: 100%; height: 100%; display: block; }
@media print {
  body { background: #fff; }
  .bar { display: none; }
  .sheet { width: 420mm; height: 297mm; margin: 0; box-shadow: none; overflow: hidden; page-break-after: always; break-after: page; }
  .sheet:last-child { page-break-after: auto; break-after: auto; }
}
</style></head><body>';
		echo '<div class="bar"><b>' . count( $tables ) . ' plateau' . ( count( $tables ) > 1 ? 'x' : '' ) . ' · ' . esc_html( $titre ) . '</b><span>Impression : A3 paysage, en couleur, marges « aucune », graphiques d’arrière-plan activés.</span><button type="button" onclick="window.print()">Imprimer</button></div>';
		foreach ( $tables as $t ) {
			echo '<div class="sheet">' . strtr( // Gabarit livré avec l'extension, valeurs échappées.
				$tpl,
				array(
					'{{TITRE}}'        => esc_html( $titre ),
					'{{TITRE_TAILLE}}' => (string) $size,
					'{{SOUS_TITRE}}'   => esc_html( self::subtitle_of( $t ) ),
					'{{PLATEAU}}'      => (string) (int) $t['table_no'],
					'{{CODE}}'         => esc_html( $t['code'] ),
					'{{URL}}'          => esc_attr( CM_Front::url( $t['code'] ) ),
					'{{Z_RECEPTION}}'  => esc_html( self::legend_of( $t, 'reception', 'Contrôle' ) ),
					'{{Z_STOCKAGE}}'   => esc_html( self::legend_of( $t, 'stockage', 'Rangement' ) ),
					'{{Z_EXPEDITION}}' => esc_html( self::legend_of( $t, 'expedition', 'Préparation' ) ),
					'{{Z_SECURITE}}'   => esc_html( self::legend_of( $t, 'securite', 'Prévention' ) ),
					'{{Z_MATHS}}'      => esc_html( self::legend_of( $t, 'maths', 'Calcul' ) ),
				)
			) . '</div>'; // phpcs:ignore
		}
		echo '<script src="' . esc_url( CM_URL . 'assets/qrcode.js?ver=' . CM_VERSION ) . '"></script><script>
document.querySelectorAll(".lt-qr").forEach(function (el) { var q = qrcode(0, "M"); q.addData(el.getAttribute("data-qr")); q.make(); el.innerHTML = q.createSvgTag({ cellSize: 4, margin: 0, scalable: true }); });
function fit() { var w = Math.min(1, (window.innerWidth - 32) / 1587); document.querySelectorAll(".sheet").forEach(function (s) { s.style.transform = w < 1 ? "scale(" + w + ")" : ""; s.style.marginBottom = w < 1 ? (24 - 1123 * (1 - w)) + "px" : ""; s.style.marginLeft = w < 1 ? "16px" : ""; }); }
window.addEventListener("resize", fit); fit();
window.addEventListener("beforeprint", function () { document.querySelectorAll(".sheet").forEach(function (s) { s.style.transform = ""; s.style.margin = ""; }); });
window.addEventListener("afterprint", fit);
</script></body></html>';
		exit;
	}

	public static function save_duos() {
		global $wpdb;
		self::check( 'cm_duos' );
		$p = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . CM_DB::t( 'parties' ) . ' WHERE id = %d', (int) ( $_POST['partie'] ?? 0 ) ), ARRAY_A ); // phpcs:ignore
		if ( ! $p || ! self::can_manage( $p ) ) {
			wp_die( 'Plateau introuvable.' );
		}
		$names = array_filter( array_map( 'trim', (array) ( $_POST['duos'] ?? array() ) ), 'strlen' ); // phpcs:ignore
		if ( count( $names ) >= 2 ) {
			CM_Game::set_duos( $p, array_values( $names ), ! empty( $_POST['hasard'] ) );
			$msg = 'Duos du plateau ' . (int) $p['table_no'] . ' enregistrés.';
		} else {
			$msg = 'Il faut au moins 2 duos par plateau.';
		}
		self::go_to( 'partie', array( 'groupe' => $p['groupe'], 'cm_msg' => rawurlencode( $msg ) ) );
		exit;
	}

	public static function chrono() {
		global $wpdb;
		self::check( 'cm_chrono' );
		$g = sanitize_key( wp_unslash( $_POST['groupe'] ?? '' ) );
		self::own_group( $g );
		$wpdb->update( CM_DB::t( 'parties' ), array( 'debut' => gmdate( 'Y-m-d H:i:s' ) ), array( 'groupe' => $g ) );
		self::go_to( 'partie', array( 'groupe' => $g, 'cm_msg' => rawurlencode( 'Chrono lancé.' ) ) );
		exit;
	}

	public static function end_partie() {
		global $wpdb;
		self::check( 'cm_end' );
		$g = sanitize_key( wp_unslash( $_POST['groupe'] ?? '' ) );
		self::own_group( $g, false );
		$wpdb->update( CM_DB::t( 'parties' ), array( 'statut' => 'terminee' ), array( 'groupe' => $g, 'statut' => 'active' ) );
		self::go_to( 'partie', array( 'groupe' => $g, 'cm_msg' => rawurlencode( 'Partie terminée : les codes ne fonctionnent plus.' ) ) );
		exit;
	}

	private static function page_groupe( $groupe ) {
		global $wpdb;
		$tp     = CM_DB::t( 'parties' );
		$tt     = CM_DB::t( 'tirages' );
		$tq     = CM_DB::bq();
		$tables = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $tp WHERE groupe = %s ORDER BY table_no", $groupe ), ARRAY_A ); // phpcs:ignore
		if ( $tables && ! self::can_manage( $tables[0] ) ) {
			$tables = array();
		}
		if ( ! $tables ) {
			self::header( 'Partie introuvable' );
			echo '</div>';
			return;
		}
		$p      = $tables[0];
		$active = 'active' === $p['statut'] && strtotime( $p['expires'] . ' UTC' ) > time();
		if ( $p['supprime'] ) {
			self::header( $p['nom'], 'Partie dans la corbeille' );
			echo '<p><a href="' . esc_url( self::link( 'parties', array( 'etat' => 'corbeille' ) ) ) . '">← Corbeille</a></p>';
			echo '<div class="cm-card cm-bin-card"><h2>' . self::icon_bin() . 'Cette partie est dans la corbeille</h2><p class="cm-muted">Supprimée le ' . esc_html( get_date_from_gmt( $p['supprime'], 'd.m.Y à H:i' ) ) . '. Ses codes ne fonctionnent plus. Elle sera effacée définitivement ' . self::BIN_DAYS . ' jours après sa suppression.</p><div class="cm-row-actions">' . self::restore_form( $groupe ) . self::purge_form( $groupe, $p['nom'] ) . '</div></div></div>'; // phpcs:ignore
			return;
		}
		self::header( $p['nom'], cm_year_label( $p['annee'] ) . ' · ' . implode( ' + ', array_map( 'cm_orientation_label', explode( ',', $p['orientations'] ) ) ) . ( $p['maths'] ? ' + maths' : '' ) );
		echo '<p><a href="' . esc_url( self::link( 'parties' ) ) . '">← Mes parties de jeu</a></p>';

		$mods  = cm_modules_of( $p );
		$print = self::print_url( $groupe );
		if ( 'archive' === $p['statut'] ) {
			echo '<div class="notice notice-info inline"><p>Partie archivée : ce sont les résultats d’une classe précédente. Les plateaux et leurs codes servent maintenant à la partie réinitialisée.</p></div>';
		} else {
			echo '<div class="cm-card cm-reset-card"><div class="cm-card-head"><div><h2>Rejouer avec une autre classe</h2><p class="cm-muted" style="margin:4px 0 0">« Réinitialiser » garde les mêmes codes : réutilisez les plateaux déjà imprimés. Les résultats de cette classe restent consultables dans « Mes parties de jeu ».</p></div>' . self::reset_form( $groupe, $p['nom'], true ) . '</div></div>'; // phpcs:ignore
		}
		if ( 'archive' !== $p['statut'] ) :
		echo '<div class="cm-card cm-print-card"><div class="cm-card-head"><h2>Plateaux à imprimer <span class="cm-muted">· un plateau A3 par table, avec son QR code</span></h2><a class="button button-primary cm-yellow" href="' . esc_url( $print ) . '" target="_blank" rel="noopener">Imprimer les ' . count( $tables ) . ' plateaux (A3)</a></div>';
		echo '<form method="post" action="' . esc_url( self::post_url() ) . '" class="cm-titre-form">';
		wp_nonce_field( 'cm_titre' );
		echo '<input type="hidden" name="action" value="cm_titre"><input type="hidden" name="groupe" value="' . esc_attr( $groupe ) . '"><label for="cm-titre-edit">Titre imprimé</label><input id="cm-titre-edit" type="text" name="titre" class="regular-text" maxlength="120" value="' . esc_attr( self::title_of( $p ) ) . '"> <label for="cm-langue-edit">Langue</label><select id="cm-langue-edit" name="langue">' . implode( '', array_map( function ( $k, $l ) use ( $p ) { return '<option value="' . esc_attr( $k ) . '"' . selected( CM_I18N::of( $p ), $k, false ) . '>' . esc_html( $l ) . '</option>'; }, array_keys( CM_I18N::LANGS ), CM_I18N::LANGS ) ) . '</select> <button class="button">Enregistrer</button></form>';
		echo '<p class="cm-muted" style="margin:8px 0 0">Sous le titre : ' . esc_html( self::subtitle_of( $p ) ) . '</p></div>';

		if ( self::pro_mods( $p ) ) {
			if ( ! cm_colors_of( $p ) ) {
				echo '<div class="notice notice-warning inline"><p>Cette partie a été créée avant la répartition des couleurs : voici la répartition proposée. Cliquez sur « Enregistrer les couleurs » pour l’appliquer.</p></div>';
			}
			echo '<div class="cm-card cm-colors-card"><div class="cm-card-head"><div><h2>Couleurs des cases</h2><p class="cm-muted" style="margin:4px 0 0">Partie à modules choisis : chaque couleur couvre les modules ci-dessous. Une couleur vide pioche dans les autres couleurs, à la même charge.</p></div></div>';
			echo '<form method="post" action="' . esc_url( self::post_url() ) . '">';
			wp_nonce_field( 'cm_couleurs' );
			echo '<input type="hidden" name="action" value="cm_couleurs"><input type="hidden" name="groupe" value="' . esc_attr( $groupe ) . '">' . self::colors_table( $p ); // phpcs:ignore
			echo '<p class="cm-actions"><button class="button button-primary">Enregistrer les couleurs</button> <button class="button" name="auto" value="1">Répartir automatiquement</button></p></form></div>';
		}
		echo '<div class="cm-card"><div class="cm-card-head"><h2>Codes des plateaux</h2>';
		if ( $active ) {
			echo '<div class="cm-actions"><button type="button" class="button" onclick="window.print()">Imprimer les codes</button><form method="post" action="' . esc_url( self::post_url() ) . '">';
			wp_nonce_field( 'cm_end' );
			echo '<input type="hidden" name="action" value="cm_end"><input type="hidden" name="groupe" value="' . esc_attr( $groupe ) . '"><button class="button">Terminer la partie</button></form></div>';
		}
		echo '</div>';
		$rest = cm_restant( $p );
		echo '<div class="cm-chrono' . ( 0 === $rest ? ' over' : '' ) . '"><b>Durée : ' . cm_duree( $p ) . ' min · ' . ( empty( $p['qcm'] ) ? 'questions ouvertes' : 'avec propositions (QCM)' ) . '</b><span>';
		if ( null === $rest ) {
			echo 'Le chrono démarre au premier tirage, sur n’importe quel plateau.';
		} elseif ( $rest > 0 ) {
			echo 'Temps restant : <strong>' . (int) ceil( $rest / 60 ) . ' min</strong> (fin à ' . esc_html( wp_date( 'H:i', strtotime( $p['debut'] . ' UTC' ) + 60 * cm_duree( $p ) ) ) . ').';
		} else {
			echo 'Temps écoulé : le duo le plus avancé de chaque plateau gagne.';
		}
		if ( $active ) {
			echo '</span><form method="post" action="' . esc_url( self::post_url() ) . '">';
			wp_nonce_field( 'cm_chrono' );
			echo '<input type="hidden" name="action" value="cm_chrono"><input type="hidden" name="groupe" value="' . esc_attr( $groupe ) . '"><button class="button">' . ( null === $rest ? 'Démarrer le chrono maintenant' : 'Relancer le chrono' ) . '</button></form></div>';
		} else {
			echo '</span></div>';
		}
		echo '<div class="cm-codes">';
		foreach ( $tables as $t ) {
			$url = CM_Front::url( $t['code'] );
			echo '<div class="cm-code-card"><div class="cm-qr" data-qr="' . esc_attr( $url ) . '"></div><span>Plateau ' . (int) $t['table_no'] . '</span><b>' . esc_html( $t['code'] ) . '</b></div>';
		}
		echo '</div><p class="cm-muted">Valables jusqu’au ' . esc_html( get_date_from_gmt( $p['expires'], 'd.m.Y à H:i' ) ) . '. Sur chaque plateau, un joueur scanne le QR code ou saisit le code dans l’appli.</p></div>';

		endif;

		// Duos de chaque plateau : classement en direct et saisie des noms.
		echo '<div class="cm-card"><div class="cm-card-head"><h2>Duos par plateau <span class="cm-muted">· case, questions et réponses justes de chaque duo</span></h2></div><div class="cm-duos-grid">';
		foreach ( $tables as $t ) {
			$jeu = CM_Game::state( $t );
			echo '<div class="cm-duo-card"><h3>Plateau ' . (int) $t['table_no'] . ' <code>' . esc_html( $t['code'] ) . '</code></h3>';
			if ( $jeu['duos'] ) {
				$rank = $jeu['duos'];
				usort(
					$rank,
					function ( $a, $b ) {
						$w = array( 'gagne' => 2, 'quai' => 1, 'jeu' => 0 );
						return array( $w[ $b['statut'] ], $b['position'], $b['justes'] ) <=> array( $w[ $a['statut'] ], $a['position'], $a['justes'] );
					}
				);
				echo '<table class="cm-matrix cm-duo-table"><thead><tr><th>Duo</th><th>Case</th><th>Questions</th><th>Justes</th><th>Réussite</th></tr></thead><tbody>';
				foreach ( $rank as $d ) {
					$badge = 'gagne' === $d['statut'] ? ' <span class="cm-pill" style="background:#067030">gagnant</span>' : ( 'quai' === $d['statut'] ? ' <span class="cm-pill" style="background:#b04a34">au quai</span>' : '' );
					$turn  = (int) $d['id'] === (int) $jeu['tour'] ? ' <span class="cm-tag">à son tour</span>' : '';
					echo '<tr><td>' . esc_html( $d['nom'] ) . $badge . $turn . '</td><td>' . (int) $d['position'] . ' / 30</td><td>' . (int) $d['questions'] . '</td><td>' . (int) $d['justes'] . '</td><td>' . ( $d['questions'] ? round( 100 * $d['justes'] / $d['questions'] ) . ' %' : '—' ) . '</td></tr>';
				}
				echo '</tbody></table>';
			} else {
				echo '<p class="cm-muted">Pas encore de duos : saisissez-les ici, ou les apprentis le feront dans l’appli.</p>';
			}
			if ( $active ) {
				echo '<details' . ( $jeu['duos'] ? '' : ' open' ) . '><summary>' . ( $jeu['duos'] ? 'Modifier les duos' : 'Saisir les duos' ) . '</summary><form method="post" action="' . esc_url( self::post_url() ) . '">';
				wp_nonce_field( 'cm_duos' );
				echo '<input type="hidden" name="action" value="cm_duos"><input type="hidden" name="partie" value="' . (int) $t['id'] . '">';
				for ( $i = 0; $i < 4; $i++ ) {
					$d = $jeu['duos'][ $i ] ?? null;
					echo '<input type="text" name="duos[]" value="' . esc_attr( $d ? $d['nom'] : '' ) . '" placeholder="Duo ' . ( $i + 1 ) . ' : ex. Léa et Marc" aria-label="Duo ' . ( $i + 1 ) . '">';
				}
				echo '<label class="cm-check"><input type="checkbox" name="hasard" value="1" checked> Tirer au sort le duo qui commence</label><button class="button">Enregistrer</button></form></details>';
			}
			echo '</div>';
		}
		echo '</div></div>';

		$ids = wp_list_pluck( $tables, 'id' );
		$in  = implode( ',', array_map( 'intval', $ids ) );
		$per = $wpdb->get_results( "SELECT partie_id, SUM(verdict='juste') AS j, SUM(verdict='faux') AS f, SUM(type='imprevu') AS im FROM $tt WHERE partie_id IN ($in) GROUP BY partie_id", OBJECT_K ); // phpcs:ignore
		echo '<div class="cm-cols"><div class="cm-card"><h2>Bilan par plateau</h2><table class="widefat striped cm-table"><thead><tr><th>Plateau</th><th>Justes</th><th>Surcharges</th><th>Imprévus</th><th>Réussite</th></tr></thead><tbody>';
		foreach ( $tables as $t ) {
			$r = $per[ $t['id'] ] ?? null;
			$j = (int) ( $r->j ?? 0 );
			$f = (int) ( $r->f ?? 0 );
			echo '<tr><td>Plateau ' . (int) $t['table_no'] . ' <code>' . esc_html( $t['code'] ) . '</code></td><td>' . $j . '</td><td>' . $f . '</td><td>' . (int) ( $r->im ?? 0 ) . '</td><td>' . ( $j + $f ? round( 100 * $j / ( $j + $f ) ) . ' %' : '—' ) . '</td></tr>';
		}
		echo '</tbody></table></div>';

		$cells = $wpdb->get_results( "SELECT zone, niveau, SUM(verdict='juste') AS j, SUM(verdict='faux') AS f FROM $tt WHERE partie_id IN ($in) AND type='question' GROUP BY zone, niveau", ARRAY_A ); // phpcs:ignore
		$grid  = array();
		foreach ( $cells as $c ) {
			$grid[ $c['zone'] ][ (int) $c['niveau'] ] = $c;
		}
		echo '<div class="cm-card cm-grow"><h2>Réussite par couleur et par charge</h2><table class="cm-matrix"><thead><tr><th>Couleur</th><th>Charge 1</th><th>Charge 2</th><th>Charge 3</th><th>Charge 4</th></tr></thead><tbody>';
		foreach ( cm_zones() as $k => $z ) {
			echo '<tr><td><span class="cm-sw" style="background:' . esc_attr( $z['color'] ) . '"></span>' . esc_html( $z['label'] ) . '</td>';
			foreach ( array( 1, 2, 3, 4 ) as $n ) {
				$c = $grid[ $k ][ $n ] ?? null;
				$j = (int) ( $c['j'] ?? 0 );
				$f = (int) ( $c['f'] ?? 0 );
				echo '<td>' . ( $j + $f ? esc_html( $j . '/' . ( $j + $f ) ) : '<span class="cm-muted">—</span>' ) . '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table></div></div>';

		$missed = $wpdb->get_results( "SELECT t.item_id, t.zone, t.niveau, p.table_no, q.module, q.titre, q.categorie FROM $tt t JOIN $tp p ON p.id = t.partie_id LEFT JOIN $tq q ON q.question_id = t.item_id WHERE t.partie_id IN ($in) AND t.type='question' AND t.verdict='faux' ORDER BY q.module, t.niveau", ARRAY_A ); // phpcs:ignore
		echo '<div class="cm-card"><div class="cm-card-head"><h2>Questions ratées <span class="cm-muted">· à reprendre au prochain cours</span></h2>';
		echo '<a class="button" href="' . esc_url( self::export_url( $groupe ) ) . '">Exporter en CSV</a></div>';
		if ( ! $missed ) {
			echo '<p class="cm-muted">Aucune question ratée pour l’instant.</p>';
		} else {
			echo '<table class="widefat striped cm-table"><thead><tr><th>Module</th><th>Question</th><th>Couleur</th><th>Charge</th><th>Plateau</th></tr></thead><tbody>';
			foreach ( $missed as $m ) {
				echo '<tr><td><strong>' . esc_html( $m['module'] ) . '</strong><br><span class="cm-muted">' . esc_html( $m['categorie'] ) . '</span></td><td>' . esc_html( $m['titre'] ) . '</td><td>' . self::zone_pill( $m['zone'] ) . '</td><td>' . (int) $m['niveau'] . '</td><td>' . (int) $m['table_no'] . '</td></tr>'; // phpcs:ignore
			}
			echo '</tbody></table>';
		}
		echo '</div>';
		echo '<div class="cm-card cm-bin-card"><div class="cm-card-head"><div><h2>Supprimer la partie</h2><p class="cm-muted" style="margin:4px 0 0">Elle part dans la corbeille ' . self::BIN_DAYS . ' jours : vous pourrez la restaurer avec ses résultats.</p></div>' . self::trash_form( $groupe, $active ) . '</div></div>'; // phpcs:ignore
		echo '</div>';
	}

	public static function export_bilan() {
		global $wpdb;
		if ( ! current_user_can( self::cap() ) ) {
			wp_die( 'Accès refusé.' );
		}
		check_admin_referer( 'cm_export_bilan' );
		$g    = sanitize_key( wp_unslash( $_GET['groupe'] ?? '' ) );
		self::own_group( $g );
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT p.table_no, d.nom, t.drawn_at, t.zone, t.niveau, t.verdict, q.question_id, q.module, q.categorie, q.titre FROM ' . CM_DB::t( 'tirages' ) . ' t JOIN ' . CM_DB::t( 'parties' ) . ' p ON p.id = t.partie_id LEFT JOIN ' . CM_DB::t( 'duos' ) . ' d ON d.id = t.duo_id LEFT JOIN ' . CM_DB::bq() . " q ON q.question_id = t.item_id WHERE p.groupe = %s AND t.type = 'question' ORDER BY t.drawn_at", $g ), ARRAY_N ); // phpcs:ignore
		self::csv( 'bilan-logitour-' . $g . '.csv', array( 'plateau', 'duo', 'tire_le_utc', 'zone', 'charge', 'verdict', 'id_sensei', 'module', 'categorie', 'question' ), $rows );
	}

	/* ---------- Guide ---------- */

	public static function page_guide() {
		self::header( 'Guide de l’enseignant', 'Installer, préparer, animer et conclure une partie de LogiTour.' );
		echo '<nav class="lt-toc">';
		foreach ( array( 'acces' => 'Accès', 'materiel' => 'Matériel', 'creer' => 'Créer', 'imprimer' => 'Imprimer', 'lancer' => 'Lancer', 'pendant' => 'Pendant', 'apres' => 'Résultats', 'rejouer' => 'Rejouer', 'temps' => 'Adapter', 'faq' => 'Problèmes fréquents' ) as $k => $l ) {
			echo '<a href="#g-' . esc_attr( $k ) . '">' . esc_html( $l ) . '</a>';
		}
		echo '</nav><div class="cm-card">';
		// Fichier statique livré avec l'extension.
		echo file_get_contents( CM_DIR . 'assets/guide.html' ); // phpcs:ignore
		echo '<p class="lt-actions"><a class="button button-primary cm-yellow" href="' . esc_url( self::link( 'nouvelle' ) ) . '">Créer une partie</a> <a class="button" href="' . esc_url( CM_Front::rules_url() ) . '" target="_blank" rel="noopener">Fiche des règles (A4)</a> <a class="button" href="' . esc_url( CM_Front::url() ) . '" target="_blank" rel="noopener">Voir l’appli</a></p></div></div>';
	}

	/** Fiche des règles : lien vers la page A4 (ouverte aussi aux élèves). */
	public static function page_rules() {
		self::header( 'Fiche des règles', 'Une page A4 que les élèves lisent seuls. Les mêmes règles sont dans l’appli (icône livre).' );
		echo '<div class="cm-card"><p><a class="button button-primary cm-yellow" href="' . esc_url( CM_Front::rules_url() ) . '" target="_blank" rel="noopener">Ouvrir la fiche (A4, à imprimer)</a></p>';
		echo '<p class="cm-muted">Adresse à partager avec les élèves : <code>' . esc_html( CM_Front::rules_url() ) . '</code></p>';
		echo '<iframe src="' . esc_url( CM_Front::rules_url() ) . '" title="Fiche des règles" style="width:100%;height:1200px;border:1px solid #d9ddd6;border-radius:8px;background:#5b6672"></iframe></div></div>';
	}

	/* ---------- Banque ---------- */

	public static function page_bank() {
		if ( self::bank_moved() ) {
			return;
		}
		global $wpdb;
		self::header( 'Banque de questions', 'Un niveau, une couleur et un statut par question. Les questions restent dans Sensei.' );
		$tq = CM_DB::t( 'questions' );
		$tm = CM_DB::t( 'modules' );
		list( $mx, $low, $all ) = self::matrix_table( CM_DB::matrix(), false );
		$counts = $wpdb->get_row( "SELECT COUNT(*) AS n, SUM(statut='exclu') AS ex, SUM(statut='a_revoir') AS rv, SUM(contexte=1) AS cx, SUM(statut='valide') AS va FROM $tq", ARRAY_A ); // phpcs:ignore
		echo '<div class="cm-kpis"><div><b>' . number_format_i18n( (int) $counts['n'] ) . '</b>questions classées</div><div><b>' . number_format_i18n( $all ) . '</b>jouables</div><div><b>' . (int) $counts['va'] . '</b>validées</div><div><b>' . (int) $counts['ex'] . '</b>doublons exclus</div><div><b>' . (int) $counts['rv'] . '</b>à revoir</div><div><b>' . (int) $counts['cx'] . '</b>avec contexte requis</div></div>';
		echo '<div class="cm-card"><h2>Toute la banque, par couleur et par charge</h2>' . $mx . '</div>'; // phpcs:ignore

		$f = array(
			'annee'  => sanitize_key( $_GET['annee'] ?? '' ), // phpcs:ignore
			'module' => sanitize_text_field( wp_unslash( $_GET['module'] ?? '' ) ), // phpcs:ignore
			'zone'   => sanitize_key( $_GET['zone'] ?? '' ), // phpcs:ignore
			'niveau' => (int) ( $_GET['niveau'] ?? 0 ), // phpcs:ignore
			'statut' => sanitize_key( $_GET['statut'] ?? '' ), // phpcs:ignore
			's'      => sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) ), // phpcs:ignore
		);
		$where = array( '1=1' );
		if ( $f['annee'] ) {
			$where[] = $wpdb->prepare( 'm.annee = %s', $f['annee'] );
		}
		if ( $f['module'] ) {
			$where[] = $wpdb->prepare( 'q.module = %s', $f['module'] );
		}
		if ( $f['zone'] ) {
			$where[] = $wpdb->prepare( 'q.zone = %s', $f['zone'] );
		}
		if ( $f['niveau'] ) {
			$where[] = $wpdb->prepare( 'q.niveau = %d', $f['niveau'] );
		}
		if ( 'contexte' === $f['statut'] ) {
			$where[] = 'q.contexte = 1';
		} elseif ( $f['statut'] ) {
			$where[] = $wpdb->prepare( 'q.statut = %s', $f['statut'] );
		}
		if ( $f['s'] ) {
			$where[] = $wpdb->prepare( 'q.titre LIKE %s', '%' . $wpdb->esc_like( $f['s'] ) . '%' );
		}
		$w     = implode( ' AND ', $where );
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $tq q JOIN $tm m ON m.code = q.module WHERE $w" ); // phpcs:ignore
		$paged = max( 1, (int) ( $_GET['paged'] ?? 1 ) ); // phpcs:ignore
		$per   = 50;
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT q.*, m.annee FROM $tq q JOIN $tm m ON m.code = q.module WHERE $w ORDER BY q.module, q.niveau, q.question_id LIMIT %d OFFSET %d", $per, ( $paged - 1 ) * $per ), ARRAY_A ); // phpcs:ignore
		$mods  = $wpdb->get_col( "SELECT code FROM $tm ORDER BY code" ); // phpcs:ignore

		echo '<div class="cm-card"><form method="get" class="cm-filters"><input type="hidden" name="page" value="logitour-banque">';
		echo '<select name="annee"><option value="">Toutes les années</option>';
		foreach ( array( '1', '2', '3', 'all' ) as $a ) {
			echo '<option value="' . esc_attr( $a ) . '"' . selected( $f['annee'], $a, false ) . '>' . esc_html( cm_year_label( $a ) ) . '</option>';
		}
		echo '</select><select name="module"><option value="">Tous les modules</option>';
		foreach ( $mods as $m ) {
			echo '<option' . selected( $f['module'], $m, false ) . '>' . esc_html( $m ) . '</option>';
		}
		echo '</select><select name="zone"><option value="">Toutes les couleurs</option>';
		foreach ( cm_zones() as $k => $z ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $f['zone'], $k, false ) . '>' . esc_html( $z['label'] ) . '</option>';
		}
		echo '</select><select name="niveau"><option value="0">Toutes les charges</option>';
		foreach ( array( 1, 2, 3, 4 ) as $n ) {
			echo '<option value="' . (int) $n . '"' . selected( $f['niveau'], $n, false ) . '>Charge ' . (int) $n . '</option>';
		}
		echo '</select><select name="statut"><option value="">Tous les statuts</option>';
		foreach ( array( 'propose' => 'Proposé', 'valide' => 'Validé', 'a_revoir' => 'À revoir', 'exclu' => 'Exclu', 'contexte' => 'Contexte requis' ) as $k => $l ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $f['statut'], $k, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select><input type="search" name="s" value="' . esc_attr( $f['s'] ) . '" placeholder="Rechercher une question"><button class="button">Filtrer</button></form>';

		echo '<form method="post" action="' . esc_url( self::post_url() ) . '">';
		wp_nonce_field( 'cm_save_bank' );
		echo '<input type="hidden" name="action" value="cm_save_bank"><input type="hidden" name="back" value="' . esc_attr( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) ) . '">'; // phpcs:ignore
		echo '<div class="cm-card-head"><p class="cm-muted">' . number_format_i18n( $total ) . ' questions · page ' . (int) $paged . ' sur ' . max( 1, (int) ceil( $total / $per ) ) . '</p><button class="button button-primary">Enregistrer les modifications</button></div>';
		echo '<table class="widefat striped cm-table cm-bank"><thead><tr><th>ID</th><th>Module</th><th>Question</th><th>Charge</th><th>Couleur</th><th>Statut</th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			$id = (int) $r['question_id'];
			echo '<tr><td><a href="' . esc_url( get_edit_post_link( $id ) ? get_edit_post_link( $id ) : '#' ) . '">' . $id . '</a></td><td><strong>' . esc_html( $r['module'] ) . '</strong><br><span class="cm-muted">' . esc_html( $r['categorie'] ) . '</span></td>';
			echo '<td>' . esc_html( $r['titre'] ) . ( $r['contexte'] ? ' <span class="cm-tag">contexte requis</span>' : '' ) . ( $r['doublon_de'] ? ' <span class="cm-tag">doublon de ' . (int) $r['doublon_de'] . '</span>' : '' ) . '<br><span class="cm-muted">' . esc_html( $r['justification'] ) . '</span></td>';
			echo '<td><select name="niveau[' . $id . ']" class="cm-lv cm-lv-' . (int) $r['niveau'] . '">';
			foreach ( array( 1, 2, 3, 4 ) as $n ) {
				echo '<option value="' . (int) $n . '"' . selected( (int) $r['niveau'], $n, false ) . '>' . (int) $n . '</option>';
			}
			echo '</select></td><td><select name="zone[' . $id . ']">';
			foreach ( cm_zones() as $k => $z ) {
				echo '<option value="' . esc_attr( $k ) . '"' . selected( $r['zone'], $k, false ) . '>' . esc_html( $z['label'] ) . '</option>';
			}
			echo '</select></td><td><select name="statut[' . $id . ']">';
			foreach ( array( 'propose' => 'Proposé', 'valide' => 'Validé', 'a_revoir' => 'À revoir', 'exclu' => 'Exclu' ) as $k => $l ) {
				echo '<option value="' . esc_attr( $k ) . '"' . selected( $r['statut'], $k, false ) . '>' . esc_html( $l ) . '</option>';
			}
			echo '</select></td></tr>';
		}
		echo '</tbody></table></form>';
		$pages = (int) ceil( $total / $per );
		if ( $pages > 1 ) {
			echo '<div class="cm-pages">' . paginate_links( array( 'base' => add_query_arg( 'paged', '%#%' ), 'format' => '', 'current' => $paged, 'total' => $pages ) ) . '</div>'; // phpcs:ignore
		}
		echo '</div></div>';
	}

	public static function save_bank() {
		if ( CM_DB::bank() ) {
			wp_safe_redirect( admin_url( 'admin.php?page=logibanque' ) );
			exit;
		}
		global $wpdb;
		self::check( 'cm_save_bank', 'logitour_admin' );
		$tq    = CM_DB::t( 'questions' );
		$zones = cm_zones();
		$n     = 0;
		foreach ( (array) ( $_POST['niveau'] ?? array() ) as $id => $lv ) {
			$id   = (int) $id;
			$data = array( 'niveau' => max( 1, min( 4, (int) $lv ) ) );
			$z    = sanitize_key( $_POST['zone'][ $id ] ?? '' ); // phpcs:ignore
			if ( isset( $zones[ $z ] ) ) {
				$data['zone'] = $z;
			}
			$st = sanitize_key( $_POST['statut'][ $id ] ?? '' ); // phpcs:ignore
			if ( in_array( $st, array( 'propose', 'valide', 'a_revoir', 'exclu' ), true ) ) {
				$data['statut'] = $st;
			}
			$n += (int) $wpdb->update( $tq, $data, array( 'question_id' => $id ) );
		}
		$back = esc_url_raw( wp_unslash( $_POST['back'] ?? admin_url( 'admin.php?page=logitour-banque' ) ) );
		wp_safe_redirect( add_query_arg( 'cm_msg', rawurlencode( $n . ' question(s) modifiée(s).' ), $back ) );
		exit;
	}

	/* ---------- Modules ---------- */

	public static function page_modules() {
		if ( self::bank_moved() ) {
			return;
		}
		global $wpdb;
		self::header( 'Modules', 'L’année et l’orientation décident de la banque utilisée par une partie.' );
		$rows = $wpdb->get_results( 'SELECT m.*, COUNT(q.question_id) AS n, SUM(q.statut<>\'exclu\') AS ok FROM ' . CM_DB::t( 'modules' ) . ' m LEFT JOIN ' . CM_DB::t( 'questions' ) . ' q ON q.module = m.code GROUP BY m.code ORDER BY m.code', ARRAY_A ); // phpcs:ignore
		echo '<div class="cm-card"><form method="post" action="' . esc_url( self::post_url() ) . '">';
		wp_nonce_field( 'cm_save_modules' );
		echo '<input type="hidden" name="action" value="cm_save_modules"><div class="cm-card-head"><p class="cm-muted">' . count( $rows ) . ' modules. Changer la couleur d’un module ne modifie pas les questions déjà réglées une à une : cochez « appliquer aux questions » pour les aligner.</p><button class="button button-primary">Enregistrer</button></div>';
		echo '<table class="widefat striped cm-table"><thead><tr><th>Module</th><th>Intitulé</th><th>Année</th><th>Orientation</th><th>Couleur</th><th>Questions</th><th>Appliquer aux questions</th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			$c = esc_attr( $r['code'] );
			echo '<tr><td><strong>' . esc_html( $r['code'] ) . '</strong></td><td>' . esc_html( $r['titre'] ) . '</td><td><select name="annee[' . $c . ']">';
			foreach ( array( '' => '—', '1' => '1re année', '2' => '2e année', '3' => '3e année', 'all' => '1re à 3e année' ) as $v => $l ) {
				echo '<option value="' . esc_attr( $v ) . '"' . selected( $r['annee'], $v, false ) . '>' . esc_html( $l ) . '</option>';
			}
			echo '</select></td><td><select name="orientation[' . $c . ']">';
			foreach ( array( 'tc' => 'Tronc commun', 'stockage' => 'Orientation stockage' ) as $v => $l ) {
				echo '<option value="' . esc_attr( $v ) . '"' . selected( $r['orientation'], $v, false ) . '>' . esc_html( $l ) . '</option>';
			}
			echo '</select></td><td><select name="zone[' . $c . ']">';
			foreach ( cm_zones() as $k => $z ) {
				echo '<option value="' . esc_attr( $k ) . '"' . selected( $r['zone'], $k, false ) . '>' . esc_html( $z['label'] ) . '</option>';
			}
			echo '</select></td><td>' . (int) $r['ok'] . ' <span class="cm-muted">/ ' . (int) $r['n'] . '</span></td><td><input type="checkbox" name="apply[' . $c . ']" value="1" aria-label="Appliquer la couleur aux questions de ' . $c . '"></td></tr>';
		}
		echo '</tbody></table></form></div></div>';
	}

	public static function save_modules() {
		if ( CM_DB::bank() ) {
			wp_safe_redirect( admin_url( 'admin.php?page=logibanque' ) );
			exit;
		}
		global $wpdb;
		self::check( 'cm_save_modules', 'logitour_admin' );
		$zones = cm_zones();
		foreach ( (array) ( $_POST['annee'] ?? array() ) as $code => $a ) {
			$code = sanitize_text_field( $code );
			$a    = in_array( $a, array( '', '1', '2', '3', 'all' ), true ) ? $a : '';
			$o    = in_array( $_POST['orientation'][ $code ] ?? 'tc', array( 'tc', 'stockage' ), true ) ? $_POST['orientation'][ $code ] : 'tc'; // phpcs:ignore
			$z    = sanitize_key( $_POST['zone'][ $code ] ?? '' ); // phpcs:ignore
			$data = array( 'annee' => $a, 'orientation' => $o );
			if ( isset( $zones[ $z ] ) ) {
				$data['zone'] = $z;
				if ( ! empty( $_POST['apply'][ $code ] ) ) { // phpcs:ignore
					$wpdb->update( CM_DB::t( 'questions' ), array( 'zone' => $z ), array( 'module' => $code ) );
				}
			}
			$wpdb->update( CM_DB::t( 'modules' ), $data, array( 'code' => $code ) );
		}
		wp_safe_redirect( add_query_arg( array( 'page' => 'logitour-modules', 'cm_msg' => rawurlencode( 'Modules enregistrés.' ) ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/* ---------- Imprévus ---------- */

	public static function page_imprevus() {
		self::header( 'Imprévus', 'Cartes tirées quand un pion s’arrête sur une case jaune hachurée.' );
		$cards   = (array) get_option( 'cm_imprevus', array() );
		$cards[] = array( 'type' => 'bonus', 'titre' => '', 'texte' => '', 'effet' => 0 );
		$cards[] = array( 'type' => 'malus', 'titre' => '', 'texte' => '', 'effet' => 0 );
		echo '<div class="cm-card"><form method="post" action="' . esc_url( self::post_url() ) . '">';
		wp_nonce_field( 'cm_save_imprevus' );
		echo '<input type="hidden" name="action" value="cm_save_imprevus"><div class="cm-card-head"><p class="cm-muted">' . ( count( $cards ) - 2 ) . ' cartes. Les deux dernières lignes servent à en ajouter.</p><button class="button button-primary">Enregistrer</button></div>';
		echo '<table class="widefat striped cm-table"><thead><tr><th>Type</th><th>Titre</th><th>Texte lu par l’équipe lectrice</th><th>Effet (cases)</th><th>Supprimer</th></tr></thead><tbody>';
		foreach ( $cards as $i => $c ) {
			echo '<tr><td><select name="c[' . (int) $i . '][type]">';
			foreach ( array( 'bonus' => 'Bonus', 'malus' => 'Malus', 'defi' => 'Mini-défi' ) as $k => $l ) {
				echo '<option value="' . esc_attr( $k ) . '"' . selected( $c['type'], $k, false ) . '>' . esc_html( $l ) . '</option>';
			}
			$tr = '';
			foreach ( array( 'de' => 'DE', 'it' => 'IT' ) as $l => $lab ) {
				$tr .= '<div class="cm-tr-row"><span class="cm-muted">' . $lab . '</span><input type="text" name="c[' . (int) $i . '][titre_' . $l . ']" value="' . esc_attr( $c[ 'titre_' . $l ] ?? '' ) . '" placeholder="Titre" aria-label="Titre ' . $lab . '"><input type="text" class="large-text" name="c[' . (int) $i . '][texte_' . $l . ']" value="' . esc_attr( $c[ 'texte_' . $l ] ?? '' ) . '" placeholder="Texte" aria-label="Texte ' . $lab . '"></div>';
			}
			echo '</select></td><td><input type="text" name="c[' . (int) $i . '][titre]" value="' . esc_attr( $c['titre'] ) . '"></td><td><input type="text" class="large-text" name="c[' . (int) $i . '][texte]" value="' . esc_attr( $c['texte'] ) . '"><details class="cm-tr"><summary>Allemand et italien</summary>' . $tr . '</details></td><td><input type="number" min="-5" max="5" name="c[' . (int) $i . '][effet]" value="' . (int) $c['effet'] . '"></td><td><input type="checkbox" name="c[' . (int) $i . '][del]" value="1" aria-label="Supprimer la carte"></td></tr>';
		}
		echo '</tbody></table></form></div></div>';
	}

	public static function save_imprevus() {
		self::check( 'cm_save_imprevus', 'logitour_admin' );
		$out = array();
		foreach ( (array) ( $_POST['c'] ?? array() ) as $c ) {
			$titre = sanitize_text_field( wp_unslash( $c['titre'] ?? '' ) );
			if ( ! $titre || ! empty( $c['del'] ) ) {
				continue;
			}
			$card = array(
				'type'  => in_array( $c['type'] ?? '', array( 'bonus', 'malus', 'defi' ), true ) ? $c['type'] : 'bonus',
				'titre' => $titre,
				'texte' => sanitize_text_field( wp_unslash( $c['texte'] ?? '' ) ),
				'effet' => max( -5, min( 5, (int) ( $c['effet'] ?? 0 ) ) ),
			);
			foreach ( array( 'titre_de', 'texte_de', 'titre_it', 'texte_it' ) as $k ) {
				$v = sanitize_text_field( wp_unslash( $c[ $k ] ?? '' ) );
				if ( '' !== $v ) {
					$card[ $k ] = $v;
				}
			}
			$out[] = $card;
		}
		update_option( 'cm_imprevus', $out, false );
		wp_safe_redirect( add_query_arg( array( 'page' => 'logitour-imprevus', 'cm_msg' => rawurlencode( count( $out ) . ' cartes enregistrées.' ) ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/* ---------- Réglages ---------- */

	public static function page_settings() {
		self::header( 'Réglages', 'Règles de tirage, appli et sauvegarde de la classification.' );
		$s = cm_settings();
		echo '<div class="cm-cols"><div class="cm-card cm-grow"><h2>Règles</h2><form method="post" action="' . esc_url( self::post_url() ) . '">';
		wp_nonce_field( 'cm_save_settings' );
		echo '<input type="hidden" name="action" value="cm_save_settings"><table class="form-table">';
		$fields = array(
			'window_min' => array( 'Durée de partie proposée par défaut', 'min' ),
			'timer_s'    => array( 'Minuteur de réponse', 's' ),
			'think_s'    => array( 'Temps de concertation affiché', 's' ),
			'expire_h'   => array( 'Durée de validité d’un code', 'h' ),
			'rate_per_min' => array( 'Requêtes maximum par minute et par plateau', '' ),
		);
		foreach ( $fields as $k => $f ) {
			echo '<tr><th><label for="cm-' . esc_attr( $k ) . '">' . esc_html( $f[0] ) . '</label></th><td><input id="cm-' . esc_attr( $k ) . '" type="number" min="1" name="' . esc_attr( $k ) . '" value="' . (int) $s[ $k ] . '" class="small-text"> ' . esc_html( $f[1] ) . '</td></tr>';
		}
		echo '<tr><th>Questions avec contexte requis</th><td><label><input type="checkbox" name="include_context" value="1"' . checked( $s['include_context'], 1, false ) . '> Les tirer aussi (image, tableau ou situation absents du titre)</label></td></tr>';
		echo '<tr><th>Questions « à revoir »</th><td><label><input type="checkbox" name="include_review" value="1"' . checked( $s['include_review'], 1, false ) . '> Les tirer</label></td></tr>';
		echo '<tr><th>Accès à l’espace enseignant</th><td><fieldset>';
		foreach ( wp_roles()->get_names() as $slug => $name ) {
			if ( 'administrator' === $slug ) {
				echo '<label style="display:block"><input type="checkbox" checked disabled> ' . esc_html( translate_user_role( $name ) ) . ' <span class="cm-muted">(toujours)</span></label>';
				continue;
			}
			echo '<label style="display:block"><input type="checkbox" name="roles[]" value="' . esc_attr( $slug ) . '"' . checked( in_array( $slug, (array) $s['roles'], true ), true, false ) . '> ' . esc_html( translate_user_role( $name ) ) . ' <code>' . esc_html( $slug ) . '</code></label>';
		}
		echo '<p class="description">Chaque enseignant ne voit que ses propres parties. Les administrateurs peuvent afficher toutes les parties.</p></fieldset></td></tr>';
		echo '<tr><th>Page de l’espace enseignant</th><td><p>Placez le code court <code>[logitour_enseignant]</code> dans une page du site : les enseignants y gèrent leurs parties sans passer par l’administration.</p></td></tr>';
		echo '</table><p><button class="button button-primary">Enregistrer</button></p></form></div>';

		echo '<div class="cm-card cm-qr-card"><h2>QR code du plateau</h2><p class="cm-muted">À coller dans l’emplacement prévu sur le plateau : il ouvre l’appli, où l’on saisit le code de la partie.</p><div class="cm-qr cm-qr-big" data-qr="' . esc_attr( CM_Front::url() ) . '" data-download="qr-logitour.svg"></div><p><code>' . esc_html( CM_Front::url() ) . '</code></p><p><button type="button" class="button" data-cm-download>Télécharger le QR code (SVG)</button></p></div></div>';

		echo '<div class="cm-card"><h2>Classification</h2><p>Exportez la banque en CSV pour la retravailler dans un tableur, puis réimportez-la : seules les colonnes <code>niveau</code>, <code>zone</code> et <code>statut</code> sont lues, ligne par identifiant Sensei.</p>';
		echo '<p><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=cm_export' ), 'cm_export' ) ) . '">Exporter la classification (CSV)</a></p>';
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( self::post_url() ) . '">';
		wp_nonce_field( 'cm_import' );
		echo '<input type="hidden" name="action" value="cm_import"><input type="file" name="csv" accept=".csv" required> <button class="button">Importer un CSV</button></form></div></div>';
	}

	public static function save_settings() {
		if ( ! current_user_can( 'logitour_admin' ) ) {
			wp_die( 'Accès refusé.' );
		}
		check_admin_referer( 'cm_save_settings' );
		$s = cm_settings();
		foreach ( array( 'window_min', 'timer_s', 'think_s', 'expire_h', 'rate_per_min' ) as $k ) {
			$s[ $k ] = max( 1, (int) ( $_POST[ $k ] ?? $s[ $k ] ) );
		}
		$s['include_context'] = empty( $_POST['include_context'] ) ? 0 : 1;
		$s['include_review']  = empty( $_POST['include_review'] ) ? 0 : 1;
		$all                  = array_keys( wp_roles()->get_names() );
		$s['roles']           = array_values( array_intersect( array_map( 'sanitize_key', (array) ( $_POST['roles'] ?? array() ) ), $all ) );
		unset( $s['capability'] );
		update_option( 'cm_settings', $s );
		wp_safe_redirect( add_query_arg( array( 'page' => 'logitour-reglages', 'cm_msg' => rawurlencode( 'Réglages enregistrés.' ) ), admin_url( 'admin.php' ) ) );
		exit;
	}

	private static function csv( $name, $head, $rows ) {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=' . $name );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" );
		fputcsv( $out, $head, ';' );
		foreach ( $rows as $r ) {
			fputcsv( $out, array_values( (array) $r ), ';' );
		}
		fclose( $out );
		exit;
	}

	public static function export_csv() {
		if ( CM_DB::bank() ) {
			wp_safe_redirect( admin_url( 'admin.php?page=logibanque' ) );
			exit;
		}
		global $wpdb;
		if ( ! current_user_can( 'logitour_admin' ) ) {
			wp_die( 'Accès refusé.' );
		}
		check_admin_referer( 'cm_export' );
		$rows = $wpdb->get_results( 'SELECT q.question_id, q.module, m.annee, m.orientation, q.niveau, q.zone, q.statut, q.contexte, q.doublon_de, q.categorie, q.titre, q.justification FROM ' . CM_DB::t( 'questions' ) . ' q LEFT JOIN ' . CM_DB::t( 'modules' ) . ' m ON m.code = q.module ORDER BY q.module, q.niveau', ARRAY_N ); // phpcs:ignore
		self::csv( 'classification-logitour.csv', array( 'id_sensei', 'module', 'annee', 'orientation', 'niveau', 'zone', 'statut', 'contexte_requis', 'doublon_de', 'categorie', 'question', 'justification' ), $rows );
	}

	public static function import_csv() {
		if ( CM_DB::bank() ) {
			wp_safe_redirect( admin_url( 'admin.php?page=logibanque' ) );
			exit;
		}
		global $wpdb;
		self::check( 'cm_import', 'logitour_admin' );
		$file = $_FILES['csv']['tmp_name'] ?? ''; // phpcs:ignore
		if ( ! $file || ! is_uploaded_file( $file ) ) {
			wp_die( 'Fichier manquant.' );
		}
		$h     = fopen( $file, 'r' );
		$first = fgets( $h );
		$sep   = substr_count( $first, ';' ) >= substr_count( $first, ',' ) ? ';' : ',';
		$head  = array_map( 'trim', str_getcsv( preg_replace( '/^\xEF\xBB\xBF/', '', $first ), $sep ) );
		$ix    = array_flip( $head );
		$n     = 0;
		$seen  = array();
		$zones = cm_zones();
		while ( ( $row = fgetcsv( $h, 0, $sep ) ) !== false ) {
			$id = (int) ( $row[ $ix['id_sensei'] ?? 0 ] ?? 0 );
			if ( ! $id || isset( $seen[ $id ] ) ) {
				continue; // Un identifiant en double n'est jamais importé deux fois.
			}
			$seen[ $id ] = true;
			$data        = array();
			if ( isset( $ix['niveau'] ) && (int) $row[ $ix['niveau'] ] >= 1 ) {
				$data['niveau'] = min( 4, (int) $row[ $ix['niveau'] ] );
			}
			if ( isset( $ix['zone'] ) && isset( $zones[ trim( $row[ $ix['zone'] ] ) ] ) ) {
				$data['zone'] = trim( $row[ $ix['zone'] ] );
			}
			if ( isset( $ix['statut'] ) && in_array( trim( $row[ $ix['statut'] ] ), array( 'propose', 'valide', 'a_revoir', 'exclu' ), true ) ) {
				$data['statut'] = trim( $row[ $ix['statut'] ] );
			}
			if ( $data ) {
				$n += (int) $wpdb->update( CM_DB::t( 'questions' ), $data, array( 'question_id' => $id ) );
			}
		}
		fclose( $h );
		wp_safe_redirect( add_query_arg( array( 'page' => 'logitour-reglages', 'cm_msg' => rawurlencode( $n . ' question(s) mise(s) à jour.' ) ), admin_url( 'admin.php' ) ) );
		exit;
	}
}
