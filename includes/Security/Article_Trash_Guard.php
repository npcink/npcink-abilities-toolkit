<?php
/** Guards article trash and recovery. @package NpcinkAbilitiesToolkit */

namespace Npcink_Abilities_Toolkit\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Article_Trash_Guard {
	private static int $native_editor_target = 0;

	public static function register(): void {
		add_filter( 'pre_delete_post', array( self::class, 'protect_delete' ), PHP_INT_MAX, 2 );
		add_filter( 'pre_trash_post', array( self::class, 'protect_trash' ), PHP_INT_MAX, 2 );
		add_filter( 'pre_untrash_post', array( self::class, 'protect_restore' ), PHP_INT_MAX, 2 );
		add_filter( 'rest_pre_insert_post', array( self::class, 'protect_status' ), PHP_INT_MAX );
		add_filter( 'wp_insert_post_empty_content', array( self::class, 'protect_xmlrpc_status' ), PHP_INT_MAX, 2 );
		add_filter( 'rest_dispatch_request', array( self::class, 'dispatch_native_editor_trash' ), PHP_INT_MAX, 4 );
	}

	/** @param mixed $decision Existing WordPress decision. @return mixed */
	public static function protect_delete( $decision, \WP_Post $post ) {
		if ( 'auto-draft' === $post->post_status && wp_doing_cron() && doing_action( 'wp_scheduled_auto_draft_delete' ) ) {
			return $decision;
		}
		return 'post' === $post->post_type && ! self::operator_request() ? false : $decision;
	}

	/** @param mixed $decision Existing WordPress decision. @return mixed */
	public static function protect_trash( $decision, \WP_Post $post ) {
		if ( 'post' !== $post->post_type ) {
			return $decision;
		}
		if ( self::runtime_request() ) {
			return self::has_handoff( $post->ID ) ? $decision : false;
		}
		return self::operator_request() || self::$native_editor_target === $post->ID ? $decision : false;
	}

	/** @param mixed $decision Existing WordPress decision. @return mixed */
	public static function protect_restore( $decision, \WP_Post $post ) {
		return 'post' === $post->post_type && ! self::operator_request() ? false : $decision;
	}

	/** @param object $prepared Proposed REST post or an existing WP_Error. */
	public static function protect_status( $prepared ): object {
		if ( isset( $prepared->post_status ) && self::changes_trash_status( (int) ( $prepared->ID ?? 0 ), (string) $prepared->post_status ) ) {
			return new \WP_Error( 'npcink_abilities_toolkit_article_trash_status_blocked', __( 'Use the article trash or restore action instead of editing its status.', 'npcink-abilities-toolkit' ), array( 'status' => 403 ) );
		}
		return $prepared;
	}

	/** @param array<string,mixed> $post Proposed post fields. */
	public static function protect_xmlrpc_status( bool $blocked, array $post ): bool {
		return $blocked || ( self::is_xmlrpc() && 'post' === ( $post['post_type'] ?? '' )
			&& self::changes_trash_status( (int) ( $post['ID'] ?? 0 ), (string) ( $post['post_status'] ?? '' ) ) );
	}

	public static function has_handoff( int $post_id ): bool {
		$context = $GLOBALS['npcink_ai_runtime_wp_ability_context']['context'] ?? array();
		return $post_id > 0
			&& true === ( $context['approval_commit_authorized'] ?? false )
			&& 'npcink-abilities-toolkit/trash-post' === ( $context['ability_id'] ?? '' )
			&& $post_id === ( $context['article_trash_post_id'] ?? 0 );
	}

	private static function runtime_request(): bool {
		return ! empty( $GLOBALS['npcink_ai_runtime_wp_ability_context'] );
	}

	private static function operator_request(): bool {
		return ! self::runtime_request() && ! self::is_rest() && ! self::is_xmlrpc() && ! wp_doing_cron() && ! doing_action( 'wp_scheduled_delete' )
			&& ( ( is_admin() && is_user_logged_in() && ! did_action( 'application_password_did_authenticate' ) ) || ( defined( 'WP_CLI' ) && WP_CLI ) );
	}

	/**
	 * Scopes the cookie-authenticated exception to the native REST trash callback.
	 *
	 * @param mixed               $result Existing dispatch override.
	 * @param \WP_REST_Request    $request Matched request.
	 * @param string               $route Matched route pattern.
	 * @param array<string,mixed>  $handler Core REST handler.
	 * @return mixed
	 */
	public static function dispatch_native_editor_trash( $result, \WP_REST_Request $request, string $route, array $handler ) {
		$callback = $handler['callback'] ?? null;
		$post_id  = (int) ( $request->get_url_params()['id'] ?? 0 );
		if ( null !== $result || $post_id <= 0 || ! wp_is_serving_rest_request() || self::runtime_request()
			|| '/wp/v2/posts/' . $post_id !== $request->get_route() || 'DELETE' !== $request->get_method() || ! empty( $request['force'] )
			|| ! is_array( $callback ) || ! ( $callback[0] ?? null ) instanceof \WP_REST_Posts_Controller || 'delete_item' !== ( $callback[1] ?? '' )
			|| true !== ( $GLOBALS['wp_rest_auth_cookie'] ?? false ) || ! is_user_logged_in() || did_action( 'application_password_did_authenticate' ) ) {
			return $result;
		}
		$previous = self::$native_editor_target;
		self::$native_editor_target = $post_id;
		try {
			return $callback[0]->delete_item( $request );
		} finally {
			self::$native_editor_target = $previous;
		}
	}

	private static function changes_trash_status( int $id, string $status ): bool {
		return ( $id > 0 && 'trash' === get_post_status( $id ) ) !== ( 'trash' === $status );
	}

	private static function is_xmlrpc(): bool {
		return defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST;
	}

	private static function is_rest(): bool {
		return ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( function_exists( 'wp_is_rest_endpoint' ) && wp_is_rest_endpoint() );
	}
}
