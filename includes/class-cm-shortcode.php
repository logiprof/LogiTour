<?php
/**
 * Espace enseignant sur une page du site : [logitour_enseignant].
 * Réservé aux enseignants de logistique et aux administrateurs ; chacun ne voit que ses parties.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CM_Shortcode {

	public static function init() {
		add_shortcode( 'logitour_enseignant', array( __CLASS__, 'render' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'template_redirect', array( __CLASS__, 'actions' ), 5 );
	}

	private static function on_page() {
		$post = get_post();
		return is_singular() && $post && has_shortcode( (string) $post->post_content, 'logitour_enseignant' );
	}

	/** Adresse de la page, sans les paramètres de l'espace enseignant. */
	private static function base() {
		return remove_query_arg( array( 'lt', 'groupe', 'cm_msg', 'paged', 'qui', 'etat', 's', '_wpnonce' ), get_permalink() );
	}

	public static function assets() {
		if ( ! self::on_page() || ! current_user_can( 'logitour_teacher' ) ) {
			return;
		}
		wp_enqueue_style( 'cm-admin', CM_URL . 'assets/admin.css', array(), CM_VERSION );
		wp_enqueue_style( 'cm-teacher-front', CM_URL . 'assets/teacher-front.css', array( 'cm-admin' ), CM_VERSION );
		wp_enqueue_script( 'cm-qr', CM_URL . 'assets/qrcode.js', array(), CM_VERSION, true );
		wp_enqueue_script( 'cm-admin', CM_URL . 'assets/admin.js', array( 'cm-qr' ), CM_VERSION, true );
	}

	/**
	 * Formulaires et liens d'action envoyés depuis la page : mêmes traitements que dans l'administration.
	 */
	public static function actions() {
		if ( ! self::on_page() || ! current_user_can( 'logitour_teacher' ) ) {
			return;
		}
		CM_Admin::$front = self::base();
		$lt = sanitize_key( $_GET['lt'] ?? '' ); // phpcs:ignore
		if ( 'imprimer' === $lt ) {
			CM_Admin::print_boards();
		}
		if ( 'export' === $lt ) {
			CM_Admin::export_bilan();
		}
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['action'] ) ) { // phpcs:ignore
			return;
		}
		$map = array(
			'cm_create'   => 'create_partie',
			'cm_end'      => 'end_partie',
			'cm_chrono'   => 'chrono',
			'cm_duos'     => 'save_duos',
			'cm_titre'    => 'save_title',
			'cm_relancer' => 'relancer',
			'cm_reset'    => 'reinitialiser',
			'cm_trash'    => 'trash',
			'cm_couleurs' => 'save_colors',
			'cm_restore'  => 'restore',
			'cm_purge'    => 'purge',
		);
		$a = sanitize_key( wp_unslash( $_POST['action'] ) ); // phpcs:ignore
		if ( isset( $map[ $a ] ) ) {
			call_user_func( array( 'CM_Admin', $map[ $a ] ) );
		}
	}

	public static function render() {
		if ( ! is_user_logged_in() ) {
			return '<div class="cm-gate"><p><strong>Espace enseignant LogiTour</strong></p><p>Connectez-vous avec votre compte enseignant pour créer et gérer vos parties.</p><p><a class="button" href="' . esc_url( wp_login_url( get_permalink() ) ) . '">Se connecter</a></p></div>';
		}
		if ( ! current_user_can( 'logitour_teacher' ) ) {
			return '<div class="cm-gate"><p><strong>Accès réservé</strong></p><p>Cet espace est réservé aux enseignants de logistique et aux administrateurs.</p></div>';
		}
		CM_Admin::$front = self::base();
		$lt = sanitize_key( $_GET['lt'] ?? 'parties' ); // phpcs:ignore
		ob_start();
		if ( 'nouvelle' === $lt ) {
			CM_Admin::page_parties();
		} elseif ( 'guide' === $lt ) {
			CM_Admin::page_guide();
		} else {
			CM_Admin::page_list();
		}
		return ob_get_clean();
	}
}
