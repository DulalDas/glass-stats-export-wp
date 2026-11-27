<?php
defined( 'ABSPATH' ) || exit;

class GSE_Data {

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'gse_hits';
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();
		dbDelta( 'CREATE TABLE ' . self::table() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			day date NOT NULL,
			path varchar(190) NOT NULL,
			ref varchar(100) NOT NULL DEFAULT '',
			device varchar(10) NOT NULL DEFAULT 'desktop',
			views int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY k (day,path,ref,device)
		) $c;" );
		update_option( 'gse_db_version', GSE_VERSION, false );
	}

	public static function maybe_upgrade() {
		if ( get_option( 'gse_db_version' ) !== GSE_VERSION ) {
			self::install();
		}
	}

	public static function hit( $path, $ref, $device ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( // phpcs:ignore WordPress.DB
			'INSERT INTO ' . self::table() . ' (day,path,ref,device,views) VALUES (%s,%s,%s,%s,1) ON DUPLICATE KEY UPDATE views = views + 1',
			current_time( 'Y-m-d' ), $path, $ref, $device
		) );
	}

	public static function range( $days ) {
		$days = max( 1, min( 365, (int) $days ) );
		return array( gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' -' . ( $days - 1 ) . ' days' ) ), current_time( 'Y-m-d' ) );
	}

	/** One summary used by admin, exports and shared reports. */
	public static function summary( $days ) {
		global $wpdb;
		list( $from, $to ) = self::range( $days );
		$t  = self::table();
		$q  = function ( $sql ) use ( $wpdb, $from, $to ) {
			return $wpdb->get_results( $wpdb->prepare( $sql, $from, $to ), ARRAY_A ); // phpcs:ignore WordPress.DB
		};
		$daily = $q( "SELECT day, SUM(views) AS views FROM $t WHERE day BETWEEN %s AND %s GROUP BY day ORDER BY day" );
		$pages = $q( "SELECT path, SUM(views) AS views FROM $t WHERE day BETWEEN %s AND %s GROUP BY path ORDER BY views DESC LIMIT 50" );
		$refs  = $q( "SELECT ref, SUM(views) AS views FROM $t WHERE day BETWEEN %s AND %s AND ref <> '' GROUP BY ref ORDER BY views DESC LIMIT 50" );
		$devs  = $q( "SELECT device, SUM(views) AS views FROM $t WHERE day BETWEEN %s AND %s GROUP BY device ORDER BY views DESC" );
		$total = 0;
		$map   = array();
		foreach ( $daily as $r ) {
			$map[ $r['day'] ] = (int) $r['views'];
			$total           += (int) $r['views'];
		}
		$filled = array();
		for ( $i = strtotime( $from ); $i <= strtotime( $to ); $i += DAY_IN_SECONDS ) {
			$d            = gmdate( 'Y-m-d', $i );
			$filled[ $d ] = isset( $map[ $d ] ) ? $map[ $d ] : 0;
		}
		return array( 'from' => $from, 'to' => $to, 'total' => $total, 'daily' => $filled, 'pages' => $pages, 'referrers' => $refs, 'devices' => $devs );
	}

	public static function chart( $daily ) {
		$max = max( 1, max( $daily ) );
		$n   = max( 1, count( $daily ) );
		$w   = 600;
		$h   = 120;
		$bw  = $w / $n;
		$out = '<svg viewBox="0 0 ' . $w . ' ' . ( $h + 4 ) . '" width="100%" role="img" aria-label="Daily views"><defs><linearGradient id="gseg" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#8b7bff"/><stop offset="1" stop-color="#ff4fa3"/></linearGradient></defs>';
		$i   = 0;
		foreach ( $daily as $d => $v ) {
			$bh   = round( $v / $max * $h );
			$out .= '<rect x="' . round( $i * $bw + 1, 1 ) . '" y="' . ( $h - $bh + 2 ) . '" width="' . max( 1, round( $bw - 2, 1 ) ) . '" height="' . max( 1, $bh ) . '" rx="2" fill="url(#gseg)"><title>' . esc_attr( $d . ': ' . $v ) . '</title></rect>';
			$i++;
		}
		return $out . '</svg>';
	}
}
