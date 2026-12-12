<?php
/**
 * Tables, installation et import de la classification.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CM_DB {

	const DB_VERSION = '10';

	public static function t( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'cm_' . $name;
	}

	public static function activate() {
		self::create_tables();
		self::import_seed();
		self::import_imprevus();
		CM_Front::rewrite();
		flush_rewrite_rules();
	}

	/* ---------- Banque de questions : LogiBanque si elle est active, sinon les tables de LogiTour ---------- */

	/** LogiBanque est active et contient des questions : LogiTour lit la banque commune. */
	public static function bank() {
		static $on = null;
		if ( null === $on ) {
			$on = function_exists( 'logibanque_ready' ) && class_exists( 'LB_DB' ) && logibanque_ready();
		}
		return $on;
	}

	/** Table des questions à lire (LogiBanque ou LogiTour). */
	public static function bq() {
		return self::bank() ? LB_DB::t( 'questions' ) : self::t( 'questions' );
	}

	/** Table des modules à lire (LogiBanque ou LogiTour). */
	public static function bm() {
		return self::bank() ? LB_DB::t( 'modules' ) : self::t( 'modules' );
	}

	/** Nom d'une colonne de la banque : zone, niveau et zone2 s'appellent domaine, charge et domaine2 dans LogiBanque. */
	public static function col( $c ) {
		if ( ! self::bank() ) {
			return $c;
		}
		$map = array( 'zone' => 'domaine', 'niveau' => 'charge', 'zone2' => 'domaine2' );
		return $map[ $c ] ?? $c;
	}

	public static function maybe_upgrade() {
		if ( get_option( 'cm_db_version' ) !== self::DB_VERSION ) {
			self::create_tables();
			self::fill_zone2();
		}
		if ( ! get_option( 'cm_seed_version' ) ) {
			self::import_seed();
		}
		if ( false === get_option( 'cm_imprevus', false ) ) {
			self::import_imprevus();
		}
		if ( get_option( 'cm_cartes_langues' ) !== CM_VERSION ) {
			CM_I18N::seed_cards(); // cartes Imprévu en allemand et en italien
			update_option( 'cm_cartes_langues', CM_VERSION, false );
		}
	}

	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();

		dbDelta(
			'CREATE TABLE ' . self::t( 'questions' ) . " (
			question_id bigint(20) unsigned NOT NULL,
			module varchar(20) NOT NULL DEFAULT '',
			niveau tinyint(3) unsigned NOT NULL DEFAULT 0,
			zone varchar(20) NOT NULL DEFAULT '',
			statut varchar(20) NOT NULL DEFAULT 'propose',
			contexte tinyint(1) NOT NULL DEFAULT 0,
			doublon_de bigint(20) unsigned NOT NULL DEFAULT 0,
			titre text NOT NULL,
			categorie varchar(190) NOT NULL DEFAULT '',
			justification varchar(255) NOT NULL DEFAULT '',
			PRIMARY KEY  (question_id),
			KEY zone_niveau (zone,niveau),
			KEY module (module)
			) $c;"
		);
		dbDelta(
			'CREATE TABLE ' . self::t( 'modules' ) . " (
			code varchar(20) NOT NULL,
			titre varchar(190) NOT NULL DEFAULT '',
			annee varchar(5) NOT NULL DEFAULT '',
			orientation varchar(20) NOT NULL DEFAULT '',
			zone varchar(20) NOT NULL DEFAULT '',
			zone2 varchar(20) NOT NULL DEFAULT '',
			PRIMARY KEY  (code)
			) $c;"
		);
		dbDelta(
			'CREATE TABLE ' . self::t( 'parties' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			groupe varchar(32) NOT NULL DEFAULT '',
			code varchar(8) NOT NULL DEFAULT '',
			token varchar(64) NOT NULL DEFAULT '',
			nom varchar(190) NOT NULL DEFAULT '',
			annee varchar(5) NOT NULL DEFAULT '',
			orientations varchar(60) NOT NULL DEFAULT '',
			maths tinyint(1) NOT NULL DEFAULT 1,
			table_no int(11) NOT NULL DEFAULT 1,
			duree int(11) NOT NULL DEFAULT 45,
			qcm tinyint(1) NOT NULL DEFAULT 1,
			langue char(2) NOT NULL DEFAULT 'fr',
			depart int(11) NOT NULL DEFAULT 0,
			tour bigint(20) unsigned NOT NULL DEFAULT 0,
			titre varchar(190) NOT NULL DEFAULT '',
			auteur bigint(20) unsigned NOT NULL DEFAULT 0,
			modules text,
			couleurs text,
			supprime datetime DEFAULT NULL,
			debut datetime DEFAULT NULL,
			created datetime NOT NULL,
			expires datetime NOT NULL,
			statut varchar(20) NOT NULL DEFAULT 'active',
			PRIMARY KEY  (id),
			KEY code (code),
			KEY groupe (groupe)
			) $c;"
		);
		dbDelta(
			'CREATE TABLE ' . self::t( 'tirages' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			partie_id bigint(20) unsigned NOT NULL,
			type varchar(10) NOT NULL DEFAULT 'question',
			item_id bigint(20) NOT NULL DEFAULT 0,
			zone varchar(20) NOT NULL DEFAULT '',
			niveau tinyint(3) unsigned NOT NULL DEFAULT 0,
			drawn_at datetime NOT NULL,
			verdict varchar(10) NOT NULL DEFAULT '',
			deja_vue tinyint(1) NOT NULL DEFAULT 0,
			duo_id bigint(20) unsigned NOT NULL DEFAULT 0,
			final tinyint(1) NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY partie (partie_id),
			KEY item (item_id)
			) $c;"
		);
		dbDelta(
			'CREATE TABLE ' . self::t( 'duos' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			partie_id bigint(20) unsigned NOT NULL,
			ordre int(11) NOT NULL DEFAULT 1,
			nom varchar(190) NOT NULL DEFAULT '',
			position int(11) NOT NULL DEFAULT 0,
			statut varchar(10) NOT NULL DEFAULT 'jeu',
			PRIMARY KEY  (id),
			KEY partie (partie_id)
			) $c;"
		);
		update_option( 'cm_db_version', self::DB_VERSION );
	}

	/** Couleur de remplacement des modules (répartition des couleurs par partie) : reprise de data/seed.json si vide. */
	public static function fill_zone2() {
		global $wpdb;
		$seed = json_decode( (string) @file_get_contents( CM_DIR . 'data/seed.json' ), true ); // phpcs:ignore
		foreach ( (array) ( $seed['modules'] ?? array() ) as $m ) {
			if ( ! empty( $m['zone2'] ) ) {
				$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::t( 'modules' ) . " SET zone2 = %s WHERE code = %s AND zone2 = ''", $m['zone2'], $m['code'] ) ); // phpcs:ignore
			}
		}
	}

	/**
	 * Importe data/seed.json. Les lignes déjà présentes (modifiées par le formateur) ne sont jamais écrasées.
	 */
	public static function import_seed( $file = null ) {
		global $wpdb;
		$file = $file ? $file : CM_DIR . 'data/seed.json';
		if ( ! file_exists( $file ) ) {
			return 0;
		}
		$seed = json_decode( file_get_contents( $file ), true );
		if ( ! is_array( $seed ) ) {
			return 0;
		}

		$tm       = self::t( 'modules' );
		$existing = array_flip( (array) $wpdb->get_col( "SELECT code FROM $tm" ) );
		foreach ( $seed['modules'] as $m ) {
			if ( isset( $existing[ $m['code'] ] ) ) {
				continue;
			}
			$wpdb->insert(
				$tm,
				array(
					'code'        => $m['code'],
					'titre'       => $m['titre'],
					'annee'       => $m['annee'],
					'orientation' => $m['orientation'],
					'zone'        => $m['zone'],
					'zone2'       => $m['zone2'] ?? '',
				)
			);
		}

		$tq       = self::t( 'questions' );
		$existing = array_flip( array_map( 'intval', (array) $wpdb->get_col( "SELECT question_id FROM $tq" ) ) );
		$added    = 0;
		$batch    = array();
		foreach ( $seed['questions'] as $q ) {
			list( $id, $module, $niveau, $zone, $statut, $contexte, $doublon, $titre, $categorie, $justif ) = $q;
			if ( isset( $existing[ (int) $id ] ) ) {
				continue;
			}
			$batch[] = $wpdb->prepare( '(%d,%s,%d,%s,%s,%d,%d,%s,%s,%s)', $id, $module, $niveau, $zone, $statut, $contexte, $doublon, $titre, $categorie, $justif );
			if ( count( $batch ) >= 200 ) {
				$added += self::flush_batch( $tq, $batch );
				$batch  = array();
			}
		}
		if ( $batch ) {
			$added += self::flush_batch( $tq, $batch );
		}
		update_option( 'cm_seed_version', $seed['version'] ?? '1' );
		return $added;
	}

	private static function flush_batch( $table, $rows ) {
		global $wpdb;
		$wpdb->query( "INSERT INTO $table (question_id,module,niveau,zone,statut,contexte,doublon_de,titre,categorie,justification) VALUES " . implode( ',', $rows ) ); // phpcs:ignore
		return count( $rows );
	}

	public static function import_imprevus() {
		$file  = CM_DIR . 'data/imprevus.json';
		$cards = file_exists( $file ) ? json_decode( file_get_contents( $file ), true ) : array();
		update_option( 'cm_imprevus', is_array( $cards ) ? $cards : array(), false );
	}

	/**
	 * Partie active par code ou par jeton.
	 */
	public static function partie_by( $field, $value ) {
		global $wpdb;
		$field = 'code' === $field ? 'code' : 'token';
		$row   = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'parties' ) . " WHERE $field = %s AND statut <> 'archive' AND supprime IS NULL ORDER BY id DESC LIMIT 1", $value ), ARRAY_A ); // phpcs:ignore
		if ( ! $row ) {
			return null;
		}
		if ( 'active' !== $row['statut'] || strtotime( $row['expires'] . ' UTC' ) < time() ) {
			$row['expired'] = true;
		}
		return $row;
	}

	/**
	 * Condition SQL qui limite les questions à la banque d'une partie.
	 */
	public static function bank_where( $annee, $orientations, $maths, $alias_m = 'm', $modules = array() ) {
		global $wpdb;
		$or = array_filter( array_map( 'sanitize_key', (array) $orientations ) );
		if ( ! $or ) {
			$or = array( 'tc' );
		}
		$in   = "'" . implode( "','", $or ) . "'";
		// Une ou plusieurs années (« 1,2 »).
		$yin  = "'" . implode( "','", cm_years( $annee ) ) . "'";
		$part = "($alias_m.annee IN ($yin) AND $alias_m.orientation IN ($in))";
		if ( $maths ) {
			$part = "($part OR $alias_m.annee = 'all')";
		}
		// Choix de modules précis : seulement ceux-là, à l'intérieur de la banque de l'année.
		$modules = array_filter( array_map( 'sanitize_text_field', (array) $modules ) );
		if ( $modules ) {
			$part .= " AND $alias_m.code IN ('" . implode( "','", array_map( 'esc_sql', $modules ) ) . "')";
		}
		return $part;
	}

	/**
	 * Compte les questions jouables par zone et par niveau.
	 */
	public static function matrix( $annee = null, $orientations = array(), $maths = 1, $modules = array() ) {
		global $wpdb;
		$s     = cm_settings();
		$where = array( "q.statut <> 'exclu'", 'q.doublon_de = 0' );
		if ( ! $s['include_context'] ) {
			$where[] = 'q.contexte = 0';
		}
		if ( ! $s['include_review'] ) {
			$where[] = "q.statut <> 'a_revoir'";
		}
		if ( null !== $annee ) {
			$where[] = self::bank_where( $annee, $orientations, $maths, 'm', $modules );
		}
		$z    = 'q.' . self::col( 'zone' );
		$n    = 'q.' . self::col( 'niveau' );
		$sql  = "SELECT $z AS zone, $n AS niveau, COUNT(*) AS n FROM " . self::bq() . ' q JOIN ' . self::bm() . ' m ON m.code = q.module WHERE ' . implode( ' AND ', $where ) . " GROUP BY $z, $n";
		$out  = array();
		foreach ( array_keys( cm_zones() ) as $z ) {
			$out[ $z ] = array( 1 => 0, 2 => 0, 3 => 0, 4 => 0 );
		}
		foreach ( (array) $wpdb->get_results( $sql, ARRAY_A ) as $r ) { // phpcs:ignore
			if ( isset( $out[ $r['zone'] ][ (int) $r['niveau'] ] ) ) {
				$out[ $r['zone'] ][ (int) $r['niveau'] ] = (int) $r['n'];
			}
		}
		return $out;
	}
}
