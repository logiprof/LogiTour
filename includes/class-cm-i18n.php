<?php
/**
 * Langue d'une partie (français, allemand, italien) : textes de l'appli élèves, messages du serveur,
 * libellés, cartes Imprévu, plateaux A3 et fiche des règles A4. L'espace enseignant reste en français.
 *
 * - data/i18n-app.json : textes de assets/app.js (clé = texte français) → { de, it }.
 * - data/i18n-srv.php  : messages et libellés du serveur (clé = texte français) → array( de, it ).
 * - assets/plateau-a3.{de,it}.html et assets/regles-a4.{de,it}.html : gabarits traduits.
 * - Questions : LogiQ (lb_question avec la langue).
 *
 * @package LogiTour
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CM_I18N {

	const LANGS = array(
		'fr' => 'Français',
		'de' => 'Deutsch',
		'it' => 'Italiano',
	);

	/** Langue de la requête en cours (partie résolue par l'API). */
	public static $lang = 'fr';

	private static $srv = null;

	public static function clean( $l ) {
		$l = sanitize_key( (string) $l );
		return isset( self::LANGS[ $l ] ) ? $l : 'fr';
	}

	public static function of( $partie ) {
		return self::clean( $partie['langue'] ?? 'fr' );
	}

	/** Texte du serveur dans une langue (le français si la traduction manque). */
	public static function t( $fr, $lang = null ) {
		$lang = null === $lang ? self::$lang : $lang;
		if ( 'fr' === $lang ) {
			return $fr;
		}
		if ( null === self::$srv ) {
			$f         = CM_DIR . 'data/i18n-srv.php';
			self::$srv = file_exists( $f ) ? (array) include $f : array();
		}
		$i = 'de' === $lang ? 0 : 1;
		return isset( self::$srv[ $fr ][ $i ] ) && '' !== self::$srv[ $fr ][ $i ] ? self::$srv[ $fr ][ $i ] : $fr;
	}

	/** Dictionnaire de l'appli pour une langue : texte français → traduction. */
	public static function app( $lang ) {
		if ( 'fr' === $lang ) {
			return array();
		}
		$all = json_decode( (string) @file_get_contents( CM_DIR . 'data/i18n-app.json' ), true ); // phpcs:ignore
		$out = array();
		foreach ( (array) $all as $fr => $tr ) {
			if ( ! empty( $tr[ $lang ] ) ) {
				$out[ $fr ] = array( $lang => $tr[ $lang ] );
			}
		}
		return $out;
	}

	/** Gabarit traduit (assets/nom.de.html), sinon le français. */
	public static function template( $name, $lang ) {
		$f = CM_DIR . 'assets/' . $name . ( 'fr' === $lang ? '' : '.' . $lang ) . '.html';
		if ( ! file_exists( $f ) ) {
			$f = CM_DIR . 'assets/' . $name . '.html';
		}
		return (string) file_get_contents( $f ); // Gabarit livré avec l'extension.
	}

	/* ---------- Libellés ---------- */

	public static function year_label( $annee, $lang ) {
		if ( 'fr' === $lang ) {
			return cm_year_label( $annee );
		}
		$ord = 'de' === $lang ? array( '1' => '1.', '2' => '2.', '3' => '3.' ) : array( '1' => '1°', '2' => '2°', '3' => '3°' );
		$and = 'de' === $lang ? ' und ' : ' e ';
		$y   = 'de' === $lang ? 'Lehrjahr' : 'anno';
		if ( 'all' === (string) $annee ) {
			return 'de' === $lang ? '1. bis 3. Lehrjahr' : 'dal 1° al 3° anno';
		}
		if ( '' === (string) $annee ) {
			return 'de' === $lang ? 'Nicht zugeordnet' : 'Non attribuito';
		}
		$l    = array_map( function ( $v ) use ( $ord ) { return $ord[ $v ]; }, cm_years( $annee ) );
		$last = array_pop( $l );
		return ( $l ? implode( ', ', $l ) . $and : '' ) . $last . ' ' . $y;
	}

	public static function orientation_label( $o, $lang ) {
		return self::t( cm_orientation_label( $o ), $lang );
	}

	public static function default_title( $annee, $orientations, $maths, $lang ) {
		if ( 'fr' === $lang ) {
			return cm_default_title( $annee, $orientations, $maths );
		}
		$or = array_map( function ( $o ) use ( $lang ) { return self::orientation_label( $o, $lang ); }, (array) $orientations );
		return ( 'de' === $lang ? 'Programm ' : 'Programma del ' ) . self::year_label( $annee, $lang ) . ' · ' . implode( ' + ', $or ) . ( $maths ? ( 'de' === $lang ? ' + Mathe' : ' + matematica' ) : '' );
	}

	/** Carte Imprévu dans une langue (titre et texte traduits enregistrés avec la carte). */
	public static function card( $c, $lang ) {
		if ( 'fr' !== $lang ) {
			foreach ( array( 'titre', 'texte' ) as $k ) {
				if ( ! empty( $c[ $k . '_' . $lang ] ) ) {
					$c[ $k ] = $c[ $k . '_' . $lang ];
				}
			}
		}
		return array_diff_key( $c, array_flip( array( 'titre_de', 'texte_de', 'titre_it', 'texte_it' ) ) );
	}

	/**
	 * Traductions des cartes Imprévu livrées avec l'extension : ajoutées aux cartes du site
	 * dont le texte français n'a pas été modifié (et seulement si elles n'en ont pas déjà).
	 */
	public static function seed_cards() {
		$cards = (array) get_option( 'cm_imprevus', array() );
		$tr    = array();
		foreach ( array( 'de', 'it' ) as $l ) {
			$f = CM_DIR . 'data/imprevus.' . $l . '.json';
			foreach ( (array) json_decode( (string) @file_get_contents( $f ), true ) as $c ) { // phpcs:ignore
				if ( ! empty( $c['fr'] ) ) {
					$tr[ $c['fr'] ][ $l ] = $c;
				}
			}
		}
		$n = 0;
		foreach ( $cards as $i => $c ) {
			foreach ( array( 'de', 'it' ) as $l ) {
				$t = $tr[ $c['titre'] ?? '' ][ $l ] ?? null;
				if ( $t && empty( $c[ 'titre_' . $l ] ) && ( $t['fr_texte'] ?? '' ) === ( $c['texte'] ?? '' ) ) {
					$cards[ $i ][ 'titre_' . $l ] = $t['titre'];
					$cards[ $i ][ 'texte_' . $l ] = $t['texte'];
					++$n;
				}
			}
		}
		if ( $n ) {
			update_option( 'cm_imprevus', $cards, false );
		}
	}
}
