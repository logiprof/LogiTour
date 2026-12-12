<?php
/**
 * Page de l'appli : /logitour/ (ou ?cm_app=1), servie sans le thème du site.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CM_Front {

	public static function init() {
		add_action( 'init', array( __CLASS__, 'rewrite' ) );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'render' ), 0 );
	}

	public static function rewrite() {
		add_rewrite_rule( '^logitour/?$', 'index.php?cm_app=1', 'top' );
	}

	public static function query_vars( $vars ) {
		$vars[] = 'cm_app';
		return $vars;
	}

	public static function url( $code = '' ) {
		$base = get_option( 'permalink_structure' ) ? home_url( '/logitour/' ) : add_query_arg( 'cm_app', '1', home_url( '/' ) );
		return $code ? add_query_arg( 'code', $code, $base ) : $base;
	}

	/** Fiche des règles A4, imprimable, ouverte à tous (élèves compris). */
	public static function rules_url() {
		return add_query_arg( 'fiche', 'regles', self::url() );
	}

	public static function render() {
		if ( ! get_query_var( 'cm_app' ) && empty( $_GET['cm_app'] ) ) { // phpcs:ignore
			return;
		}
		if ( isset( $_GET['fiche'] ) ) { // phpcs:ignore
			self::rules_sheet();
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Content-Type: text/html; charset=utf-8' );
		$code = isset( $_GET['code'] ) ? strtoupper( preg_replace( '/[^A-Za-z]/', '', wp_unslash( $_GET['code'] ) ) ) : ''; // phpcs:ignore
		// Langue : choisie dans l'appli (?lang=), sinon celle de la partie du QR code, sinon le français.
		$lang = isset( $_GET['lang'] ) ? CM_I18N::clean( wp_unslash( $_GET['lang'] ) ) : ''; // phpcs:ignore
		if ( '' === $lang ) {
			$p    = $code ? CM_DB::partie_by( 'code', $code ) : null;
			$lang = $p ? CM_I18N::of( $p ) : 'fr';
		}
		$cfg = array(
			'rest'  => esc_url_raw( rest_url( CM_REST::NS ) ),
			'code'  => $code,
			'lang'  => $lang,
			'logo'  => CM_URL . 'assets/logo.svg',
			'fiche' => add_query_arg( 'lang', $lang, self::rules_url() ),
		);
		$css = CM_URL . 'assets/app.css?v=' . CM_VERSION;
		$js  = CM_URL . 'assets/app.js?v=' . CM_VERSION;
		?><!doctype html>
<html lang="<?php echo esc_attr( $lang ); ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#313a45">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<title>LogiTour</title>
<link rel="icon" href="<?php echo esc_url( CM_URL . 'assets/logo.svg' ); ?>">
<link rel="apple-touch-icon" href="<?php echo esc_url( CM_URL . 'assets/logo.svg' ); ?>">
<link rel="stylesheet" href="<?php echo esc_url( $css ); ?>">
</head>
<body>
<div id="cm-app" aria-live="polite"></div>
<script>window.CM_CFG = <?php echo wp_json_encode( $cfg ); ?>;window.CM_I18N = <?php echo wp_json_encode( CM_I18N::app( $lang ), JSON_UNESCAPED_UNICODE ); ?>;</script>
<script src="<?php echo esc_url( $js ); ?>"></script>
</body>
</html>
		<?php
		exit;
	}

	/**
	 * Fiche des règles : une page A4 portrait, à lire seul ou à imprimer.
	 */
	public static function rules_sheet() {
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		$lang  = CM_I18N::clean( wp_unslash( $_GET['lang'] ?? 'fr' ) ); // phpcs:ignore
		$sheet = CM_I18N::template( 'regles-a4', $lang );
		$sheet = str_replace( '{{LOGO}}', esc_url( CM_URL . 'assets/logo.svg' ), $sheet );
		echo '<!DOCTYPE html><html lang="' . esc_attr( $lang ) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' . esc_html( CM_I18N::t( 'LogiTour – règles du jeu', $lang ) ) . '</title><meta name="robots" content="noindex">';
		echo '<link rel="preconnect" href="https://fonts.googleapis.com"><link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">';
		echo '<style>@page{size:A4 portrait;margin:0}*{-webkit-print-color-adjust:exact;print-color-adjust:exact}body{margin:0;background:#5b6672;font-family:Poppins,system-ui,sans-serif}';
		echo '.bar{position:sticky;top:0;z-index:5;display:flex;align-items:center;gap:12px;flex-wrap:wrap;padding:10px 16px;background:#313a45;color:#fff;font-size:14px}.bar button{border:0;border-radius:22px;background:#f5c400;color:#313a45;font:inherit;font-weight:700;padding:10px 20px;cursor:pointer}.bar span{color:#d9ddd6}';
		echo '.page{width:794px;margin:20px auto;box-shadow:0 10px 30px rgba(0,0,0,.35);transform-origin:top left}';
		echo '@media print{body{background:#fff}.bar{display:none}.page{margin:0;box-shadow:none;width:210mm;height:297mm;overflow:hidden;transform:none!important}}</style></head><body>';
		echo '<div class="bar"><b>' . esc_html( CM_I18N::t( 'Règles du jeu LogiTour', $lang ) ) . '</b><span>' . esc_html( CM_I18N::t( 'Une page A4, à afficher ou à imprimer en couleur.', $lang ) ) . '</span><button type="button" onclick="window.print()">' . esc_html( CM_I18N::t( 'Imprimer', $lang ) ) . '</button></div>';
		echo '<div class="page">' . $sheet . '</div>'; // phpcs:ignore
		echo '<script>function fit(){var w=Math.min(1,(innerWidth-24)/794),p=document.querySelector(".page");p.style.transform=w<1?"scale("+w+")":"";p.style.marginLeft=w<1?"12px":"";p.style.marginBottom=w<1?(20-1123*(1-w))+"px":""}addEventListener("resize",fit);fit();addEventListener("beforeprint",function(){var p=document.querySelector(".page");p.style.transform="";p.style.margin=""});addEventListener("afterprint",fit);</script>';
		echo '</body></html>';
		exit;
	}
}
