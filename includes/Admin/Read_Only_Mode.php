<?php
/**
 * Operator read-only mode option and Overview toggle (ADR 0009).
 *
 * @package NpcinkAbilitiesToolkit
 */

namespace Npcink_Abilities_Toolkit\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One narrowing-only operator choice over the built-in package map.
 *
 * When read-only mode is on, the write and destructive packages never
 * register, regardless of the host package filter; hosts surface their
 * own conflict messaging.
 */
final class Read_Only_Mode {
	const OPTION_KEY    = 'npcink_abilities_toolkit_read_only_mode';
	const TOGGLE_ACTION = 'npcink_abilities_toolkit_toggle_read_only_mode';

	/**
	 * Returns whether read-only mode is enabled for this site.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		if ( ! function_exists( 'get_option' ) ) {
			return false;
		}

		return '1' === get_option( self::OPTION_KEY, '' );
	}

	/**
	 * Narrows the resolved package map when read-only mode is on.
	 *
	 * @param array<string,bool> $enabled Package map after host filters.
	 * @return array<string,bool>
	 */
	public static function narrow_packages( array $enabled ) {
		if ( ! self::is_enabled() ) {
			return $enabled;
		}

		$enabled['core_write']       = false;
		$enabled['core_destructive'] = false;

		return $enabled;
	}

	/** @return void */
	public static function boot() {
		if ( function_exists( 'add_action' ) ) {
			add_action( 'admin_post_' . self::TOGGLE_ACTION, array( self::class, 'handle_toggle' ) );
		}
	}

	/**
	 * Renders the read-only checkbox; the redirect_to field carries this
	 * page's own URL so the toggle returns to the real placement.
	 */
	public static function render() {
		Read_Only_Mode_View::render( self::is_enabled() );
	}

	/**
	 * @return void
	 */
	public static function handle_toggle() {
		$nonce = isset( $_POST['_wpnonce'] ) && is_string( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( '' === $nonce || ( isset( $_POST['read_only_mode'] ) && '1' !== $_POST['read_only_mode'] ) || ! function_exists( 'wp_verify_nonce' ) || ! wp_verify_nonce( $nonce, self::TOGGLE_ACTION ) ) {
			self::redirect_back();
			return;
		}

		if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) {
			if ( function_exists( 'wp_die' ) ) {
				wp_die( esc_html__( 'You do not have permission to do that.', 'npcink-abilities-toolkit' ) );
			}
			return;
		}

		$turn_on = isset( $_POST['read_only_mode'] );
		if ( $turn_on && function_exists( 'update_option' ) ) {
			update_option( self::OPTION_KEY, '1', false );
		} elseif ( ! $turn_on && function_exists( 'delete_option' ) ) {
			delete_option( self::OPTION_KEY );
		}

		$target = '';
		if ( isset( $_POST['redirect_to'] ) && is_string( $_POST['redirect_to'] ) && function_exists( 'wp_validate_redirect' ) ) {
			// Same-site admin URLs only; anything else falls back to the referer.
			$target = wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['redirect_to'] ) ), '' );
		}
		$result = $turn_on === self::is_enabled() ? ( $turn_on ? 'on' : 'off' ) : 'failed';
		self::redirect_back( $target, $result );
	}

	/**
	 * Returns the admin to the ability status page.
	 *
	 * @param string $result Read-back result.
	 * @param string $target Validated redirect target from the form, if any.
	 * @return void
	 */
	private static function redirect_back( $target = '', $result = 'failed' ) {
		if ( ! function_exists( 'wp_safe_redirect' ) ) {
			return;
		}

		$referer = function_exists( 'wp_get_referer' ) ? (string) wp_get_referer() : '';
		$url     = '' !== $target ? $target : ( '' !== $referer ? $referer : admin_url( 'tools.php?page=' . Test_Page::MENU_SLUG ) );
		wp_safe_redirect( add_query_arg( 'atk_saved', $result, $url ) );
		exit;
	}
}
