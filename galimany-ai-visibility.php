<?php
/**
 * Plugin Name: Galimany AI Visibility
 * Plugin URI: https://meridianset.com/
 * Description: Universal WordPress AI visibility & agentic discovery: managed robots.txt for AI crawlers, dynamic llms.txt, AI Catalog/ARD, WebMCP tools, IndexNow, crawler & AI referral analytics, and heading deep-links.
 * Version: 2.0.0
 * Author: Francesc Galimany
 * Author URI: https://meridianset.com/
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Text Domain: galimany-ai-visibility
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Galimany_AI_Visibility', false ) ) {

final class Galimany_AI_Visibility {
	const VERSION             = '2.0.0';
	const OPTION              = 'gav_settings';
	const LEGACY_OPTION       = 'maiv_mset_settings';
	const OLD_LEGACY_OPTION   = 'lh_ai_visibility_settings';
	const DB_OPT              = 'gav_db_version';
	const DB_VER              = '2.0.0';
	const INDEXNOW_QUEUE      = 'gav_indexnow_queue';
	const PAGE_SLUG           = 'galimany-ai-visibility';
	const ROBOTS_BEGIN        = '# BEGIN Galimany AI Visibility';
	const ROBOTS_END          = '# END Galimany AI Visibility';
	const LEGACY_ROBOTS_BEGIN = '# BEGIN Meridian AI Visibility';
	const LEGACY_ROBOTS_END   = '# END Meridian AI Visibility';

	private static $instance = null;
	private $table;
	private $ref_table;
	private $settings_cache = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		global $wpdb;
		$this->table     = $wpdb->prefix . 'gav_ai_bot_hits';
		$this->ref_table = $wpdb->prefix . 'gav_ai_referrals';

		register_activation_hook( __FILE__, array( $this, 'activate' ) );
		register_deactivation_hook( __FILE__, array( $this, 'deactivate' ) );

		add_action( 'plugins_loaded', array( $this, 'maybe_upgrade' ) );
		add_action( 'admin_menu', array( $this, 'admin_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'update_option_' . self::OPTION, array( $this, 'settings_updated' ), 10, 2 );

		add_action( 'admin_post_gav_indexnow_test', array( $this, 'manual_indexnow_test' ) );
		add_action( 'admin_post_gav_crawler_test', array( $this, 'crawler_access_test' ) );
		add_action( 'admin_post_gav_key_test', array( $this, 'key_file_test' ) );
		add_action( 'admin_post_gav_clear_logs', array( $this, 'clear_logs' ) );
		add_action( 'admin_post_gav_sync_robots', array( $this, 'manual_sync_robots' ) );
		add_action( 'admin_post_gav_sync_agentic', array( $this, 'manual_sync_agentic' ) );
		add_action( 'admin_post_gav_agentic_test', array( $this, 'manual_agentic_test' ) );

		add_filter( 'robots_txt', array( $this, 'robots_txt' ), 100, 2 );
		add_filter( 'wp_robots', array( $this, 'robots_meta_permissions' ), 100 );
		add_filter( 'the_content', array( $this, 'add_heading_ids' ), 20 );

		add_action( 'wp_enqueue_scripts', array( $this, 'frontend_assets' ) );
		add_action( 'wp_head', array( $this, 'output_origin_trial_meta' ), 0 );
		add_action( 'wp_head', array( $this, 'output_discovery_links' ), 0 );
		add_action( 'wp_head', array( $this, 'output_home_webmcp_tool' ), 1 );
		add_action( 'send_headers', array( $this, 'send_discovery_headers' ) );
		add_action( 'template_redirect', array( $this, 'serve_agentic_files' ), -50 );
		add_action( 'template_redirect', array( $this, 'serve_llms_txt' ), -2 );
		add_action( 'template_redirect', array( $this, 'serve_indexnow_key' ), -1 );
		add_action( 'shutdown', array( $this, 'log_request_on_shutdown' ), 20 );

		add_action( 'transition_post_status', array( $this, 'indexnow_on_transition' ), 10, 3 );
		add_action( 'before_delete_post', array( $this, 'indexnow_before_delete' ) );
		add_action( 'gav_flush_indexnow_queue', array( $this, 'flush_indexnow_queue' ) );

		add_action( 'init', array( $this, 'maybe_schedule_cleanup' ) );
		add_action( 'gav_cleanup_logs', array( $this, 'cleanup_logs' ) );
	}

	public function defaults() {
		return array(
			'site_name'                  => '',
			'site_summary'               => '',
			'contact_page_url'           => '',
			'contact_email'              => '',
			'contact_phone'              => '',
			'contact_location'           => '',
			'llms_custom_notes'          => '',
			'enable_robots'              => 1,
			'sync_physical_robots'       => 1,
			'enable_snippet_permissions' => 1,
			'enable_logging'             => 1,
			'enable_referral_logging'    => 1,
			'enable_deeplinks'           => 1,
			'enable_indexnow'            => 1,
			'enable_llms_txt'            => 1,
			'llms_include_pages'         => 1,
			'llms_recent_posts'          => 8,
			'enable_ai_catalog'          => 1,
			'sync_agentic_files'         => 1,
			'enable_webmcp'              => 1,
			'enable_home_webmcp_tool'    => 1,
			'home_webmcp_tool_name'      => 'get_site_info',
			'enable_origin_trial'        => 1,
			'webmcp_origin_trial_token'  => '',
			'webmcp_tool_name'           => 'contact_site',
			'webmcp_tool_description'    => '',
			'form_selector'              => '',
			'indexnow_key'               => '',
			'log_retention_days'         => 30,
		);
	}

	public function settings() {
		if ( null !== $this->settings_cache ) {
			return $this->settings_cache;
		}

		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();

		// One-time migration of generic settings from earlier releases (never imports site-specific brand text).
		if ( empty( $saved ) ) {
			$migrate_keys = array(
				'enable_robots',
				'sync_physical_robots',
				'enable_snippet_permissions',
				'enable_logging',
				'enable_referral_logging',
				'enable_deeplinks',
				'enable_indexnow',
				'enable_llms_txt',
				'llms_recent_posts',
				'enable_ai_catalog',
				'sync_agentic_files',
				'enable_webmcp',
				'enable_home_webmcp_tool',
				'enable_origin_trial',
				'webmcp_origin_trial_token',
				'form_selector',
				'indexnow_key',
				'log_retention_days',
			);
			foreach ( array( self::LEGACY_OPTION, self::OLD_LEGACY_OPTION ) as $legacy_opt ) {
				$legacy = get_option( $legacy_opt, array() );
				if ( is_array( $legacy ) && ! empty( $legacy ) ) {
					foreach ( $migrate_keys as $key ) {
						if ( array_key_exists( $key, $legacy ) && ! array_key_exists( $key, $saved ) ) {
							$saved[ $key ] = $legacy[ $key ];
						}
					}
				}
			}
		}

		$s = wp_parse_args( $saved, $this->defaults() );

		if ( empty( $s['indexnow_key'] ) ) {
			$s['indexnow_key'] = wp_generate_password( 32, false, false );
		}

		if ( $s !== $saved ) {
			update_option( self::OPTION, $s, false );
		}

		$this->settings_cache = $s;
		return $s;
	}

	private function effective_site_name( $s = null ) {
		if ( null === $s ) {
			$s = $this->settings();
		}
		$name = trim( (string) $s['site_name'] );
		if ( '' !== $name ) {
			return $name;
		}
		$blog = trim( (string) get_bloginfo( 'name' ) );
		if ( '' !== $blog ) {
			return $blog;
		}
		return $this->site_host();
	}

	private function effective_site_summary( $s = null ) {
		if ( null === $s ) {
			$s = $this->settings();
		}
		$summary = trim( (string) $s['site_summary'] );
		if ( '' !== $summary ) {
			return $summary;
		}
		return trim( (string) get_bloginfo( 'description' ) );
	}

	private function effective_contact_url( $s = null ) {
		if ( null === $s ) {
			$s = $this->settings();
		}
		$path = trim( (string) $s['contact_page_url'] );
		if ( '' === $path ) {
			return '';
		}
		if ( preg_match( '#^https?://#i', $path ) ) {
			return esc_url_raw( $path );
		}
		return home_url( $this->normalize_path( $path ) );
	}

	private function effective_tool_description( $s = null ) {
		if ( null === $s ) {
			$s = $this->settings();
		}
		$desc = trim( (string) $s['webmcp_tool_description'] );
		if ( '' !== $desc ) {
			return $desc;
		}
		return sprintf(
			'Contact %s. The agent can fill the form fields, but the user always confirms submission.',
			$this->effective_site_name( $s )
		);
	}

	private function site_host() {
		$host = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		$host = preg_replace( '/[^a-z0-9.-]/', '', $host );
		return '' !== $host ? $host : 'site';
	}

	private function request_relative_path() {
		$req_uri  = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/';
		$req_path = (string) wp_parse_url( $req_uri, PHP_URL_PATH );
		$home_dir = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$home_dir = '/' === $home_dir ? '' : untrailingslashit( $home_dir );
		if ( '' !== $home_dir && 0 === strpos( $req_path, $home_dir ) ) {
			$req_path = substr( $req_path, strlen( $home_dir ) );
		}
		return '/' . ltrim( $req_path, '/' );
	}

	public function activate() {
		$this->install_tables();
		$this->settings_cache = null;
		$this->settings();
		$this->sync_physical_robots();
		$this->sync_agentic_files();
		if ( ! wp_next_scheduled( 'gav_cleanup_logs' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'gav_cleanup_logs' );
		}
	}

	public function deactivate() {
		wp_clear_scheduled_hook( 'gav_cleanup_logs' );
		wp_clear_scheduled_hook( 'gav_flush_indexnow_queue' );

		// Remove managed block from physical robots.txt while preserving user rules.
		$path = trailingslashit( ABSPATH ) . 'robots.txt';
		if ( file_exists( $path ) && is_readable( $path ) && is_writable( $path ) ) {
			$existing = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( false !== $existing ) {
				$clean = $this->remove_managed_robots_block( $existing );
				if ( $clean !== trim( $existing ) ) {
					$final = '' !== $clean ? $clean . "\n" : '';
					file_put_contents( $path, $final, LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
				}
			}
		}
	}

	public function maybe_upgrade() {
		if ( get_option( self::DB_OPT ) !== self::DB_VER ) {
			$this->install_tables();
			$this->settings_cache = null;
			$this->sync_physical_robots();
			$this->sync_agentic_files();
		}
	}

	private function install_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();

		dbDelta( "CREATE TABLE {$this->table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			hit_time datetime NOT NULL,
			bot varchar(80) NOT NULL,
			request_uri text NOT NULL,
			status_code smallint(3) unsigned NOT NULL DEFAULT 0,
			user_agent text NULL,
			PRIMARY KEY (id),
			KEY hit_time (hit_time),
			KEY bot (bot)
		) {$charset};" );

		dbDelta( "CREATE TABLE {$this->ref_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			hit_time datetime NOT NULL,
			source varchar(80) NOT NULL,
			landing_uri text NOT NULL,
			referrer_host varchar(190) NULL,
			PRIMARY KEY (id),
			KEY hit_time (hit_time),
			KEY source (source)
		) {$charset};" );

		update_option( self::DB_OPT, self::DB_VER, false );
	}

	public function maybe_schedule_cleanup() {
		if ( ! wp_next_scheduled( 'gav_cleanup_logs' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'gav_cleanup_logs' );
		}
	}

	public function register_settings() {
		register_setting(
			'gav_settings_group',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => $this->defaults(),
			)
		);
	}

	public function sanitize_settings( $input ) {
		$current = $this->settings();
		$out     = array();

		foreach ( array(
			'enable_robots',
			'sync_physical_robots',
			'enable_snippet_permissions',
			'enable_logging',
			'enable_referral_logging',
			'enable_deeplinks',
			'enable_indexnow',
			'enable_llms_txt',
			'llms_include_pages',
			'enable_ai_catalog',
			'sync_agentic_files',
			'enable_webmcp',
			'enable_home_webmcp_tool',
			'enable_origin_trial',
		) as $key ) {
			$out[ $key ] = ! empty( $input[ $key ] ) ? 1 : 0;
		}

		$out['site_name']                 = isset( $input['site_name'] ) ? sanitize_text_field( wp_unslash( $input['site_name'] ) ) : '';
		$out['site_summary']              = isset( $input['site_summary'] ) ? sanitize_textarea_field( wp_unslash( $input['site_summary'] ) ) : '';
		$out['contact_page_url']          = $this->sanitize_path_or_url( isset( $input['contact_page_url'] ) ? wp_unslash( $input['contact_page_url'] ) : '' );
		$out['contact_email']             = isset( $input['contact_email'] ) ? sanitize_email( wp_unslash( $input['contact_email'] ) ) : '';
		$out['contact_phone']             = isset( $input['contact_phone'] ) ? sanitize_text_field( wp_unslash( $input['contact_phone'] ) ) : '';
		$out['contact_location']          = isset( $input['contact_location'] ) ? sanitize_text_field( wp_unslash( $input['contact_location'] ) ) : '';
		$out['llms_custom_notes']         = isset( $input['llms_custom_notes'] ) ? sanitize_textarea_field( wp_unslash( $input['llms_custom_notes'] ) ) : '';
		$out['llms_recent_posts']         = max( 0, min( 20, isset( $input['llms_recent_posts'] ) ? absint( $input['llms_recent_posts'] ) : 8 ) );
		$out['webmcp_origin_trial_token'] = isset( $input['webmcp_origin_trial_token'] ) ? sanitize_text_field( wp_unslash( $input['webmcp_origin_trial_token'] ) ) : '';
		$home_tool                        = isset( $input['home_webmcp_tool_name'] ) ? sanitize_key( wp_unslash( $input['home_webmcp_tool_name'] ) ) : 'get_site_info';
		$out['home_webmcp_tool_name']     = '' !== $home_tool ? substr( $home_tool, 0, 40 ) : 'get_site_info';
		$contact_tool                     = isset( $input['webmcp_tool_name'] ) ? sanitize_key( wp_unslash( $input['webmcp_tool_name'] ) ) : 'contact_site';
		$out['webmcp_tool_name']          = '' !== $contact_tool ? substr( $contact_tool, 0, 40 ) : 'contact_site';
		$out['webmcp_tool_description']   = isset( $input['webmcp_tool_description'] ) ? sanitize_textarea_field( wp_unslash( $input['webmcp_tool_description'] ) ) : '';
		$out['form_selector']             = isset( $input['form_selector'] ) ? sanitize_text_field( wp_unslash( $input['form_selector'] ) ) : '';
		$out['indexnow_key']              = ! empty( $current['indexnow_key'] ) ? sanitize_key( $current['indexnow_key'] ) : wp_generate_password( 32, false, false );
		$out['log_retention_days']        = max( 1, min( 365, isset( $input['log_retention_days'] ) ? absint( $input['log_retention_days'] ) : 30 ) );

		return $out;
	}

	public function settings_updated( $old, $new ) {
		$this->settings_cache = is_array( $new ) ? $new : null;
		if ( ! empty( $new['sync_physical_robots'] ) ) {
			$this->sync_physical_robots();
		}
		if ( ! empty( $new['sync_agentic_files'] ) ) {
			$this->sync_agentic_files();
		}
	}

	private function sanitize_path_or_url( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}
		$path = wp_parse_url( $value, PHP_URL_PATH );
		if ( ! $path ) {
			$path = $value;
		}
		$path = '/' . ltrim( $path, '/' );
		return '/' === $path ? '/' : trailingslashit( untrailingslashit( $path ) );
	}

	public function admin_menu() {
		add_options_page(
			'Galimany AI Visibility',
			'AI Visibility',
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'settings_page' )
		);
	}

	private function physical_robots_status() {
		$path = trailingslashit( ABSPATH ) . 'robots.txt';
		return array(
			'path'     => $path,
			'exists'   => file_exists( $path ),
			'writable' => file_exists( $path ) ? is_writable( $path ) : is_writable( ABSPATH ),
		);
	}

	public function settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		global $wpdb;
		$s           = $this->settings();
		$site_host   = $this->site_host();
		$site_name   = $this->effective_site_name( $s );
		$counts      = $wpdb->get_results( "SELECT bot, COUNT(*) AS total FROM {$this->table} WHERE hit_time >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 30 DAY) GROUP BY bot ORDER BY total DESC" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$ref_counts  = $wpdb->get_results( "SELECT source, COUNT(*) AS total FROM {$this->ref_table} WHERE hit_time >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 30 DAY) GROUP BY source ORDER BY total DESC" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$hits        = $wpdb->get_results( "SELECT * FROM {$this->table} ORDER BY id DESC LIMIT 100" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$key_url     = home_url( '/' . rawurlencode( $s['indexnow_key'] ) . '.txt' );
		$robots      = $this->physical_robots_status();
		$contact_url = $this->effective_contact_url( $s );
		?>
		<div class="wrap">
			<h1>Galimany AI Visibility <small style="font-size:13px;color:#646970">v<?php echo esc_html( self::VERSION ); ?></small></h1>
			<p>Visibilidad IA y navegación agéntica universal para cualquier sitio WordPress: <code>robots.txt</code>, <code>llms.txt</code> dinámico, AI Catalog/ARD, WebMCP, IndexNow y analítica de crawlers/referencias de IA. No modifica CSS, imágenes, fuentes, caché, lazy-load, LCP, CLS ni GTM.</p>

			<?php settings_errors(); ?>
			<?php $this->render_action_notices(); ?>

			<div style="display:flex;gap:12px;flex-wrap:wrap;margin:16px 0 22px">
				<div style="background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:12px 14px;min-width:190px"><strong>Dominio</strong><br><code><?php echo esc_html( $site_host ); ?></code></div>
				<div style="background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:12px 14px;min-width:190px"><strong>robots.txt</strong><br><?php echo $robots['exists'] ? ( $robots['writable'] ? 'Físico y modificable' : 'Físico, no modificable' ) : 'Virtual / gestionado'; ?></div>
				<div style="background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:12px 14px;min-width:170px"><strong>llms.txt</strong><br><?php echo ! empty( $s['enable_llms_txt'] ) ? 'Dinámico (activo)' : 'Desactivado'; ?></div>
				<div style="background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:12px 14px;min-width:170px"><strong>AI Catalog / ARD</strong><br><?php echo ! empty( $s['enable_ai_catalog'] ) ? 'Activo' : 'Desactivado'; ?></div>
				<div style="background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:12px 14px;min-width:170px"><strong>WebMCP</strong><br><?php echo ! empty( $s['enable_webmcp'] ) ? 'Activo' : 'Desactivado'; ?></div>
				<div style="background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:12px 14px;min-width:170px"><strong>Rendimiento</strong><br>Sin modificaciones</div>
			</div>

			<?php if ( $robots['exists'] && ! $robots['writable'] ) : ?>
				<div class="notice notice-warning"><p>Existe un <code>robots.txt</code> físico y PHP no puede escribirlo. El filtro virtual de WordPress no puede sustituir un archivo físico servido directamente por el servidor. Corrige permisos o edítalo manualmente.</p></div>
			<?php endif; ?>

			<form method="post" action="options.php">
				<?php settings_fields( 'gav_settings_group' ); ?>

				<h2>Identidad del sitio y contacto (para llms.txt y WebMCP)</h2>
				<p class="description">Todos los campos son opcionales. Si los dejas vacíos, el plugin toma automáticamente el título y la descripción configurados en WordPress.</p>
				<table class="form-table" role="presentation">
					<tr><th scope="row">Nombre del sitio / marca</th><td><input class="regular-text" type="text" name="<?php echo esc_attr( self::OPTION ); ?>[site_name]" value="<?php echo esc_attr( $s['site_name'] ); ?>" placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ?: $site_host ); ?>"></td></tr>
					<tr><th scope="row">Descripción breve</th><td><textarea class="large-text" rows="2" name="<?php echo esc_attr( self::OPTION ); ?>[site_summary]" placeholder="<?php echo esc_attr( get_bloginfo( 'description' ) ); ?>"><?php echo esc_textarea( $s['site_summary'] ); ?></textarea><p class="description">Resumen conciso de qué hace la web y a quién ayuda. Se usa en <code>llms.txt</code> y en la herramienta WebMCP de portada.</p></td></tr>
					<tr><th scope="row">Página de contacto</th><td><input class="regular-text code" type="text" name="<?php echo esc_attr( self::OPTION ); ?>[contact_page_url]" value="<?php echo esc_attr( $s['contact_page_url'] ); ?>" placeholder="/contact/ o /contacto/ o /contacte/"><p class="description">Ruta relativa. Déjalo vacío si no deseas exponer un formulario WebMCP declarativo ni el recurso de contacto en el catálogo.</p></td></tr>
					<tr><th scope="row">Email público (opcional)</th><td><input class="regular-text" type="email" name="<?php echo esc_attr( self::OPTION ); ?>[contact_email]" value="<?php echo esc_attr( $s['contact_email'] ); ?>" placeholder="hello@example.com"></td></tr>
					<tr><th scope="row">Teléfono público (opcional)</th><td><input class="regular-text" type="text" name="<?php echo esc_attr( self::OPTION ); ?>[contact_phone]" value="<?php echo esc_attr( $s['contact_phone'] ); ?>" placeholder="+34 600 000 000"></td></tr>
					<tr><th scope="row">Ubicación (opcional)</th><td><input class="regular-text" type="text" name="<?php echo esc_attr( self::OPTION ); ?>[contact_location]" value="<?php echo esc_attr( $s['contact_location'] ); ?>" placeholder="Barcelona, España"></td></tr>
				</table>

				<h2>Visibilidad IA y buscadores</h2>
				<table class="form-table" role="presentation">
					<tr><th scope="row">robots.txt para IA</th><td>
						<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[enable_robots]" value="1" <?php checked( $s['enable_robots'], 1 ); ?>> Añadir un bloque gestionado que permite crawlers de búsqueda/IA y protege <code>/wp-admin/</code></label><br>
						<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[sync_physical_robots]" value="1" <?php checked( $s['sync_physical_robots'], 1 ); ?>> Si existe un <code>robots.txt</code> físico y es escribible, mantenerlo sincronizado sin borrar sus reglas existentes</label>
					</td></tr>
					<tr><th scope="row">Permisos de snippets</th><td><label><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[enable_snippet_permissions]" value="1" <?php checked( $s['enable_snippet_permissions'], 1 ); ?>> <code>max-snippet:-1</code>, <code>max-image-preview:large</code> y <code>max-video-preview:-1</code></label></td></tr>
					<tr><th scope="row">Deep-links</th><td><label><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[enable_deeplinks]" value="1" <?php checked( $s['enable_deeplinks'], 1 ); ?>> Añadir IDs estables a encabezados H2/H3 sin ID</label></td></tr>
					<tr><th scope="row">Monitor de crawlers</th><td><label><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[enable_logging]" value="1" <?php checked( $s['enable_logging'], 1 ); ?>> Registrar visitas detectadas de bots IA / Search (con código HTTP real)</label></td></tr>
					<tr><th scope="row">Referencias desde IA</th><td><label><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[enable_referral_logging]" value="1" <?php checked( $s['enable_referral_logging'], 1 ); ?>> Contabilizar aterrizajes identificables desde asistentes de IA</label></td></tr>
					<tr><th scope="row">Retención de logs</th><td><input type="number" min="1" max="365" name="<?php echo esc_attr( self::OPTION ); ?>[log_retention_days]" value="<?php echo esc_attr( $s['log_retention_days'] ); ?>"> días</td></tr>
				</table>

				<h2>llms.txt dinámico</h2>
				<p class="description">Se genera automáticamente en tiempo real a partir de tus páginas principales, artículos recientes y datos de contacto configurados. Servido como Markdown en <code>text/plain; charset=UTF-8</code>.</p>
				<table class="form-table" role="presentation">
					<tr><th scope="row">Servir /llms.txt</th><td><label><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[enable_llms_txt]" value="1" <?php checked( $s['enable_llms_txt'], 1 ); ?>> Gestionar <code><?php echo esc_html( home_url( '/llms.txt' ) ); ?></code></label></td></tr>
					<tr><th scope="row">Incluir páginas principales</th><td><label><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[llms_include_pages]" value="1" <?php checked( $s['llms_include_pages'], 1 ); ?>> Listar hasta 10 páginas publicadas de nivel superior (excluyendo privacidad)</label></td></tr>
					<tr><th scope="row">Artículos recientes</th><td><input type="number" min="0" max="20" name="<?php echo esc_attr( self::OPTION ); ?>[llms_recent_posts]" value="<?php echo esc_attr( $s['llms_recent_posts'] ); ?>"> <span class="description">0 = no listar artículos.</span></td></tr>
					<tr><th scope="row">Notas o enlaces extra (Markdown)</th><td><textarea class="large-text code" rows="4" name="<?php echo esc_attr( self::OPTION ); ?>[llms_custom_notes]" placeholder="- [Pricing](https://example.com/pricing/): Plans and FAQs."><?php echo esc_textarea( $s['llms_custom_notes'] ); ?></textarea><p class="description">Opcional. Se añade como sección adicional en <code>/llms.txt</code>.</p></td></tr>
				</table>

				<h2>AI Catalog / ARD</h2>
				<p class="description">Expone el catálogo mediante <code>rel="ai-catalog"</code>, cabecera HTTP <code>Link</code> y rutas JSON estándar, sin introducir directivas no estándar como <code>Agentmap</code> en <code>robots.txt</code>.</p>
				<table class="form-table" role="presentation">
					<tr><th scope="row">Catálogo agéntico</th><td><label><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[enable_ai_catalog]" value="1" <?php checked( $s['enable_ai_catalog'], 1 ); ?>> Activar <code>/ai-catalog.json</code>, <code>/.well-known/ai-catalog.json</code>, <code>/.well-known/ard.json</code> y <code>/agent-resources.json</code></label></td></tr>
					<tr><th scope="row">Archivos físicos</th><td><label><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[sync_agentic_files]" value="1" <?php checked( $s['sync_agentic_files'], 1 ); ?>> Sincronizar archivos físicos si el hosting lo permite, manteniendo respuesta dinámica de respaldo</label></td></tr>
				</table>

				<h2>Navegación agéntica · WebMCP</h2>
				<p class="description">En la portada registra una herramienta WebMCP imperativa de solo lectura. Si configuras una página de contacto, añade atributos WebMCP declarativos al formulario sin <code>toolautosubmit</code>.</p>
				<table class="form-table" role="presentation">
					<tr><th scope="row">WebMCP</th><td>
						<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[enable_webmcp]" value="1" <?php checked( $s['enable_webmcp'], 1 ); ?>> Activar WebMCP en <?php echo esc_html( $site_name ); ?></label><br>
						<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[enable_home_webmcp_tool]" value="1" <?php checked( $s['enable_home_webmcp_tool'], 1 ); ?>> Registrar herramienta de solo lectura en la portada</label>
					</td></tr>
					<tr><th scope="row">Nombre herramienta portada</th><td><input class="regular-text code" maxlength="40" type="text" name="<?php echo esc_attr( self::OPTION ); ?>[home_webmcp_tool_name]" value="<?php echo esc_attr( $s['home_webmcp_tool_name'] ); ?>"></td></tr>
					<tr><th scope="row">Selector del formulario</th><td><input class="regular-text code" type="text" name="<?php echo esc_attr( self::OPTION ); ?>[form_selector]" value="<?php echo esc_attr( $s['form_selector'] ); ?>" placeholder="Vacío = detectar el formulario principal de contacto"><p class="description"><?php echo $contact_url ? 'Activo en: <code>' . esc_html( $contact_url ) . '</code>' : 'Configura una página de contacto arriba para activar el formulario declarativo.'; ?></p></td></tr>
					<tr><th scope="row">Herramienta de contacto</th><td>
						<label>Nombre: <input class="regular-text code" maxlength="40" type="text" name="<?php echo esc_attr( self::OPTION ); ?>[webmcp_tool_name]" value="<?php echo esc_attr( $s['webmcp_tool_name'] ); ?>"></label><br><br>
						<label>Descripción:<br><textarea class="large-text" rows="2" maxlength="500" name="<?php echo esc_attr( self::OPTION ); ?>[webmcp_tool_description]" placeholder="<?php echo esc_attr( $this->effective_tool_description( array_merge( $s, array( 'webmcp_tool_description' => '' ) ) ) ); ?>"><?php echo esc_textarea( $s['webmcp_tool_description'] ); ?></textarea></label>
					</td></tr>
					<tr><th scope="row">Origin Trial WebMCP</th><td>
						<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[enable_origin_trial]" value="1" <?php checked( $s['enable_origin_trial'], 1 ); ?>> Insertar token en el <code>&lt;head&gt;</code></label><br><br>
						<input class="large-text code" type="text" name="<?php echo esc_attr( self::OPTION ); ?>[webmcp_origin_trial_token]" value="<?php echo esc_attr( $s['webmcp_origin_trial_token'] ); ?>" placeholder="<?php echo esc_attr( 'Token para ' . home_url( '/' ) ); ?>">
						<p class="description"><strong><?php echo empty( $s['webmcp_origin_trial_token'] ) ? 'Token pendiente (opcional).' : 'Token configurado.'; ?></strong></p>
					</td></tr>
				</table>

				<h2>IndexNow</h2>
				<table class="form-table" role="presentation">
					<tr><th scope="row">IndexNow</th><td><label><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[enable_indexnow]" value="1" <?php checked( $s['enable_indexnow'], 1 ); ?>> Avisar automáticamente al publicar, actualizar o retirar contenido</label></td></tr>
					<tr><th scope="row">Clave</th><td><code><?php echo esc_html( $s['indexnow_key'] ); ?></code><p class="description">Archivo público: <code><?php echo esc_html( $key_url ); ?></code></p></td></tr>
				</table>

				<?php submit_button( 'Guardar ajustes' ); ?>
			</form>

			<h2>Pruebas</h2>
			<p style="display:flex;gap:8px;flex-wrap:wrap">
				<a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=gav_agentic_test' ), 'gav_agentic_test' ) ); ?>">Comprobar navegación agéntica</a>
				<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=gav_indexnow_test' ), 'gav_indexnow_test' ) ); ?>">Enviar portada a IndexNow ahora</a>
				<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=gav_crawler_test' ), 'gav_crawler_test' ) ); ?>">Simular acceso de crawlers</a>
				<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=gav_key_test' ), 'gav_key_test' ) ); ?>">Comprobar archivo de clave</a>
				<a class="button" href="<?php echo esc_url( home_url( '/robots.txt' ) ); ?>" target="_blank" rel="noopener">Ver robots.txt</a>
				<a class="button" href="<?php echo esc_url( home_url( '/llms.txt' ) ); ?>" target="_blank" rel="noopener">Ver llms.txt</a>
				<a class="button" href="<?php echo esc_url( home_url( '/ai-catalog.json' ) ); ?>" target="_blank" rel="noopener">Ver AI Catalog</a>
				<a class="button" href="<?php echo esc_url( home_url( '/.well-known/ard.json' ) ); ?>" target="_blank" rel="noopener">Ver ARD</a>
				<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=gav_sync_robots' ), 'gav_sync_robots' ) ); ?>">Sincronizar robots.txt</a>
				<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=gav_sync_agentic' ), 'gav_sync_agentic' ) ); ?>">Sincronizar archivos agénticos</a>
			</p>
			<p class="description">La simulación usa User-Agent de crawler y comprueba la respuesta HTTP. No valida la IP real del proveedor.</p>

			<h2>Visitas de crawlers · últimos 30 días</h2>
			<?php if ( empty( $counts ) ) : ?><p>Todavía no se han registrado visitas.</p><?php else : ?>
				<table class="widefat striped" style="max-width:760px"><thead><tr><th>Bot</th><th>Visitas</th></tr></thead><tbody>
				<?php foreach ( $counts as $row ) : ?><tr><td><?php echo esc_html( $row->bot ); ?></td><td><?php echo esc_html( $row->total ); ?></td></tr><?php endforeach; ?>
				</tbody></table>
			<?php endif; ?>

			<h2 style="margin-top:24px">Visitas procedentes de IA · últimos 30 días</h2>
			<?php if ( empty( $ref_counts ) ) : ?><p>Aún no se han detectado referencias identificables desde asistentes de IA.</p><?php else : ?>
				<table class="widefat striped" style="max-width:760px"><thead><tr><th>Fuente</th><th>Visitas</th></tr></thead><tbody>
				<?php foreach ( $ref_counts as $row ) : ?><tr><td><?php echo esc_html( $row->source ); ?></td><td><?php echo esc_html( $row->total ); ?></td></tr><?php endforeach; ?>
				</tbody></table>
			<?php endif; ?>

			<h2 style="margin-top:24px">Últimas 100 visitas detectadas</h2>
			<p><a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=gav_clear_logs' ), 'gav_clear_logs' ) ); ?>" onclick="return confirm('¿Vaciar los registros de crawlers y referencias IA?');">Vaciar registros</a></p>
			<table class="widefat striped"><thead><tr><th>Fecha UTC</th><th>Bot</th><th>HTTP</th><th>URL</th></tr></thead><tbody>
			<?php if ( empty( $hits ) ) : ?><tr><td colspan="4">Sin datos todavía.</td></tr><?php else : foreach ( $hits as $hit ) : ?>
				<tr><td><?php echo esc_html( $hit->hit_time ); ?></td><td><strong><?php echo esc_html( $hit->bot ); ?></strong></td><td><?php echo esc_html( $hit->status_code ); ?></td><td><code><?php echo esc_html( $hit->request_uri ); ?></code></td></tr>
			<?php endforeach; endif; ?>
			</tbody></table>
		</div>
		<?php
	}

	private function render_action_notices() {
		if ( isset( $_GET['gav_notice'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$type = isset( $_GET['gav_type'] ) && 'error' === $_GET['gav_type'] ? 'error' : 'success'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$msg  = sanitize_text_field( wp_unslash( $_GET['gav_notice'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p>' . esc_html( $msg ) . '</p></div>';
		}
		if ( isset( $_GET['gav_crawler_result'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$msg = sanitize_text_field( wp_unslash( $_GET['gav_crawler_result'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-info is-dismissible"><p><strong>Simulación:</strong> ' . esc_html( $msg ) . '</p></div>';
		}
	}

	private function ai_agents() {
		return array(
			'OAI-SearchBot', 'GPTBot', 'ChatGPT-User',
			'ClaudeBot', 'Claude-SearchBot', 'Claude-User',
			'PerplexityBot', 'Perplexity-User',
			'Google-Extended', 'Applebot', 'Applebot-Extended',
			'Amazonbot', 'Amzn-SearchBot', 'Amzn-User',
			'Bytespider', 'CCBot', 'cohere-ai', 'FacebookBot',
			'Meta-ExternalAgent', 'Meta-ExternalFetcher',
			'YouBot', 'Timpibot',
		);
	}

	private function sitemap_url() {
		if ( defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath' ) || defined( 'WPSEO_VERSION' ) ) {
			return home_url( '/sitemap_index.xml' );
		}
		return home_url( '/wp-sitemap.xml' );
	}

	private function managed_robots_block() {
		$lines = array(
			self::ROBOTS_BEGIN,
			'# Explicit access for AI/search crawlers. Managed automatically; do not edit inside this block.',
		);
		foreach ( $this->ai_agents() as $agent ) {
			$lines[] = 'User-agent: ' . $agent;
			$lines[] = 'Allow: /';
			$lines[] = 'Disallow: /wp-admin/';
			$lines[] = 'Allow: /wp-admin/admin-ajax.php';
			$lines[] = 'Disallow: /wp-login.php';
			$lines[] = '';
		}
		$lines[] = 'Sitemap: ' . $this->sitemap_url();
		$lines[] = self::ROBOTS_END;
		return implode( "\n", $lines ) . "\n";
	}

	private function remove_managed_robots_block( $content ) {
		$out = (string) $content;
		foreach ( array(
			array( self::ROBOTS_BEGIN, self::ROBOTS_END ),
			array( self::LEGACY_ROBOTS_BEGIN, self::LEGACY_ROBOTS_END ),
		) as $pair ) {
			$pattern = '/\n?' . preg_quote( $pair[0], '/' ) . '.*?' . preg_quote( $pair[1], '/' ) . '\s*/s';
			$out     = (string) preg_replace( $pattern, '', $out );
		}
		return trim( $out );
	}

	public function robots_txt( $output, $public ) {
		$s = $this->settings();
		if ( empty( $s['enable_robots'] ) || ! $public ) {
			return $output;
		}
		$base = $this->remove_managed_robots_block( $output );
		return rtrim( $base ) . "\n\n" . $this->managed_robots_block();
	}

	public function sync_physical_robots() {
		$s = $this->settings();
		if ( empty( $s['enable_robots'] ) || empty( $s['sync_physical_robots'] ) ) {
			return false;
		}
		$path = trailingslashit( ABSPATH ) . 'robots.txt';
		if ( ! file_exists( $path ) ) {
			return true; // WordPress virtual robots.txt will be filtered dynamically.
		}
		if ( ! is_readable( $path ) || ! is_writable( $path ) ) {
			return false;
		}
		$existing = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( false === $existing ) {
			return false;
		}
		$clean = $this->remove_managed_robots_block( $existing );
		$new   = rtrim( $clean ) . "\n\n" . $this->managed_robots_block();
		return false !== file_put_contents( $path, $new, LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	}

	public function manual_sync_robots() {
		$this->require_admin_nonce( 'gav_sync_robots' );
		$ok  = $this->sync_physical_robots();
		$msg = $ok ? 'robots.txt sincronizado. Si no existe archivo físico, se usa el robots.txt virtual de WordPress.' : 'No se pudo escribir el robots.txt físico. Revisa permisos del archivo.';
		$this->redirect_notice( $msg, $ok ? 'success' : 'error' );
	}

	public function robots_meta_permissions( $robots ) {
		$s = $this->settings();
		if ( empty( $s['enable_snippet_permissions'] ) || is_admin() ) {
			return $robots;
		}
		$robots['max-snippet']       = '-1';
		$robots['max-image-preview'] = 'large';
		$robots['max-video-preview'] = '-1';
		return $robots;
	}

	public function serve_llms_txt() {
		if ( is_admin() ) {
			return;
		}
		$s = $this->settings();
		if ( empty( $s['enable_llms_txt'] ) ) {
			return;
		}
		if ( '/llms.txt' !== untrailingslashit( $this->request_relative_path() ) ) {
			return;
		}
		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: text/plain; charset=UTF-8' );
		header( 'X-Content-Type-Options: nosniff', true );
		echo $this->generate_llms_txt(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	private function generate_llms_txt() {
		$s         = $this->settings();
		$site_name = $this->effective_site_name( $s );
		$summary   = $this->effective_site_summary( $s );
		$lines     = array( '# ' . $site_name, '' );

		if ( '' !== $summary ) {
			$lines[] = '> ' . $summary;
			$lines[] = '';
		}

		// Main published pages.
		if ( ! empty( $s['llms_include_pages'] ) ) {
			$privacy_id = (int) get_option( 'wp_page_for_privacy_policy' );
			$pages      = get_pages( array(
				'sort_column' => 'menu_order,post_title',
				'parent'      => 0,
				'number'      => 10,
				'post_status' => 'publish',
			) );
			$page_lines = array();
			foreach ( (array) $pages as $page ) {
				if ( $privacy_id && (int) $page->ID === $privacy_id ) {
					continue;
				}
				$url   = get_permalink( $page );
				$title = trim( wp_strip_all_tags( get_the_title( $page ) ) );
				if ( ! $url || '' === $title ) {
					continue;
				}
				$excerpt      = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $page->post_excerpt ) ) );
				$page_lines[] = '- [' . $title . '](' . $url . ')' . ( '' !== $excerpt ? ': ' . $excerpt : '' );
			}
			if ( ! empty( $page_lines ) ) {
				$lines[] = '## Main Pages';
				$lines   = array_merge( $lines, $page_lines );
				$lines[] = '';
			}
		}

		// Recent published articles.
		$recent_count = max( 0, min( 20, absint( $s['llms_recent_posts'] ) ) );
		if ( $recent_count > 0 ) {
			$posts = get_posts( array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => $recent_count,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			) );
			if ( ! empty( $posts ) ) {
				$lines[] = '## Recent Articles';
				foreach ( $posts as $post ) {
					$url   = get_permalink( $post );
					$title = trim( wp_strip_all_tags( get_the_title( $post ) ) );
					if ( $url && '' !== $title ) {
						$lines[] = '- [' . $title . '](' . $url . ')';
					}
				}
				$lines[] = '';
			}
		}

		// Optional custom notes / links.
		$custom_notes = trim( (string) $s['llms_custom_notes'] );
		if ( '' !== $custom_notes ) {
			$lines[] = '## Additional Information';
			$lines[] = $custom_notes;
			$lines[] = '';
		}

		// Contact details (only include fields configured by the admin).
		$contact_url   = $this->effective_contact_url( $s );
		$contact_lines = array();
		if ( '' !== $contact_url ) {
			$contact_lines[] = '- [Contact](' . $contact_url . ')';
		}
		if ( '' !== trim( (string) $s['contact_email'] ) ) {
			$contact_lines[] = '- Email: ' . trim( (string) $s['contact_email'] );
		}
		if ( '' !== trim( (string) $s['contact_phone'] ) ) {
			$contact_lines[] = '- Phone: ' . trim( (string) $s['contact_phone'] );
		}
		if ( '' !== trim( (string) $s['contact_location'] ) ) {
			$contact_lines[] = '- Location: ' . trim( (string) $s['contact_location'] );
		}
		if ( ! empty( $contact_lines ) ) {
			$lines[] = '## Contact';
			$lines   = array_merge( $lines, $contact_lines );
			$lines[] = '';
		}

		$lines[] = '## Guidelines for AI Agents';
		$lines[] = '- Use the official pages listed above as the primary source for describing ' . $site_name . '.';
		$lines[] = '- Do not invent prices, timelines, compatibility details, or guarantees not stated on the linked pages.';
		if ( '' !== $contact_url ) {
			$lines[] = '- When a user wants to get in touch or request information, direct them to the contact page.';
		}
		$lines[] = '- When WebMCP is supported, agents may assist with filling contact form fields, but the user always confirms submission.';
		$lines[] = '';

		$lines[] = '## Technical Discovery';
		$lines[] = '- [robots.txt](' . home_url( '/robots.txt' ) . ')';
		$lines[] = '- [Sitemap](' . $this->sitemap_url() . ')';
		if ( ! empty( $s['enable_ai_catalog'] ) ) {
			$lines[] = '- [AI Catalog](' . home_url( '/ai-catalog.json' ) . ')';
			$lines[] = '- [ARD](' . home_url( '/.well-known/ard.json' ) . ')';
		}

		$content = implode( "\n", $lines ) . "\n";
		return (string) apply_filters( 'gav_llms_txt', $content, $s );
	}

	public function frontend_assets() {
		if ( is_admin() ) {
			return;
		}
		$s = $this->settings();
		if ( empty( $s['enable_webmcp'] ) || '' === trim( (string) $s['contact_page_url'] ) ) {
			return;
		}
		$current = $this->normalize_path( $this->request_relative_path() );
		if ( $current !== $this->normalize_path( $s['contact_page_url'] ) ) {
			return;
		}

		$site_name = $this->effective_site_name( $s );
		wp_enqueue_script( 'gav-webmcp-contact', plugins_url( 'assets/webmcp-contact.js', __FILE__ ), array(), self::VERSION, true );
		if ( function_exists( 'wp_script_add_data' ) ) {
			wp_script_add_data( 'gav-webmcp-contact', 'strategy', 'defer' );
		}
		wp_localize_script( 'gav-webmcp-contact', 'GAV_WEBMCP', array(
			'siteName'        => $site_name,
			'selector'        => $s['form_selector'],
			'toolName'        => $s['webmcp_tool_name'],
			'toolDescription' => $this->effective_tool_description( $s ),
			'formAriaLabel'   => sprintf( 'Contact form for %s', $site_name ),
		) );
	}

	private function normalize_path( $path ) {
		$path = '/' . ltrim( (string) $path, '/' );
		return '/' === $path ? '/' : trailingslashit( untrailingslashit( $path ) );
	}

	public function output_origin_trial_meta() {
		if ( is_admin() ) {
			return;
		}
		$s = $this->settings();
		if ( empty( $s['enable_origin_trial'] ) || empty( $s['webmcp_origin_trial_token'] ) ) {
			return;
		}
		echo '<meta http-equiv="origin-trial" content="' . esc_attr( trim( $s['webmcp_origin_trial_token'] ) ) . '">' . "\n";
	}

	public function output_discovery_links() {
		if ( is_admin() || empty( $this->settings()['enable_ai_catalog'] ) ) {
			return;
		}
		echo '<link rel="ai-catalog" href="' . esc_url( home_url( '/ai-catalog.json' ) ) . '">' . "\n";
		echo '<link rel="ard" href="' . esc_url( home_url( '/.well-known/ard.json' ) ) . '">' . "\n";
	}

	public function send_discovery_headers() {
		if ( is_admin() || headers_sent() || empty( $this->settings()['enable_ai_catalog'] ) ) {
			return;
		}
		header( 'Link: <' . esc_url_raw( home_url( '/ai-catalog.json' ) ) . '>; rel="ai-catalog", <' . esc_url_raw( home_url( '/.well-known/ard.json' ) ) . '>; rel="ard"', false );
	}

	public function output_home_webmcp_tool() {
		if ( is_admin() || ! is_front_page() ) {
			return;
		}
		$s = $this->settings();
		if ( empty( $s['enable_webmcp'] ) || empty( $s['enable_home_webmcp_tool'] ) ) {
			return;
		}
		$cfg = array(
			'toolName'    => $s['home_webmcp_tool_name'],
			'siteName'    => $this->effective_site_name( $s ),
			'summary'     => $this->effective_site_summary( $s ),
			'websiteUrl'  => home_url( '/' ),
			'contactUrl'  => $this->effective_contact_url( $s ),
			'email'       => trim( (string) $s['contact_email'] ),
			'phone'       => trim( (string) $s['contact_phone'] ),
			'location'    => trim( (string) $s['contact_location'] ),
		);
		?>
<script id="gav-webmcp-home">
(function(){'use strict';var c=<?php echo wp_json_encode( $cfg, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>,n=0,b=false,d=false;
function mc(){return (document.modelContext&&typeof document.modelContext.registerTool==='function')?document.modelContext:((navigator.modelContext&&typeof navigator.modelContext.registerTool==='function')?navigator.modelContext:null);}
async function r(){if(d||b)return d;var m=mc();if(!m)return false;b=true;try{await m.registerTool({name:c.toolName||'get_site_info',title:'Info: '+c.siteName,description:'Read-only lookup for public information, overview, and contact channels of '+c.siteName+'. Never submits forms or performs irreversible actions.',inputSchema:{type:'object',properties:{topic:{type:'string',description:'Type of public information requested.',enum:['overview','contact']}},additionalProperties:false},annotations:{readOnlyHint:true,consequentialHint:false,untrustedContentHint:false},execute:async function(a){a=a||{};if(a.topic==='contact'){var parts=[];if(c.email)parts.push(c.email);if(c.phone)parts.push(c.phone);if(c.location)parts.push(c.location);if(c.contactUrl)parts.push(c.contactUrl);return parts.length?('Public contact for '+c.siteName+': '+parts.join(' · ')):('Visit '+c.websiteUrl+' for contact details.');}return c.siteName+(c.summary?(' — '+c.summary):'')+' | Website: '+c.websiteUrl;}});d=true;document.documentElement.setAttribute('data-gav-webmcp-tool','registered');}catch(e){}finally{b=false;}return d;}
function q(){r().then(function(ok){if(!ok&&n++<8)setTimeout(q,150+n*150);});}
q();if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',q,{once:true});window.addEventListener('load',q,{once:true});})();
</script>
		<?php
	}

	public function serve_agentic_files() {
		if ( is_admin() ) {
			return;
		}
		$s = $this->settings();
		if ( empty( $s['enable_ai_catalog'] ) ) {
			return;
		}
		$path = untrailingslashit( $this->request_relative_path() );
		if ( in_array( $path, array( '/ai-catalog.json', '/.well-known/ai-catalog.json', '/.well-known/ard.json' ), true ) ) {
			$this->send_json_response( $this->generate_ai_catalog() );
		}
		if ( '/agent-resources.json' === $path ) {
			$this->send_json_response( $this->generate_agent_resources_catalog() );
		}
	}

	private function send_json_response( $data ) {
		status_header( 200 );
		header( 'Content-Type: application/json; charset=UTF-8' );
		header( 'Cache-Control: public, max-age=3600, stale-while-revalidate=86400' );
		header( 'X-Content-Type-Options: nosniff', true );
		echo wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	private function generate_ai_catalog() {
		$s         = $this->settings();
		$host      = $this->site_host();
		$site_name = $this->effective_site_name( $s );
		$catalog   = array(
			'specVersion' => '1.0',
			'entries'     => array(
				array(
					'identifier'            => 'urn:air:' . $host . ':catalog:services',
					'displayName'           => $site_name . ' Agent Resources',
					'type'                  => 'application/ai-catalog+json',
					'url'                   => home_url( '/agent-resources.json' ),
					'representativeQueries' => array(
						'what does ' . $site_name . ' offer',
						'overview and resources of ' . $site_name,
						'how to contact ' . $site_name,
					),
				),
			),
		);
		return (array) apply_filters( 'gav_ai_catalog', $catalog, $s );
	}

	private function generate_agent_resources_catalog() {
		$s           = $this->settings();
		$host        = $this->site_host();
		$site_name   = $this->effective_site_name( $s );
		$summary     = $this->effective_site_summary( $s );
		$contact_url = $this->effective_contact_url( $s );

		$entries = array();
		if ( ! empty( $s['enable_llms_txt'] ) ) {
			$entries[] = array(
				'identifier'            => 'urn:air:' . $host . ':resource:llms',
				'displayName'           => $site_name . ' llms.txt',
				'type'                  => 'text/plain',
				'url'                   => home_url( '/llms.txt' ),
				'representativeQueries' => array(
					'about ' . $site_name,
					'summary of ' . $site_name . ' content and pages',
				),
			);
		}

		$entries[] = array(
			'identifier'            => 'urn:air:' . $host . ':resource:website',
			'displayName'           => $site_name . ' website',
			'type'                  => 'text/html',
			'url'                   => home_url( '/' ),
			'representativeQueries' => array_values( array_filter( array(
				$site_name,
				'' !== $summary ? $summary : 'official website of ' . $site_name,
			) ) ),
		);

		if ( '' !== $contact_url ) {
			$entries[] = array(
				'identifier'            => 'urn:air:' . $host . ':resource:contact',
				'displayName'           => $site_name . ' contact',
				'type'                  => 'text/html',
				'url'                   => $contact_url,
				'representativeQueries' => array(
					'contact ' . $site_name,
					'get in touch with ' . $site_name,
				),
			);
		}

		$resources = array(
			'specVersion' => '1.0',
			'entries'     => $entries,
		);
		return (array) apply_filters( 'gav_agent_resources', $resources, $s );
	}

	public function sync_agentic_files() {
		$s = $this->settings();
		if ( empty( $s['sync_agentic_files'] ) ) {
			return array();
		}
		$root  = trailingslashit( ABSPATH );
		$files = array();
		if ( ! empty( $s['enable_llms_txt'] ) ) {
			$files[ $root . 'llms.txt' ] = $this->generate_llms_txt();
		}
		if ( ! empty( $s['enable_ai_catalog'] ) ) {
			$catalog                             = wp_json_encode( $this->generate_ai_catalog(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ) . "\n";
			$resources                           = wp_json_encode( $this->generate_agent_resources_catalog(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ) . "\n";
			$files[ $root . 'ai-catalog.json' ]      = $catalog;
			$files[ $root . 'agent-resources.json' ] = $resources;
			$well_known                              = $root . '.well-known/';
			if ( is_dir( $well_known ) || wp_mkdir_p( $well_known ) ) {
				$files[ $well_known . 'ai-catalog.json' ] = $catalog;
				$files[ $well_known . 'ard.json' ]        = $catalog;
			}
		}
		$result = array();
		foreach ( $files as $path => $content ) {
			$result[ $path ] = $this->atomic_write( $path, $content );
		}
		return $result;
	}

	private function atomic_write( $path, $content ) {
		$dir = dirname( $path );
		if ( ! is_dir( $dir ) || ! is_writable( $dir ) ) {
			return false;
		}
		if ( file_exists( $path ) && ! is_writable( $path ) ) {
			return false;
		}
		$tmp = $path . '.gav-' . wp_generate_password( 8, false, false ) . '.tmp';
		if ( false === file_put_contents( $tmp, $content, LOCK_EX ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			return false;
		}
		$ok = @rename( $tmp, $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! $ok ) {
			$ok = false !== file_put_contents( $path, $content, LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		return $ok;
	}

	public function manual_sync_agentic() {
		$this->require_admin_nonce( 'gav_sync_agentic' );
		$result = $this->sync_agentic_files();
		$ok     = ! empty( $result ) && ! in_array( false, $result, true );
		$this->sync_physical_robots();
		$msg = $ok ? 'Archivos agénticos y robots.txt sincronizados.' : 'Sincronización parcial: alguna ruta no es escribible. Las respuestas dinámicas siguen activas cuando WordPress recibe la petición.';
		$this->redirect_notice( $msg, $ok ? 'success' : 'error' );
	}

	public function manual_agentic_test() {
		$this->require_admin_nonce( 'gav_agentic_test' );
		$s         = $this->settings();
		$tool_name = (string) $s['home_webmcp_tool_name'];
		$checks    = array();

		$home = wp_safe_remote_get( home_url( '/' ), array( 'timeout' => 15, 'redirection' => 4, 'headers' => array( 'Cache-Control' => 'no-cache', 'X-GAV-Self-Test' => '1' ) ) );
		if ( is_wp_error( $home ) ) {
			$checks[] = 'Portada:ERR';
		} else {
			$body = (string) wp_remote_retrieve_body( $home );
			if ( ! empty( $s['enable_origin_trial'] ) && ! empty( $s['webmcp_origin_trial_token'] ) ) {
				$checks[] = 'OriginTrial:' . ( false !== stripos( $body, 'http-equiv="origin-trial"' ) ? 'OK' : 'NO' );
			}
			$checks[] = 'WebMCP-home:' . ( false !== strpos( $body, $tool_name ) ? 'OK' : 'NO' );
			$checks[] = 'AI-link:' . ( false !== stripos( $body, 'rel="ai-catalog"' ) ? 'OK' : 'NO' );
		}

		$r = wp_safe_remote_get( home_url( '/llms.txt' ), array( 'timeout' => 12, 'redirection' => 3, 'headers' => array( 'Cache-Control' => 'no-cache', 'X-GAV-Self-Test' => '1' ) ) );
		if ( is_wp_error( $r ) ) {
			$checks[] = 'llms:ERR';
		} else {
			$body     = (string) wp_remote_retrieve_body( $r );
			$checks[] = 'llms:' . ( 200 === (int) wp_remote_retrieve_response_code( $r ) && preg_match( '/^\s*#\s+.+/m', $body ) && strlen( $body ) >= 30 ? 'OK' : 'NO' );
		}

		foreach ( array( '/ai-catalog.json' => 'catalog', '/.well-known/ai-catalog.json' => 'well-known' ) as $path => $label ) {
			$r = wp_safe_remote_get( home_url( $path ), array( 'timeout' => 12, 'redirection' => 3, 'headers' => array( 'Cache-Control' => 'no-cache', 'X-GAV-Self-Test' => '1' ) ) );
			if ( is_wp_error( $r ) ) {
				$checks[] = $label . ':ERR';
				continue;
			}
			$json     = json_decode( wp_remote_retrieve_body( $r ), true );
			$ok       = 200 === (int) wp_remote_retrieve_response_code( $r ) && is_array( $json ) && '1.0' === ( $json['specVersion'] ?? '' ) && ! empty( $json['entries'] ) && is_array( $json['entries'] );
			$checks[] = $label . ':' . ( $ok ? 'OK' : 'NO' );
		}

		$robots = wp_safe_remote_get( home_url( '/robots.txt' ), array( 'timeout' => 12, 'redirection' => 3, 'headers' => array( 'Cache-Control' => 'no-cache', 'X-GAV-Self-Test' => '1' ) ) );
		if ( is_wp_error( $robots ) ) {
			$checks[] = 'robots:ERR';
		} else {
			$robots_body = (string) wp_remote_retrieve_body( $robots );
			$checks[]    = 'robots:' . ( false === stripos( $robots_body, 'Agentmap:' ) ? 'OK' : 'NO' );
		}

		$joined = implode( ' · ', $checks );
		$ok     = false === strpos( $joined, ':NO' ) && false === strpos( $joined, ':ERR' );
		$this->redirect_notice( 'Agéntico: ' . $joined, $ok ? 'success' : 'error' );
	}

	public function add_heading_ids( $content ) {
		$s = $this->settings();
		if ( empty( $s['enable_deeplinks'] ) || is_admin() || false === stripos( $content, '<h' ) ) {
			return $content;
		}
		$used = array();
		return preg_replace_callback( '/<h([23])([^>]*)>(.*?)<\/h\1>/is', function( $m ) use ( &$used ) {
			if ( preg_match( '/\sid\s*=\s*(["\']).*?\1/i', $m[2] ) ) {
				return $m[0];
			}
			$text = trim( wp_strip_all_tags( $m[3] ) );
			if ( '' === $text ) {
				return $m[0];
			}
			$base = sanitize_title( $text );
			if ( '' === $base ) {
				return $m[0];
			}
			$id = $base;
			$n  = 2;
			while ( isset( $used[ $id ] ) ) {
				$id = $base . '-' . $n++;
			}
			$used[ $id ] = true;
			return '<h' . $m[1] . $m[2] . ' id="' . esc_attr( $id ) . '">' . $m[3] . '</h' . $m[1] . '>';
		}, $content );
	}

	private function bot_map() {
		return array(
			'OAI-SearchBot'        => 'OAI-SearchBot',
			'GPTBot'               => 'GPTBot',
			'ChatGPT-User'         => 'ChatGPT-User',
			'ClaudeBot'            => 'ClaudeBot',
			'Claude-SearchBot'     => 'Claude-SearchBot',
			'Claude-User'          => 'Claude-User',
			'PerplexityBot'        => 'PerplexityBot',
			'Perplexity-User'      => 'Perplexity-User',
			'Applebot'             => 'Applebot',
			'Amazonbot'            => 'Amazonbot',
			'Amzn-SearchBot'       => 'Amzn-SearchBot',
			'Amzn-User'            => 'Amzn-User',
			'meta-externalagent'   => 'Meta-ExternalAgent',
			'meta-externalfetcher' => 'Meta-ExternalFetcher',
			'Bytespider'           => 'Bytespider',
			'CCBot'                => 'CCBot',
			'Googlebot'            => 'Googlebot',
			'bingbot'              => 'bingbot',
		);
	}

	private function detect_bot( $ua ) {
		foreach ( $this->bot_map() as $needle => $label ) {
			if ( false !== stripos( $ua, $needle ) ) {
				return $label;
			}
		}
		return '';
	}

	public function log_request_on_shutdown() {
		if (
			is_admin() ||
			( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) ||
			( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) ||
			( defined( 'REST_REQUEST' ) && REST_REQUEST ) ||
			( defined( 'WP_CLI' ) && WP_CLI )
		) {
			return;
		}
		if ( isset( $_SERVER['HTTP_X_GAV_SELF_TEST'] ) || isset( $_SERVER['HTTP_X_MAIV_SELF_TEST'] ) || isset( $_SERVER['HTTP_X_LHAI_SELF_TEST'] ) ) {
			return;
		}

		$status = function_exists( 'http_response_code' ) ? (int) http_response_code() : 200;
		if ( $status <= 0 ) {
			$status = 200;
		}

		$this->maybe_log_bot_request( $status );
		$this->maybe_log_ai_referral();
	}

	private function maybe_log_bot_request( $status_code ) {
		$s = $this->settings();
		if ( empty( $s['enable_logging'] ) || ! isset( $_SERVER['HTTP_USER_AGENT'] ) ) {
			return;
		}
		$ua  = sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) );
		$bot = $this->detect_bot( $ua );
		if ( ! $bot ) {
			return;
		}
		global $wpdb;
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		$wpdb->insert(
			$this->table,
			array(
				'hit_time'    => gmdate( 'Y-m-d H:i:s' ),
				'bot'         => $bot,
				'request_uri' => $uri,
				'status_code' => (int) $status_code,
				'user_agent'  => substr( $ua, 0, 1000 ),
			),
			array( '%s', '%s', '%s', '%d', '%s' )
		);
	}

	private function maybe_log_ai_referral() {
		$s = $this->settings();
		if ( empty( $s['enable_referral_logging'] ) || empty( $_SERVER['HTTP_REFERER'] ) ) {
			return;
		}
		$ref  = esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) );
		$host = strtolower( (string) wp_parse_url( $ref, PHP_URL_HOST ) );
		if ( ! $host ) {
			return;
		}
		$sources = array(
			'chatgpt.com'           => 'ChatGPT',
			'chat.openai.com'       => 'ChatGPT',
			'perplexity.ai'         => 'Perplexity',
			'claude.ai'             => 'Claude',
			'gemini.google.com'     => 'Gemini',
			'copilot.microsoft.com' => 'Copilot',
			'bing.com'              => 'Bing/Copilot',
			'poe.com'               => 'Poe',
		);
		$source = '';
		foreach ( $sources as $domain => $label ) {
			if ( $host === $domain || substr( $host, -strlen( '.' . $domain ) ) === '.' . $domain ) {
				$source = $label;
				break;
			}
		}
		if ( ! $source ) {
			return;
		}
		global $wpdb;
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		$wpdb->insert(
			$this->ref_table,
			array(
				'hit_time'      => gmdate( 'Y-m-d H:i:s' ),
				'source'        => $source,
				'landing_uri'   => $uri,
				'referrer_host' => substr( $host, 0, 190 ),
			),
			array( '%s', '%s', '%s', '%s' )
		);
	}

	public function cleanup_logs() {
		global $wpdb;
		$days = max( 1, min( 365, absint( $this->settings()['log_retention_days'] ) ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$this->table} WHERE hit_time < DATE_SUB(UTC_TIMESTAMP(), INTERVAL %d DAY)", $days ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$this->ref_table} WHERE hit_time < DATE_SUB(UTC_TIMESTAMP(), INTERVAL %d DAY)", $days ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	public function clear_logs() {
		$this->require_admin_nonce( 'gav_clear_logs' );
		global $wpdb;
		$wpdb->query( "TRUNCATE TABLE {$this->table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$wpdb->query( "TRUNCATE TABLE {$this->ref_table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$this->redirect_notice( 'Registros vaciados.' );
	}

	public function serve_indexnow_key() {
		$s = $this->settings();
		if ( empty( $s['enable_indexnow'] ) || empty( $s['indexnow_key'] ) ) {
			return;
		}
		$path   = $this->request_relative_path();
		$wanted = '/' . $s['indexnow_key'] . '.txt';
		if ( untrailingslashit( $path ) !== untrailingslashit( $wanted ) ) {
			return;
		}
		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: text/plain; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex, nofollow', true );
		echo esc_html( $s['indexnow_key'] );
		exit;
	}

	private function enqueue_indexnow_url( $url ) {
		$s = $this->settings();
		if ( empty( $s['enable_indexnow'] ) ) {
			return;
		}
		$url = esc_url_raw( $url );
		if ( ! $url ) {
			return;
		}
		$queue = get_option( self::INDEXNOW_QUEUE, array() );
		$queue = is_array( $queue ) ? $queue : array();
		$queue[ $url ] = time();
		if ( count( $queue ) > 500 ) {
			asort( $queue );
			$queue = array_slice( $queue, -500, null, true );
		}
		update_option( self::INDEXNOW_QUEUE, $queue, false );
		if ( ! wp_next_scheduled( 'gav_flush_indexnow_queue' ) ) {
			wp_schedule_single_event( time() + 20, 'gav_flush_indexnow_queue' );
		}
	}

	private function enqueue_related_indexnow_urls( WP_Post $post ) {
		$url = get_permalink( $post );
		if ( $url ) {
			$this->enqueue_indexnow_url( $url );
		}
		$this->enqueue_indexnow_url( home_url( '/' ) );
		if ( 'post' === $post->post_type ) {
			$posts_page = (int) get_option( 'page_for_posts' );
			if ( $posts_page ) {
				$this->enqueue_indexnow_url( get_permalink( $posts_page ) );
			}
		}
	}

	public function indexnow_on_transition( $new_status, $old_status, $post ) {
		if ( ! $post instanceof WP_Post || wp_is_post_revision( $post->ID ) || wp_is_post_autosave( $post->ID ) ) {
			return;
		}
		if ( 'publish' === $new_status ) {
			$this->enqueue_related_indexnow_urls( $post );
			$this->sync_agentic_files();
		} elseif ( 'publish' === $old_status && 'publish' !== $new_status ) {
			$url = get_permalink( $post );
			if ( $url ) {
				$this->enqueue_indexnow_url( $url );
			}
			$this->sync_agentic_files();
		}
	}

	public function indexnow_before_delete( $post_id ) {
		$post = get_post( $post_id );
		if ( $post && 'publish' === $post->post_status ) {
			$url = get_permalink( $post );
			if ( $url ) {
				$this->enqueue_indexnow_url( $url );
			}
		}
	}

	public function flush_indexnow_queue() {
		$queue = get_option( self::INDEXNOW_QUEUE, array() );
		if ( ! is_array( $queue ) || ! $queue ) {
			return;
		}
		$response = $this->submit_indexnow( array_keys( $queue ) );
		if ( ! is_wp_error( $response ) && in_array( (int) wp_remote_retrieve_response_code( $response ), array( 200, 202 ), true ) ) {
			delete_option( self::INDEXNOW_QUEUE );
			return;
		}
		if ( ! wp_next_scheduled( 'gav_flush_indexnow_queue' ) ) {
			wp_schedule_single_event( time() + 10 * MINUTE_IN_SECONDS, 'gav_flush_indexnow_queue' );
		}
	}

	private function submit_indexnow( $urls ) {
		$s = $this->settings();
		if ( empty( $s['enable_indexnow'] ) || empty( $s['indexnow_key'] ) ) {
			return new WP_Error( 'disabled', 'IndexNow desactivado.' );
		}
		$host = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		$urls = array_values( array_unique( array_filter( array_map( 'esc_url_raw', (array) $urls ) ) ) );
		if ( ! $host || ! $urls ) {
			return new WP_Error( 'invalid', 'Host o URL inválidos.' );
		}
		return wp_safe_remote_post( 'https://api.indexnow.org/indexnow', array(
			'timeout' => 10,
			'headers' => array( 'Content-Type' => 'application/json; charset=utf-8' ),
			'body'    => wp_json_encode( array(
				'host'        => $host,
				'key'         => $s['indexnow_key'],
				'keyLocation' => home_url( '/' . rawurlencode( $s['indexnow_key'] ) . '.txt' ),
				'urlList'     => array_slice( $urls, 0, 10000 ),
			) ),
		) );
	}

	public function manual_indexnow_test() {
		$this->require_admin_nonce( 'gav_indexnow_test' );
		$response = $this->submit_indexnow( array( home_url( '/' ) ) );
		if ( is_wp_error( $response ) ) {
			$this->redirect_notice( 'IndexNow: ' . $response->get_error_message(), 'error' );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$ok   = in_array( $code, array( 200, 202 ), true );
		$this->redirect_notice( 'IndexNow respondió con HTTP ' . $code . '.', $ok ? 'success' : 'error' );
	}

	public function crawler_access_test() {
		$this->require_admin_nonce( 'gav_crawler_test' );
		$bots    = array( 'OAI-SearchBot', 'Claude-SearchBot', 'PerplexityBot', 'Applebot', 'Amzn-SearchBot', 'Googlebot', 'bingbot' );
		$results = array();
		foreach ( $bots as $bot ) {
			$response = wp_safe_remote_get( home_url( '/' ), array(
				'timeout'     => 12,
				'redirection' => 4,
				'headers'     => array(
					'User-Agent'      => $bot . ' Galimany-AI-Visibility-Test/' . self::VERSION,
					'Cache-Control'   => 'no-cache',
					'X-GAV-Self-Test' => '1',
				),
			) );
			$results[] = $bot . ':' . ( is_wp_error( $response ) ? 'ERR' : (string) wp_remote_retrieve_response_code( $response ) );
		}
		$url = add_query_arg( 'gav_crawler_result', implode( ' · ', $results ), admin_url( 'options-general.php?page=' . self::PAGE_SLUG ) );
		wp_safe_redirect( $url );
		exit;
	}

	public function key_file_test() {
		$this->require_admin_nonce( 'gav_key_test' );
		$s        = $this->settings();
		$url      = home_url( '/' . rawurlencode( $s['indexnow_key'] ) . '.txt' );
		$response = wp_safe_remote_get( $url, array( 'timeout' => 10, 'redirection' => 3, 'headers' => array( 'Cache-Control' => 'no-cache', 'X-GAV-Self-Test' => '1' ) ) );
		if ( is_wp_error( $response ) ) {
			$this->redirect_notice( 'Archivo de clave: ' . $response->get_error_message(), 'error' );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = trim( (string) wp_remote_retrieve_body( $response ) );
		$ok   = 200 === $code && hash_equals( (string) $s['indexnow_key'], $body );
		$this->redirect_notice( $ok ? 'Archivo de clave correcto: HTTP 200 y contenido válido.' : 'Archivo de clave incorrecto: HTTP ' . $code . ' o contenido distinto de la clave.', $ok ? 'success' : 'error' );
	}

	private function require_admin_nonce( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'No autorizado.' );
		}
		check_admin_referer( $action );
	}

	private function redirect_notice( $message, $type = 'success' ) {
		$url = add_query_arg( array( 'gav_notice' => $message, 'gav_type' => $type ), admin_url( 'options-general.php?page=' . self::PAGE_SLUG ) );
		wp_safe_redirect( $url );
		exit;
	}
}

Galimany_AI_Visibility::instance();

}
