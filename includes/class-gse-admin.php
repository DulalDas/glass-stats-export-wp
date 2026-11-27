<?php
defined( 'ABSPATH' ) || exit;

class GSE_Admin {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_gse_export', array( __CLASS__, 'export' ) );
		add_action( 'admin_post_gse_share', array( __CLASS__, 'share' ) );
		add_action( 'admin_post_gse_revoke', array( __CLASS__, 'revoke' ) );
		add_action( 'admin_post_gse_reset', array( __CLASS__, 'reset' ) );
		add_action( 'template_redirect', array( __CLASS__, 'public_report' ), 1 );
	}

	public static function menu() {
		add_menu_page( 'Stats Export', 'Stats Export', 'manage_options', 'glass-stats', array( __CLASS__, 'page' ), 'dashicons-chart-area', 59 );
	}

	public static function assets( $hook ) {
		if ( 'toplevel_page_glass-stats' === $hook ) {
			wp_enqueue_style( 'gse-admin', GSE_URL . 'assets/admin.css', array(), GSE_VERSION );
		}
	}

	protected static function days() {
		$d = isset( $_REQUEST['days'] ) ? absint( wp_unslash( $_REQUEST['days'] ) ) : 30; // phpcs:ignore WordPress.Security.NonceVerification
		return in_array( $d, array( 7, 30, 90, 365 ), true ) ? $d : 30;
	}

	protected static function guard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'glass-stats-export' ), 403 );
		}
	}

	/** Spreadsheet formula injection guard: paths and referrers come from visitors. */
	protected static function cell( $v ) {
		$v = (string) $v;
		return ( '' !== $v && false !== strpos( "=+-@\t\r", $v[0] ) ) ? "'" . $v : $v;
	}

	public static function export() {
		self::guard();
		check_admin_referer( 'gse_export' );
		$days = self::days();
		$fmt  = ( isset( $_GET['fmt'] ) && 'json' === $_GET['fmt'] ) ? 'json' : 'csv';
		$s    = GSE_Data::summary( $days );
		nocache_headers();
		$name = 'stats-' . $s['from'] . '_' . $s['to'] . '.' . $fmt;
		if ( 'json' === $fmt ) {
			header( 'Content-Type: application/json; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="' . $name . '"' );
			echo wp_json_encode( $s, JSON_PRETTY_PRINT ); // phpcs:ignore WordPress.Security.EscapeOutput
			exit;
		}
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		$o = fopen( 'php://output', 'w' );
		fwrite( $o, "\xEF\xBB\xBF" );
		fputcsv( $o, array( 'section', 'name', 'views' ) );
		foreach ( $s['daily'] as $d => $v ) {
			fputcsv( $o, array( 'day', $d, $v ) );
		}
		foreach ( $s['pages'] as $r ) {
			fputcsv( $o, array( 'page', self::cell( $r['path'] ), $r['views'] ) );
		}
		foreach ( $s['referrers'] as $r ) {
			fputcsv( $o, array( 'referrer', self::cell( $r['ref'] ), $r['views'] ) );
		}
		foreach ( $s['devices'] as $r ) {
			fputcsv( $o, array( 'device', $r['device'], $r['views'] ) );
		}
		fclose( $o ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}

	public static function share() {
		self::guard();
		check_admin_referer( 'gse_share' );
		$days   = self::days();
		$expiry = isset( $_POST['expiry'] ) ? absint( wp_unslash( $_POST['expiry'] ) ) : 30;
		$expiry = in_array( $expiry, array( 1, 7, 30, 90 ), true ) ? $expiry : 30;
		$label  = isset( $_POST['label'] ) ? sanitize_text_field( wp_unslash( $_POST['label'] ) ) : '';
		$token  = wp_generate_password( 32, false, false );
		$all    = get_option( 'gse_shares', array() );
		$all[ hash( 'sha256', $token ) ] = array( 'label' => substr( $label, 0, 60 ), 'days' => $days, 'exp' => time() + $expiry * DAY_IN_SECONDS, 'made' => time() );
		update_option( 'gse_shares', $all, false );
		set_transient( 'gse_new_' . get_current_user_id(), home_url( '/?gse_report=' . $token ), 300 );
		wp_safe_redirect( admin_url( 'admin.php?page=glass-stats&days=' . $days . '&made=1' ) );
		exit;
	}

	public static function revoke() {
		self::guard();
		check_admin_referer( 'gse_revoke' );
		$id  = isset( $_GET['id'] ) ? sanitize_key( wp_unslash( $_GET['id'] ) ) : '';
		$all = get_option( 'gse_shares', array() );
		unset( $all[ $id ] );
		update_option( 'gse_shares', $all, false );
		wp_safe_redirect( admin_url( 'admin.php?page=glass-stats&revoked=1' ) );
		exit;
	}

	public static function reset() {
		self::guard();
		check_admin_referer( 'gse_reset' );
		global $wpdb;
		$wpdb->query( 'TRUNCATE TABLE ' . GSE_Data::table() ); // phpcs:ignore WordPress.DB
		wp_safe_redirect( admin_url( 'admin.php?page=glass-stats&reset=1' ) );
		exit;
	}

	protected static function tables( $s ) {
		$h  = '<div class="gl-grid">';
		$tb = function ( $title, $rows, $key ) {
			$o = '<div class="gl-card"><h2>' . esc_html( $title ) . '</h2>';
			if ( ! $rows ) {
				return $o . '<p class="gl-sub">' . esc_html__( 'No data yet.', 'glass-stats-export' ) . '</p></div>';
			}
			$o .= '<table style="width:100%;border-collapse:collapse">';
			foreach ( array_slice( $rows, 0, 10 ) as $r ) {
				$o .= '<tr><td style="padding:5px 0;word-break:break-all">' . esc_html( $r[ $key ] ) . '</td><td style="text-align:right;padding:5px 0"><b>' . esc_html( number_format_i18n( (int) $r['views'] ) ) . '</b></td></tr>';
			}
			return $o . '</table></div>';
		};
		$h .= $tb( __( 'Top pages', 'glass-stats-export' ), $s['pages'], 'path' );
		$h .= $tb( __( 'Referrers', 'glass-stats-export' ), $s['referrers'], 'ref' );
		$h .= $tb( __( 'Devices', 'glass-stats-export' ), $s['devices'], 'device' );
		return $h . '</div>';
	}

	public static function page() {
		self::guard();
		$days = self::days();
		$s    = GSE_Data::summary( $days );
		echo '<div class="wrap"><div class="gl-wrap"><h1>Stats Export</h1>';
		echo '<p class="gl-sub">' . esc_html__( 'Simple visitor stats. No cookies, no IP addresses stored. Export or share a read-only report.', 'glass-stats-export' ) . '</p>';
		if ( isset( $_GET['made'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$u = get_transient( 'gse_new_' . get_current_user_id() );
			if ( $u ) {
				delete_transient( 'gse_new_' . get_current_user_id() );
				echo '<div class="gl-note ok">' . esc_html__( 'Share link created. Copy it now, it is shown only once:', 'glass-stats-export' ) . '<br><input type="text" readonly id="gse-link" style="width:100%" value="' . esc_attr( $u ) . '" onclick="this.select()"></div>';
			}
		}
		foreach ( array( 'revoked' => 'Share link revoked.', 'reset' => 'All stats deleted.' ) as $k => $m ) {
			if ( isset( $_GET[ $k ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
				echo '<div class="gl-note ok">' . esc_html( $m ) . '</div>';
			}
		}
		echo '<div class="gl-card"><form method="get"><input type="hidden" name="page" value="glass-stats">';
		echo '<select name="days" onchange="this.form.submit()">';
		foreach ( array( 7, 30, 90, 365 ) as $d ) {
			echo '<option value="' . esc_attr( $d ) . '"' . selected( $days, $d, false ) . '>' . esc_html( sprintf( /* translators: days */ __( 'Last %d days', 'glass-stats-export' ), $d ) ) . '</option>';
		}
		echo '</select></form>';
		echo '<div class="gl-stat" style="margin:14px 0"><b>' . esc_html( number_format_i18n( $s['total'] ) ) . '</b><span>' . esc_html__( 'Page views', 'glass-stats-export' ) . '</span></div>';
		echo GSE_Data::chart( $s['daily'] ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<p style="margin-top:14px">';
		foreach ( array( 'csv' => 'Download CSV', 'json' => 'Download JSON' ) as $f => $l ) {
			echo '<a class="gl-btn alt" style="text-decoration:none;margin-right:8px" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=gse_export&fmt=' . $f . '&days=' . $days ), 'gse_export' ) ) . '">' . esc_html( $l ) . '</a>';
		}
		echo '</p></div>';
		echo self::tables( $s ); // phpcs:ignore WordPress.Security.EscapeOutput

		echo '<form class="gl-card" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><h2>' . esc_html__( 'Share a read-only report', 'glass-stats-export' ) . '</h2>';
		echo '<input type="hidden" name="action" value="gse_share"><input type="hidden" name="days" value="' . esc_attr( $days ) . '">';
		wp_nonce_field( 'gse_share' );
		echo '<p><input type="text" name="label" placeholder="' . esc_attr__( 'Label, for example Client report', 'glass-stats-export' ) . '" maxlength="60"> ';
		echo '<select name="expiry"><option value="1">1 day</option><option value="7">7 days</option><option value="30" selected>30 days</option><option value="90">90 days</option></select> ';
		echo '<button class="gl-btn" type="submit">' . esc_html( sprintf( /* translators: days */ __( 'Create link (last %d days)', 'glass-stats-export' ), $days ) ) . '</button></p>';
		echo '<p class="gl-sub">' . esc_html__( 'Anyone with the link can see totals, top pages, referrers and devices. Nothing else. Revoke any time.', 'glass-stats-export' ) . '</p>';
		$all = get_option( 'gse_shares', array() );
		foreach ( $all as $id => $a ) {
			$live = $a['exp'] > time();
			echo '<p>' . esc_html( ( $a['label'] ? $a['label'] : 'Report' ) . ' | ' . $a['days'] . 'd | ' . ( $live ? 'expires ' . wp_date( 'Y-m-d', $a['exp'] ) : 'expired' ) ) . ' ';
			echo '<a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=gse_revoke&id=' . $id ), 'gse_revoke' ) ) . '">' . esc_html__( 'Revoke', 'glass-stats-export' ) . '</a></p>';
		}
		echo '</form>';
		echo '<form class="gl-card" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" onsubmit="return confirm(\'Delete all stats?\')"><input type="hidden" name="action" value="gse_reset">';
		wp_nonce_field( 'gse_reset' );
		echo '<button class="gl-btn pink" type="submit">' . esc_html__( 'Delete all stats', 'glass-stats-export' ) . '</button></form>';
		echo '<p class="gl-credit">Created by <a href="https://www.facebook.com/share/1CJkZsQtna/" target="_blank" rel="noopener noreferrer">Dulal Das</a></p></div></div>';
	}

	public static function public_report() {
		if ( empty( $_GET['gse_report'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$tok = sanitize_text_field( wp_unslash( $_GET['gse_report'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$all = get_option( 'gse_shares', array() );
		$id  = hash( 'sha256', $tok );
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: no-referrer' );
		if ( ! isset( $all[ $id ] ) || $all[ $id ]['exp'] < time() ) {
			wp_die( esc_html__( 'This report link is invalid or expired.', 'glass-stats-export' ), 'Report', 404 );
		}
		$a = $all[ $id ];
		$s = GSE_Data::summary( $a['days'] );
		echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>' . esc_html( get_bloginfo( 'name' ) ) . ' stats</title>';
		echo '<style>' . file_get_contents( GSE_DIR . 'assets/admin.css' ) . 'body{background:#0e0a24;margin:0;padding:24px}</style></head><body><div class="gl-wrap">'; // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.Security.EscapeOutput
		echo '<h1>' . esc_html( ( $a['label'] ? $a['label'] : get_bloginfo( 'name' ) ) ) . '</h1><p class="gl-sub">' . esc_html( $s['from'] . ' to ' . $s['to'] ) . '</p>';
		echo '<div class="gl-card"><div class="gl-stat"><b>' . esc_html( number_format_i18n( $s['total'] ) ) . '</b><span>Page views</span></div>' . GSE_Data::chart( $s['daily'] ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo self::tables( $s ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<p class="gl-credit">Created by <a href="https://www.facebook.com/share/1CJkZsQtna/" target="_blank" rel="noopener noreferrer">Dulal Das</a></p></div></body></html>';
		exit;
	}
}
