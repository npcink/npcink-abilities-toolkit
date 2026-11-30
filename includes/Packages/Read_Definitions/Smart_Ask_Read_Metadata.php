<?php
/**
 * The bounded subset of an existing read approved for Smart Ask evidence.
 *
 * @package NpcinkAbilitiesToolkit
 */

namespace Npcink_Abilities_Toolkit\Packages\Read_Definitions;

defined( 'ABSPATH' ) || exit;

final class Smart_Ask_Read_Metadata {
	/** @return array<string,mixed> */
	public static function operations_diagnostics(): array {
		$zh   = function_exists( 'get_user_locale' ) && str_starts_with( get_user_locale(), 'zh' );
		$text = static fn( string $en, string $cn ): string => $zh ? $cn : $en;
		$args = array_fill_keys( array( 'include_plugins', 'include_active_plugins', 'include_database', 'include_cron_events', 'include_opcache' ), true );
		return array(
			'npcink_smart_ask' => array(
				'local' => array(
					'format'    => 'report_v1',
					'title'     => $text( 'Full site diagnostics', '完整站点诊断' ),
					'aliases'   => array( 'full site diagnostics', 'show full site diagnostics', '完整站点诊断', '查看完整站点诊断', '查看本站完整诊断', '查看站点运维详情' ),
					'arguments' => array( 'max_cron_events' => 50, 'max_plugins_per_group' => 50, 'include_summaries' => false, 'include_server' => false, 'include_https' => false, 'include_php' => false, 'include_object_cache' => false, 'include_rewrite' => false ) + $args,
					'sections'  => array(
						'plugins'     => array(
							'title'   => $text( 'Active plugins', '已启用插件' ),
							'fields'  => array( 'active_count' => $text( 'Active count', '已启用数量' ), 'active_returned_count' => $text( 'Listed count', '已列出数量' ) ),
							'rows'    => 'active',
							'columns' => array( 'slug' => $text( 'Plugin', '插件' ), 'version' => $text( 'Version', '版本' ) ),
						),
						'database'    => array(
							'title'  => $text( 'Current database', '当前数据库' ),
							'fields' => array( 'engine' => $text( 'Engine', '数据库类型' ), 'version' => $text( 'Version', '版本' ), 'table_count' => $text( 'Tables', '表数量' ), 'estimated_size_bytes' => $text( 'Estimated data and index size (bytes)', '数据和索引估算占用（字节）' ) ),
						),
						'cron_events' => array(
							'title'   => $text( 'Scheduled tasks (queue, not execution history)', '计划任务（队列，非执行历史）' ),
							'fields'  => array( 'scheduled_events_total' => $text( 'Scheduled events', '计划事件总数' ), 'due_events_total' => $text( 'Due events', '已到期事件数' ), 'truncated' => $text( 'List truncated', '列表已截断' ) ),
							'rows'    => 'events',
							'columns' => array( 'hook' => $text( 'Task hook', '任务钩子' ), 'next_run_gmt' => $text( 'Scheduled time (UTC)', '计划时间（UTC）' ), 'is_due' => $text( 'Due', '已到期' ) ),
							'site_time_columns' => array( 'next_run_gmt' => $text( 'Scheduled time (site timezone)', '计划时间（站点时区）' ) ),
						),
						'opcache'     => array(
							'title'  => $text( 'Web OPcache', 'Web OPcache' ),
							'fields' => array( 'available' => $text( 'Available', '可读取' ), 'enabled' => $text( 'Enabled', '已启用' ), 'cache_full' => $text( 'Cache full', '缓存已满' ), 'used_memory_bytes' => $text( 'Used memory (bytes)', '已用内存（字节）' ), 'free_memory_bytes' => $text( 'Free memory (bytes)', '剩余内存（字节）' ), 'wasted_memory_bytes' => $text( 'Wasted memory (bytes)', '浪费内存（字节）' ), 'cached_keys' => $text( 'Cached keys', '已缓存键数' ), 'max_cached_keys' => $text( 'Key limit', '键数上限' ), 'hits' => $text( 'Hits', '命中次数' ), 'misses' => $text( 'Misses', '未命中次数' ), 'hit_rate_percent' => $text( 'Hit rate (%)', '命中率（%）' ), 'oom_restarts' => $text( 'Out-of-memory restarts', '内存不足重启次数' ), 'hash_restarts' => $text( 'Hash restarts', '哈希表重启次数' ), 'manual_restarts' => $text( 'Manual restarts', '手动重启次数' ) ),
						),
					),
				),
				'outbound' => 'summary_v1',
				'summary_description' => 'Analyze aggregate WordPress operations data: active plugin totals, current database size and table count, scheduled or due Cron counts, or Web OPcache capacity, counters and memory. Request only the relevant groups. No plugin rows, task details, logs, addresses or credentials.',
				'input_schema' => array(
					'type'                 => 'object',
					'properties'           => array_fill_keys( array( 'include_plugins', 'include_database', 'include_cron_events', 'include_opcache' ), array( 'type' => 'boolean', 'enum' => array( true ) ) ),
					'minProperties'        => 1,
					'additionalProperties' => false,
				),
				'summary_fields' => array(
					'plugins'     => array( 'active_count', 'inactive_count', 'network_active_count' ),
					'database'    => array( 'available', 'table_count', 'estimated_size_bytes' ),
					'cron_events' => array( 'disabled', 'scheduled_events_total', 'due_events_total' ),
					'opcache'     => array( 'available', 'enabled', 'cache_full', 'used_memory_bytes', 'free_memory_bytes', 'wasted_memory_bytes', 'hit_rate_percent', 'cached_keys', 'max_cached_keys', 'hits', 'misses', 'oom_restarts', 'hash_restarts', 'manual_restarts' ),
				),
			),
		);
	}

	/** @return array<string,mixed> */
	public static function published_count(): array {
		return array(
			'npcink_smart_ask' => array(
				'outbound'     => 'summary_v1',
				'input_schema' => array(
					'type'                 => 'object',
					'properties'           => array(
						'post_type' => array( 'type' => 'string', 'enum' => array( 'post', 'page' ) ),
						'status'    => array( 'type' => 'string', 'enum' => array( 'publish' ) ),
					),
					'required'             => array( 'post_type', 'status' ),
					'additionalProperties' => false,
				),
			),
		);
	}
}
