<?php
/**
 * Tirage aléatoire sans répétition pendant la fenêtre réglée (45 min par défaut).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CM_Draw {

	/**
	 * Tire une question pour une partie.
	 *
	 * @return array|WP_Error
	 */
	public static function question( $partie, $zone, $niveau ) {
		global $wpdb;
		$tt = CM_DB::t( 'tirages' );
		$tq = CM_DB::bq();
		$tm = CM_DB::bm();
		$zc = 'q.' . CM_DB::col( 'zone' );
		$nc = 'q.' . CM_DB::col( 'niveau' );
		$s  = cm_settings();

		// Le chrono de la partie démarre au premier tirage, sur n'importe quel plateau.
		if ( empty( $partie['debut'] ) ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . CM_DB::t( 'parties' ) . ' SET debut = %s WHERE groupe = %s AND debut IS NULL', gmdate( 'Y-m-d H:i:s' ), $partie['groupe'] ) ); // phpcs:ignore
		}

		// Duo dont c'est le tour : au quai d'expédition, c'est le contrôle final, en charge 3.
		$duo   = CM_Game::current( $partie );
		$final = ( $duo && 'quai' === $duo['statut'] ) ? 1 : 0;
		if ( $final ) {
			$niveau = 3;
		}

		// Un tirage en attente de verdict pour la même couleur et la même charge est renvoyé tel quel.
		$pending = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $tt WHERE partie_id = %d AND type = 'question' AND verdict = '' ORDER BY id DESC LIMIT 1", $partie['id'] ), ARRAY_A ); // phpcs:ignore
		if ( $pending ) {
			if ( $pending['zone'] === $zone && (int) $pending['niveau'] === (int) $niveau ) {
				return self::result( $pending, false, $partie );
			}
			$wpdb->update( $tt, array( 'verdict' => 'annule' ), array( 'id' => $pending['id'] ) );
		}

		// Partie à modules choisis : la couleur d'une question est celle de son module dans la répartition de la partie.
		$map = cm_colors_of( $partie );
		if ( $map ) {
			$here = array_keys( $map, $zone, true );
			$all  = array_keys( $map );
			$cond = $wpdb->prepare( "(q.module IN ('" . implode( "','", array_map( 'esc_sql', $here ? $here : array( '' ) ) ) . "') OR (q.module NOT IN ('" . implode( "','", array_map( 'esc_sql', $all ) ) . "') AND $zc = %s))", $zone ); // phpcs:ignore
		} else {
			$cond = $wpdb->prepare( "$zc = %s", $zone ); // phpcs:ignore
		}
		$where = array(
			$cond,
			$wpdb->prepare( "$nc = %d", $niveau ), // phpcs:ignore
			"q.statut <> 'exclu'",
			'q.doublon_de = 0',
			self::jouable(), // jamais une question à la corbeille
			CM_DB::bank_where( $partie['annee'], explode( ',', $partie['orientations'] ), (int) $partie['maths'], 'm', cm_modules_of( $partie ) ),
		);
		if ( ! $s['include_context'] ) {
			$where[] = 'q.contexte = 0';
		}
		if ( ! $s['include_review'] ) {
			$where[] = "q.statut <> 'a_revoir'";
		}
		$pool = array_map( 'intval', (array) $wpdb->get_col( "SELECT q.question_id FROM $tq q JOIN $tm m ON m.code = q.module WHERE " . implode( ' AND ', $where ) ) ); // phpcs:ignore

		// Modules choisis : une couleur sans question pioche dans les autres modules choisis, à la même charge.
		if ( ! $pool && cm_modules_of( $partie ) ) {
			$where[0] = '1=1';
			$pool     = array_map( 'intval', (array) $wpdb->get_col( "SELECT q.question_id FROM $tq q JOIN $tm m ON m.code = q.module WHERE " . implode( ' AND ', $where ) ) ); // phpcs:ignore
		}
		if ( ! $pool ) {
			return new WP_Error( 'cm_vide', CM_I18N::t( 'Aucune question à ce niveau pour cette couleur.' ), array( 'status' => 404, 'voisins' => self::neighbours( $partie, $zone ) ) );
		}

		$since  = gmdate( 'Y-m-d H:i:s', time() - 60 * cm_duree( $partie ) );
		$recent = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT item_id FROM $tt WHERE partie_id = %d AND type = 'question' AND verdict <> 'annule' AND drawn_at >= %s", $partie['id'], $since ) ) ); // phpcs:ignore
		$free   = array_values( array_diff( $pool, $recent ) );
		$seen   = 0;

		if ( $free ) {
			$pick = $free[ random_int( 0, count( $free ) - 1 ) ];
		} else {
			// Toutes déjà vues : on reprend celle tirée il y a le plus longtemps.
			$in   = implode( ',', $pool );
			$pick = (int) $wpdb->get_var( $wpdb->prepare( "SELECT item_id FROM $tt WHERE partie_id = %d AND type = 'question' AND item_id IN ($in) GROUP BY item_id ORDER BY MAX(drawn_at) ASC LIMIT 1", $partie['id'] ) ); // phpcs:ignore
			$seen = 1;
		}

		$wpdb->insert(
			$tt,
			array(
				'partie_id' => (int) $partie['id'],
				'type'      => 'question',
				'item_id'   => $pick,
				'zone'      => $zone,
				'niveau'    => (int) $niveau,
				'drawn_at'  => gmdate( 'Y-m-d H:i:s' ),
				'verdict'   => '',
				'deja_vue'  => $seen,
				'duo_id'    => (int) ( $duo['id'] ?? 0 ),
				'final'     => $final,
			)
		);
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $tt WHERE id = %d", $wpdb->insert_id ), ARRAY_A ); // phpcs:ignore
		// Statistiques communes de LogiBanque : un tirage de plus pour cette question.
		if ( CM_DB::bank() && function_exists( 'lb_record' ) ) {
			lb_record( $pick, 'logitour' );
		}
		return self::result( $row, false, $partie );
	}

	/**
	 * Condition SQL : question pas à la corbeille ni en brouillon.
	 * Avec LogiQ, une question que Sensei n'a plus du tout (Sensei supprimé) reste jouable : LogiQ en garde la copie.
	 * Sans LogiQ, les questions sont lues dans Sensei : elles doivent y être publiées.
	 */
	private static function jouable() {
		global $wpdb;
		if ( CM_DB::bank() ) {
			return function_exists( 'lb_jouable_sql' )
				? lb_jouable_sql( 'q' )
				: "NOT EXISTS (SELECT 1 FROM {$wpdb->posts} p WHERE p.ID = q.question_id AND p.post_type IN ('question','lb_question') AND p.post_status <> 'publish')";
		}
		return "EXISTS (SELECT 1 FROM {$wpdb->posts} p WHERE p.ID = q.question_id AND p.post_status = 'publish')";
	}

	public static function result( $tirage, $with_answer = false, $partie = null ) {
		global $wpdb;
		$q   = $wpdb->get_row( $wpdb->prepare( 'SELECT q.question_id, q.module, q.titre, q.categorie, q.statut, q.' . CM_DB::col( 'zone' ) . ' AS zone, q.' . CM_DB::col( 'niveau' ) . ' AS niveau, m.titre AS module_titre FROM ' . CM_DB::bq() . ' q LEFT JOIN ' . CM_DB::bm() . ' m ON m.code = q.module WHERE q.question_id = %d', $tirage['item_id'] ), ARRAY_A ); // phpcs:ignore
		// LogiBanque lit aussi ses questions propres ; sinon, lecture directe de Sensei.
		$lang = $partie ? CM_I18N::of( $partie ) : 'fr';
		$out  = CM_DB::bank() && function_exists( 'lb_question' )
			? self::from_bank( (int) $tirage['item_id'], $with_answer, (int) $tirage['id'], $lang )
			: CM_Sensei::payload( (int) $tirage['item_id'], $with_answer, (int) $tirage['id'], $q ? $q : array() );
		// Sans QCM, les propositions d'un choix multiple sont cachées : réponse libre, et la correction sans lettre.
		$qcm = $partie ? (int) ( $partie['qcm'] ?? 1 ) : 1;
		if ( ! $qcm && 'multiple-choice' === $out['type'] ) {
			$out['choix'] = array();
			if ( isset( $out['reponse'] ) ) {
				$out['reponse'] = array_map(
					function ( $r ) {
						return preg_replace( '/^[A-Z] · /u', '', $r );
					},
					(array) $out['reponse']
				);
			}
		}
		$out['qcm'] = (bool) $qcm;
		return array(
			'tirage'    => (int) $tirage['id'],
			'zone'      => $tirage['zone'],
			'niveau'    => (int) $tirage['niveau'],
			'deja_vue'  => (bool) $tirage['deja_vue'],
			'module'    => $q ? $q['module'] : '',
			'source'    => isset( $out['module_titre'] ) ? trim( $out['module_titre'] . ( $out['theme'] && $out['theme'] !== $out['module_titre'] ? ' · ' . $out['theme'] : '' ) ) : ( $q ? trim( ( $q['module_titre'] ?? '' ) . ( $q['categorie'] ? ' · ' . $q['categorie'] : '' ) ) : '' ),
			'question'  => $out,
			'final'     => ! empty( $tirage['final'] ),
			'zone_question' => $q && ( $partie ? cm_zone_of( $partie, $q['module'], $q['zone'] ) : $q['zone'] ) !== $tirage['zone'] ? ( $partie ? cm_zone_of( $partie, $q['module'], $q['zone'] ) : $q['zone'] ) : '',
			'duo'       => (int) ( $tirage['duo_id'] ?? 0 ),
		);
	}

	/** Contenu d'une question lu par LogiBanque, avec les seules clés utilisées par l'appli. */
	private static function from_bank( $id, $with_answer, $seed, $lang = 'fr' ) {
		$q   = lb_question( $id, $with_answer, $seed, $lang ); // dans la langue de la partie (le français si la traduction manque)
		$out = array_intersect_key( $q, array_flip( array( 'id', 'type', 'texte', 'contenu', 'image', 'choix', 'langue', 'module_titre', 'theme' ) ) );
		if ( $with_answer ) {
			$out['reponse']     = $q['reponse'] ?? array();
			$out['explication'] = $q['explication'] ?? '';
		}
		return $out;
	}

	private static function neighbours( $partie, $zone ) {
		$m = CM_DB::matrix( $partie['annee'], explode( ',', $partie['orientations'] ), (int) $partie['maths'], cm_modules_of( $partie ) );
		if ( cm_modules_of( $partie ) ) {
			$any = array( 1 => 0, 2 => 0, 3 => 0, 4 => 0 );
			foreach ( $m as $row ) {
				foreach ( $row as $n => $v ) {
					$any[ $n ] += $v;
				}
			}
			return array_keys( array_filter( $any ) );
		}
		return array_keys( array_filter( $m[ $zone ] ?? array() ) );
	}

	/**
	 * Tire une carte Imprévu, sans répétition tant que la pile n'est pas épuisée.
	 */
	public static function imprevu( $partie ) {
		global $wpdb;
		$tt    = CM_DB::t( 'tirages' );
		$cards = (array) get_option( 'cm_imprevus', array() );
		if ( ! $cards ) {
			return new WP_Error( 'cm_vide', CM_I18N::t( 'Aucune carte Imprévu.' ), array( 'status' => 404 ) );
		}
		$used = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT item_id FROM $tt WHERE partie_id = %d AND type = 'imprevu'", $partie['id'] ) ) ); // phpcs:ignore
		$free = array_values( array_diff( array_keys( $cards ), array_slice( $used, -1 * ( count( $cards ) - 1 ) ) ) );
		$free = $free ? $free : array_keys( $cards );
		$pick = $free[ random_int( 0, count( $free ) - 1 ) ];
		$duo = CM_Game::current( $partie );
		$wpdb->insert(
			$tt,
			array(
				'partie_id' => (int) $partie['id'],
				'type'      => 'imprevu',
				'item_id'   => $pick,
				'drawn_at'  => gmdate( 'Y-m-d H:i:s' ),
				'verdict'   => '',
				'duo_id'    => (int) ( $duo['id'] ?? 0 ),
			)
		);
		return array_merge( CM_I18N::card( $cards[ $pick ], CM_I18N::of( $partie ) ), array( 'tirage' => (int) $wpdb->insert_id, 'duo' => $duo ? $duo['nom'] : '' ) );
	}
}
