<?php
/**
 * Duos d'un plateau : ordre de jeu, case de chaque pion, tour en cours et contrôle final.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CM_Game {

	const ARRIVEE = 30;

	public static function duos( $partie_id ) {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . CM_DB::t( 'duos' ) . ' WHERE partie_id = %d ORDER BY ordre, id', $partie_id ), ARRAY_A ); // phpcs:ignore
	}

	/**
	 * Enregistre les duos d'un plateau. Les duos qui ont déjà joué sont renommés, jamais supprimés.
	 *
	 * @param array $p     Plateau (ligne de la table parties).
	 * @param array $names Noms des duos, dans l'ordre de jeu.
	 * @param bool  $shuffle_start Tirer au sort le duo qui commence.
	 */
	public static function set_duos( $p, $names, $shuffle_start = false ) {
		global $wpdb;
		$td    = CM_DB::t( 'duos' );
		$names = array_values( array_filter( array_map( 'sanitize_text_field', array_map( 'wp_unslash', (array) $names ) ), 'strlen' ) );
		$names = array_slice( $names, 0, 4 );
		$old   = self::duos( $p['id'] );
		$keep  = array();
		foreach ( $names as $i => $nom ) {
			if ( isset( $old[ $i ] ) ) {
				$wpdb->update( $td, array( 'nom' => mb_substr( $nom, 0, 190 ), 'ordre' => $i + 1 ), array( 'id' => $old[ $i ]['id'] ) );
				$keep[] = (int) $old[ $i ]['id'];
			} else {
				$wpdb->insert( $td, array( 'partie_id' => (int) $p['id'], 'ordre' => $i + 1, 'nom' => mb_substr( $nom, 0, 190 ), 'position' => (int) ( $p['depart'] ?? 0 ), 'statut' => 'jeu' ) );
				$keep[] = (int) $wpdb->insert_id;
			}
		}
		foreach ( array_slice( $old, count( $names ) ) as $d ) {
			$played = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . CM_DB::t( 'tirages' ) . ' WHERE duo_id = %d', $d['id'] ) ); // phpcs:ignore
			if ( ! $played ) {
				$wpdb->delete( $td, array( 'id' => $d['id'] ) );
			}
		}
		$tour = (int) ( $p['tour'] ?? 0 );
		if ( $keep && ( ! $tour || ! in_array( $tour, $keep, true ) ) ) {
			$tour = $shuffle_start ? $keep[ random_int( 0, count( $keep ) - 1 ) ] : $keep[0];
			$wpdb->update( CM_DB::t( 'parties' ), array( 'tour' => $tour ), array( 'id' => $p['id'] ) );
		}
	}

	/**
	 * Duo dont c'est le tour, ou null si le plateau joue sans suivi des duos.
	 */
	public static function current( $p ) {
		$duos = self::duos( $p['id'] );
		if ( ! $duos ) {
			return null;
		}
		foreach ( $duos as $d ) {
			if ( (int) $d['id'] === (int) ( $p['tour'] ?? 0 ) ) {
				return $d;
			}
		}
		foreach ( $duos as $d ) {
			if ( 'gagne' !== $d['statut'] ) {
				return $d;
			}
		}
		return $duos[0];
	}

	public static function set_turn( $p, $duo_id ) {
		global $wpdb;
		foreach ( self::duos( $p['id'] ) as $d ) {
			if ( (int) $d['id'] === (int) $duo_id ) {
				$wpdb->update( CM_DB::t( 'parties' ), array( 'tour' => (int) $duo_id ), array( 'id' => $p['id'] ) );
				return true;
			}
		}
		return false;
	}

	/**
	 * Passe au duo suivant dans l'ordre de jeu, en sautant les gagnants.
	 */
	public static function next_turn( $p, $from_id ) {
		global $wpdb;
		$duos = self::duos( $p['id'] );
		$n    = count( $duos );
		if ( ! $n ) {
			return;
		}
		$i = 0;
		foreach ( $duos as $k => $d ) {
			if ( (int) $d['id'] === (int) $from_id ) {
				$i = $k;
			}
		}
		for ( $step = 1; $step <= $n; $step++ ) {
			$d = $duos[ ( $i + $step ) % $n ];
			if ( 'gagne' !== $d['statut'] ) {
				$wpdb->update( CM_DB::t( 'parties' ), array( 'tour' => (int) $d['id'] ), array( 'id' => $p['id'] ) );
				return;
			}
		}
	}

	/**
	 * Déplace un pion. Il ne recule jamais derrière le Départ ; à la case 30, il est au quai.
	 */
	public static function move( $duo_id, $delta ) {
		global $wpdb;
		$td = CM_DB::t( 'duos' );
		$d  = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $td WHERE id = %d", $duo_id ), ARRAY_A ); // phpcs:ignore
		if ( ! $d || 'gagne' === $d['statut'] ) {
			return $d;
		}
		$pos    = max( 0, min( self::ARRIVEE, (int) $d['position'] + (int) $delta ) );
		$statut = $pos >= self::ARRIVEE ? 'quai' : 'jeu';
		$wpdb->update( $td, array( 'position' => $pos, 'statut' => $statut ), array( 'id' => $d['id'] ) );
		$d['position'] = $pos;
		$d['statut']   = $statut;
		return $d;
	}

	public static function win( $duo_id ) {
		global $wpdb;
		$wpdb->update( CM_DB::t( 'duos' ), array( 'statut' => 'gagne' ), array( 'id' => (int) $duo_id ) );
	}

	/**
	 * État du plateau pour l'appli : duos, cases, compteurs et tour en cours.
	 */
	public static function state( $p ) {
		global $wpdb;
		$duos = self::duos( $p['id'] );
		if ( ! $duos ) {
			return array( 'duos' => array(), 'tour' => 0, 'gagnant' => '' );
		}
		$stats = $wpdb->get_results( $wpdb->prepare( "SELECT duo_id, SUM(type='question' AND verdict IN ('juste','faux')) AS q, SUM(type='question' AND verdict='juste') AS j, SUM(type='imprevu' AND verdict<>'') AS im FROM " . CM_DB::t( 'tirages' ) . ' WHERE partie_id = %d GROUP BY duo_id', $p['id'] ), OBJECT_K ); // phpcs:ignore
		$cur   = self::current( $p );
		$out   = array();
		$win   = '';
		foreach ( $duos as $d ) {
			$s     = $stats[ $d['id'] ] ?? null;
			$out[] = array(
				'id'        => (int) $d['id'],
				'ordre'     => (int) $d['ordre'],
				'nom'       => $d['nom'],
				'position'  => (int) $d['position'],
				'statut'    => $d['statut'],
				'questions' => (int) ( $s->q ?? 0 ),
				'justes'    => (int) ( $s->j ?? 0 ),
				'imprevus'  => (int) ( $s->im ?? 0 ),
			);
			if ( 'gagne' === $d['statut'] && ! $win ) {
				$win = $d['nom'];
			}
		}
		return array( 'duos' => $out, 'tour' => $cur ? (int) $cur['id'] : 0, 'gagnant' => $win );
	}
}
