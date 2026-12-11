<?php
/**
 * Mises à jour automatiques depuis GitHub : https://github.com/logiprof/LogiTour
 *
 * WordPress lit l'en-tête « Update URI » de l'extension et demande au filtre
 * update_plugins_github.com si une version plus récente existe. La dernière
 * « release » GitHub fournit le numéro de version (étiquette v1.2.3) et le
 * fichier logitour.zip à installer.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CM_Updater {

	const REPO  = 'logiprof/LogiTour';
	const CACHE = 'logitour_github_release';

	public static function init() {
		add_filter( 'update_plugins_github.com', array( __CLASS__, 'check' ), 10, 4 );
		add_filter( 'plugins_api', array( __CLASS__, 'details' ), 20, 3 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'flush' ), 10, 0 );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'row_meta' ), 10, 2 );
	}

	/**
	 * Dernière version publiée sur GitHub, gardée 6 heures.
	 */
	public static function release( $force = false ) {
		$r = $force ? false : get_site_transient( self::CACHE );
		if ( false !== $r ) {
			return $r ? $r : null;
		}
		$res = wp_remote_get(
			'https://api.github.com/repos/' . self::REPO . '/releases/latest',
			array(
				'timeout' => 10,
				'headers' => array(
					'Accept'     => 'application/vnd.github+json',
					'User-Agent' => 'LogiTour/' . CM_VERSION . '; ' . home_url(),
				),
			)
		);
		$r = array();
		if ( ! is_wp_error( $res ) && 200 === (int) wp_remote_retrieve_response_code( $res ) ) {
			$d   = json_decode( wp_remote_retrieve_body( $res ), true );
			$zip = '';
			foreach ( (array) ( $d['assets'] ?? array() ) as $a ) {
				if ( 'logitour.zip' === ( $a['name'] ?? '' ) ) {
					$zip = $a['browser_download_url'];
				}
			}
			if ( $zip && ! empty( $d['tag_name'] ) ) {
				$r = array(
					'version' => ltrim( (string) $d['tag_name'], 'vV' ),
					'package' => $zip,
					'url'     => (string) ( $d['html_url'] ?? 'https://github.com/' . self::REPO ),
					'notes'   => (string) ( $d['body'] ?? '' ),
					'date'    => (string) ( $d['published_at'] ?? '' ),
				);
			}
		}
		// En cas d'échec, on réessaie dans 1 heure seulement.
		set_site_transient( self::CACHE, $r ? $r : '', $r ? 6 * HOUR_IN_SECONDS : HOUR_IN_SECONDS );
		return $r ? $r : null;
	}

	public static function check( $update, $plugin_data, $plugin_file, $locales ) {
		if ( plugin_basename( CM_FILE ) !== $plugin_file ) {
			return $update;
		}
		$r = self::release();
		if ( ! $r || version_compare( $r['version'], CM_VERSION, '<=' ) ) {
			return $update;
		}
		return array(
			'id'           => 'https://github.com/' . self::REPO,
			'slug'         => 'logitour',
			'version'      => $r['version'],
			'url'          => $r['url'],
			'package'      => $r['package'],
			'requires'     => '6.5',
			'requires_php' => '8.1',
			'icons'        => array( 'svg' => CM_URL . 'assets/logo.svg' ),
		);
	}

	/** Fenêtre « Afficher les détails » de la page Extensions. */
	public static function details( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || 'logitour' !== ( $args->slug ?? '' ) ) {
			return $result;
		}
		$r = self::release();
		return (object) array(
			'name'          => 'LogiTour',
			'slug'          => 'logitour',
			'version'       => $r ? $r['version'] : CM_VERSION,
			'author'        => 'LogiProf',
			'homepage'      => 'https://github.com/' . self::REPO,
			'requires'      => '6.5',
			'requires_php'  => '8.1',
			'last_updated'  => $r ? $r['date'] : '',
			'download_link' => $r ? $r['package'] : '',
			'sections'      => array(
				'description' => 'Jeu de révision en duo pour les logisticien·ne·s CFC : plateau A3, appli sur smartphone, questions Sensei de LogiProf.',
				'changelog'   => $r && $r['notes'] ? wpautop( esc_html( $r['notes'] ) ) : 'Voir les versions sur GitHub.',
			),
		);
	}

	public static function flush() {
		delete_site_transient( self::CACHE );
	}

	public static function row_meta( $links, $file ) {
		if ( plugin_basename( CM_FILE ) === $file ) {
			$links[] = '<a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=cm_check_update' ), 'cm_check_update' ) ) . '">Rechercher une mise à jour</a>';
		}
		return $links;
	}
}

add_action(
	'admin_post_cm_check_update',
	function () {
		if ( ! current_user_can( 'update_plugins' ) ) {
			wp_die( 'Accès refusé.' );
		}
		check_admin_referer( 'cm_check_update' );
		CM_Updater::release( true );
		delete_site_transient( 'update_plugins' );
		wp_update_plugins();
		wp_safe_redirect( admin_url( 'plugins.php' ) );
		exit;
	}
);
