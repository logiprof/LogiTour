<?php
/**
 * Plugin Name: LogiTour – jeu de révision
 * Description: Application du jeu de plateau LogiTour : tirage de questions par couleur et par charge (1 à 4), sans répétition pendant la partie, sur smartphone en plein écran, en français, allemand ou italien. Questions de la banque commune LogiQ (modules M101 à M809 et mathématiques).
 * Version: 1.8.1
 * Author: LogiProf – Fontes Carlos
 * Text Domain: logitour
 * Requires at least: 6.5
 * Requires PHP: 8.1
 * Update URI: https://github.com/logiprof/LogiTour
 * Plugin URI: https://github.com/logiprof/LogiTour
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CM_VERSION', '1.8.1' );
define( 'CM_FILE', __FILE__ );
define( 'CM_DIR', plugin_dir_path( __FILE__ ) );
define( 'CM_URL', plugin_dir_url( __FILE__ ) );

require_once CM_DIR . 'includes/class-cm-db.php';
require_once CM_DIR . 'includes/class-cm-i18n.php';
require_once CM_DIR . 'includes/class-cm-sensei.php';
require_once CM_DIR . 'includes/class-cm-draw.php';
require_once CM_DIR . 'includes/class-cm-game.php';
require_once CM_DIR . 'includes/class-cm-shortcode.php';
require_once CM_DIR . 'includes/class-cm-rest.php';
require_once CM_DIR . 'includes/class-cm-front.php';
require_once CM_DIR . 'includes/class-cm-admin.php';
require_once CM_DIR . 'includes/class-cm-updater.php';

register_activation_hook( __FILE__, array( 'CM_DB', 'activate' ) );
register_deactivation_hook( __FILE__, 'flush_rewrite_rules' );

add_action( 'plugins_loaded', array( 'CM_DB', 'maybe_upgrade' ) );
add_action( 'rest_api_init', array( 'CM_REST', 'routes' ) );
CM_Front::init();
CM_Shortcode::init();
CM_Updater::init();
if ( is_admin() ) {
	CM_Admin::init();
}

/**
 * Zones du plateau : clé => libellé, couleur.
 */
function cm_zones() {
	return array(
		'reception'  => array( 'label' => 'Réception', 'color' => '#0b6e70' ),
		'stockage'   => array( 'label' => 'Stockage', 'color' => '#3d5a80' ),
		'expedition' => array( 'label' => 'Expédition', 'color' => '#b04a34' ),
		'securite'   => array( 'label' => 'Sécurité', 'color' => '#067030' ),
		'maths'      => array( 'label' => 'Maths', 'color' => '#6d4c9f' ),
	);
}

/**
 * Niveaux de charge.
 */
function cm_levels() {
	return array(
		1 => array( 'label' => 'Je connais', 'hint' => 'définir, nommer' ),
		2 => array( 'label' => 'Je comprends', 'hint' => 'expliquer, comparer' ),
		3 => array( 'label' => "J'applique", 'hint' => 'calcul, procédure' ),
		4 => array( 'label' => "J'analyse et je décide", 'hint' => 'cas pratique' ),
	);
}

/**
 * Réglages avec valeurs par défaut.
 */
function cm_settings() {
	$defaults = array(
		'window_min'      => 45,
		'timer_s'         => 30,
		'think_s'         => 15,
		'expire_h'        => 3,
		'include_context' => 0,
		'include_review'  => 1,
		'rate_per_min'    => 120,
		// Rôles qui ont accès à l'espace enseignant (les administrateurs y ont toujours accès).
		'roles'           => array( 'um_enseignant-logistique' ),
	);
	$saved = get_option( 'cm_settings', array() );
	return wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );
}

/**
 * Administrateur du site : voit toutes les parties et règle la banque de questions.
 */
function cm_is_admin( $user = null ) {
	$user = $user ? $user : wp_get_current_user();
	return $user && $user->exists() && ( in_array( 'administrator', (array) $user->roles, true ) || is_super_admin( $user->ID ) );
}

/**
 * Enseignant de logistique (rôle choisi dans les réglages) ou administrateur.
 */
function cm_is_teacher( $user = null ) {
	$user = $user ? $user : wp_get_current_user();
	if ( ! $user || ! $user->exists() ) {
		return false;
	}
	return cm_is_admin( $user ) || (bool) array_intersect( (array) $user->roles, (array) cm_settings()['roles'] );
}

// Capacités propres à LogiTour, données d'après le rôle : logitour_teacher (parties), logitour_admin (banque, réglages).
add_filter(
	'user_has_cap',
	function ( $allcaps, $caps, $args, $user ) {
		if ( in_array( 'logitour_teacher', (array) $caps, true ) || in_array( 'logitour_admin', (array) $caps, true ) ) {
			$allcaps['logitour_teacher'] = cm_is_teacher( $user );
			$allcaps['logitour_admin']   = cm_is_admin( $user );
		}
		return $allcaps;
	},
	10,
	4
);

/**
 * Durée d'une partie en minutes : aucune question ne revient pendant ce temps.
 */
function cm_duree( $p ) {
	$d = (int) ( $p['duree'] ?? 0 );
	return $d > 0 ? $d : max( 1, (int) cm_settings()['window_min'] );
}

/**
 * Chrono d'une partie : secondes restantes, ou null s'il n'a pas démarré.
 */
function cm_restant( $p ) {
	if ( empty( $p['debut'] ) ) {
		return null;
	}
	return max( 0, strtotime( $p['debut'] . ' UTC' ) + 60 * cm_duree( $p ) - time() );
}

/**
 * Couleurs des 30 cases du plateau A3, de la case 1 à la case 30.
 * R réception, S stockage, E expédition, X sécurité, M maths, I imprévu.
 */
function cm_board() {
	return 'RSMEIXSRME' . 'XISREMXSIR' . 'EMXSRIMSXE';
}

/**
 * Modules choisis pour une partie (vide : tous les modules de la banque).
 */
function cm_modules_of( $p ) {
	return array_values( array_filter( array_map( 'trim', explode( ',', (string) ( $p['modules'] ?? '' ) ) ) ) );
}

/** Les 4 couleurs métier (les maths gardent toujours leur couleur). */
function cm_pro_zones() {
	return array( 'reception', 'stockage', 'expedition', 'securite' );
}

/** Répartition des couleurs d'une partie à modules choisis : module => couleur. Vide = couleurs d'origine. */
function cm_colors_of( $p ) {
	$m = json_decode( (string) ( $p['couleurs'] ?? '' ), true );
	return is_array( $m ) ? $m : array();
}

/** Couleur d'une question dans une partie : celle de son module dans la répartition, sinon la sienne. */
function cm_zone_of( $p, $module, $zone ) {
	$map = cm_colors_of( $p );
	return $map[ $module ] ?? $zone;
}

/** Modules de chaque couleur dans une partie à modules choisis : couleur => liste de array( code, titre ). */
function cm_color_modules( $p ) {
	global $wpdb;
	$map = cm_colors_of( $p );
	if ( ! $map ) {
		return array();
	}
	$titles = $wpdb->get_results( 'SELECT code, titre FROM ' . CM_DB::bm() . " WHERE code IN ('" . implode( "','", array_map( 'esc_sql', array_keys( $map ) ) ) . "')", OBJECT_K ); // phpcs:ignore
	$out    = array_fill_keys( cm_pro_zones(), array() );
	ksort( $map );
	foreach ( $map as $code => $zone ) {
		if ( isset( $out[ $zone ] ) ) {
			$out[ $zone ][] = array( 'code' => $code, 'titre' => $titles[ $code ]->titre ?? '' );
		}
	}
	// Les maths gardent leur couleur : les modules de maths choisis, s'il y en a.
	if ( ! empty( $p['maths'] ) ) {
		$mods          = cm_modules_of( $p );
		$out['maths'] = $mods ? (array) $wpdb->get_results( 'SELECT code, titre FROM ' . CM_DB::bm() . ' WHERE ' . CM_DB::col( 'zone' ) . " = 'maths' AND code IN ('" . implode( "','", array_map( 'esc_sql', $mods ) ) . "') ORDER BY code", ARRAY_A ) : array(); // phpcs:ignore
	}
	return $out;
}

/** Liste courte de codes de modules : M101–M103, M109. */
function cm_codes_short( $codes ) {
	sort( $codes );
	$out = array();
	$run = array();
	$flush = function () use ( &$run, &$out ) {
		if ( $run ) {
			$out[] = count( $run ) > 2 ? $run[0] . '–' . end( $run ) : implode( ', ', $run );
			$run   = array();
		}
	};
	foreach ( $codes as $c ) {
		$prev = $run ? end( $run ) : '';
		if ( $prev && preg_match( '/^(\D*)(\d+)$/', $prev, $a ) && preg_match( '/^(\D*)(\d+)$/', $c, $b ) && $a[1] === $b[1] && (int) $b[2] === (int) $a[2] + 1 ) {
			$run[] = $c;
		} else {
			$flush();
			$run[] = $c;
		}
	}
	$flush();
	return implode( ', ', $out );
}

/**
 * Répartition automatique des modules choisis sur les 4 couleurs métier.
 * Chaque module garde sa couleur ; une couleur vide reçoit un module d'une couleur qui en a plusieurs,
 * de préférence un module dont c'est la couleur de remplacement, puis du nombre de questions le plus proche
 * de l'équilibre. Même calcul dans assets/admin.js.
 *
 * @param array $mods Liste de array( code, zone, zone2, n ).
 * @return array module => couleur.
 */
function cm_auto_colors( $mods ) {
	$z      = cm_pro_zones();
	$assign = array();
	$n      = array();
	$alt    = array();
	foreach ( $mods as $m ) {
		if ( ! in_array( $m['zone'], $z, true ) ) {
			continue;
		}
		$assign[ $m['code'] ] = $m['zone'];
		$n[ $m['code'] ]      = (int) $m['n'];
		$alt[ $m['code'] ]    = (string) ( $m['zone2'] ?? '' );
	}
	ksort( $assign );
	$target = array_sum( $n ) / 4;
	$enough = 0.6 * $target;
	$count  = function ( $zone ) use ( &$assign ) {
		return count( array_keys( $assign, $zone, true ) );
	};
	$total  = function ( $zone ) use ( &$assign, $n ) {
		$t = 0;
		foreach ( $assign as $c => $zz ) {
			$t += $zone === $zz ? $n[ $c ] : 0;
		}
		return $t;
	};
	foreach ( $z as $e ) {
		if ( $count( $e ) ) {
			continue;
		}
		$first = true;
		while ( true ) {
			$donors = array();
			foreach ( $assign as $c => $zz ) {
				if ( $zz !== $e && $count( $zz ) >= 2 ) {
					$donors[] = $c;
				}
			}
			$pref = array_values( array_filter( $donors, function ( $c ) use ( $alt, $e ) { return $alt[ $c ] === $e; } ) );
			$pool = $pref ? $pref : ( $first ? $donors : array() );
			if ( ! $pool ) {
				break;
			}
			$gap  = $target - $total( $e );
			$best = null;
			foreach ( $pool as $c ) {
				if ( null === $best || abs( $n[ $c ] - $gap ) < abs( $n[ $best ] - $gap ) ) {
					$best = $c;
				}
			}
			$assign[ $best ] = $e;
			$first           = false;
			if ( $total( $e ) >= $enough ) {
				break;
			}
		}
	}
	return $assign;
}

/**
 * Titre proposé pour les plateaux : programme, orientations et maths.
 */
function cm_default_title( $annee, $orientations, $maths ) {
	$or = array_map( 'cm_orientation_label', (array) $orientations );
	return 'Programme de ' . cm_year_label( $annee ) . ' · ' . implode( ' + ', $or ) . ( $maths ? ' + maths' : '' );
}

/** Années d'une partie : « 1,2 » → array( '1', '2' ). */
function cm_years( $annee ) {
	$y = array_values( array_intersect( array( '1', '2', '3' ), explode( ',', (string) $annee ) ) );
	return $y ? $y : array( '1' );
}

function cm_year_label( $annee ) {
	if ( false !== strpos( (string) $annee, ',' ) ) {
		// Plusieurs années : « 1re et 2e années », « 1re, 2e et 3e années ».
		$s    = array( '1' => '1re', '2' => '2e', '3' => '3e' );
		$y    = array_map( function ( $v ) use ( $s ) { return $s[ $v ]; }, cm_years( $annee ) );
		$last = array_pop( $y );
		return ( $y ? implode( ', ', $y ) . ' et ' : '' ) . $last . ' année' . ( $y ? 's' : '' );
	}
	$labels = array(
		'1'   => '1re année',
		'2'   => '2e année',
		'3'   => '3e année',
		'all' => '1re à 3e année',
		''    => 'Non attribué',
	);
	return $labels[ (string) $annee ] ?? (string) $annee;
}

function cm_orientation_label( $o ) {
	$labels = array(
		'tc'       => 'Tronc commun',
		'stockage' => 'Orientation stockage',
		''         => '—',
	);
	return $labels[ (string) $o ] ?? (string) $o;
}
