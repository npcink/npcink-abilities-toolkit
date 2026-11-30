<?php
/** Exercise the setting catalog through preview, authorization and readback. */
require __DIR__ . '/bootstrap.php';

use Npcink_Abilities_Toolkit\Packages\Core_Write_Package;
use Npcink_Abilities_Toolkit\Registry\{ Ability_Registrar, Category_Registrar, Contract_Normalizer, Schema_Normalizer };
use Npcink_Abilities_Toolkit\Support\Site_Settings;

function is_multisite() { return false; }
function term_exists( $id, $taxonomy ) { return 3 === $id && 'category' === $taxonomy; }
function wp_attachment_is_image( $id ) { return 25 === $id || 26 === $id; }
function wp_timezone_string() { return get_option( 'timezone_string', 'UTC' ); }
function get_post_format_string( $format ) { return ucfirst( $format ); }

$caps = 'npcink_abilities_toolkit_unit_current_user_caps';
$opts = 'npcink_abilities_toolkit_unit_options';
$GLOBALS[ $caps ] = array( 'manage_options' => true, 'upload_files' => true, 'read_post' => true );
$GLOBALS[ $opts ] = array( 'show_on_front' => 'posts', 'page_on_front' => '0', 'page_for_posts' => '0' );
foreach ( array( 23 => 'publish', 24 => 'draft' ) as $id => $status ) {
	$GLOBALS['npcink_abilities_toolkit_unit_style_posts'][ $id ] = (object) array( 'ID' => $id, 'post_type' => 'page', 'post_status' => $status, 'post_password' => '' );
}
foreach ( array( 25 => 512, 26 => 128 ) as $id => $size ) {
	$GLOBALS['npcink_abilities_toolkit_unit_style_posts'][ $id ] = (object) array( 'ID' => $id, 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_password' => '', 'post_parent' => 0, 'post_mime_type' => 'image/png' );
	$GLOBALS['npcink_abilities_toolkit_unit_post_meta'][ $id ]['_wp_attachment_metadata'] = array( 'width' => $size, 'height' => $size );
}
$categories = new Category_Registrar();
$writer = new Core_Write_Package( $categories, new Ability_Registrar( $categories, new Contract_Normalizer( new Schema_Normalizer() ) ) );
$check = static function ( $ok, $message ) { if ( ! $ok ) { throw new RuntimeException( $message ); } };
$check( '1' === Site_Settings::current( 'wp_notes_notify' ) && '0' === Site_Settings::current( 'site_icon' ), 'Missing option defaults match WordPress' );
$count = 0;
foreach ( Site_Settings::catalog() as $key => $definition ) {
	$spec = Site_Settings::input_spec( $key, $definition );
	$kind = $spec['kind'] ?? 'category';
	list( $old, $valid, $invalid ) = match ( $kind ) {
		'number' => array( (string) $spec['min'], (string) $spec['max'], (string) ( $spec['max'] + 1 ) ),
		'toggle' => array( $spec['on'], $spec['off'], '2' ),
		'select' => array( $spec['options'][0]['value'], $spec['options'][1]['value'], 'outside-options' ),
		'text' => array( 'Current', 'Updated', str_repeat( 'x', $spec['max_length'] + 1 ) ),
		'icon' => array( '0', '25', '26' ),
		'homepage' => array( 'posts:0:0', 'page:23:0', 'page:23:23' ),
		'category' => array( '1', '3', '999' ),
	};
	if ( 'homepage' !== $kind ) { update_option( $key, $old ); }
	$input = array( 'setting' => $key, 'expected' => $old, 'value' => $valid );
	$snapshot = $GLOBALS[ $opts ];
	$review = Site_Settings::review( $input );
	$check( ! is_wp_error( $review ) && $review['after'] === $valid && $GLOBALS[ $opts ] === $snapshot, "$key: valid review is read only" );
	$invalid_input = array_replace( $input, array( 'value' => $invalid ) );
	$check( is_wp_error( Site_Settings::review( $invalid_input ) ), "$key: rejects invalid value" );
	$stale = Site_Settings::review( array_replace( $input, array( 'expected' => 'stale' ) ) );
	$check( is_wp_error( $stale ) && 'npcink_setting_stale' === $stale->get_error_code(), "$key: rejects a stale review" );
	$GLOBALS[ $caps ]['manage_options'] = false;
	$check( is_wp_error( Site_Settings::review( $input ) ), "$key: requires administrator permission" );
	$GLOBALS[ $caps ]['manage_options'] = true;
	$dry = $writer->set_site_setting( $input );
	$check( ! is_wp_error( $dry ) && true === $dry['dry_run'] && $GLOBALS[ $opts ] === $snapshot, "$key: ability defaults to dry run" );
	$GLOBALS['npcink_ai_runtime_wp_ability_context']['context']['approval_commit_authorized'] = false;
	$check( is_wp_error( $writer->set_site_setting( $input + array( 'commit' => true ) ) ) && $GLOBALS[ $opts ] === $snapshot, "$key: rejects an unauthorized commit" );
	$GLOBALS['npcink_ai_runtime_wp_ability_context']['context']['approval_commit_authorized'] = true;
	$committed = $writer->set_site_setting( $input + array( 'commit' => true ) );
	$check( ! is_wp_error( $committed ) && $committed['updated'] && $valid === Site_Settings::current( $key ), "$key: approved commit matches readback" );
	$GLOBALS[ $opts ] = $snapshot;
	++$count;
}
$check( is_wp_error( Site_Settings::review( array( 'setting' => 'homepage', 'value' => 'page:24:0' ) ) ), 'Draft pages are rejected' );
$check( is_wp_error( Site_Settings::review( array( 'setting' => 'siteurl', 'value' => 'https://example.test' ) ) ), 'Settings outside the catalog are rejected' );
$format = Site_Settings::catalog()['default_post_format'];
$check( '0' === Site_Settings::parse_value( 'standard', '', 'default_post_format', $format ), 'Standard resolves to the native Writing settings value' );
$format_input = array( 'setting' => 'default_post_format', 'expected' => '0', 'value' => 'aside', 'commit' => true );
$check( ! is_wp_error( $writer->set_site_setting( $format_input ) ) && 'aside' === get_option( 'default_post_format' ), 'Switching away from Standard matches readback' );
$format_input['expected'] = 'aside';
$format_input['value'] = '0';
$check( ! is_wp_error( $writer->set_site_setting( $format_input ) ) && '0' === get_option( 'default_post_format' ), 'Restoring Standard saves the canonical value' );
$timezone_input = array( 'expected_timezone' => 'UTC', 'timezone' => 'Asia/Shanghai', 'commit' => true );
$timezone_cap = static fn () => 'restricted_general_settings';
add_filter( 'option_page_capability_general', $timezone_cap );
$denied = $writer->set_site_timezone( $timezone_input );
$check( is_wp_error( $denied ) && 'npcink_timezone_permission_denied' === $denied->get_error_code() && 'UTC' === wp_timezone_string(), 'Time zone write honors the native General settings capability' );
$GLOBALS[ $caps ]['restricted_general_settings'] = true;
$updated = $writer->set_site_timezone( $timezone_input );
$check( ! is_wp_error( $updated ) && $updated['updated'] && 'Asia/Shanghai' === wp_timezone_string(), 'Authorized time zone write matches readback' );
echo "PASS: $count catalog settings, all approval and readback checks, and the specialized image/page/time zone cases\n";
