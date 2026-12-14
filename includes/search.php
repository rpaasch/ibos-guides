<?php
/**
 * Guidernes sider i hjemmesidens almindelige søgning (?s=…).
 *
 * Guide-siderne er ikke almindelige sider på hjemmesiden, så WordPress tager dem ikke med i
 * søgningen af sig selv. Her tilføjes de – men kun de sider, borgerne faktisk kan se i appen
 * (udgivet, uden adgangskode, ikke skjult, og alle niveauer over dem udgivet), og kun for
 * guides, hvor "Med i hjemmesidens søgning" er slået til. Resultatet linker til siden i appen.
 *
 * @package IbosGuides
 */

defined( 'ABSPATH' ) || exit;

/**
 * Id'er på de guide-sider, der må vises i hjemmesidens søgning.
 *
 * @return int[]
 */
function ibos_guides_site_search_ids() {
	static $ids = null;
	if ( null !== $ids ) {
		return $ids;
	}
	$ids = array();
	foreach ( ibos_guides_all() as $g ) {
		if ( ! ibos_guides_is_guide( $g ) || '1' !== ibos_guides_settings( $g )['site_search'] ) {
			continue;
		}
		foreach ( ibos_guides_order( $g->ID ) as $id ) {
			$ids[] = (int) $id;
		}
	}
	/**
	 * Filtrér, hvilke guide-sider hjemmesidens søgning må vise.
	 *
	 * @param int[] $ids Side-id'er.
	 */
	$ids = array_values( array_unique( array_map( 'intval', (array) apply_filters( 'ibos_guides_site_search_ids', $ids ) ) ) );
	return $ids;
}

add_action( 'pre_get_posts', 'ibos_guides_site_search' );
function ibos_guides_site_search( $q ) {
	if ( is_admin() || ! $q->is_main_query() || ! $q->is_search() ) {
		return;
	}
	// Har søgningen valgt bestemte indholdstyper (fx ?post_type=post), respekteres det.
	$types = $q->get( 'post_type' );
	if ( ! empty( $types ) && 'any' !== $types ) {
		return;
	}
	$ids = ibos_guides_site_search_ids();
	if ( ! $ids ) {
		return;
	}
	// Samme typer som WordPress' egen søgning ("any") + guide-siderne.
	$types   = array_values( get_post_types( array( 'exclude_from_search' => false ) ) );
	$types[] = IBOS_GUIDES_CPT;
	$q->set( 'post_type', array_values( array_unique( $types ) ) );
	$q->set( 'ibg_site_search', 1 );
}

// Kun guide-sider, der er synlige i appen.
add_filter( 'posts_where', 'ibos_guides_site_search_where', 10, 2 );
function ibos_guides_site_search_where( $where, $q ) {
	if ( ! $q->get( 'ibg_site_search' ) ) {
		return $where;
	}
	global $wpdb;
	$ids = ibos_guides_site_search_ids();
	$in  = $ids ? implode( ',', array_map( 'intval', $ids ) ) : '0';
	return $where . $wpdb->prepare( " AND ( {$wpdb->posts}.post_type <> %s OR {$wpdb->posts}.ID IN ({$in}) )", IBOS_GUIDES_CPT ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in er heltal.
}

// I søgeresultatet står guidens navn efter sidens titel, fx "Grebet – Ledsageteknik", så det
// er tydeligt, hvor siden hører til (og to sider med samme titel kan skelnes).
add_filter( 'the_title', 'ibos_guides_site_search_title', 10, 2 );
function ibos_guides_site_search_title( $title, $post_id = 0 ) {
	if ( is_admin() || ! $post_id || ! is_search() || ! in_the_loop() || IBOS_GUIDES_CPT !== get_post_type( $post_id ) ) {
		return $title;
	}
	$root = ibos_guides_root( $post_id );
	if ( ! $root || (int) $root->ID === (int) $post_id ) {
		return $title;
	}
	return $title . ' – ' . get_the_title( $root );
}
