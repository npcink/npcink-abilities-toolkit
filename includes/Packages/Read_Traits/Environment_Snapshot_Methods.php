<?php
/**
 * Bounded environment data collection for local abilities.
 *
 * @package NpcinkAbilitiesToolkit
 */

namespace Npcink_Abilities_Toolkit\Packages\Read_Traits;

defined( 'ABSPATH' ) || exit;

trait Environment_Snapshot_Methods {
	/**
	 * Take a request-scoped snapshot of the explicitly selected sections.
	 *
	 * @param array<string,mixed> $input Validated ability arguments.
	 * @return array<string,mixed>|\WP_Error
	 */
	public function get_environment_snapshot( array $input ) {
		$denied = $this->callback_capability_error( 'manage_options' );
		if ( $denied ) {
			return $denied;
		}
		$collectors = array(
			'runtime'         => fn() => $this->collect_runtime(),
			'theme'           => fn() => $this->collect_theme(),
			'plugins'         => fn() => $this->collect_plugins( max( 10, min( 80, (int) apply_filters( 'npcink_toolbox_environment_performance_plugin_list_limit', 40 ) ) ) ),
			'volume'          => fn() => $this->collect_volume(),
			'cache_and_debug' => fn() => $this->collect_cache_and_debug(),
			'load'            => fn() => $this->collect_system_load(),
			'opcache'         => fn() => $this->collect_opcache(),
		);
		$sections = $input['sections'] ?? null;
		if ( ! is_array( $sections ) || ! $sections || count( $sections ) > count( $collectors ) ) {
			return new \WP_Error( 'npcink_environment_sections', __( 'Select one or more environment sections.', 'npcink-abilities-toolkit' ), array( 'status' => 400 ) );
		}
		foreach ( $sections as $section ) {
			if ( ! is_string( $section ) || ! isset( $collectors[ $section ] ) ) {
				return new \WP_Error( 'npcink_environment_sections', __( 'Select one or more environment sections.', 'npcink-abilities-toolkit' ), array( 'status' => 400 ) );
			}
		}
		$result = array( 'observed_at' => gmdate( 'c' ) );
		foreach ( array_unique( $sections ) as $section ) {
			$result[ $section ] = $collectors[ $section ]();
		}
		return $result;
	}

	/** @return array<string,mixed> */
	private function collect_system_load(): array {
		$load = function_exists( 'sys_getloadavg' ) ? sys_getloadavg() : false;
		if ( ! is_array( $load ) || ! isset( $load[0], $load[1], $load[2] ) ) {
			return array( 'available' => false );
		}
		return array(
			'available' => true,
			'scope'     => 'system_visible_to_php',
			'1m'        => (float) $load[0],
			'5m'        => (float) $load[1],
			'15m'       => (float) $load[2],
		);
	}

	/**
	 * @param bool $include_detail Include aggregate counters for local support only.
	 * @return array<string,mixed>
	 */
	private function collect_opcache( bool $include_detail = false ): array {
		// CLI and the site's request-serving PHP process can see different caches.
		$unavailable = array( 'available' => false, 'enabled' => null );
		if ( in_array( PHP_SAPI, array( 'cli', 'phpdbg' ), true ) || ! function_exists( 'opcache_get_status' ) ) {
			return $unavailable;
		}
		if ( false !== ini_get( 'opcache.enable' ) && ! filter_var( ini_get( 'opcache.enable' ), FILTER_VALIDATE_BOOLEAN ) ) {
			return array( 'available' => true, 'enabled' => false );
		}
		// Restricted installations can warn and return false. Never read per-script paths.
		$status = @opcache_get_status( false ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! is_array( $status ) ) {
			return $unavailable;
		}
		$summary = array(
			'available'         => true,
			'enabled'           => $status['opcache_enabled'] ?? null,
			'cache_full'        => $status['cache_full'] ?? null,
			'used_memory_bytes' => $status['memory_usage']['used_memory'] ?? null,
			'free_memory_bytes' => $status['memory_usage']['free_memory'] ?? null,
			'hit_rate_percent'  => $status['opcache_statistics']['opcache_hit_rate'] ?? null,
		);
		if ( ! $include_detail ) {
			return $summary;
		}

		$stats = $status['opcache_statistics'] ?? array();
		return $summary + array(
			'wasted_memory_bytes'   => $status['memory_usage']['wasted_memory'] ?? null,
			'wasted_memory_percent' => $status['memory_usage']['current_wasted_percentage'] ?? null,
			'cached_scripts'        => $stats['num_cached_scripts'] ?? null,
			'cached_keys'           => $stats['num_cached_keys'] ?? null,
			'max_cached_keys'       => $stats['max_cached_keys'] ?? null,
			'hits'                  => $stats['hits'] ?? null,
			'misses'                => $stats['misses'] ?? null,
			'oom_restarts'          => $stats['oom_restarts'] ?? null,
			'hash_restarts'         => $stats['hash_restarts'] ?? null,
			'manual_restarts'       => $stats['manual_restarts'] ?? null,
			'restart_pending'      => $status['restart_pending'] ?? null,
			'restart_in_progress'   => $status['restart_in_progress'] ?? null,
		);
	}

	/** @return array<string,mixed> */
	private function collect_optional_opcache_diagnostics( bool $include ): array {
		return $include ? array( 'opcache' => array( 'scope' => 'request_serving_php' ) + $this->collect_opcache( true ) ) : array();
	}
	/**
	 * @return array<string,mixed>
	 */
	private function collect_runtime(): array {
		$wp_version = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'version' ) : '';
		$php_full   = PHP_VERSION;
		$parts      = explode( '.', $php_full );
		$php_mm     = isset( $parts[0], $parts[1] ) ? ( $parts[0] . '.' . $parts[1] ) : $php_full;
		if ( isset( $parts[2] ) && '' !== $parts[2] ) {
			$patch  = preg_replace( '/[^0-9].*$/', '', (string) $parts[2] );
			$php_mm = $php_mm . ( '' !== (string) $patch ? ( '.' . $patch ) : '' );
		}

		$home = function_exists( 'home_url' ) ? (string) home_url( '/' ) : '';
		$site = function_exists( 'site_url' ) ? (string) site_url( '/' ) : '';

		$uploads_writable = null;
		if ( function_exists( 'wp_upload_dir' ) ) {
			$uploads = wp_upload_dir( null, false, true );
			if ( is_array( $uploads ) && empty( $uploads['error'] ) && isset( $uploads['basedir'] ) && is_string( $uploads['basedir'] ) ) {
				$uploads_writable = is_writable( $uploads['basedir'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- boolean only; path never returned.
			}
		}

		return array(
			'wordpress_version'    => sanitize_text_field( $wp_version ),
			'php_version'          => sanitize_text_field( $php_mm ),
			'memory_limit'         => (string) ini_get( 'memory_limit' ),
			'max_execution_time'   => (int) ini_get( 'max_execution_time' ),
			'is_multisite'         => function_exists( 'is_multisite' ) ? (bool) is_multisite() : false,
			'home_is_https'        => 0 === strpos( $home, 'https://' ),
			'site_is_https'        => 0 === strpos( $site, 'https://' ),
			'uploads_dir_writable' => $uploads_writable,
			'wp_upload_max_bytes'  => function_exists( 'wp_max_upload_size' ) ? max( 0, (int) wp_max_upload_size() ) : null,
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	private function collect_theme(): array {
		$slug    = function_exists( 'get_stylesheet' ) ? (string) get_stylesheet() : '';
		$version = '';
		if ( function_exists( 'wp_get_theme' ) ) {
			$theme = wp_get_theme();
			if ( is_object( $theme ) && method_exists( $theme, 'get' ) ) {
				$version = (string) $theme->get( 'Version' );
				if ( '' === $slug && method_exists( $theme, 'get_stylesheet' ) ) {
					$slug = (string) $theme->get_stylesheet();
				}
			}
		}

		return array(
			'stylesheet' => sanitize_key( $slug ),
			'version'    => sanitize_text_field( $version ),
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	private function collect_plugins( int $limit ): array {
		$raw    = array();
		if ( function_exists( 'get_option' ) ) {
			$opt = get_option( 'active_plugins', array() );
			$raw = is_array( $opt ) ? $opt : array();
		}
		$rows = array();
		foreach ( $raw as $file ) {
			if ( ! is_string( $file ) || '' === $file ) {
				continue;
			}
			$slug = dirname( $file );
			if ( '.' === $slug || '' === $slug ) {
				$slug = preg_replace( '/\.php$/', '', basename( $file ) );
			}
			$rows[] = array(
				'slug'    => sanitize_key( (string) $slug ),
				'version' => $this->plugin_file_version( $file ),
			);
		}
		usort(
			$rows,
			static function ( array $a, array $b ): int {
				return strcmp( (string) ( $a['slug'] ?? '' ), (string) ( $b['slug'] ?? '' ) );
			}
		);
		$total     = count( $rows );
		$truncated = $total > $limit;
		$list      = array_slice( $rows, 0, $limit );

		$slugs      = array_map(
			static function ( array $row ): string {
				return (string) ( $row['slug'] ?? '' );
			},
			$rows
		);
		$cache_like = array(
			'redis_object_cache' => in_array( 'redis-cache', $slugs, true ) || in_array( 'redis-object-cache', $slugs, true ),
			'memcached'          => in_array( 'memcached', $slugs, true ) || in_array( 'memcached-redux', $slugs, true ),
			'wp_super_cache'     => in_array( 'wp-super-cache', $slugs, true ),
			'w3_total_cache'     => in_array( 'w3-total-cache', $slugs, true ),
			'litespeed_cache'    => in_array( 'litespeed-cache', $slugs, true ),
		);

		return array(
			'active_plugin_count'  => $total,
			'listed_plugin_count'  => count( $list ),
			'list_truncated'       => $truncated,
			'list_limit'           => $limit,
			'active_plugins'       => $list,
			'common_cache_plugins' => $cache_like,
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	private function collect_volume(): array {
		$posts = 0;
		$pages = 0;
		$media = 0;
		if ( function_exists( 'wp_count_posts' ) ) {
			$pc    = wp_count_posts( 'post' );
			$pg    = wp_count_posts( 'page' );
			$posts = is_object( $pc ) ? max( 0, (int) ( $pc->publish ?? 0 ) ) : 0;
			$pages = is_object( $pg ) ? max( 0, (int) ( $pg->publish ?? 0 ) ) : 0;
		}
		if ( function_exists( 'wp_count_attachments' ) ) {
			$att = wp_count_attachments();
			if ( is_object( $att ) ) {
				foreach ( get_object_vars( $att ) as $n ) {
					$media += max( 0, (int) $n );
				}
			}
		}

		$cron_count = null;
		if ( function_exists( '_get_cron_array' ) ) {
			$cron = _get_cron_array();
			if ( is_array( $cron ) ) {
				$n = 0;
				foreach ( $cron as $hooks ) {
					if ( is_array( $hooks ) ) {
						$n += count( $hooks );
					}
				}
				$cron_count = $n;
			}
		}

		$autoload = $this->autoload_size_estimate();

		return array(
			'published_posts'       => $posts,
			'published_pages'       => $pages,
			'attachment_count'      => $media,
			'cron_event_hook_count' => $cron_count,
			'autoload_options'      => $autoload,
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	private function autoload_size_estimate(): array {
		global $wpdb;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_row' ) ) {
			return array(
				'available' => false,
				'reason'    => 'unavailable',
			);
		}
		// Cheap aggregate only; no option names or values leave the site.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row( "SELECT COUNT(*) AS c, COALESCE(SUM(LENGTH(option_value)),0) AS bytes FROM {$wpdb->options} WHERE autoload IN ('yes','on','auto','auto-on')" );
		if ( ! is_object( $row ) ) {
			return array(
				'available' => false,
				'reason'    => 'query_failed',
			);
		}

		return array(
			'available'    => true,
			'option_count' => (int) ( $row->c ?? 0 ),
			'approx_bytes' => (int) ( $row->bytes ?? 0 ),
		);
	}

	/** @return array<string,mixed> */
	private function build_cron_events_diagnostics_detail( int $max_events ): array {
		$total = 0;
		$due_total = 0;
		$observed_at = time();
		$events = array();
		$cron_array = function_exists( '_get_cron_array' ) ? _get_cron_array() : array();
		$cron_array = is_array( $cron_array ) ? $cron_array : array();
		ksort( $cron_array );

		foreach ( $cron_array as $timestamp => $hooks ) {
			$timestamp = absint( $timestamp );
			$is_due = $timestamp > 0 && $timestamp <= $observed_at;
			if ( ! is_array( $hooks ) ) {
				continue;
			}
			foreach ( $hooks as $hook => $instances ) {
				if ( ! is_array( $instances ) ) {
					continue;
				}
				$instance_count = count( $instances );
				$total += $instance_count;
				$due_total += $is_due ? $instance_count : 0;
				$remaining = $max_events - count( $events );
				if ( $remaining <= 0 ) {
					continue;
				}
				foreach ( array_slice( $instances, 0, $remaining ) as $instance ) {
					$instance = is_array( $instance ) ? $instance : array();
					$args = isset( $instance['args'] ) && is_array( $instance['args'] ) ? $instance['args'] : array();
					$events[] = array(
						'hook'         => sanitize_key( (string) $hook ),
						'next_run_gmt' => $timestamp > 0 ? gmdate( 'Y-m-d H:i:s', $timestamp ) : '',
						'is_due'       => $is_due,
						'schedule'     => sanitize_key( (string) ( $instance['schedule'] ?? '' ) ),
						'interval'     => absint( $instance['interval'] ?? 0 ),
						'args_count'   => count( $args ),
					);
				}
			}
		}

		return array(
			'included'               => true,
			'disabled'               => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
			'scheduled_events_total' => $total,
			'due_events_total'       => $due_total,
			'returned_events_count'  => count( $events ),
			'truncated'              => $total > count( $events ),
			'events'                 => $events,
			'args_redacted'          => true,
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	private function collect_cache_and_debug(): array {
		$using_ext = function_exists( 'wp_using_ext_object_cache' ) ? (bool) wp_using_ext_object_cache() : false;
		$drop_in   = false;
		if ( defined( 'WP_CONTENT_DIR' ) ) {
			$drop_in = is_readable( WP_CONTENT_DIR . '/object-cache.php' );
		}

		return array(
			'using_ext_object_cache' => $using_ext,
			'object_cache_dropin'    => $drop_in,
			'wp_debug'               => defined( 'WP_DEBUG' ) && WP_DEBUG,
			'wp_debug_display'       => defined( 'WP_DEBUG_DISPLAY' ) && WP_DEBUG_DISPLAY,
			'wp_debug_log'           => defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG,
			'script_debug'           => defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG,
			'savequeries'            => defined( 'SAVEQUERIES' ) && SAVEQUERIES,
		);
	}
	/**
	 * Read only the Version header from an active plugin main file.
	 * Reads Version from the plugin main file without loading core plugin admin helpers.
	 */
	private function plugin_file_version( string $relative_file ): string {
		if ( ! defined( 'WP_PLUGIN_DIR' ) ) {
			return '';
		}
		$path = WP_PLUGIN_DIR . '/' . ltrim( str_replace( '\\', '/', $relative_file ), '/' );
		// Refuse path escape outside the plugins directory.
		$root = realpath( WP_PLUGIN_DIR );
		$real = realpath( $path );
		if ( false === $root || false === $real || 0 !== strpos( $real, $root . DIRECTORY_SEPARATOR ) || ! is_readable( $real ) ) {
			return '';
		}
		$fh = fopen( $real, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( false === $fh ) {
			return '';
		}
		$head = fread( $fh, 8192 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		if ( ! is_string( $head ) || '' === $head ) {
			return '';
		}
		if ( 1 !== preg_match( '/^[ \t\/*#@]*Version:\s*(.+)$/mi', $head, $m ) ) {
			return '';
		}

		return sanitize_text_field( trim( (string) $m[1] ) );
	}
}
