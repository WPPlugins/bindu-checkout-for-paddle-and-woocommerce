<?php
defined( 'ABSPATH' ) || exit;

/**
 * Admin pages: Paddle Logs (WooCommerce → Paddle Logs).
 */
class BPCF_Admin_Pages {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 70 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'admin_post_bpcf_log_download', array( __CLASS__, 'download' ) );
		add_action( 'admin_post_bpcf_log_delete', array( __CLASS__, 'delete' ) );
		add_action( 'admin_post_bpcf_log_clear', array( __CLASS__, 'clear' ) );
	}

	public static function menu() {
		add_submenu_page( 'woocommerce', __( 'Paddle Logs', 'bindu-checkout-for-paddle-and-woocommerce' ), __( 'Paddle Logs', 'bindu-checkout-for-paddle-and-woocommerce' ), 'manage_woocommerce', 'bpcf-logs', array( __CLASS__, 'render_logs' ) );
	}

	public static function enqueue( $hook ) {
		if ( 0 === strpos( (string) ( $_GET['page'] ?? '' ), 'bpcf-' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			wp_enqueue_style( 'bpcf-admin-ui', BPCF_URL . 'assets/admin-ui.css', array(), BPCF_VERSION );
		}
	}

	protected static function hero( $icon, $title, $subtitle ) {
		?>
		<div class="bpcf-hero">
			<div class="bpcf-hero-icon"><span class="dashicons <?php echo esc_attr( $icon ); ?>"></span></div>
			<div>
				<h1><?php echo esc_html( $title ); ?></h1>
				<p><?php echo esc_html( $subtitle ); ?></p>
			</div>
		</div>
		<?php
	}

	public static function render_logs() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$files = BPCF_Logger::files();
		echo '<div class="bpcf-admin">';
		self::hero( 'dashicons-media-text', __( 'Paddle Logs', 'bindu-checkout-for-paddle-and-woocommerce' ), sprintf( /* translators: %s: folder */ __( 'API errors, webhooks and checkout events. Stored in %s', 'bindu-checkout-for-paddle-and-woocommerce' ), BPCF_Logger::dir() ) );
		echo '<div class="bpcf-card"><h2 style="display:flex;justify-content:space-between;align-items:center">' . esc_html__( 'Log files', 'bindu-checkout-for-paddle-and-woocommerce' );
		if ( $files ) {
			$clear = wp_nonce_url( admin_url( 'admin-post.php?action=bpcf_log_clear' ), 'bpcf_log_clear' );
			echo '<a class="button" href="' . esc_url( $clear ) . '" onclick="return confirm(\'' . esc_js( __( 'Delete all log files?', 'bindu-checkout-for-paddle-and-woocommerce' ) ) . '\')">' . esc_html__( 'Delete all', 'bindu-checkout-for-paddle-and-woocommerce' ) . '</a>';
		}
		echo '</h2>';

		if ( ! $files ) {
			echo '<p>' . esc_html__( 'No log files yet. They appear as soon as something is logged.', 'bindu-checkout-for-paddle-and-woocommerce' ) . '</p>';
		}
		foreach ( $files as $i => $name ) {
			$dl  = wp_nonce_url( admin_url( 'admin-post.php?action=bpcf_log_download&file=' . rawurlencode( $name ) ), 'bpcf_log_' . $name );
			$del = wp_nonce_url( admin_url( 'admin-post.php?action=bpcf_log_delete&file=' . rawurlencode( $name ) ), 'bpcf_log_' . $name );
			?>
			<details class="bpcf-log" <?php echo 0 === $i ? 'open' : ''; ?>>
				<summary>
					<span><?php echo esc_html( $name ); ?></span>
					<span class="bpcf-log-actions">
						<a href="<?php echo esc_url( $dl ); ?>" title="<?php esc_attr_e( 'Download', 'bindu-checkout-for-paddle-and-woocommerce' ); ?>"><span class="dashicons dashicons-download"></span></a>
						<a href="<?php echo esc_url( $del ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Delete this log file?', 'bindu-checkout-for-paddle-and-woocommerce' ) ); ?>')" title="<?php esc_attr_e( 'Delete', 'bindu-checkout-for-paddle-and-woocommerce' ); ?>"><span class="dashicons dashicons-trash"></span></a>
					</span>
				</summary>
				<pre><?php echo esc_html( BPCF_Logger::read( $name ) ); ?></pre>
			</details>
			<?php
		}
		echo '</div></div>';
	}

	protected static function check( $file ) {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! BPCF_Logger::valid_name( $file ) || ! wp_verify_nonce( isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '', 'bpcf_log_' . $file ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'bindu-checkout-for-paddle-and-woocommerce' ), '', array( 'response' => 403 ) );
		}
	}

	public static function download() {
		$file = isset( $_GET['file'] ) ? sanitize_text_field( wp_unslash( $_GET['file'] ) ) : '';
		self::check( $file );
		$path = BPCF_Logger::dir() . '/' . $file;
		if ( ! is_readable( $path ) ) {
			wp_die( esc_html__( 'File not found.', 'bindu-checkout-for-paddle-and-woocommerce' ) );
		}
		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $file . '"' );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}

	public static function delete() {
		$file = isset( $_GET['file'] ) ? sanitize_text_field( wp_unslash( $_GET['file'] ) ) : '';
		self::check( $file );
		BPCF_Logger::delete( $file );
		wp_safe_redirect( admin_url( 'admin.php?page=bpcf-logs' ) );
		exit;
	}

	public static function clear() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! wp_verify_nonce( isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '', 'bpcf_log_clear' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'bindu-checkout-for-paddle-and-woocommerce' ), '', array( 'response' => 403 ) );
		}
		foreach ( BPCF_Logger::files() as $name ) {
			BPCF_Logger::delete( $name );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=bpcf-logs' ) );
		exit;
	}
}
