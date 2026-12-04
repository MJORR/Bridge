<?php
/**
 * Server-side render for `bridge/header`.
 *
 * The whole header: top bar, logo, menu, search and button, arranged by the layout
 * chosen in Theme Options. The template part that holds this block is a single
 * line, and the editor previews this same file — so there is exactly one
 * description of what the header is, and no way for the canvas and the front
 * end to disagree.
 *
 * The one thing a template may override is the background: a landing page
 * overlays its header on a hero, and that is a decision the template makes
 * about itself rather than a site-wide setting. Which templates those are is
 * listed in bridge_overlay_header_templates(), so every template can include
 * the same single header part.
 *
 * @package Bridge
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$bridge_header = bridge_get_tokens()['header'];
$bridge_layout = (string) $bridge_header['layout'];

// Three answers, most specific first: what this instance was told to be, what
// the template being rendered asks for, and — when neither has an opinion —
// what Theme Options says the site's header is.
$bridge_background = (string) ( $attributes['background'] ?? '' );

if ( ! in_array( $bridge_background, array( 'solid', 'transparent' ), true ) ) {
	$bridge_background = bridge_template_header_background();
}

if ( ! in_array( $bridge_background, array( 'solid', 'transparent' ), true ) ) {
	$bridge_background = (string) $bridge_header['background'];
}

$bridge_contrast = bridge_header_contrast( $bridge_background );

// Where the menu sits on the row it shares. The stacked layouts put it under
// the logo, so it follows the logo's alignment rather than opposing it.
$bridge_justify = array(
	'left'    => 'right',
	'centre'  => 'center',
	'two-row' => 'left',
	'hybrid'  => 'left',
	'burger-left' => 'left',
);
$bridge_justify = $bridge_justify[ $bridge_layout ] ?? 'right';

$bridge_classes = array(
	'bridge-header',
	'bridge-header--' . sanitize_html_class( $bridge_layout ),
	'bridge-header--' . sanitize_html_class( $bridge_background ),
	'bridge-header--contrast-' . sanitize_html_class( $bridge_contrast ),
	// Core's own class, so the header picks up root padding from the global
	// stylesheet and stays in step with the rest of the site's gutters.
	'has-global-padding',
);

// Left Burger is Hybrid without the locations dropdown, so it wears Hybrid's
// class too and every Hybrid rule in the stylesheet applies to it.
if ( 'burger-left' === $bridge_layout ) {
	$bridge_classes[] = 'bridge-header--hybrid';
}

if ( ! empty( $bridge_header['sticky'] ) ) {
	$bridge_classes[] = 'bridge-header--sticky';
	// Scrolled, this header sits on the site's own background rather than on
	// whatever it started over, which is a different logo. CSS cannot ask
	// whether a colour is light, so the answer is worked out here and travels
	// as a class the `is-scrolled` rules read.
	$bridge_classes[] = 'bridge-header--scrolled-contrast-' . bridge_header_scrolled_contrast();
}

if ( ! empty( $bridge_header['border'] ) ) {
	$bridge_classes[] = 'bridge-header--border';
}

// The border's companion, and independent of it: a bar may be drawn with an
// edge, with a lift, with both, or with neither. The stylesheet decides what
// the shadow is and when it is suppressed — see the Shadow section in
// blocks/_header.scss, which withholds it from a header standing on a hero.
if ( ! empty( $bridge_header['shadow'] ) ) {
	$bridge_classes[] = 'bridge-header--shadow';
}

/**
 * The accent, switched off.
 *
 * A class rather than a value, because the two things that have to change are
 * both declared on `.wp-block-navigation` — the marker's colour and its 5px
 * height — and that element is inside this one. A custom property published
 * here under either name is shadowed by the stylesheet's own declaration
 * before anything reads it, which is the same trap the nav colours above go
 * round by being read *by* those declarations rather than replacing them. A
 * height has no such indirection to borrow, so the answer is a class and one
 * rule that outranks the block it is overriding. See the Nav accent section in
 * components/_primary-nav.scss.
 *
 * Named for what it takes away rather than for the setting, so the default —
 * the accent drawn, which is every site that has never opened the control —
 * is the header wearing no class at all.
 */
if ( empty( $bridge_header['nav']['accentEnabled'] ) ) {
	$bridge_classes[] = 'bridge-header--no-nav-accent';
}

// Published on the element rather than :root so the values travel with the
// markup — the editor canvas renders this block without ever running the
// theme's front-end enqueue hooks.
$bridge_solid = sprintf( 'var(--wp--preset--color--%s)', sanitize_key( (string) $bridge_header['backgroundColor'] ) );

// The dropdown panel opens flush against the header and reads as part of it,
// so it is given the header's own ground rather than a surface of its own.
// A transparent header has no ground to lend — it is borrowing a photograph —
// so the panel falls back to whichever half of the palette the header's text
// was already chosen against, which is the one combination guaranteed to stay
// readable when the image underneath is unknowable.
$bridge_menu_bg = 'transparent' === $bridge_background
	? ( 'light' === $bridge_contrast ? 'var(--wp--preset--color--text)' : 'var(--wp--preset--color--background)' )
	: $bridge_solid;

// The mobile panel is the brand's first colour and its call to action the
// accent, so the one row in the sheet that is an action is the one row not
// painted in the sheet's own colour — and it is painted in the colour this
// theme uses nowhere except to say "here". The type on each is whichever half
// of the palette that ground can carry, worked out here — the same way the
// header decides its own contrast — because CSS cannot ask whether a colour is
// light, and a menu whose labels have gone invisible is worse than one that
// ignored the brand. The accent is the more likely of the two to be a light
// colour, which is the whole reason that question is asked rather than assumed.
$bridge_palette   = bridge_get_tokens()['brand']['palette'];
$bridge_panel_hex = (string) ( $bridge_palette['primary']['color'] ?? '#0f172a' );
$bridge_panel_fg  = bridge_is_light_color( $bridge_panel_hex ) ? 'text' : 'background';

// The call to action's colours: a complete scheme, not just the fill chosen in
// Theme Options. The header is a ground the Buttons tab cannot list, so
// bridge_header_button_scheme() measures the chosen fill against whatever the
// header is actually standing on and derives the rest — label, border, hover
// pair and focus ring — through the same arithmetic as every other button.
$bridge_cta_scheme = bridge_header_button_scheme( $bridge_background, $bridge_contrast );

/**
 * The three colours the menu bar paints, and the labels they can carry.
 *
 * Named palette colours rather than the tints of `currentcolor` these used to
 * mix. That mix followed the header's own contrast for free — it darkened off
 * a light bar and lightened off a dark one from one declaration — and a chosen
 * colour does not, so a light rollover under a transparent header's white
 * labels would be a block with nothing readable on it. The foreground is
 * therefore worked out here for each, the same way the mobile panel's is:
 * whichever half of the palette that ground can carry, asked rather than
 * assumed, because CSS cannot ask whether a colour is light.
 *
 * The marker needs no foreground — it is a 5px bar, not a surface.
 *
 * Published as `--bridge-nav-drop-*` and `--bridge-nav-accent` rather than
 * under the names the stylesheet uses for the same things. `--bridge-nav-tint`,
 * `--bridge-nav-child-bg` and `--bridge-nav-marker` are all declared on
 * `.wp-block-navigation`, which is inside this element — so a value handed down
 * from here under one of those names is shadowed by the stylesheet's own
 * declaration before anything reads it, and the setting silently does nothing.
 * These names are read *by* those declarations instead, which is the only way
 * round a custom property that is redeclared closer to its consumer.
 */
$bridge_nav_colors = $bridge_header['nav'];

$bridge_nav_ground = static function ( string $slug ) use ( $bridge_palette ): array {
	$hex = (string) ( $bridge_palette[ $slug ]['color'] ?? '#f5f5f4' );

	return array(
		sprintf( 'var(--wp--preset--color--%s)', sanitize_key( $slug ) ),
		sprintf( 'var(--wp--preset--color--%s)', bridge_is_light_color( $hex ) ? 'text' : 'background' ),
	);
};

list( $bridge_rollover_bg, $bridge_rollover_fg ) = $bridge_nav_ground( (string) $bridge_nav_colors['rollover'] );

list( $bridge_child_bg, $bridge_child_fg )       = $bridge_nav_ground( (string) $bridge_nav_colors['child'] );

/**
 * The top bar's ground, and the labels it can carry.
 *
 * Through the same helper as the menu colours, for the same reason: the strip
 * is now a named palette colour rather than a tint of whatever was behind it,
 * and a named colour does not follow the header's contrast on its own. The
 * foreground is asked for rather than assumed — a Primary strip under a header
 * whose text is dark would otherwise be dark labels on a dark band.
 *
 * Over a hero, neither half is the setting's. A transparent header is borrowing
 * a photograph, and a palette colour painted across the top of one is the
 * overlay broken in exactly the place it is most visible — so the strip's own
 * colour does nothing on the Landing Page template, which is what its help text
 * says.
 *
 * What it takes instead is a wash of black — see `.bridge-header--transparent`
 * in blocks/_header.scss, which paints it. That lives in the stylesheet and not
 * here on purpose: it is the one ground in this header that is not a colour
 * from the palette, because the thing underneath is not either, so there is no
 * value for an operator to set and nothing for this file to work out. A rule
 * keyed on the class the header is already wearing says it in one line and
 * cannot be lost on the way through a custom property.
 *
 * So this clears the strip's own colour, which is all it was ever doing here,
 * and leaves the labels on `inherit` — the header's own contrast, light on a
 * transparent header unless an operator has deliberately said otherwise, and
 * light is what the wash is built to carry.
 */
list( $bridge_top_bg, $bridge_top_fg ) = $bridge_nav_ground( (string) $bridge_header['topBarColor'] );

if ( 'transparent' === $bridge_background ) {
	$bridge_top_bg = 'transparent';
	$bridge_top_fg = 'inherit';
}

/**
 * What the strip lights up in, and what its dropdown is painted: nothing, here.
 *
 * The strip used to work out a pair of its own — the slug that contrasts with
 * whatever the band was painted, on the grounds that a bar with its own ground
 * deserves its own rollover. Which is true of the ground and false of the menu.
 * It left the site with two sets of menu colours stacked one above the other,
 * and an operator who changed the Nav settings watched the row below the strip
 * change while the strip stayed as it was.
 *
 * The strip's menu is a menu, so it lights up in the Nav rollover colour and
 * its panels are painted the Nav child colour, both already published on the
 * header for the bar below. The stylesheet stopped shadowing those names on
 * `.bridge-header__top`, so they reach the strip by cascade and the two menus
 * cannot drift apart. See `.bridge-header__top` in blocks/_header.scss.
 */

/**
 * A row inside the dropdown, under the pointer.
 *
 * A step off the panel's own colour rather than a tint of `currentcolor` over
 * it. The tint was right while the panel was itself a mix — one idea at two
 * depths — and became the wrong thing the moment the panel started taking a
 * palette colour by name: 20% of the panel's text on nothing is a translucent
 * grey, which is a colour from no part of the design system, sitting on a
 * surface that is.
 *
 * Shaded rather than mixed, so it follows the panel in whichever direction
 * that panel can be followed — a light Surface darkens under the pointer, a
 * Primary one lightens — and so it is a real hex the same way every other
 * hover in the theme is.
 */
$bridge_child_hover = bridge_shade_hex(
	(string) ( $bridge_palette[ (string) $bridge_nav_colors['child'] ]['color'] ?? '#f5f5f4' ),
	0.08
);

$bridge_nav_marker = sprintf(
	'var(--wp--preset--color--%s)',
	sanitize_key( (string) $bridge_nav_colors['accent'] )
);

/**
 * The phone item's ground, and the label it can carry.
 *
 * The one item in the strip that is an action rather than a link, and the brief
 * for it is a ground that contrasts with the strip. It takes the same accent
 * the tab marker does — the brand's mark in this header, and already an
 * operator's choice — through the same helper every other named ground here
 * goes through, so the number comes out dark on a pale accent and light on a
 * deep one without the strip's own colour being consulted.
 *
 * It stays the accent whatever the strip is painted, including the case where
 * the strip is painted the accent too: two settings agreeing is a decision
 * somebody made, and the alternative — quietly substituting a third colour when
 * they match — is a header that changes colour when you change something else.
 */
list( $bridge_phone_bg, $bridge_phone_fg ) = $bridge_nav_ground( (string) $bridge_nav_colors['accent'] );

/**
 * The call to action in the mobile panel, which is a different button.
 *
 * The panel is painted in the brand's first colour, and the one row in that
 * sheet that is an action is the one row not painted in the sheet's own
 * colour — so it takes the accent, and it takes it whatever the header's own
 * call to action was set to. That used to be a hard-coded value here and
 * became a setting; following the setting was the mistake. An operator whose
 * header button is Primary got a Primary row on a Primary panel, which is not
 * a quiet call to action but an invisible one.
 *
 * Through bridge_button_scheme() rather than named straight, so the label is
 * picked by ratio against the accent the same way every other button's is
 * — an accent light enough to need dark text gets it.
 *
 * Two values used of the nine: the row is a flat band with a label, with no
 * boundary to draw and no hover fill to arrive.
 */
$bridge_panel_cta = bridge_button_scheme(
	(string) ( $bridge_palette['accent']['color'] ?? '#f59e0b' ),
	$bridge_panel_hex,
	sprintf( '#%s', ltrim( (string) ( $bridge_palette[ $bridge_panel_fg ]['color'] ?? '#ffffff' ), '#' ) ),
	(float) ( bridge_button_skins()[ bridge_get_tokens()['buttons']['skin'] ]['fill'] ?? 0.12 ),
	array(
		(string) ( $bridge_palette['background']['color'] ?? '#ffffff' ),
		(string) ( $bridge_palette['text']['color'] ?? '#000000' ),
	)
);

$bridge_style = sprintf(
	'--bridge-header-logo-height:%dpx;--bridge-header-padding:%s;--bridge-header-bg:%s;--bridge-header-top-bg:%s;--bridge-header-top-fg:%s;--bridge-header-menu-bg:%s;--bridge-nav-panel-bg:%s;--bridge-nav-panel-fg:%s;--bridge-nav-cta-bg:%s;--bridge-nav-cta-fg:%s;--bridge-nav-rollover-bg:%s;--bridge-nav-rollover-fg:%s;--bridge-nav-drop-bg:%s;--bridge-nav-drop-fg:%s;--bridge-nav-drop-hover-bg:%s;--bridge-nav-accent:%s;--bridge-nav-phone-bg:%s;--bridge-nav-phone-fg:%s;',
	(int) $bridge_header['logo']['height'],
	bridge_header_padding_block( (int) $bridge_header['paddingBlock'] ),
	'transparent' === $bridge_background ? 'transparent' : $bridge_solid,
	$bridge_top_bg,
	$bridge_top_fg,
	$bridge_menu_bg,
	'var(--wp--preset--color--primary)',
	sprintf( 'var(--wp--preset--color--%s)', $bridge_panel_fg ),
	$bridge_panel_cta['bg'],
	$bridge_panel_cta['fg'],
	$bridge_rollover_bg,
	$bridge_rollover_fg,
	$bridge_child_bg,
	$bridge_child_fg,
	$bridge_child_hover,
	$bridge_nav_marker,
	$bridge_phone_bg,
	$bridge_phone_fg
);

// The menus' weight, from Theme Options. Written only when it differs from the
// 500 the stylesheet already declares on the header, so a site that has never
// touched the setting renders exactly the markup it did before it existed.
$bridge_nav_weight = (string) ( $bridge_header['nav']['weight'] ?? '500' );

if ( '500' !== $bridge_nav_weight ) {
	$bridge_style .= sprintf( '--bridge-nav-weight:%d;', (int) $bridge_nav_weight );
}

// The call to action at the menu's own size, for a button skin that sets a
// label size (Rounded): there the skin's size would otherwise stand a step
// apart from the row of links beside it. Other skins publish nothing here and
// keep the button exactly as it was.
$bridge_skins = bridge_button_skins();
$bridge_skin  = $bridge_skins[ (string) ( bridge_get_tokens()['buttons']['skin'] ?? '' ) ] ?? array();

if ( ! empty( $bridge_skin['fontSize'] ) ) {
	$bridge_style .= sprintf(
		'--bridge-header-cta-size:var(--wp--preset--font-size--%s);',
		sanitize_key( (string) ( $bridge_header['nav']['fontSize'] ?? 'small' ) )
	);
}

/**
 * On an overlaying header, the second answer and the script that chooses.
 *
 * The resting scheme is the dark-backdrop one, because that is what the header
 * already assumes a hero is and what the page paints before any measuring has
 * happened. The alternative rides along beside it for the two states that mean
 * the thing behind the button is light: a bright hero, which
 * header-cta-backdrop.js measures, and a sticky bar that has scrolled solid,
 * which the stylesheet knows on its own.
 *
 * Enqueued here rather than declared as the block's `viewScript`, because the
 * header renders on every page and this is only ever needed on the templates
 * that overlay one.
 */
$bridge_cta_alt = '';

if ( 'transparent' === $bridge_background ) {
	$bridge_cta_schemes = bridge_header_cta_schemes();
	$bridge_cta_scheme  = $bridge_cta_schemes['dark'];
	$bridge_light       = $bridge_cta_schemes['light'];

	$bridge_cta_alt = sprintf(
		'--bridge-cta-alt-bg:%s;--bridge-cta-alt-fg:%s;--bridge-cta-alt-hover-bg:%s;'
			. '--bridge-cta-alt-hover-fg:%s;--bridge-cta-alt-border:%s;'
			. '--bridge-cta-alt-hover-border:%s;--bridge-cta-alt-ring:%s;',
		$bridge_light['bg'],
		$bridge_light['fg'],
		$bridge_light['hoverBg'],
		$bridge_light['hoverFg'],
		$bridge_light['border'],
		$bridge_light['hoverBorder'],
		$bridge_light['ring']
	);

	wp_enqueue_script( 'bridge-header-cta-backdrop' );
}

/**
 * The button's scheme, on the button's own wrapper.
 *
 * Named `--bridge-cta-*` and mapped onto the shared `--bridge-button-*` hooks
 * by the stylesheet, rather than written straight onto those hooks here.
 *
 * That indirection is the whole point. This is a `style` attribute, and an
 * inline declaration beats every stylesheet rule that is not `!important` —
 * so a rule swapping the button to its other scheme, whether because the page
 * measured a bright hero or because a sticky bar has scrolled solid, could
 * never win against a value written here. Both rules existed and neither did
 * anything. Handing the stylesheet raw values under names nothing else reads
 * leaves it in charge of which set is live.
 */
$bridge_cta_style = sprintf(
	'--bridge-cta-bg:%s;--bridge-cta-fg:%s;--bridge-cta-hover-bg:%s;--bridge-cta-hover-fg:%s;'
		. '--bridge-cta-border:%s;--bridge-cta-hover-border:%s;--bridge-cta-ghost:%s;'
		. '--bridge-cta-ghost-hover:%s;--bridge-cta-ring:%s;',
	$bridge_cta_scheme['bg'],
	$bridge_cta_scheme['fg'],
	$bridge_cta_scheme['hoverBg'],
	$bridge_cta_scheme['hoverFg'],
	$bridge_cta_scheme['border'],
	$bridge_cta_scheme['hoverBorder'],
	$bridge_cta_scheme['ghost'],
	$bridge_cta_scheme['ghostHover'],
	$bridge_cta_scheme['ring']
) . $bridge_cta_alt;

// The label colour, when Theme Options names one rather than leaving it to
// the contrast arithmetic. Appended after the computed values, so in the one
// style attribute the later declaration is the one that counts — at rest, on
// hover, and against a light hero on a landing page alike. Auto adds nothing.
$bridge_cta_text = (string) ( $bridge_header['cta']['textColor'] ?? '' );

if ( '' !== $bridge_cta_text ) {
	$bridge_cta_text   = sprintf( 'var(--wp--preset--color--%s)', sanitize_key( $bridge_cta_text ) );
	$bridge_cta_style .= sprintf(
		'--bridge-cta-fg:%1$s;--bridge-cta-hover-fg:%1$s;--bridge-cta-alt-fg:%1$s;--bridge-cta-alt-hover-fg:%1$s;',
		$bridge_cta_text
	);
}

$bridge_logo = bridge_header_logo( $bridge_header, $bridge_background );
// Left Burger shares all of Hybrid's markup; it only leaves out the
// locations dropdown (see below).
$bridge_hybrid = in_array( $bridge_layout, array( 'hybrid', 'burger-left' ), true );

// The primary menu's size is a Theme Options choice; the top bar below keeps
// its own fixed `small`.
$bridge_nav_size = array( 'fontSize' => (string) ( $bridge_header['nav']['fontSize'] ?? 'small' ) );

/**
 * The Hybrid layout's menu button.
 *
 * Every other layout has one navigation that is a bar on a wide screen and a
 * panel on a narrow one. Hybrid shows both at once — the button at the start of
 * the row and the bar after the logo — so the menu is rendered twice, and this
 * is the copy that is always the panel: core's own "always" overlay, which is
 * the same button and dialog the other layouts collapse into, at every width.
 *
 * It is this copy, not the bar, that everything below appends to — the call to
 * action, the strip's rows and the search — because the panel is the one menu
 * a phone has and the bar beside the logo is hidden there. `bridge-nav--burger`
 * is what keeps the menu-bar rules off it: see the Hybrid section in
 * blocks/_header.scss.
 */
/*
 * Which menu the button opens is its own setting, so the panel can hold the
 * whole site while the bar keeps to a handful of links. Unset — or set to a
 * menu that has since been deleted — it is the main menu again.
 *
 * Both copies are named for what they are. Left to core, they would share the
 * menu's title and the second would be announced as "<title> 2" — and when they
 * are the same menu, a screen reader lists one navigation twice with nothing
 * to tell them apart. Only Hybrid passes a name; every other layout keeps the
 * name core gives it.
 */
$bridge_burger_menu = bridge_header_menu_id( 'burger' );

if ( $bridge_burger_menu <= 0 ) {
	$bridge_burger_menu = bridge_header_menu_id( 'primary' );
}

$bridge_nav = $bridge_hybrid
	? bridge_header_nav(
		$bridge_burger_menu,
		$bridge_justify,
		array_merge(
			$bridge_nav_size,
			array(
				'className'   => 'bridge-nav bridge-nav--primary bridge-nav--burger',
				'overlayMenu' => 'always',
				'ariaLabel'   => __( 'Full menu', 'bridge' ),
			)
		)
	)
	: bridge_header_nav(
		bridge_header_menu_id( 'primary' ),
		$bridge_justify,
		$bridge_nav_size
	);

// And the bar itself: the menu's own items and nothing else, never a panel.
// The button beside it already opens the full menu, so where the bar runs out
// of room it is simply hidden rather than collapsed into a second panel.
$bridge_inline_nav = '';

if ( $bridge_hybrid ) {
	$bridge_inline_nav = bridge_header_nav(
		bridge_header_menu_id( 'primary' ),
		'left',
		array_merge(
			$bridge_nav_size,
			array(
				'className'   => 'bridge-nav bridge-nav--primary bridge-nav--inline',
				'overlayMenu' => 'never',
				'ariaLabel'   => __( 'Main menu', 'bridge' ),
			)
		)
	);
}

// The top bar renders only once it has a menu: an empty strip is worse than
// no strip. The call to action is not part of it — there is one button, and
// its home is beside the menu.
$bridge_top = 0;
if ( ! empty( $bridge_header['topBar'] ) ) {
	$bridge_top = bridge_header_menu_id( 'utility' );
}

/**
 * The phone number, as the last item of the strip.
 *
 * Three things have to be true, and they are three different questions: the
 * operator asked for it (Theme Options), the site has a number to show (Site
 * Options, a different screen), and there is a strip to put it in. The last is
 * why this is not simply the setting — the bar renders only with a menu, and a
 * number alone is not a menu.
 */
$bridge_phone = ! empty( $bridge_header['topBarPhone'] )
	&& $bridge_top > 0
	&& '' !== bridge_header_phone();

/**
 * The strip, rendered here rather than in the markup below.
 *
 * It is needed twice — as itself, and as rows borrowed by the mobile panel —
 * and the phone has to be appended before either, so that both copies end on
 * the same item.
 */
$bridge_top_nav = '';

if ( $bridge_top > 0 ) {
	$bridge_top_nav = bridge_header_nav(
		$bridge_top,
		'left',
		array(
			'className'   => 'bridge-nav bridge-nav--utility',
			'overlayMenu' => 'never',
			'fontSize'    => 'small',
		)
	);

	if ( $bridge_phone ) {
		$bridge_top_nav = bridge_header_nav_append( $bridge_top_nav, bridge_header_phone_item() );
	}
}

// The search field belongs to this instance of the header — the editor can
// render the block twice on one screen — so the button and the panel it
// controls are tied together by an id nothing else can collide with.
$bridge_search    = ! empty( $bridge_header['search'] );
$bridge_search_id = wp_unique_id( 'bridge-header-search-' );

/**
 * The one page that opens with the panel already down.
 *
 * A visitor on a results page has just searched, and the commonest next thing
 * they do is search again — so the field they would have to go looking for is
 * put in front of them, holding the term they used. Everywhere else the panel
 * stays shut, because everywhere else the field is not what the page is about.
 *
 * Decided here rather than by header.js so the panel is open in the first
 * paint: a script that opened it afterwards would drop the results down the
 * page a moment after the visitor started reading them. The three things that
 * make it open — the class the stylesheet reads, the button's state, and the
 * `hidden` attribute coming off — are all set below from this one answer, so
 * the markup that arrives is already the state header.js would have produced.
 *
 * `is_search()` is false in the editor's REST preview, which is the honest
 * answer there: the canvas is not a results page, and a header drawn with its
 * search open would be showing an operator a state their site is not in.
 */
$bridge_search_open = $bridge_search && is_search();

$bridge_cta   = $bridge_header['cta'];
$bridge_label = trim( (string) $bridge_cta['label'] );
$bridge_url   = (string) $bridge_cta['url'];
$bridge_button = ! empty( $bridge_cta['enabled'] ) && '' !== $bridge_label && '' !== $bridge_url;

// The same button, once more, as the last row of the mobile menu — the panel
// is a dialog and the header's copy sits outside it, so on a phone the call to
// action is either in the list or nowhere. Only one of the two is ever on
// screen: the header hides its own below 600px and the stylesheet hides this
// one above 599px.
if ( $bridge_button ) {
	$bridge_nav = bridge_header_nav_cta( $bridge_nav, $bridge_label, $bridge_url );
}

/**
 * The locations dropdown, beside the call to action.
 *
 * Switched on in Theme Options and filled from a menu chosen there; with the
 * switch off, no menu, or a menu with no links, nothing is drawn at all — the
 * same rule as the top bar. Its links are also copied into the mobile panel,
 * straight after the call to action, because the row it sits in is not on a
 * phone's screen.
 */
$bridge_locations       = '';
$bridge_locations_label = trim( (string) ( $bridge_header['locations']['label'] ?? '' ) );

if ( '' === $bridge_locations_label ) {
	$bridge_locations_label = __( 'Locations', 'bridge' );
}

// Left Burger never has the dropdown, whatever the switch says.
if ( 'burger-left' !== $bridge_layout && ! empty( $bridge_header['locations']['enabled'] ) ) {
	// From the Site Options locations when the source says so; from the menu
	// otherwise, which is what every site did before there was a choice.
	$bridge_location_links = ( 'site' === ( $bridge_header['locations']['source'] ?? 'menu' ) && function_exists( 'bridge_site_locations_links' ) )
		? bridge_site_locations_links()
		: bridge_header_locations_links( bridge_header_menu_id( 'locations' ) );
	$bridge_locations      = bridge_header_locations_dropdown( $bridge_location_links, $bridge_locations_label );
	$bridge_nav            = bridge_header_nav_append(
		$bridge_nav,
		bridge_header_locations_items( $bridge_location_links, $bridge_locations_label )
	);
}

/**
 * The strip's rows, and the phone, as the bottom of the mobile panel.
 *
 * The panel is the only menu a phone has, and the strip is not in it: it is
 * drawn above the header, outside the dialog core opens, so on a phone its
 * links are on screen but the panel covering them is what the visitor is
 * reading. Copied in below the call to action — the order is the order of
 * importance, the site's own action first — and marked so the stylesheet can
 * hide the copies in the menu bar, where the strip itself is already showing.
 *
 * The phone is appended after them rather than taken along with them, so it is
 * the last row of the panel whatever the strip's menu holds. It is the same
 * item as the strip's, rendered a second time: exactly one of the two is ever
 * displayed, so nothing is announced twice.
 */
if ( '' !== $bridge_top_nav ) {
	$bridge_nav = bridge_header_nav_append(
		$bridge_nav,
		bridge_header_nav_extras( bridge_header_nav_items( $bridge_top_nav ) )
	);
}

// The search field, as the very last row of the mobile panel — where the menu
// is a single button the header's own search icon is hidden, so this is the
// search on a phone. See bridge_header_nav_search().
if ( $bridge_search ) {
	$bridge_nav = bridge_header_nav_append( $bridge_nav, bridge_header_nav_search( $bridge_search_id ) );
}

// The same class header.js toggles, written into the markup instead. The
// stylesheet has one rule for an open panel and does not care which of the two
// put the class there.
if ( $bridge_search_open ) {
	$bridge_classes[] = 'is-search-open';
}

$bridge_wrapper = get_block_wrapper_attributes(
	array(
		'class' => implode( ' ', $bridge_classes ),
		'style' => $bridge_style,
	)
);

// The two arrangements differ only in whether the logo and the menu share a
// row or stack; everything inside them is identical.
$bridge_body_class = in_array( $bridge_layout, array( 'left', 'hybrid', 'burger-left' ), true ) ? 'bridge-header__row' : 'bridge-header__stack';

?>
<div <?php echo $bridge_wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped — built by core. ?>>
	<?php if ( '' !== $bridge_top_nav ) : ?>
		<div class="bridge-header__top">
			<div class="bridge-header__inner bridge-header__top-inner">
				<?php echo $bridge_top_nav; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped — rendered by core, with the phone item escaped where it is built. ?>
			</div>
		</div>
	<?php endif; ?>

	<div class="bridge-header__inner <?php echo esc_attr( $bridge_body_class ); ?>">
		<?php if ( $bridge_hybrid ) : ?>
			<div class="bridge-header__start">
				<?php echo $bridge_nav; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped — rendered by core. ?>
				<?php echo $bridge_logo; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped — escaped at build. ?>
				<?php echo $bridge_inline_nav; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped — rendered by core. ?>
			</div>
		<?php else : ?>
			<?php echo $bridge_logo; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped — escaped at build. ?>
		<?php endif; ?>

		<div class="bridge-header__end">
			<?php
			if ( ! $bridge_hybrid ) {
				echo $bridge_nav; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped — rendered by core.
			}
			?>

			<?php if ( $bridge_search ) : ?>
				<button
					class="bridge-header__search-toggle"
					type="button"
					aria-expanded="<?php echo $bridge_search_open ? 'true' : 'false'; ?>"
					aria-controls="<?php echo esc_attr( $bridge_search_id ); ?>"
				>
					<?php echo bridge_render_icon( 'search' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped — built from the compiled icon library. ?>
					<span class="screen-reader-text"><?php esc_html_e( 'Search', 'bridge' ); ?></span>
				</button>
			<?php endif; ?>

			<?php if ( '' !== $bridge_locations ) : ?>
				<?php echo $bridge_locations; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped — escaped where it is built. ?>
			<?php endif; ?>

			<?php if ( $bridge_button ) : ?>
				<div class="bridge-header__cta" style="<?php echo esc_attr( $bridge_cta_style ); ?>">
					<a class="wp-element-button" href="<?php echo esc_url( $bridge_url ); ?>">
						<?php echo esc_html( $bridge_label ); ?>
					</a>
				</div>
			<?php endif; ?>
		</div>
	</div>

	<?php if ( $bridge_search ) : ?>
		<?php
		// A sibling of the header's row rather than a child of it: the panel is
		// a full-width band under the whole header, and it is in the flow, so
		// opening it moves the page down instead of covering the top of it.
		//
		// `hidden` rather than a class: with JavaScript off the panel is never
		// opened, and a field a visitor can tab into but not see is worse than
		// no field. header.js takes the attribute off as soon as it runs, and
		// the closed state after that is the stylesheet's.
		//
		// The results page is the exception, and it is the case that proves the
		// rule: there the panel is open from the first paint, so the attribute
		// would be hiding a field the page is deliberately showing — and it
		// stays off with JavaScript disabled, which is the one configuration
		// where a visitor can still search without a script to open anything.
		?>
		<div class="bridge-header__search-panel" id="<?php echo esc_attr( $bridge_search_id ); ?>" <?php echo $bridge_search_open ? '' : 'hidden'; ?>>
			<div class="bridge-header__search-panel-inner">
				<div class="bridge-header__inner">
					<form role="search" method="get" class="bridge-header__search-form" action="<?php echo esc_url( home_url( '/' ) ); ?>">
						<label class="screen-reader-text" for="<?php echo esc_attr( $bridge_search_id . '-field' ); ?>">
							<?php esc_html_e( 'Search this site', 'bridge' ); ?>
						</label>
						<div class="bridge-header__search-control">
							<?php echo bridge_render_icon( 'search' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped — built from the compiled icon library. ?>
							<input
								class="bridge-header__search-field"
								id="<?php echo esc_attr( $bridge_search_id . '-field' ); ?>"
								type="search"
								name="s"
								<?php
								// `false` because the escaping is done on the
								// next line. `get_search_query()` runs esc_attr()
								// itself by default, and the two together turn a
								// search for `A & B` into a field reading
								// `A &amp; B` — visible on the results page,
								// where this field is open and holding the term.
								?>
								value="<?php echo esc_attr( get_search_query( false ) ); ?>"
								placeholder="<?php esc_attr_e( 'Search…', 'bridge' ); ?>"
							/>
						</div>
						<button class="bridge-header__search-submit" type="submit">
							<?php esc_html_e( 'Search', 'bridge' ); ?>
						</button>
					</form>
				</div>
			</div>
		</div>
	<?php endif; ?>
</div>
