<?php
/**
 * Post type, redigering og administration.
 *
 * @package IbosGuides
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', 'ibos_guides_register_post_type' );
function ibos_guides_register_post_type() {
	register_post_type(
		IBOS_GUIDES_CPT,
		array(
			'labels'              => array(
				'name'               => __( 'Guides', 'ibos-guides' ),
				'singular_name'      => __( 'Guide-side', 'ibos-guides' ),
				'menu_name'          => __( 'Guides', 'ibos-guides' ),
				'all_items'          => __( 'Alle guides og sider', 'ibos-guides' ),
				'add_new'            => __( 'Tilføj ny', 'ibos-guides' ),
				'add_new_item'       => __( 'Tilføj ny guide eller side', 'ibos-guides' ),
				'edit_item'          => __( 'Redigér', 'ibos-guides' ),
				'new_item'           => __( 'Ny side', 'ibos-guides' ),
				'view_item'          => __( 'Vis i appen', 'ibos-guides' ),
				'search_items'       => __( 'Søg i guides', 'ibos-guides' ),
				'not_found'          => __( 'Ingen sider fundet', 'ibos-guides' ),
				'parent_item_colon'  => __( 'Forælder:', 'ibos-guides' ),
			),
			'description'         => __( 'Sider i tilgængelige guide-apps.', 'ibos-guides' ),
			'public'              => false,
			'publicly_queryable'  => false,
			'exclude_from_search' => true,
			'show_ui'             => true,
			'show_in_menu'        => 'ibos-guides', // Under menuen "Guides" (oversigten er forsiden).
			'show_in_nav_menus'   => false,
			'show_in_rest'        => true,
			'hierarchical'        => true,
			'menu_position'       => 21,
			'menu_icon'           => 'dashicons-smartphone',
			// "page-attributes" giver WordPress' normale felter Overordnet og Rækkefølge – som ved sider.
			'supports'            => array( 'title', 'editor', 'excerpt', 'page-attributes', 'revisions' ),
			'rewrite'             => false,
			'query_var'           => false,
			'capability_type'     => 'page',
			'map_meta_cap'        => true,
			'rest_controller_class' => 'IBOS_Guides_REST_Controller',
		)
	);
}

/* ---------------------------------------------------------------------------
 * REST: kun for brugere, der må redigere guides.
 *
 * Blok-editoren bruger REST, men offentligheden skal kun se indhold via appen, som selv
 * frasorterer kladder, private og adgangskodebeskyttede sider og sider under dem. Uden dette
 * kunne fx udgivne undersider af en kladde-guide læses anonymt via /wp-json/wp/v2/ibos_guide_page.
 * ------------------------------------------------------------------------- */

add_filter( 'rest_pre_dispatch', 'ibos_guides_rest_guard', 10, 3 );
function ibos_guides_rest_guard( $result, $server, $request ) {
	// Ekstra værn: WordPress matcher REST-ruter uden forskel på store og små bogstaver.
	$route = strtolower( (string) $request->get_route() );
	if ( false !== strpos( $route, IBOS_GUIDES_CPT ) && ! current_user_can( 'edit_pages' ) ) {
		return new WP_Error( 'rest_forbidden', __( 'Guide-sider er kun tilgængelige for redaktører via REST.', 'ibos-guides' ), array( 'status' => rest_authorization_required_code() ) );
	}
	return $result;
}

/* ---------------------------------------------------------------------------
 * Visningslink: peg på appen i stedet for en almindelig WP-side.
 * ------------------------------------------------------------------------- */

add_filter( 'post_type_link', 'ibos_guides_post_link', 10, 2 );
function ibos_guides_post_link( $link, $post ) {
	if ( IBOS_GUIDES_CPT !== $post->post_type ) {
		return $link;
	}
	$root = ibos_guides_root( $post );
	if ( ! $root || '' === ibos_guides_settings( $root )['slug'] ) {
		return $link;
	}
	return ibos_guides_base_url( $root ) . ibos_guides_path( $post->ID, $root->ID );
}

/* ---------------------------------------------------------------------------
 * Metabokse
 * ------------------------------------------------------------------------- */

// Flyttes en side til en anden forælder, lægges den sidst dér.
add_filter( 'wp_insert_post_data', 'ibos_guides_parent_changed_order', 11, 2 );
function ibos_guides_parent_changed_order( $data, $postarr ) {
	if ( IBOS_GUIDES_CPT !== $data['post_type'] || empty( $postarr['ID'] ) ) {
		return $data;
	}
	$old = get_post( (int) $postarr['ID'] );
	// Kun hvis rækkefølgen ikke samtidig er sat med vilje.
	if ( $old && (int) $old->post_parent !== (int) $data['post_parent'] && (int) $old->menu_order === (int) $data['menu_order'] ) {
		$last               = ibos_guides_children_admin( (int) $data['post_parent'] );
		$data['menu_order'] = $last ? (int) end( $last )->menu_order + 10 : 10;
	}
	return $data;
}

add_action( 'add_meta_boxes_' . IBOS_GUIDES_CPT, 'ibos_guides_meta_boxes' );
function ibos_guides_meta_boxes( $post ) {
	// Placering og App-indstillinger øverst i sidepanelet (i blok-editoren er "normal"-bokse gemt i en
	// sammenklappet bjælke nederst, hvor de er svære at finde).
	add_meta_box( 'ibg-place', __( 'Placering', 'ibos-guides' ), 'ibos_guides_box_place', null, 'side', 'high' );
	if ( ! $post->post_parent ) {
		add_meta_box( 'ibg-settings', __( 'App-indstillinger', 'ibos-guides' ), 'ibos_guides_box_settings', null, 'side', 'high' );
	}
	// Tilgængelighedstjekket vises live i editoren (assets/editor.js) – ikke som metaboks.
	add_meta_box( 'ibg-page', __( 'Visning', 'ibos-guides' ), 'ibos_guides_box_page', null, 'side', 'default' );
}

function ibos_guides_box_page( $post ) {
	wp_nonce_field( 'ibg_save_' . $post->ID, 'ibg_nonce' );
	$hidden    = (bool) get_post_meta( $post->ID, '_ibg_hidden', true );
	$menu_meta = get_post_meta( $post->ID, '_ibg_child_menu', true );
	?>
	<p>
		<label><input type="checkbox" name="ibg_hidden" value="1" <?php checked( $hidden ); ?>>
		<?php esc_html_e( 'Skjul i menu, forrige/næste og søgning', 'ibos-guides' ); ?></label>
	</p>
	<p class="description"><?php esc_html_e( 'Bemærk: en skjult side kan stadig åbnes, hvis man kender adressen. Brug "Kladde" eller "Privat", hvis indholdet ikke må være offentligt.', 'ibos-guides' ); ?></p>
	<p>
		<label for="ibg-child-menu"><?php esc_html_e( 'Visning af undersider', 'ibos-guides' ); ?></label><br>
		<select name="ibg_child_menu" id="ibg-child-menu">
			<option value="" <?php selected( $menu_meta, '' ); ?>><?php esc_html_e( 'Som guidens standard', 'ibos-guides' ); ?></option>
			<option value="tiles" <?php selected( $menu_meta, 'tiles' ); ?>><?php esc_html_e( 'Felter', 'ibos-guides' ); ?></option>
			<option value="list" <?php selected( $menu_meta, 'list' ); ?>><?php esc_html_e( 'Liste', 'ibos-guides' ); ?></option>
		</select>
	</p>
	<p class="description"><?php esc_html_e( 'Uddraget (excerpt) vises som kort beskrivelse under linket i menuen.', 'ibos-guides' ); ?></p>
	<?php
}

function ibos_guides_box_settings( $post ) {
	$s        = ibos_guides_settings( $post );
	// Konflikter afvises ved gem (ibos_guides_slug_problem). En side, der oprettes senere på
	// samme adresse, opdages først her – derfor advares der stadig.
	$conflict = $s['slug'] ? get_page_by_path( $s['slug'], OBJECT, array( 'page', 'post' ) ) : null;
	// Er fluebenet fjernet tidligere, huskes adresse og farve, så de kommer igen, hvis det sættes.
	$off = get_post_meta( $post->ID, '_ibg_off', true );
	if ( is_array( $off ) ) {
		$s['slug']  = '' === $s['slug'] && ! empty( $off['slug'] ) ? ibos_guides_clean_slug( $off['slug'] ) : $s['slug'];
		$s['color'] = ! metadata_exists( 'post', $post->ID, '_ibg_color' ) && ! empty( $off['color'] ) ? $off['color'] : $s['color'];
	}
	if ( '' === $s['slug'] ) {
		$s['slug'] = ibos_guides_clean_slug( $post->post_name ? $post->post_name : sanitize_title( $post->post_title ) );
	}
	$contrast = ibos_guides_contrast( $s['color'], '#ffffff' );
	wp_enqueue_media();
	?>
	<?php $is_guide = metadata_exists( 'post', $post->ID, '_ibg_color' ) || 'auto-draft' === $post->post_status; ?>
	<p><?php esc_html_e( 'Her bestemmer du, hvordan appen ser ud, og hvor den ligger. Guidens titel er appens navn, og teksten i editoren er appens forside. Ændringer gemmes, når du trykker Gem, og brugerne får dem næste gang de åbner appen med internet.', 'ibos-guides' ); ?></p>
	<p>
		<label><input type="checkbox" name="ibg_is_guide" id="ibg-is-guide" value="1" <?php checked( $is_guide ); ?> data-was="<?php echo $is_guide && 'auto-draft' !== $post->post_status ? '1' : ''; ?>">
		<strong><?php esc_html_e( 'Dette er en guide (en app med egen adresse)', 'ibos-guides' ); ?></strong></label>
	</p>
	<p class="description"><?php esc_html_e( 'Sæt flueben, når denne side skal være forsiden i en app, som borgere kan åbne og lægge på hjemmeskærmen. Siderne under den bliver appens kapitler og sider. Uden flueben er siden ikke en app og vises ingen steder.', 'ibos-guides' ); ?></p>
	<div class="ibg-fields">
		<div class="ibg-field" style="margin:1.25em 0;padding-top:1em;border-top:1px solid #ddd">
			<p style="margin:0 0 .35em"><strong><label for="ibg-slug"><?php esc_html_e( 'Adresse', 'ibos-guides' ); ?></label></strong></p>
			
				<input type="text" id="ibg-slug" name="ibg_slug" class="widefat" value="<?php echo esc_attr( $s['slug'] ); ?>" aria-describedby="ibg-slug-live ibg-slug-help" data-post="<?php echo (int) $post->ID; ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'ibos_guides_slug_check' ) ); ?>">
				<p id="ibg-slug-live" class="ibg-live" aria-live="polite" style="margin:.35em 0;word-break:break-all"><?php echo esc_html( sprintf( /* translators: %s: adresse */ __( 'Appens adresse: %s', 'ibos-guides' ), home_url( '/' . $s['slug'] . '/' ) ) ); ?></p>
				<p class="description" id="ibg-slug-help"><?php esc_html_e( 'Webadressen, som borgerne åbner – og som QR-koden på siden "Installér appen" peger på. Brug små bogstaver, tal og bindestreg; brug skråstreg til at samle flere guides, fx "guides/om-teknik". Vælg med omhu: ændrer du adressen senere, forsvinder appen fra borgernes hjemmeskærm, og de skal installere den igen. Adresser, som hjemmesiden allerede bruger, bliver afvist.', 'ibos-guides' ); ?></p>
				<?php $slug_error = get_post_meta( $post->ID, '_ibg_slug_error', true ); ?>
				<?php if ( $slug_error ) : ?>
					<p class="notice notice-error inline ibg-saved-error" style="padding:.5em"><?php echo esc_html( $slug_error ); ?></p>
				<?php endif; ?>
				<?php if ( $conflict ) : ?>
					<p class="notice notice-warning inline" style="padding:.5em"><?php esc_html_e( 'En side på sitet har fået samme adresse som guiden. Appen vises i stedet for siden – giv en af dem en anden adresse.', 'ibos-guides' ); ?></p>
				<?php endif; ?>
			
		</div>
		<div class="ibg-field" style="margin:1.25em 0;padding-top:1em;border-top:1px solid #ddd">
			<p style="margin:0 0 .35em"><strong><label for="ibg-short"><?php esc_html_e( 'Kort navn', 'ibos-guides' ); ?></label></strong></p>
			<input type="text" id="ibg-short" name="ibg_short_name" class="widefat" maxlength="20" value="<?php echo esc_attr( $s['short_name'] ); ?>" aria-describedby="ibg-short-help">
				<p class="description" id="ibg-short-help"><?php esc_html_e( 'Teksten under app-ikonet på telefonens hjemmeskærm. Telefonen forkorter lange navne, så hold det på højst ca. 12 tegn, fx "O&M-teknik". Er feltet tomt, bruges guidens titel.', 'ibos-guides' ); ?></p>
		</div>
		<div class="ibg-field" style="margin:1.25em 0;padding-top:1em;border-top:1px solid #ddd">
			<p style="margin:0 0 .35em"><strong><label for="ibg-color"><?php esc_html_e( 'Temafarve', 'ibos-guides' ); ?></label></strong></p>
			<p style="display:flex;gap:.5em;align-items:center;margin:0">
				<input type="color" id="ibg-color" value="<?php echo esc_attr( $s['color'] ); ?>" aria-label="<?php esc_attr_e( 'Vælg farve', 'ibos-guides' ); ?>">
				<input type="text" id="ibg-color-hex" name="ibg_color" value="<?php echo esc_attr( $s['color'] ); ?>" size="8" maxlength="7" pattern="#[0-9a-fA-F]{6}" aria-label="<?php esc_attr_e( 'Farvekode, fx #00656c', 'ibos-guides' ); ?>" aria-describedby="ibg-color-live ibg-color-help">
			</p>
			<p id="ibg-color-live" class="ibg-live" aria-live="polite" style="margin:.35em 0">
				<?php
				/* translators: %s: kontrastforhold */
				echo esc_html( sprintf( __( 'Kontrast til den hvide tekst: %s:1', 'ibos-guides' ), number_format_i18n( $contrast, 1 ) ) . ( $contrast < 4.5 ? ' – ' . __( 'for lys. Vælg en mørkere farve; ellers gemmes den ikke.', 'ibos-guides' ) : ' – ' . __( 'god.', 'ibos-guides' ) ) );
				?>
			</p>
			<p class="description" id="ibg-color-help"><?php esc_html_e( 'Farven på bjælken øverst i appen. Teksten i bjælken er hvid, så farven skal være mørk nok til, at svagsynede kan læse den (kontrast mindst 4,5:1). IBOS-farver: #00656c (petrol) og #00628b (blå).', 'ibos-guides' ); ?></p>
			<?php $color_error = get_post_meta( $post->ID, '_ibg_color_error', true ); ?>
			<?php if ( $color_error ) : ?>
				<p class="notice notice-error inline ibg-saved-error" style="padding:.5em"><?php echo esc_html( $color_error ); ?></p>
			<?php endif; ?>
		</div>
		<?php
		foreach ( array(
			'icon_id' => array( __( 'App-ikon', 'ibos-guides' ), __( 'Billedet på telefonens hjemmeskærm. Brug et kvadratisk billede på mindst 512 × 512 pixels med et enkelt motiv uden tekst. Hold motivet inde i midten, fordi Android klipper hjørnerne af og kan vise ikonet som en cirkel. Baggrunden får temafarven. Vælger du intet, bruges et standardikon (en opslået bog).', 'ibos-guides' ) ),
			'logo_id' => array( __( 'Logo (valgfrit)', 'ibos-guides' ), __( 'Et lille logo, fx IBOS-logoet, der vises foran appens navn i bjælken øverst. Brug en hvid eller lys udgave, så det kan ses på temafarven. Logoet er pynt – skærmlæsere læser appens navn.', 'ibos-guides' ) ),
		) as $key => $info ) :
			$img = $s[ $key ] ? wp_get_attachment_image_url( $s[ $key ], 'thumbnail' ) : '';
			?>
		<div class="ibg-field" style="margin:1.25em 0;padding-top:1em;border-top:1px solid #ddd">
			<p style="margin:0 0 .35em"><strong><?php echo esc_html( $info[0] ); ?></strong></p>
			
				<div class="ibg-media" data-target="ibg-<?php echo esc_attr( $key ); ?>">
					<img src="<?php echo esc_url( $img ); ?>" alt="" style="max-width:96px;max-height:96px;display:<?php echo $img ? 'block' : 'none'; ?>;background:<?php echo esc_attr( $s['color'] ); ?>">
					<input type="hidden" id="ibg-<?php echo esc_attr( $key ); ?>" name="ibg_<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $s[ $key ] ); ?>">
					<button type="button" class="button ibg-media-choose" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: App-ikon/Logo */ __( 'Vælg billede: %s', 'ibos-guides' ), $info[0] ) ); ?>"><?php esc_html_e( 'Vælg billede', 'ibos-guides' ); ?></button>
					<button type="button" class="button-link ibg-media-remove" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: App-ikon/Logo */ __( 'Fjern %s', 'ibos-guides' ), $info[0] ) ); ?>"<?php echo $img ? '' : ' hidden'; ?>><?php esc_html_e( 'Fjern', 'ibos-guides' ); ?></button>
				</div>
				<p class="description"><?php echo esc_html( $info[1] ); ?></p>
			
		</div>
		<?php endforeach; ?>
		<div class="ibg-field" style="margin:1.25em 0;padding-top:1em;border-top:1px solid #ddd">
			<p style="margin:0 0 .35em"><strong><label for="ibg-publisher"><?php esc_html_e( 'Udgiver', 'ibos-guides' ); ?></label></strong></p>
			<input type="text" id="ibg-publisher" name="ibg_publisher" class="widefat" value="<?php echo esc_attr( $s['publisher'] ); ?>" aria-describedby="ibg-publisher-help">
				<p class="description" id="ibg-publisher-help"><?php esc_html_e( 'Står nederst på alle sider i appen, fx "Udgivet af IBOS – Instituttet for Blinde og Svagsynede".', 'ibos-guides' ); ?></p>
		</div>
		<div class="ibg-field" style="margin:1.25em 0;padding-top:1em;border-top:1px solid #ddd">
			<p style="margin:0 0 .35em"><strong><label for="ibg-colophon"><?php esc_html_e( 'Kolofon', 'ibos-guides' ); ?></label></strong></p>
			<input type="text" id="ibg-colophon" name="ibg_colophon" class="widefat" value="<?php echo esc_attr( $s['colophon'] ); ?>" aria-describedby="ibg-colophon-help">
				<p class="description" id="ibg-colophon-help"><?php esc_html_e( 'Valgfri ekstra linje nederst på alle sider, fx hvem der har skrevet indholdet, eller hvornår det sidst er gennemgået.', 'ibos-guides' ); ?></p>
		</div>
		<div class="ibg-field" style="margin:1.25em 0;padding-top:1em;border-top:1px solid #ddd">
			<p style="margin:0 0 .35em"><strong><label for="ibg-a11y"><?php esc_html_e( 'Tilgængelighedserklæring', 'ibos-guides' ); ?></label></strong></p>
			<input type="url" id="ibg-a11y" name="ibg_a11y_url" class="widefat" value="<?php echo esc_attr( $s['a11y_url'] ); ?>" placeholder="https://" aria-describedby="ibg-a11y-help">
			<p class="description" id="ibg-a11y-help"><?php esc_html_e( 'Link til IBOS\' tilgængelighedserklæring (fx på was.digst.dk). Vises nederst på alle sider i appen. Offentlige myndigheder skal have en.', 'ibos-guides' ); ?></p>
		</div>
		<div class="ibg-field" style="margin:1.25em 0;padding-top:1em;border-top:1px solid #ddd">
			<p style="margin:0 0 .35em"><label><input type="checkbox" name="ibg_site_search" value="1" <?php checked( '1', $s['site_search'] ); ?> aria-describedby="ibg-site-search-help"> <strong><?php esc_html_e( 'Med i hjemmesidens søgning', 'ibos-guides' ); ?></strong></label></p>
			<p class="description" id="ibg-site-search-help"><?php esc_html_e( 'Guidens sider kan findes, når man søger på hjemmesiden (ikke kun i appen). Resultatet åbner siden i appen. Kun sider, der kan ses i appen, kommer med.', 'ibos-guides' ); ?></p>
		</div>
		<div class="ibg-field" style="margin:1.25em 0;padding-top:1em;border-top:1px solid #ddd">
			<p style="margin:0 0 .35em"><strong><label for="ibg-menu"><?php esc_html_e( 'Menuvisning', 'ibos-guides' ); ?></label></strong></p>
			<select id="ibg-menu" name="ibg_menu" class="widefat" aria-describedby="ibg-menu-help">
				<option value="tiles" <?php selected( $s['menu'], 'tiles' ); ?>><?php esc_html_e( 'Felter', 'ibos-guides' ); ?></option>
				<option value="list" <?php selected( $s['menu'], 'list' ); ?>><?php esc_html_e( 'Liste', 'ibos-guides' ); ?></option>
			</select>
				<p class="description" id="ibg-menu-help"><?php esc_html_e( 'Hvordan kapitler og sider vises på appens forside og på kapitelsiderne. "Felter" er store, tydelige felter, der er lette at ramme på en telefon. "Liste" er en enkel liste og passer bedst, når der er mange punkter. Skærmlæsere læser begge dele ens. Den enkelte side kan vælge anderledes under "Visning".', 'ibos-guides' ); ?></p>
		</div>
	</div>
	<p class="description"><?php esc_html_e( 'Tip: Skriv en kort beskrivelse af guiden i feltet "Uddrag" (øverst i dette panel). Den bruges, når appen installeres, og som beskrivelse i søgemaskiner.', 'ibos-guides' ); ?></p>
	<?php
}

add_action( 'admin_enqueue_scripts', 'ibos_guides_admin_assets' );
function ibos_guides_admin_assets( $hook ) {
	$screen = get_current_screen();
	if ( ! $screen || IBOS_GUIDES_CPT !== $screen->post_type ) {
		return;
	}
	wp_enqueue_script( 'ibos-guides-admin', plugins_url( 'assets/admin.js', IBOS_GUIDES_FILE ), array( 'jquery', 'wp-a11y' ), IBOS_GUIDES_VERSION, true );
	wp_add_inline_style( 'wp-admin', '.ibg-live.ibg-bad{color:#b32d2e;font-weight:600}' );
	wp_localize_script(
		'ibos-guides-admin',
		'ibgAdmin',
		array(
			'ajax'    => admin_url( 'admin-ajax.php' ),
			'home'    => home_url( '/' ),
			'untick'  => __( 'Når fluebenet fjernes og siden gemmes, er siden ikke længere en app. Appen forsvinder fra borgernes telefoner, næste gang de åbner den med internet. Adresse og farve huskes, hvis du sætter fluebenet igen. Fortsæt?', 'ibos-guides' ),
			'address' => __( 'Appens adresse: %s', 'ibos-guides' ),
			'removed' => __( 'Billedet er fjernet. Husk at gemme.', 'ibos-guides' ),
		)
	);
}

/* ---------------------------------------------------------------------------
 * Gem
 * ------------------------------------------------------------------------- */

/* Live tjek af adressen, mens redaktøren skriver (samme regler som ved gem). */
add_action( 'wp_ajax_ibos_guides_slug_check', 'ibos_guides_ajax_slug_check' );
function ibos_guides_ajax_slug_check() {
	check_ajax_referer( 'ibos_guides_slug_check' );
	$post_id = isset( $_POST['post'] ) ? absint( $_POST['post'] ) : 0;
	if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
		wp_send_json_error();
	}
	$slug = ibos_guides_clean_slug( sanitize_text_field( ibos_guides_post_str( 'slug' ) ) );
	if ( '' === $slug ) {
		wp_send_json_success( array( 'ok' => false, 'message' => __( 'Skriv en adresse, fx "guides/hvid-stok".', 'ibos-guides' ) ) );
	}
	$problem = ibos_guides_slug_problem( $slug, $post_id );
	wp_send_json_success(
		array(
			'ok'      => '' === $problem,
			'slug'    => $slug,
			'url'     => home_url( '/' . $slug . '/' ),
			'message' => $problem ? $problem . ' ' . __( 'Adressen bliver ikke gemt.', 'ibos-guides' ) : '',
		)
	);
}

/**
 * Er adressen problematisk? Returnerer en fejltekst eller ''.
 *
 * En guide-adresse overskygger alt, WordPress ellers ville vise på samme sti. Derfor afvises
 * WordPress' egne stier og adresser, som allerede bruges af en side, et indlæg eller en anden guide.
 *
 * @param string $slug    Renset adresse.
 * @param int    $post_id Guiden, der gemmes.
 * @return string
 */
function ibos_guides_slug_problem( $slug, $post_id ) {
	if ( '' === $slug ) {
		return '';
	}
	$first    = strtok( $slug, '/' );
	$reserved = array( 'wp-admin', 'wp-content', 'wp-includes', 'wp-json', 'wp-login', 'wp-signup', 'wp-activate', 'wp-sitemap', 'xmlrpc', 'feed', 'comments', 'category', 'tag', 'author', 'search', 'page', 'embed', 'attachment', 'trackback', 'type', 'date', 'admin', 'login', 'logout', 'dashboard', 'register', 'signup', 'activate', 'sitemap', 'robots-txt', 'favicon-ico' );
	foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $tax ) {
		if ( ! empty( $tax->rewrite['slug'] ) ) {
			$reserved[] = $tax->rewrite['slug'];
		}
	}
	foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $pt ) {
		if ( ! empty( $pt->rewrite['slug'] ) ) {
			$reserved[] = $pt->rewrite['slug'];
		}
	}
	if ( in_array( $first, $reserved, true ) ) {
		return __( 'Adressen bruges af WordPress selv og blev ikke gemt. Vælg en anden.', 'ibos-guides' );
	}
	if ( get_page_by_path( $slug, OBJECT, array( 'page', 'post' ) ) || get_page_by_path( $first, OBJECT, array( 'page', 'post' ) ) ) {
		return __( 'Der findes allerede en side eller et indlæg på adressen. Den blev ikke gemt, så sitets indhold ikke bliver skjult. Vælg en anden adresse.', 'ibos-guides' );
	}
	// Gamle adresser, som WordPress sender videre til en side, der har skiftet adresse.
	$old = get_posts(
		array(
			'post_type'      => 'any',
			'post_status'    => 'publish',
			'meta_key'       => '_wp_old_slug', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_value'     => $first, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			'posts_per_page' => 1,
			'fields'         => 'ids',
		)
	);
	if ( $old ) {
		return __( 'Adressen er en tidligere adresse for en side på sitet og sender i dag videre dertil. Vælg en anden.', 'ibos-guides' );
	}
	// Andre guides (også kladder): samme adresse, eller den ene adresse ligger under den anden.
	$others = get_posts(
		array(
			'post_type'      => IBOS_GUIDES_CPT,
			'post_parent'    => 0,
			'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
			'posts_per_page' => -1,
			'post__not_in'   => array( (int) $post_id ),
			'fields'         => 'ids',
		)
	);
	foreach ( $others as $oid ) {
		$o = ibos_guides_clean_slug( get_post_meta( $oid, '_ibg_slug', true ) );
		if ( '' !== $o && ( $o === $slug || 0 === strpos( $slug . '/', $o . '/' ) || 0 === strpos( $o . '/', $slug . '/' ) ) ) {
			return __( 'En anden guide bruger allerede adressen (eller en adresse, der overlapper). Vælg en anden.', 'ibos-guides' );
		}
	}
	return '';
}

/**
 * Læser et tekstfelt fra $_POST. Arrays og andre typer giver ''.
 *
 * @param string $key Feltnavn.
 * @return string
 */
function ibos_guides_post_str( $key ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce tjekkes af kalderen.
	return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? (string) wp_unslash( $_POST[ $key ] ) : '';
}

add_action( 'save_post_' . IBOS_GUIDES_CPT, 'ibos_guides_save', 10, 2 );
function ibos_guides_save( $post_id, $post ) {
	if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
		return;
	}
	ibos_guides_bump( $post_id );

	if ( wp_verify_nonce( ibos_guides_post_str( 'ibg_nonce' ), 'ibg_save_' . $post_id ) && current_user_can( 'edit_post', $post_id ) ) {
		update_post_meta( $post_id, '_ibg_hidden', empty( $_POST['ibg_hidden'] ) ? '' : '1' );
		$cm = sanitize_key( ibos_guides_post_str( 'ibg_child_menu' ) );
		update_post_meta( $post_id, '_ibg_child_menu', in_array( $cm, array( 'tiles', 'list' ), true ) ? $cm : '' );

		if ( ! $post->post_parent && isset( $_POST['ibg_slug'] ) && empty( $_POST['ibg_is_guide'] ) ) {
			// Ikke (længere) en guide: fjern markøren og adressen, så siden ikke serveres som app –
			// men husk dem, så de kommer igen, hvis fluebenet sættes igen.
			if ( metadata_exists( 'post', $post_id, '_ibg_color' ) ) {
				update_post_meta(
					$post_id,
					'_ibg_off',
					array(
						'slug'  => (string) get_post_meta( $post_id, '_ibg_slug', true ),
						'color' => (string) get_post_meta( $post_id, '_ibg_color', true ),
					)
				);
			}
			delete_post_meta( $post_id, '_ibg_color' );
			delete_post_meta( $post_id, '_ibg_slug' );
			delete_post_meta( $post_id, '_ibg_slug_error' );
			delete_post_meta( $post_id, '_ibg_color_error' );
		} elseif ( ! $post->post_parent && isset( $_POST['ibg_slug'] ) ) {
			$slug = ibos_guides_clean_slug( sanitize_text_field( ibos_guides_post_str( 'ibg_slug' ) ) );
			if ( '' === $slug ) {
				$slug = ibos_guides_clean_slug( $post->post_name ? $post->post_name : sanitize_title( $post->post_title ) );
			}
			$error = ibos_guides_slug_problem( $slug, $post_id );
			if ( $error ) {
				// Behold den hidtidige adresse, og vis fejlen i metaboksen.
				update_post_meta( $post_id, '_ibg_slug_error', $error );
			} else {
				delete_post_meta( $post_id, '_ibg_slug_error' );
				update_post_meta( $post_id, '_ibg_slug', $slug );
			}
			update_post_meta( $post_id, '_ibg_short_name', sanitize_text_field( ibos_guides_post_str( 'ibg_short_name' ) ) );
			delete_post_meta( $post_id, '_ibg_off' );
			$color = sanitize_hex_color( trim( ibos_guides_post_str( 'ibg_color' ) ) );
			$old   = (string) get_post_meta( $post_id, '_ibg_color', true );
			if ( $color && ibos_guides_contrast( $color, '#ffffff' ) < 4.5 ) {
				// For lys til hvid tekst: behold den hidtidige farve, og forklar hvorfor.
				/* translators: %s: farvekode */
				update_post_meta( $post_id, '_ibg_color_error', sprintf( __( 'Farven %s blev ikke gemt: den er for lys til den hvide tekst i bjælken. Vælg en mørkere farve.', 'ibos-guides' ), $color ) );
				$color = $old;
			} else {
				delete_post_meta( $post_id, '_ibg_color_error' );
			}
			update_post_meta( $post_id, '_ibg_color', $color ? $color : '#00656c' );
			// Ikon og logo skal være billeder, som brugeren selv må se.
			foreach ( array( 'icon_id', 'logo_id' ) as $key ) {
				$att = absint( ibos_guides_post_str( 'ibg_' . $key ) );
				if ( $att && ( ! wp_attachment_is_image( $att ) || ! current_user_can( 'read_post', $att ) ) ) {
					$att = 0;
				}
				update_post_meta( $post_id, '_ibg_' . $key, $att );
			}
			update_post_meta( $post_id, '_ibg_publisher', sanitize_text_field( ibos_guides_post_str( 'ibg_publisher' ) ) );
			update_post_meta( $post_id, '_ibg_colophon', sanitize_text_field( ibos_guides_post_str( 'ibg_colophon' ) ) );
			update_post_meta( $post_id, '_ibg_site_search', empty( $_POST['ibg_site_search'] ) ? '0' : '1' );
			update_post_meta( $post_id, '_ibg_a11y_url', esc_url_raw( ibos_guides_post_str( 'ibg_a11y_url' ), array( 'http', 'https' ) ) );
			$menu = sanitize_key( ibos_guides_post_str( 'ibg_menu' ) );
			update_post_meta( $post_id, '_ibg_menu', 'list' === $menu ? 'list' : 'tiles' );
		}
	}
	if ( ibos_guides_refresh_routes() ) {
		update_option( 'ibos_guides_flush', 1 );
	}
}

// Flytning til en anden forælder: også den gamle guide skal have ny version (og ryddet cache),
// ellers ligger sidens indhold i den gamle guides søgeindeks, til cachen udløber.
add_action( 'pre_post_update', 'ibos_guides_before_update', 10, 2 );
function ibos_guides_before_update( $post_id, $data ) {
	$old = get_post( $post_id );
	if ( $old && IBOS_GUIDES_CPT === $old->post_type && isset( $data['post_parent'] ) && (int) $data['post_parent'] !== (int) $old->post_parent ) {
		$root = ibos_guides_root( $old );
		if ( $root ) {
			ibos_guides_bump( $root->ID );
			delete_transient( 'ibg_collect_' . $root->ID );
		}
	}
}

// Papirkurv: når en guide eller et kapitel lægges i papirkurven, følger undersiderne med
// (og gendannes sammen med den). Ellers bliver de forældreløse, når papirkurven tømmes.
add_action( 'wp_trash_post', 'ibos_guides_trash_children' );
function ibos_guides_trash_children( $post_id ) {
	static $seen = array(); // Værn mod cirkulære forælderkæder.
	if ( isset( $seen[ $post_id ] ) ) {
		return;
	}
	$seen[ $post_id ] = true;
	$post             = get_post( $post_id );
	if ( ! $post || IBOS_GUIDES_CPT !== $post->post_type ) {
		return;
	}
	$kids = get_posts( array( 'post_type' => IBOS_GUIDES_CPT, 'post_parent' => $post_id, 'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future' ), 'posts_per_page' => -1, 'fields' => 'ids' ) );
	foreach ( $kids as $kid ) {
		update_post_meta( $kid, '_ibg_trashed_with', (int) $post_id );
		wp_trash_post( $kid );
	}
}
add_action( 'untrashed_post', 'ibos_guides_untrash_children' );
function ibos_guides_untrash_children( $post_id ) {
	$kids = get_posts( array( 'post_type' => IBOS_GUIDES_CPT, 'post_status' => 'trash', 'posts_per_page' => -1, 'fields' => 'ids', 'meta_key' => '_ibg_trashed_with', 'meta_value' => (int) $post_id ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
	$GLOBALS['ibos_guides_untrashing_children'] = true; // Forælderen gendannes netop nu.
	foreach ( $kids as $kid ) {
		delete_post_meta( $kid, '_ibg_trashed_with' );
		wp_untrash_post( $kid );
	}
	$GLOBALS['ibos_guides_untrashing_children'] = false;
}
// Gendannede sider skal have deres tidligere status (ikke "kladde", som WP ellers sætter).
add_filter( 'wp_untrash_post_status', 'ibos_guides_untrash_status', 10, 3 );
function ibos_guides_untrash_status( $new_status, $post_id, $previous_status ) {
	if ( IBOS_GUIDES_CPT !== get_post_type( $post_id ) ) {
		return $new_status;
	}
	// Ligger forælderen stadig i papirkurven, bliver siden en kladde – ellers ville den være
	// "udgivet" uden at kunne ses nogen steder.
	$parent = wp_get_post_parent_id( $post_id );
	if ( $parent && 'trash' === get_post_status( $parent ) && empty( $GLOBALS['ibos_guides_untrashing_children'] ) ) {
		return 'draft';
	}
	return $previous_status;
}
// Permanent sletning af en guide eller et kapitel: slet også undersiderne, så de ikke bliver
// forældreløse sider på øverste niveau.
add_action( 'before_delete_post', 'ibos_guides_delete_children', 10, 2 );
function ibos_guides_delete_children( $post_id, $post = null ) {
	static $seen = array(); // Værn mod cirkulære forælderkæder.
	if ( isset( $seen[ $post_id ] ) ) {
		return;
	}
	$seen[ $post_id ] = true;
	$post             = $post ? $post : get_post( $post_id );
	if ( ! $post || IBOS_GUIDES_CPT !== $post->post_type ) {
		return;
	}
	$kids = get_posts( array( 'post_type' => IBOS_GUIDES_CPT, 'post_parent' => $post_id, 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ) );
	foreach ( $kids as $kid ) {
		wp_delete_post( $kid, true );
	}
}

// Ændringer i status, sletning og billeders alt-tekst skal også give en ny version.
add_action( 'transition_post_status', 'ibos_guides_on_status', 10, 3 );
function ibos_guides_on_status( $new, $old, $post ) {
	if ( IBOS_GUIDES_CPT === $post->post_type && $new !== $old ) {
		ibos_guides_bump( $post->ID );
		if ( ibos_guides_refresh_routes() ) {
			update_option( 'ibos_guides_flush', 1 );
		}
	}
}
add_action( 'deleted_post', 'ibos_guides_on_delete', 10, 2 );
function ibos_guides_on_delete( $id, $post ) {
	if ( $post && IBOS_GUIDES_CPT === $post->post_type ) {
		ibos_guides_bump();
		if ( ibos_guides_refresh_routes() ) {
			update_option( 'ibos_guides_flush', 1 );
		}
	}
}
add_action( 'edit_attachment', 'ibos_guides_bump_all' );

// Guide-sider kan vise andet indhold via dynamiske blokke (fx Seneste indlæg, genbrugelige
// blokke, navigation). Ændres det, skal søgeindeks og offline-liste bygges igen – ellers kan
// fx et indlæg, der er gjort privat, blive liggende i det offentlige søgeindeks.
add_action( 'transition_post_status', 'ibos_guides_on_other_content', 10, 3 );
add_action( 'post_updated', 'ibos_guides_on_other_update', 10, 3 );
add_action( 'deleted_post', 'ibos_guides_on_other_delete', 10, 2 );
function ibos_guides_other_types() {
	return (array) apply_filters( 'ibos_guides_dependent_post_types', array( 'post', 'page', 'wp_block', 'wp_navigation', 'wp_template_part', 'wp_template', 'attachment' ) );
}
function ibos_guides_on_other_content( $new, $old, $post ) {
	if ( $new !== $old && in_array( $post->post_type, ibos_guides_other_types(), true ) && ibos_guides_routes() ) {
		ibos_guides_bump();
	}
}
function ibos_guides_on_other_update( $id, $after, $before ) {
	if ( in_array( $after->post_type, ibos_guides_other_types(), true ) && ibos_guides_routes() ) {
		ibos_guides_bump();
	}
}
function ibos_guides_on_other_delete( $id, $post ) {
	if ( $post && in_array( $post->post_type, ibos_guides_other_types(), true ) && ibos_guides_routes() ) {
		ibos_guides_bump();
	}
}

/* ---------------------------------------------------------------------------
 * Billeder knyttet til guide-sider
 *
 * WordPress viser ellers titel, alt-tekst og beskrivelse af vedhæftede billeder via REST og
 * "vedhæftningssider" – også for billeder på guide-sider, der ikke er offentlige (kladder,
 * private, adgangskodebeskyttede eller under en kladde). For andre end redaktører skjules
 * guide-billeder derfor i REST, og vedhæftningssider sender videre til selve filen.
 * ------------------------------------------------------------------------- */

function ibos_guides_is_guide_attachment( $att ) {
	$att = get_post( $att );
	return $att && 'attachment' === $att->post_type && $att->post_parent && IBOS_GUIDES_CPT === get_post_type( $att->post_parent );
}

add_filter( 'rest_attachment_query', 'ibos_guides_rest_attachment_query' );
function ibos_guides_rest_attachment_query( $args ) {
	if ( ! current_user_can( 'edit_pages' ) ) {
		$ids = get_posts( array( 'post_type' => IBOS_GUIDES_CPT, 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ) );
		if ( $ids ) {
			$args['post_parent__not_in'] = array_merge( isset( $args['post_parent__not_in'] ) ? (array) $args['post_parent__not_in'] : array(), $ids );
		}
	}
	return $args;
}

add_filter( 'rest_pre_dispatch', 'ibos_guides_rest_media_guard', 10, 3 );
function ibos_guides_rest_media_guard( $result, $server, $request ) {
	if ( preg_match( '#^/wp/v2/media/(\d+)#i', (string) $request->get_route(), $m ) && ibos_guides_is_guide_attachment( (int) $m[1] ) && ! current_user_can( 'edit_pages' ) ) {
		return new WP_Error( 'rest_forbidden', __( 'Ingen adgang.', 'ibos-guides' ), array( 'status' => rest_authorization_required_code() ) );
	}
	return $result;
}

add_action( 'template_redirect', 'ibos_guides_attachment_redirect', 1 );
function ibos_guides_attachment_redirect() {
	if ( is_attachment() && ibos_guides_is_guide_attachment( get_queried_object_id() ) && ! current_user_can( 'edit_pages' ) ) {
		$url = wp_get_attachment_url( get_queried_object_id() );
		if ( $url ) {
			wp_safe_redirect( $url, 301 );
			exit;
		}
	}
}
function ibos_guides_bump_all() {
	ibos_guides_bump();
}

/* ---------------------------------------------------------------------------
 * Listevisning
 * ------------------------------------------------------------------------- */

add_filter( 'manage_' . IBOS_GUIDES_CPT . '_posts_columns', 'ibos_guides_columns' );
function ibos_guides_columns( $cols ) {
	$new = array();
	foreach ( $cols as $k => $v ) {
		$new[ $k ] = $v;
		if ( 'title' === $k ) {
			$new['ibg_guide'] = __( 'Guide', 'ibos-guides' );
			$new['ibg_order'] = __( 'Rækkefølge', 'ibos-guides' );
			$new['ibg_check'] = __( 'Tjek', 'ibos-guides' );
		}
	}
	return $new;
}

add_action( 'manage_' . IBOS_GUIDES_CPT . '_posts_custom_column', 'ibos_guides_column', 10, 2 );
function ibos_guides_column( $col, $post_id ) {
	$post = get_post( $post_id );
	if ( 'ibg_guide' === $col ) {
		$root = ibos_guides_root( $post );
		if ( $root && (int) $root->ID === (int) $post_id && '' === ibos_guides_settings( $root )['slug'] ) {
			echo '<strong>' . esc_html__( 'App', 'ibos-guides' ) . '</strong><br><span style="color:#b32d2e">' . esc_html__( 'Ingen godkendt adresse – se App-indstillinger', 'ibos-guides' ) . '</span>';
		} elseif ( $root && (int) $root->ID === (int) $post_id ) {
			$url = ibos_guides_base_url( $root );
			echo '<strong>' . esc_html__( 'App', 'ibos-guides' ) . '</strong><br><a href="' . esc_url( $url ) . '">' . esc_html( wp_parse_url( $url, PHP_URL_PATH ) ) . '</a>';
		} elseif ( $root ) {
			echo esc_html( $root->post_title );
		}
	} elseif ( 'ibg_order' === $col ) {
		echo (int) $post->menu_order;
	} elseif ( 'ibg_check' === $col ) {
		$n = count( ibos_guides_check( $post ) );
		echo $n
			? '<span style="color:#b32d2e">' . esc_html( sprintf( /* translators: %d: antal */ _n( '%d advarsel', '%d advarsler', $n, 'ibos-guides' ), $n ) ) . '</span>'
			: esc_html__( 'OK', 'ibos-guides' );
	}
}

// Vis træet i rækkefølge.
add_action( 'pre_get_posts', 'ibos_guides_admin_order' );
function ibos_guides_admin_order( $q ) {
	if ( is_admin() && $q->is_main_query() && IBOS_GUIDES_CPT === $q->get( 'post_type' ) && ! $q->get( 'orderby' ) ) {
		$q->set( 'orderby', array( 'menu_order' => 'ASC', 'title' => 'ASC' ) );
	}
}

// Hjælpetekst øverst på listen.
add_action( 'admin_notices', 'ibos_guides_list_notice' );
function ibos_guides_list_notice() {
	$screen = get_current_screen();
	if ( ! $screen || 'edit-' . IBOS_GUIDES_CPT !== $screen->id ) {
		return;
	}
	if ( ! get_option( 'permalink_structure' ) ) {
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Guides kræver "pæne" permalinks. Gå til Indstillinger → Permalinks, og vælg fx "Indlægsnavn". Med "Simpel" kan apps ikke vises.', 'ibos-guides' ) . '</p></div>';
	}
	echo '<div class="notice notice-info"><p>' . esc_html__( 'Dette er en liste over alle sider i alle guides. Det er nemmest at arbejde i', 'ibos-guides' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=ibos-guides' ) ) . '">' . esc_html__( 'Guides → Oversigt', 'ibos-guides' ) . '</a>, ' . esc_html__( 'hvor guiderne vises som en indholdsfortegnelse.', 'ibos-guides' ) . '</p></div>';
}
