<?php
/**
 * API REST de l'appli : logitour/v1.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CM_REST {

	const NS = 'logitour/v1';

	public static function routes() {
		$open = '__return_true';
		register_rest_route( self::NS, '/join', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'join' ), 'permission_callback' => $open ) );
		register_rest_route( self::NS, '/draw', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'draw' ), 'permission_callback' => $open ) );
		register_rest_route( self::NS, '/answer', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'answer' ), 'permission_callback' => $open ) );
		register_rest_route( self::NS, '/verdict', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'verdict' ), 'permission_callback' => $open ) );
		register_rest_route( self::NS, '/cancel', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'cancel' ), 'permission_callback' => $open ) );
		register_rest_route( self::NS, '/imprevu', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'imprevu' ), 'permission_callback' => $open ) );
		register_rest_route( self::NS, '/duos', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'duos' ), 'permission_callback' => $open ) );
		register_rest_route( self::NS, '/tour', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'tour' ), 'permission_callback' => $open ) );
		register_rest_route( self::NS, '/imprevu-fait', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'imprevu_done' ), 'permission_callback' => $open ) );
		register_rest_route( self::NS, '/state', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'state' ), 'permission_callback' => $open ) );
	}

	private static function nocache( $data ) {
		$r = rest_ensure_response( $data );
		if ( $r instanceof WP_REST_Response ) {
			$r->header( 'Cache-Control', 'no-store' );
			$r->header( 'X-Robots-Tag', 'noindex' );
		}
		return $r;
	}

	/**
	 * Vérifie le jeton et la limite de requêtes.
	 *
	 * @return array|WP_Error
	 */
	private static function partie( WP_REST_Request $req, $polling = false ) {
		CM_I18N::$lang = CM_I18N::clean( $req->get_param( 'lang' ) );
		$token         = preg_replace( '/[^a-f0-9]/', '', (string) $req->get_param( 'token' ) );
		if ( strlen( $token ) < 32 ) {
			return new WP_Error( 'cm_token', CM_I18N::t( 'Session invalide : rejoins la partie à nouveau.' ), array( 'status' => 401 ) );
		}
		$p = CM_DB::partie_by( 'token', $token );
		if ( ! $p ) {
			return new WP_Error( 'cm_token', CM_I18N::t( 'Session invalide : rejoins la partie à nouveau.' ), array( 'status' => 401 ) );
		}
		CM_I18N::$lang = CM_I18N::of( $p );
		if ( ! empty( $p['expired'] ) ) {
			return new WP_Error( 'cm_expire', CM_I18N::t( 'Cette partie est terminée.' ), array( 'status' => 410 ) );
		}
		$s   = cm_settings();
		// Les téléphones d'un plateau consultent l'état toutes les quelques secondes : limite à part, plus large.
		$key = 'cm_rl_' . substr( $token, 0, 16 ) . ( $polling ? 's' : '' ) . '_' . gmdate( 'YmdHi' );
		$n   = (int) get_transient( $key );
		if ( $n >= (int) $s['rate_per_min'] * ( $polling ? 4 : 1 ) ) {
			return new WP_Error( 'cm_rate', CM_I18N::t( 'Trop de demandes : patiente quelques secondes.' ), array( 'status' => 429 ) );
		}
		set_transient( $key, $n + 1, 120 );
		return $p;
	}

	private static function public_partie( $p ) {
		$or   = array_filter( explode( ',', $p['orientations'] ) );
		$lang = CM_I18N::of( $p );
		return array(
			'nom'          => $p['nom'],
			'code'         => $p['code'],
			'langue'       => $lang,
			'table'        => (int) $p['table_no'],
			'annee'        => $p['annee'],
			'annee_label'  => CM_I18N::year_label( $p['annee'], $lang ),
			'orientations' => implode( ' + ', array_map( function ( $o ) use ( $lang ) { return CM_I18N::orientation_label( $o, $lang ); }, $or ) ),
			'maths'        => (bool) $p['maths'],
			'qcm'          => (bool) ( $p['qcm'] ?? 1 ),
			'duree'        => cm_duree( $p ),
			'restant'      => cm_restant( $p ),
		);
	}

	public static function join( WP_REST_Request $req ) {
		CM_I18N::$lang = CM_I18N::clean( $req->get_param( 'lang' ) );
		$code          = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $req->get_param( 'code' ) ) );
		if ( strlen( $code ) !== 4 ) {
			return new WP_Error( 'cm_code', CM_I18N::t( 'Le code compte 4 lettres.' ), array( 'status' => 400 ) );
		}
		$p = CM_DB::partie_by( 'code', $code );
		if ( ! $p ) {
			return new WP_Error( 'cm_code', CM_I18N::t( 'Code inconnu. Vérifie-le auprès de ton enseignant.' ), array( 'status' => 404 ) );
		}
		if ( ! empty( $p['expired'] ) ) {
			return new WP_Error( 'cm_expire', CM_I18N::t( 'Cette partie est terminée.' ), array( 'status' => 410 ) );
		}
		CM_I18N::$lang = CM_I18N::of( $p );
		$zones         = array();
		$cmods = cm_color_modules( $p );
		foreach ( cm_zones() as $k => $z ) {
			if ( 'maths' === $k && ! $p['maths'] ) {
				continue;
			}
			// Partie à modules choisis : les modules couverts par chaque couleur, affichés sous le bouton.
			$zones[] = array( 'key' => $k, 'label' => CM_I18N::t( $z['label'] ), 'color' => $z['color'], 'modules' => isset( $cmods[ $k ] ) ? wp_list_pluck( $cmods[ $k ], 'code' ) : null );
		}
		$levels = array();
		foreach ( cm_levels() as $n => $l ) {
			$levels[] = array( 'n' => $n, 'label' => CM_I18N::t( $l['label'] ), 'hint' => CM_I18N::t( $l['hint'] ) );
		}
		$s = cm_settings();
		return self::nocache(
			array(
				'token'    => $p['token'],
				'partie'   => self::public_partie( $p ),
				'zones'    => $zones,
				'niveaux'  => $levels,
				'reglages' => array(
					'minuteur'    => (int) $s['timer_s'],
					'concertation' => (int) $s['think_s'],
					'fenetre'     => cm_duree( $p ),
					'duree'       => cm_duree( $p ),
					'plateau'     => cm_board(),
					'arrivee'     => CM_Game::ARRIVEE,
				),
			)
		);
	}

	public static function draw( WP_REST_Request $req ) {
		$p = self::partie( $req );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		$zone   = sanitize_key( (string) $req->get_param( 'zone' ) );
		$niveau = (int) $req->get_param( 'niveau' );
		if ( ! isset( cm_zones()[ $zone ] ) || $niveau < 1 || $niveau > 4 ) {
			return new WP_Error( 'cm_param', CM_I18N::t( 'Couleur ou charge invalide.' ), array( 'status' => 400 ) );
		}
		if ( 'maths' === $zone && ! $p['maths'] ) {
			return new WP_Error( 'cm_param', CM_I18N::t( 'Les maths ne font pas partie de cette partie.' ), array( 'status' => 400 ) );
		}
		return self::nocache( CM_Draw::question( $p, $zone, $niveau ) );
	}

	private static function own_tirage( $p, $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . CM_DB::t( 'tirages' ) . " WHERE id = %d AND partie_id = %d AND type = 'question'", $id, $p['id'] ), ARRAY_A ); // phpcs:ignore
	}

	public static function answer( WP_REST_Request $req ) {
		$p = self::partie( $req );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		$t = self::own_tirage( $p, (int) $req->get_param( 'tirage' ) );
		if ( ! $t ) {
			return new WP_Error( 'cm_tirage', CM_I18N::t( 'Tirage introuvable.' ), array( 'status' => 404 ) );
		}
		$r = CM_Draw::result( $t, true, $p );
		return self::nocache(
			array(
				'tirage'      => $r['tirage'],
				'reponse'     => $r['question']['reponse'] ?? array(),
				'explication' => $r['question']['explication'] ?? '',
			)
		);
	}

	public static function verdict( WP_REST_Request $req ) {
		global $wpdb;
		$p = self::partie( $req );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		$t = self::own_tirage( $p, (int) $req->get_param( 'tirage' ) );
		$v = (string) $req->get_param( 'verdict' );
		if ( ! $t || ! in_array( $v, array( 'juste', 'faux' ), true ) ) {
			return new WP_Error( 'cm_param', CM_I18N::t( 'Verdict invalide.' ), array( 'status' => 400 ) );
		}
		if ( '' !== $t['verdict'] ) {
			return new WP_Error( 'cm_deja', CM_I18N::t( 'annule' ) === $t['verdict'] ? 'Ce tirage a été remplacé sur un autre téléphone.' : 'Le verdict a déjà été donné sur un autre téléphone.', array( 'status' => 409 ) );
		}
		$wpdb->update( CM_DB::t( 'tirages' ), array( 'verdict' => $v ), array( 'id' => $t['id'] ) );
		if ( CM_DB::bank() && function_exists( 'lb_record' ) && 'question' === ( $t['type'] ?? 'question' ) ) {
			lb_record( (int) $t['item_id'], 'logitour', 'juste' === $v );
		}
		$out = array( 'ok' => true, 'avance' => 'juste' === $v ? (int) $t['niveau'] : 0 );
		if ( (int) $t['duo_id'] ) {
			$d = null;
			if ( 'juste' === $v && ! empty( $t['final'] ) ) {
				CM_Game::win( $t['duo_id'] );
				$out['gagne'] = true;
				$out['avance'] = 0;
			} elseif ( 'juste' === $v ) {
				$d = CM_Game::move( $t['duo_id'], (int) $t['niveau'] );
			}
			CM_Game::next_turn( $p, $t['duo_id'] );
			if ( $d ) {
				$out['position'] = (int) $d['position'];
				$out['quai']     = 'quai' === $d['statut'];
			}
		}
		return self::nocache( $out );
	}

	public static function cancel( WP_REST_Request $req ) {
		global $wpdb;
		$p = self::partie( $req );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		$t = self::own_tirage( $p, (int) $req->get_param( 'tirage' ) );
		if ( $t && '' === $t['verdict'] ) {
			$wpdb->update( CM_DB::t( 'tirages' ), array( 'verdict' => 'annule' ), array( 'id' => $t['id'] ) );
		}
		return self::nocache( array( 'ok' => true ) );
	}

	public static function duos( WP_REST_Request $req ) {
		$p = self::partie( $req );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		$names = (array) $req->get_param( 'duos' );
		if ( count( array_filter( array_map( 'trim', array_map( 'strval', $names ) ), 'strlen' ) ) < 2 ) {
			return new WP_Error( 'cm_duos', CM_I18N::t( 'Il faut au moins 2 duos.' ), array( 'status' => 400 ) );
		}
		CM_Game::set_duos( $p, $names, (bool) $req->get_param( 'hasard' ) );
		return self::nocache( CM_Game::state( CM_DB::partie_by( 'token', $p['token'] ) ) );
	}

	public static function tour( WP_REST_Request $req ) {
		$p = self::partie( $req );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		if ( ! CM_Game::set_turn( $p, (int) $req->get_param( 'duo' ) ) ) {
			return new WP_Error( 'cm_duos', CM_I18N::t( 'Duo inconnu.' ), array( 'status' => 404 ) );
		}
		return self::nocache( CM_Game::state( CM_DB::partie_by( 'token', $p['token'] ) ) );
	}

	/**
	 * Applique l'effet d'une carte Imprévu au duo qui l'a tirée, puis passe au duo suivant.
	 */
	public static function imprevu_done( WP_REST_Request $req ) {
		global $wpdb;
		$p = self::partie( $req );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		$t = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . CM_DB::t( 'tirages' ) . " WHERE id = %d AND partie_id = %d AND type = 'imprevu'", (int) $req->get_param( 'tirage' ), $p['id'] ), ARRAY_A ); // phpcs:ignore
		if ( ! $t ) {
			return new WP_Error( 'cm_tirage', CM_I18N::t( 'Carte introuvable.' ), array( 'status' => 404 ) );
		}
		if ( '' !== $t['verdict'] ) {
			return new WP_Error( 'cm_deja', CM_I18N::t( 'Cette carte a déjà été appliquée sur un autre téléphone.' ), array( 'status' => 409 ) );
		}
		$cards = (array) get_option( 'cm_imprevus', array() );
		$c     = $cards[ (int) $t['item_id'] ] ?? array( 'type' => 'bonus', 'effet' => 0 );
		$ok    = 'defi' !== $c['type'] || (bool) $req->get_param( 'reussi' );
		$delta = $ok ? (int) $c['effet'] : 0;
		$wpdb->update( CM_DB::t( 'tirages' ), array( 'verdict' => $ok ? 'applique' : 'rate' ), array( 'id' => $t['id'] ) );
		$out = array( 'ok' => true, 'effet' => $delta );
		if ( (int) $t['duo_id'] ) {
			$d               = CM_Game::move( $t['duo_id'], $delta );
			$out['position'] = (int) ( $d['position'] ?? 0 );
			CM_Game::next_turn( $p, $t['duo_id'] );
		}
		return self::nocache( $out );
	}

	public static function imprevu( WP_REST_Request $req ) {
		$p = self::partie( $req );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		return self::nocache( CM_Draw::imprevu( $p ) );
	}

	/**
	 * État de la partie : tirage en cours et compteurs.
	 */
	public static function state( WP_REST_Request $req ) {
		global $wpdb;
		$p = self::partie( $req, true );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		$tt      = CM_DB::t( 'tirages' );
		$s       = cm_settings();
		$since   = gmdate( 'Y-m-d H:i:s', time() - 60 * cm_duree( $p ) );
		$recent  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $tt WHERE partie_id = %d AND type = 'question' AND verdict <> 'annule' AND drawn_at >= %s", $p['id'], $since ) ); // phpcs:ignore
		$stats   = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(verdict = 'juste') AS justes, SUM(verdict = 'faux') AS faux FROM $tt WHERE partie_id = %d AND type = 'question'", $p['id'] ), ARRAY_A ); // phpcs:ignore
		$pending = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $tt WHERE partie_id = %d AND type = 'question' AND verdict = '' ORDER BY id DESC LIMIT 1", $p['id'] ), ARRAY_A ); // phpcs:ignore
		return self::nocache(
			array(
				'partie'  => self::public_partie( $p ),
				'recents' => $recent,
				'justes'  => (int) ( $stats['justes'] ?? 0 ),
				'faux'    => (int) ( $stats['faux'] ?? 0 ),
				'en_cours' => $pending ? CM_Draw::result( $pending, false, $p ) : null,
				'jeu'      => CM_Game::state( $p ),
			)
		);
	}
}
