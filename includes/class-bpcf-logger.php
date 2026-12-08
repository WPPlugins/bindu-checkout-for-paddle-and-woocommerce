<?php
defined( 'ABSPATH' ) || exit;

/**
 * File logger. One file per day inside uploads/bindu-paddle-logs (blocked from direct web access).
 * Secrets (API keys, tokens, signatures) are masked before anything is written.
 */
class BPCF_Logger {

	const KEEP_DAYS = 30;

	public static function dir() {
		$u = wp_upload_dir();
		return trailingslashit( $u['basedir'] ) . 'bindu-paddle-logs';
	}

	protected static function ensure_dir() {
		$dir = self::dir();
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
			@file_put_contents( $dir . '/.htaccess', "deny from all\n" ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
			@file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
		}
		return $dir;
	}

	public static function filename( $date = null ) {
		$date = $date ? $date : gmdate( 'Y-m-d' );
		return 'log-' . $date . '-' . md5( wp_salt( 'auth' ) . $date ) . '.log';
	}

	public static function valid_name( $name ) {
		return (bool) preg_match( '/^log-\d{4}-\d{2}-\d{2}-[a-f0-9]{32}\.log$/', (string) $name );
	}

	protected static function scrub( $data ) {
		if ( is_array( $data ) ) {
			$out = array();
			foreach ( $data as $k => $v ) {
				if ( is_string( $k ) && preg_match( '/authorization|api[_-]?key|secret|token|signature/i', $k ) ) {
					$out[ $k ] = '***';
				} else {
					$out[ $k ] = self::scrub( $v );
				}
			}
			return $out;
		}
		return $data;
	}

	public static function log( $level, $context, $message, $data = null ) {
		try {
			$dir  = self::ensure_dir();
			$file = $dir . '/' . self::filename();
			if ( ! file_exists( $file ) ) {
				self::cleanup();
			}
			$line = sprintf( "[%s] - [%s] - [context: %s] - %s\n", wp_date( 'm-d-Y @ H:i:s' ), $level, $context, $message );
			if ( null !== $data ) {
				$line .= print_r( self::scrub( $data ), true ) . "\n"; // phpcs:ignore WordPress.PHP.DevelopmentFunctions
			}
			file_put_contents( $file, $line, FILE_APPEND | LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		} catch ( \Throwable $e ) {
			// Logging must never break a payment.
			return;
		}
	}

	public static function files() {
		$dir = self::dir();
		if ( ! is_dir( $dir ) ) {
			return array();
		}
		$files = glob( $dir . '/log-*.log' );
		$files = $files ? array_map( 'basename', $files ) : array();
		rsort( $files );
		return array_values( array_filter( $files, array( __CLASS__, 'valid_name' ) ) );
	}

	public static function cleanup() {
		$limit = time() - self::KEEP_DAYS * DAY_IN_SECONDS;
		foreach ( self::files() as $name ) {
			$path = self::dir() . '/' . $name;
			if ( filemtime( $path ) < $limit ) {
				@unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
			}
		}
	}

	public static function read( $name, $max_bytes = 200000 ) {
		if ( ! self::valid_name( $name ) ) {
			return '';
		}
		$path = self::dir() . '/' . $name;
		if ( ! is_readable( $path ) ) {
			return '';
		}
		$size = filesize( $path );
		$fh   = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! $fh ) {
			return '';
		}
		if ( $size > $max_bytes ) {
			fseek( $fh, -$max_bytes, SEEK_END );
		}
		$text = stream_get_contents( $fh );
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return $size > $max_bytes ? "… (showing the last 200 KB)\n" . $text : $text;
	}

	public static function delete( $name ) {
		if ( self::valid_name( $name ) ) {
			@unlink( self::dir() . '/' . $name ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
		}
	}
}
