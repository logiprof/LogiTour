<?php
/**
 * Plugin Name: LogiTour – jeu de révision
 * Description: Application du jeu de plateau LogiTour : tirage de questions Sensei par couleur et par charge (1 à 4), sans répétition pendant la partie, sur smartphone en plein écran. Banque de 6 233 questions déjà classée (modules M101 à M809 et mathématiques).
 * Version: 1.5.0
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

define( 'CM_VERSION', '1.5.0' );
define( 'CM_FILE', __FILE__ );
define( 'CM_DIR', plugin_dir_path( __FILE__ ) );
define( 'CM_URL', plugin_dir_url( __FILE__ ) );

require_once CM_DIR . 'includes/class-cm-db.php';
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

/**
 * Titre proposé pour les plateaux : programme, orientations et maths.
 */
function cm_default_title( $annee, $orientations, $maths ) {
	$or = array_map( 'cm_orientation_label', (array) $orientations );
	return 'Programme de ' . cm_year_label( $annee ) . ' · ' . implode( ' + ', $or ) . ( $maths ? ' + maths' : '' );
}

function cm_year_label( $annee ) {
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
