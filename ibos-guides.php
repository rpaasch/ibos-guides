<?php
/**
 * Plugin Name:       IBOS Guides
 * Description:       Tilgængelige guide-apps (PWA) redigeret som almindelige sider i WordPress. Hver guide får sin egen adresse, kan installeres på hjemmeskærmen og virker uden internet.
 * Version:           1.3.1
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            IBOS – Instituttet for Blinde og Svagsynede
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ibos-guides
 *
 * @package IbosGuides
 */

defined( 'ABSPATH' ) || exit;

define( 'IBOS_GUIDES_VERSION', '1.3.1' );
define( 'IBOS_GUIDES_FILE', __FILE__ );
define( 'IBOS_GUIDES_DIR', __DIR__ );
define( 'IBOS_GUIDES_CPT', 'ibos_guide_page' );

require_once IBOS_GUIDES_DIR . '/includes/guide.php';
require_once IBOS_GUIDES_DIR . '/includes/rest.php';
require_once IBOS_GUIDES_DIR . '/includes/post-type.php';
require_once IBOS_GUIDES_DIR . '/includes/router.php';
require_once IBOS_GUIDES_DIR . '/includes/render.php';
require_once IBOS_GUIDES_DIR . '/includes/icons.php';
require_once IBOS_GUIDES_DIR . '/includes/importer.php';
require_once IBOS_GUIDES_DIR . '/includes/admin-tree.php';
require_once IBOS_GUIDES_DIR . '/includes/editor.php';
require_once IBOS_GUIDES_DIR . '/includes/search.php';

// Selvreparation: mangler listen over app-adresser (fx efter at en gammel kopi af pluginet er
// slettet og dens afinstallation har ryddet op), bygges den igen, så apps ikke giver 404.
add_action( 'init', 'ibos_guides_heal_routes', 15 ); // Efter post typen (10), før rewrite-reglerne (20).
function ibos_guides_heal_routes() {
	if ( false === get_option( 'ibos_guides_routes', false ) ) {
		update_option( 'ibos_guides_routes', array(), true );
		ibos_guides_refresh_routes();
		update_option( 'ibos_guides_flush', 1 );
	}
}

register_activation_hook( __FILE__, 'ibos_guides_activate' );
function ibos_guides_activate() {
	ibos_guides_register_post_type();
	ibos_guides_refresh_routes();
	ibos_guides_register_rewrites();
	flush_rewrite_rules( false );
}

register_deactivation_hook( __FILE__, 'ibos_guides_deactivate' );
function ibos_guides_deactivate() {
	global $wp_rewrite;
	foreach ( ibos_guides_routes() as $slug => $id ) {
		unset( $wp_rewrite->extra_rules_top[ ibos_guides_rule_regex( $slug ) ] );
	}
	foreach ( array_keys( ibos_guides_retired() ) as $slug ) {
		unset( $wp_rewrite->extra_rules_top[ ibos_guides_retired_regex( $slug ) ] );
	}
	flush_rewrite_rules( false );
	wp_unschedule_hook( 'ibos_guides_rebuild' );
}
