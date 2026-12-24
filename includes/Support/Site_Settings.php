<?php
/**
 * Reviewable, single-site WordPress settings.
 *
 * @package NpcinkAbilitiesToolkit
 */

namespace Npcink_Abilities_Toolkit\Support;

defined( 'ABSPATH' ) || exit;

final class Site_Settings {

	public const ABILITY = 'npcink-abilities-toolkit/set-site-setting';

	/** Option => label, names, admin section, constraint, optional spoken value aliases. */
	public static function catalog(): array {
		return array(
			'blogname'                      => array( __( 'Site Title' ), '站点标题|网站标题|站点名称|网站名称', 'general', 'text' ),
			'blogdescription'               => array( __( 'Tagline' ), '副标题|站点副标题|网站副标题|站点描述', 'general', 'text' ),
			'site_icon'                    => array( __( 'Site Icon' ), '站点图标|网站图标|网站favicon', 'general', 'icon' ),
			'date_format'                   => array( __( 'Date Format' ), '日期格式', 'general', 'format' ),
			'time_format'                   => array( __( 'Time Format' ), '时间格式', 'general', 'format' ),
			'start_of_week'                 => array( __( 'Week Starts On' ), '一周开始于|一周的第一天|每周起始日', 'general', array( 0, 6 ), self::weekday_aliases() ),
			'default_category'              => array( __( 'Default Post Category' ), '默认文章分类|默认分类目录', 'writing', 'category' ),
			'default_post_format'           => array( __( 'Default Post Format' ), '默认文章形式|默认文章格式', 'writing', array( '0', 'aside', 'gallery', 'link', 'image', 'quote', 'status', 'video', 'audio', 'chat' ), array( 'standard' => '0', '标准' => '0' ) ),
			'posts_per_page'                => array( __( 'Blog pages show at most', 'npcink-abilities-toolkit' ), '每页文章数|每页文章数量|博客页面最多显示', 'reading', array( 1, 100 ) ),
			'posts_per_rss'                 => array( __( 'Syndication feeds show the most recent', 'npcink-abilities-toolkit' ), '订阅条目数|RSS条目数|RSS文章数', 'reading', array( 1, 100 ) ),
			'rss_use_excerpt'               => array( __( 'For each post in a feed, include' ), '订阅显示摘要|RSS摘要', 'reading', 'switch' ),
			'homepage'                     => array( __( 'Your homepage displays' ), '首页显示|首页设置|站点首页|网站首页|首页', 'reading', 'homepage' ),
			'default_comment_status'        => array( __( 'Allow people to submit comments on new posts' ), '新文章评论|新文章的评论|默认评论', 'discussion', 'status' ),
			'default_ping_status'           => array( __( 'Allow link notifications from other blogs (pingbacks and trackbacks) on new posts' ), '新文章引用通告|默认引用通告', 'discussion', 'status' ),
			'default_pingback_flag'         => array( __( 'Attempt to notify any blogs linked to from the post' ), '文章链接通知', 'discussion', 'switch' ),
			'comments_notify'               => array( __( 'Anyone posts a comment' ), '评论邮件通知|新评论邮件通知', 'discussion', 'switch' ),
			'moderation_notify'             => array( __( 'A comment is held for moderation' ), '评论待审核邮件通知', 'discussion', 'switch' ),
			'wp_notes_notify'               => array( __( 'Anyone posts a note' ), '备注邮件通知|编辑器备注邮件通知|文章备注邮件通知', 'discussion', 'switch' ),
			'comment_moderation'            => array( __( 'Comment must be manually approved' ), '评论审核|评论人工审核|评论手动审核', 'discussion', 'switch' ),
			'require_name_email'            => array( __( 'Comment author must fill out name and email' ), '评论要求姓名和邮箱', 'discussion', 'switch' ),
			'comment_previously_approved'   => array( __( 'Comment author must have a previously approved comment' ), '曾获批准的评论者免审', 'discussion', 'switch' ),
			'comment_registration'          => array( __( 'Users must be registered and logged in to comment' ), '评论必须登录|登录后才能评论', 'discussion', 'switch' ),
			'comment_max_links'             => array( __( 'Maximum links in a comment before moderation', 'npcink-abilities-toolkit' ), '评论审核链接阈值|评论链接上限', 'discussion', array( 0, 100 ) ),
			'close_comments_for_old_posts'  => array( __( 'Automatically close comments on old posts' ), '自动关闭旧文章评论|旧文章自动关闭评论', 'discussion', 'switch' ),
			'close_comments_days_old'       => array( __( 'Days before comments close', 'npcink-abilities-toolkit' ), '关闭评论的天数|旧文章评论关闭天数', 'discussion', array( 1, 3650 ) ),
			'thread_comments'               => array( __( 'Enable threaded (nested) comments' ), '嵌套评论|评论嵌套|分层评论', 'discussion', 'switch' ),
			'thread_comments_depth'         => array( __( 'Threaded comment depth', 'npcink-abilities-toolkit' ), '评论嵌套层数|评论嵌套深度', 'discussion', array( 2, 10 ) ),
			'page_comments'                 => array( __( 'Break comments into pages' ), '评论分页', 'discussion', 'switch' ),
			'comments_per_page'             => array( __( 'Comments per page', 'npcink-abilities-toolkit' ), '每页评论数|每页评论数量', 'discussion', array( 1, 100 ) ),
			'default_comments_page'         => array( __( 'Default comments page', 'npcink-abilities-toolkit' ), '默认评论页', 'discussion', array( 'oldest', 'newest' ), array( '最早' => 'oldest', '最新' => 'newest' ) ),
			'comment_order'                 => array( __( 'Comment order', 'npcink-abilities-toolkit' ), '评论顺序|评论排序', 'discussion', array( 'asc', 'desc' ), array( '从旧到新' => 'asc', '从新到旧' => 'desc', '升序' => 'asc', '降序' => 'desc' ) ),
			'show_avatars'                  => array( __( 'Show Avatars' ), '显示头像|评论头像', 'discussion', 'switch' ),
			'avatar_rating'                 => array( __( 'Maximum Rating' ), '头像分级|头像最高分级|头像评级', 'discussion', array( 'G', 'PG', 'R', 'X' ) ),
			'avatar_default'                => array( __( 'Default Avatar' ), '默认头像', 'discussion', array_keys( self::avatars() ), array( '神秘人' => 'mystery', '空白' => 'blank', '灰白人像' => 'mystery', '彩色' => 'color', '姓名首字母' => 'initials', 'gravatar' => 'gravatar_default' ) ),
			'thumbnail_size_w'              => array( __( 'Thumbnail width', 'npcink-abilities-toolkit' ), '缩略图宽度', 'media', array( 0, 4096 ) ),
			'thumbnail_size_h'              => array( __( 'Thumbnail height', 'npcink-abilities-toolkit' ), '缩略图高度', 'media', array( 0, 4096 ) ),
			'thumbnail_crop'                => array( __( 'Crop thumbnail to exact dimensions' ), '裁剪缩略图|缩略图裁剪', 'media', 'switch' ),
			'medium_size_w'                 => array( __( 'Medium image width', 'npcink-abilities-toolkit' ), '中等图片宽度|中等尺寸宽度', 'media', array( 0, 4096 ) ),
			'medium_size_h'                 => array( __( 'Medium image height', 'npcink-abilities-toolkit' ), '中等图片高度|中等尺寸高度', 'media', array( 0, 4096 ) ),
			'large_size_w'                  => array( __( 'Large image width', 'npcink-abilities-toolkit' ), '大尺寸图片宽度|大尺寸宽度', 'media', array( 0, 4096 ) ),
			'large_size_h'                  => array( __( 'Large image height', 'npcink-abilities-toolkit' ), '大尺寸图片高度|大尺寸高度', 'media', array( 0, 4096 ) ),
			'uploads_use_yearmonth_folders' => array( __( 'Organize my uploads into month- and year-based folders' ), '按年月归档上传文件|上传按年月归档', 'media', 'switch' ),
		);
	}

	private static function weekday_aliases(): array {
		$aliases = array();
		foreach ( array( '日', '一', '二', '三', '四', '五', '六', '天' ) as $index => $day ) {
			$aliases[ '周' . $day ] = $aliases[ '星期' . $day ] = (string) ( $index % 7 );
		}
		return $aliases;
	}

	/** Describe a bounded input for a local consumer. Validation remains in review(). */
	public static function input_spec( string $key, array $definition ): ?array {
		$rule = $definition[3];
		if ( is_array( $rule ) ) {
			if ( is_int( $rule[0] ) ) {
				return array( 'kind' => 'number', 'min' => $rule[0], 'max' => $rule[1] );
			}
			$options = array();
			foreach ( $rule as $value ) {
				$label = match ( $key ) {
					'avatar_default'      => self::avatars()[ $value ],
					'default_post_format' => get_post_format_string( '0' === $value ? 'standard' : $value ),
					default               => $value,
				};
				$options[] = array( 'value' => $value, 'label' => $label );
			}
			return array( 'kind' => 'select', 'options' => $options );
		}
		if ( in_array( $rule, array( 'switch', 'status' ), true ) ) {
			return array( 'kind' => 'toggle', 'on' => 'status' === $rule ? 'open' : '1', 'off' => 'status' === $rule ? 'closed' : '0' );
		}
		if ( in_array( $rule, array( 'text', 'format' ), true ) ) {
			return array( 'kind' => 'text', 'max_length' => 'format' === $rule ? 64 : 512 );
		}
		return in_array( $rule, array( 'icon', 'homepage' ), true ) ? array( 'kind' => $rule ) : null;
	}

	/** Normalize an explicitly requested value before applying the catalog's validation. */
	public static function parse_value( string $raw, string $mode, string $key, array $definition ): ?string {
		$rule = $definition[3];
		if ( 'switch' === $rule || 'status' === $rule ) {
			$raw = strtolower( preg_replace( '/[。.!！]\z/u', '', '' === $mode ? $raw : $mode ) ?? '' );
			$spec = self::input_spec( $key, $definition );
			if ( in_array( $raw, array( '开', '开启', '打开', '启用', '允许', 'on', 'true', 'enable', '1', 'open' ), true ) ) {
				return $spec['on'];
			}
			return in_array( $raw, array( '关', '关闭', '禁用', '禁止', 'off', 'false', 'disable', '0', 'closed' ), true ) ? $spec['off'] : null;
		}
		if ( '' !== $mode ) {
			return null;
		}
		if ( 'text' === $rule || 'format' === $rule ) {
			if ( preg_match( '/\A(?:“(.*)”|「(.*)」|"(.*)")\z/u', $raw, $quoted, PREG_UNMATCHED_AS_NULL ) ) {
				return $quoted[1] ?? $quoted[2] ?? $quoted[3] ?? '';
			}
			return 'text' === $rule && in_array( $raw, array( '空白', '留空', 'empty' ), true ) ? '' : $raw;
		}
		$raw = preg_replace( '/[。.!！]\z/u', '', $raw ) ?? '';
		$lower = strtolower( $raw );
		if ( isset( $definition[4][ $lower ] ) ) {
			return $definition[4][ $lower ];
		}
		if ( 'icon' === $rule ) {
			return preg_match( '/\A#?(0|[1-9][0-9]{0,9})\z/', $raw, $id ) ? $id[1] : null;
		}
		if ( 'homepage' === $rule ) {
			if ( in_array( $lower, array( '最新文章', '最新发布的文章', 'latest posts' ), true ) ) {
				return preg_replace( '/\A[^:]+:/', 'posts:', self::current( $key ) );
			}
			return self::homepage( $raw ) ? $raw : null;
		}
		if ( 'category' === $rule && ! ctype_digit( $raw ) ) {
			$category = get_term_by( 'name', $raw, 'category' );
			return $category instanceof \WP_Term ? (string) $category->term_id : null;
		}
		if ( is_array( $rule ) ) {
			if ( is_int( $rule[0] ) ) {
				return preg_replace( '/\s*(?:篇|条|层|天|像素|px)\z/iu', '', $raw );
			}
			$lower = preg_replace( '/\s*级\z/u', '', $lower ) ?? '';
			foreach ( self::input_spec( $key, $definition )['options'] as $option ) {
				if ( in_array( $lower, array( strtolower( $option['value'] ), strtolower( $option['label'] ) ), true ) ) {
					return $option['value'];
				}
			}
		}
		return $raw;
	}

	/** @return array<string,string> Supported built-in avatars; no arbitrary external URL. */
	public static function avatars(): array {
		return array(
			'mystery' => __( 'Mystery Person' ), 'blank' => __( 'Blank' ), 'gravatar_default' => __( 'Gravatar Logo' ),
			'identicon' => __( 'Identicon (Generated)' ), 'wavatar' => __( 'Wavatar (Generated)' ), 'monsterid' => __( 'MonsterID (Generated)' ), 'retro' => __( 'Retro (Generated)' ),
			'robohash' => __( 'RoboHash (Generated)' ), 'initials' => __( 'Initials (Generated)' ), 'color' => __( 'Color (Generated)' ),
		);
	}

	public static function can_review( string $key, string $section ): bool {
		return current_user_can( 'manage_options' ) && current_user_can( apply_filters( 'option_page_capability_' . $section, 'manage_options' ) )
			&& ( 'site_icon' !== $key || current_user_can( 'upload_files' ) )
			&& ( 'uploads_use_yearmonth_folders' !== $key || ! is_multisite() );
	}

	public static function current( string $key ): string {
		if ( 'homepage' === $key ) {
			return implode( ':', array( get_option( 'show_on_front', 'posts' ), (int) get_option( 'page_on_front' ), (int) get_option( 'page_for_posts' ) ) );
		}
		$value = self::option_value( $key );
		return is_scalar( $value ) ? (string) $value : '';
	}

	private static function option_value( string $key ) {
		return get_option( $key, 'site_icon' === $key ? '0' : ( 'wp_notes_notify' === $key ? '1' : false ) );
	}

	private static function homepage( string $value ): ?array {
		if ( ! preg_match( '/\A(posts|page):(0|[1-9][0-9]{0,9}):(0|[1-9][0-9]{0,9})\z/', $value, $parts ) ) {
			return null;
		}
		return array( 'show_on_front' => $parts[1], 'page_on_front' => $parts[2], 'page_for_posts' => $parts[3] );
	}

	/** Describe an already validated setting value without sending any data to Cloud. */
	public static function describe( string $key, string $value ): array {
		if ( 'homepage' === $key ) {
			$values = self::homepage( $value );
			if ( ! $values || 'posts' === $values['show_on_front'] ) {
				return array( 'label' => __( 'Your latest posts' ) );
			}
			$names = array();
			$formats = array(
				/* translators: %s: The selected homepage title and ID. */
				'page_on_front' => __( 'Homepage: %s', 'npcink-abilities-toolkit' ),
				/* translators: %s: The selected posts page title and ID. */
				'page_for_posts' => __( 'Posts page: %s', 'npcink-abilities-toolkit' ),
			);
			foreach ( $formats as $field => $format ) {
				$id = (int) $values[ $field ];
				$title = $id && current_user_can( 'read_post', $id ) ? get_the_title( $id ) : '';
				$names[] = sprintf( $format, $id ? trim( wp_strip_all_tags( $title ) . ' #' . $id ) : __( 'None' ) );
			}
			return array( 'label' => implode( ' · ', $names ) );
		}
		if ( 'site_icon' === $key ) {
			$id = (int) $value;
			if ( $id && current_user_can( 'read_post', $id ) ) {
				return array( 'label' => trim( wp_strip_all_tags( get_the_title( $id ) ) . ' #' . $id ), 'image' => esc_url_raw( (string) wp_get_attachment_image_url( $id, 'thumbnail' ) ) );
			}
			return array( 'label' => $id ? '#' . $id : __( 'None' ) );
		}
		return array( 'label' => self::avatars()[ $value ] ?? $value );
	}

	/** Apply only the validated properties, after the calling ability checks Core authorization. */
	public static function save( array $review ): bool {
		$key = $review['setting'];
		if ( self::current( $key ) !== $review['before'] ) {
			return false;
		}
		if ( 'homepage' !== $key ) {
			update_option( $key, $review['after'] );
			return self::current( $key ) === $review['after'];
		}
		$before = self::homepage( $review['before'] );
		$after  = self::homepage( $review['after'] );
		if ( ! $before || ! $after ) {
			return false;
		}
		$order = 'page' === $after['show_on_front'] ? array( 'page_on_front', 'page_for_posts', 'show_on_front' ) : array( 'show_on_front', 'page_on_front', 'page_for_posts' );
		$changed = array();
		foreach ( $order as $option ) {
			if ( $before[ $option ] !== $after[ $option ] ) {
				if ( (string) get_option( $option ) !== $before[ $option ] ) {
					break;
				}
				$saved = update_option( $option, $after[ $option ] );
				$observed = (string) get_option( $option );
				if ( $saved && $observed !== $before[ $option ] ) {
					$changed[ $option ] = $observed;
				}
				if ( $observed !== $after[ $option ] ) {
					break;
				}
			}
		}
		if ( self::current( $key ) === $review['after'] ) {
			return true;
		}
		foreach ( array_reverse( $changed, true ) as $option => $observed ) {
			if ( (string) get_option( $option ) === $observed ) {
				update_option( $option, $before[ $option ] );
			}
		}
		return false;
	}

	/** @param array<string,mixed> $input Option and requested value, with the expected value when committing. */
	public static function review( array $input ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'npcink_setting_forbidden', '', array( 'status' => 403 ) );
		}
		$key     = $input['setting'] ?? null;
		$value   = $input['value'] ?? null;
		$catalog = self::catalog();
		if ( ! is_string( $key ) || ! isset( $catalog[ $key ] ) || ! is_string( $value ) || strlen( $value ) > 512 ) {
			return self::invalid();
		}
		list( $label, , $section, $rule ) = $catalog[ $key ];
		if ( ! self::can_review( $key, $section ) ) {
			return new \WP_Error( 'npcink_setting_forbidden', '', array( 'status' => 403 ) );
		}
		if ( 'icon' === $rule ) {
			if ( ! preg_match( '/\A(0|[1-9][0-9]{0,9})\z/', $value ) ) {
				return self::invalid();
			}
			$id = (int) $value;
			if ( $id ) {
				$attachment = get_post( $id );
				$meta = wp_get_attachment_metadata( $id );
				$width = (int) ( $meta['width'] ?? 0 );
				$parent = $attachment && $attachment->post_parent ? get_post( $attachment->post_parent ) : null;
				if ( ! $attachment || ! current_user_can( 'read_post', $id ) || ! wp_attachment_is_image( $id ) || '' !== $attachment->post_password ||
					! in_array( $attachment->post_mime_type, array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif' ), true ) ||
					( $attachment->post_parent && ( ! $parent || 'publish' !== $parent->post_status || '' !== $parent->post_password ) ) ||
					! in_array( $attachment->post_status, array( 'inherit', 'publish' ), true ) ||
					$width < 512 || $width !== (int) ( $meta['height'] ?? 0 ) ) {
					return self::invalid();
				}
			}
		} elseif ( 'homepage' === $rule ) {
			$pages = self::homepage( $value );
			if ( ! $pages || ( 'page' === $pages['show_on_front'] && ( '0' === $pages['page_on_front'] || $pages['page_on_front'] === $pages['page_for_posts'] ) ) ) {
				return self::invalid();
			}
			if ( 'page' === $pages['show_on_front'] ) {
				foreach ( array( $pages['page_on_front'], $pages['page_for_posts'] ) as $id ) {
					if ( '0' === $id ) {
						continue;
					}
					$page = get_post( (int) $id );
					if ( ! $page || 'page' !== $page->post_type || 'publish' !== $page->post_status || '' !== $page->post_password || ! current_user_can( 'read_post', (int) $id ) ) {
						return self::invalid();
					}
				}
			} else {
				$current_pages = self::homepage( self::current( $key ) );
				if ( ! $current_pages || $pages['page_on_front'] !== $current_pages['page_on_front'] || $pages['page_for_posts'] !== $current_pages['page_for_posts'] ) {
					return self::invalid();
				}
			}
		}
		if ( is_array( $rule ) && is_int( $rule[0] ) ) {
			if ( ! preg_match( '/\A[0-9]{1,4}\z/', $value ) || (int) $value < $rule[0] || (int) $value > $rule[1] ) {
				return self::invalid();
			}
			$value = (string) (int) $value;
		} elseif ( is_array( $rule ) && ! in_array( $value, $rule, true ) ) {
			return self::invalid();
		} elseif ( 'switch' === $rule || 'status' === $rule ) {
			if ( ! in_array( $value, 'status' === $rule ? array( 'open', 'closed' ) : array( '0', '1' ), true ) ) {
				return self::invalid();
			}
		} elseif ( 'category' === $rule && ( ! preg_match( '/\A[1-9][0-9]{0,9}\z/', $value ) || ! term_exists( (int) $value, 'category' ) ) ) {
			return self::invalid();
		} elseif ( 'format' === $rule && ( '' === $value || strlen( $value ) > 64 ) ) {
			return self::invalid();
		}
		if ( ! is_array( $rule ) && in_array( $rule, array( 'text', 'format' ), true ) && ( sanitize_text_field( $value ) !== $value || ( 'blogname' === $key && '' === $value ) ) ) {
			return self::invalid();
		}
		if ( 'text' === $rule ) {
			$value = esc_html( $value );
		}
		if ( 'homepage' !== $key && ! is_scalar( self::option_value( $key ) ) ) {
			return self::invalid();
		}
		$current = self::current( $key );
		if ( strlen( $current ) > 512 || ( array_key_exists( 'expected', $input ) && $current !== $input['expected'] ) ) {
			return new \WP_Error( 'npcink_setting_stale', '', array( 'status' => 409 ) );
		}
		return array(
			'setting' => $key,
			'label'   => $label,
			'page'    => 'options-' . $section . '.php',
			'before'  => $current,
			'after'   => $value,
			'kind'    => is_array( $rule ) ? 'scalar' : $rule,
		);
	}

	private static function invalid(): \WP_Error {
		return new \WP_Error( 'npcink_setting_invalid', '', array( 'status' => 400 ) );
	}
}
