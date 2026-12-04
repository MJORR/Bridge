<?php
/**
 * Server-side render for `bridge/footer`.
 *
 * Four columns and a line under them:
 *
 *   1  The logo, the site's short description, and the brand strapline.
 *   2  The Explore menu.
 *   3  The Services menu.
 *   4  Get in touch — the address, the phone number and the social accounts.
 *   —  A bottom row: the copyright on the left, the Legal menu on the right.
 *
 * The legal links are in that bottom row rather than in a column of their own,
 * which is where they were. A privacy policy is not a destination anybody goes
 * looking for in a list of five; it is small print, and small print belongs on
 * the small-print line beside the copyright it keeps company with.
 *
 * Two wrappers, not one. The footer's ground — and the shade the copyright row
 * is allowed to wear — has to reach the window, while the words in it line up
 * with the rest of the page. So the coloured band is the outer element and the
 * gutter and the wide container live on the rows inside it: `__inner` and
 * `__legal-inner` are drawn by the same container mixin every wide section
 * band uses, which is what puts the logo on the same line as the content of
 * the section above it. Putting the padding on the outer element instead —
 * which is what this did — aligned the footer to the window rather than to
 * the page, so the logo sat a couple of hundred pixels to the left of
 * everything else.
 *
 * Every part of it is conditional, and independently so. Columns 2 and 3
 * render only when a menu is chosen for them; column 4 renders only when Site
 * Options holds something to put in it; the strapline and the description are
 * each drawn only when they exist. A heading with nothing under it is worse
 * than a three-column footer, and on a site that has filled none of this in
 * the footer is still a logo and a copyright line — which is a footer.
 *
 * The background image, when there is one, is painted on the outer element
 * rather than on either row — it runs the full height of the footer and
 * continues behind the copyright strip, which is the one part of the band that
 * has a colour of its own to sit over it.
 *
 * The layout is CSS grid, not core/columns: the widths differ between the
 * identity column, the two link columns and the contact column, and the whole
 * thing stacks on a phone. Expressing that as nested column blocks would put a
 * design decision into markup an operator can break by dragging.
 *
 * A <div>, not a <footer>. Every template includes this through
 * `wp:template-part {"slug":"footer","tagName":"footer"}`, so the landmark
 * element is already there — emitting another here would nest a contentinfo
 * inside a contentinfo, which is invalid and announces the region twice. Same
 * arrangement as the header block.
 *
 * @package Bridge
 *
 * @var array    $attributes Block attributes (none).
 * @var string   $content    Inner block HTML (none).
 * @var WP_Block $block      Parsed block instance.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$bridge_tokens   = bridge_get_tokens();
$bridge_footer   = $bridge_tokens['footer'];
$bridge_header   = $bridge_tokens['header'];
$bridge_contrast = bridge_footer_contrast();

$bridge_explore  = bridge_footer_menu_id( 'explore' );
$bridge_services = bridge_footer_menu_id( 'services' );
$bridge_legal    = bridge_footer_menu_id( 'legal' );

$bridge_description = bridge_footer_description();
$bridge_tagline     = bridge_footer_tagline();

// Hybrid is Columns with a different last column: big social icons and a
// button, where Columns has the labelled contact rows under a heading. The
// other three columns and the bottom row are the same.
$bridge_hybrid = 'hybrid' === ( $bridge_footer['style'] ?? '' );

if ( $bridge_hybrid ) {
	$bridge_social  = bridge_footer_social_icons();
	$bridge_cta     = bridge_footer_cta();
	$bridge_contact = '';
} else {
	$bridge_social  = bridge_footer_social();
	$bridge_cta     = '';
	$bridge_contact = bridge_footer_contact();
}

// One question asked once. The heading and the column both depend on there
// being something to put under it, and asking twice is how a heading ends up
// alone above nothing.
$bridge_has_contact = '' !== $bridge_contact || '' !== $bridge_social || '' !== $bridge_cta;

// The band along the bottom, if Site Options holds one. A class as well as the
// url, because the stylesheet has to know whether to paint a scrim at all —
// the gradient that keeps the words readable over the image has no business
// being drawn on a footer that has no image under it.
$bridge_image = bridge_footer_image();

$bridge_classes = array(
	'bridge-footer',
	'bridge-footer--columns',
	'bridge-footer--contrast-' . sanitize_html_class( $bridge_contrast ),
);

if ( '' !== $bridge_image ) {
	$bridge_classes[] = 'bridge-footer--has-image';
}

// Classes only when the setting differs from what every footer drew before
// it existed, so a legacy footer's markup is unchanged.
if ( $bridge_hybrid ) {
	$bridge_classes[] = 'bridge-footer--hybrid';
}

// Centred on a phone, where the footer is one column. Opt in, so a footer
// that never chose keeps its left edge.
if ( 'center-mobile' === ( $bridge_footer['align'] ?? 'left' ) ) {
	$bridge_classes[] = 'bridge-footer--align-center-mobile';
}

// A colour of its own for the copyright row. Class and properties only when
// one is chosen; without it the row is the shade of the footer it always was.
$bridge_legal_color = sanitize_key( (string) ( $bridge_footer['legalColor'] ?? '' ) );
$bridge_legal_hex   = '' !== $bridge_legal_color ? (string) ( $bridge_tokens['brand']['palette'][ $bridge_legal_color ]['color'] ?? '' ) : '';

if ( '' === $bridge_legal_hex ) {
	$bridge_legal_color = '';
}

if ( '' !== $bridge_legal_color ) {
	$bridge_classes[] = 'bridge-footer--legal-color';
}

if ( isset( $bridge_footer['legalBorder'] ) && ! $bridge_footer['legalBorder'] ) {
	$bridge_classes[] = 'bridge-footer--no-legal-border';
}

if ( isset( $bridge_footer['headingAccent'] ) && ! $bridge_footer['headingAccent'] ) {
	$bridge_classes[] = 'bridge-footer--no-heading-accent';
}

// The same class a skinned section wears, and the same rule paints it —
// components/_sections.scss grades whatever declares `--bridge-band-ground`,
// so a footer asking for the site's section gradient joins that rule rather
// than growing a second one that has to be kept in step with it.
if ( ! empty( $bridge_footer['gradient'] ) ) {
	$bridge_classes[] = 'has-band-gradient';
}

$bridge_slug = sanitize_key( (string) $bridge_footer['backgroundColor'] );

// The labels above the columns are drawn white — the plain white the links
// under them are, rather than a palette slug, so the label and its list read
// as one column instead of two colours.
//
// Only on a footer that is carrying light text. On a light ground the same
// declaration would be a heading painted its own background, so there it
// falls back to `currentcolor`, which is the one colour guaranteed to read on
// whatever the operator chose.
$bridge_label = 'light' === $bridge_contrast ? '#fff' : 'currentcolor';

// The logo's height, taken from the header's own setting rather than from a
// second control or a fixed value here. There is one wordmark and one answer
// to how big it should be drawn; a footer that sized it independently would be
// a site whose logo is two sizes, and the operator would have to keep them in
// step by eye. Theme Options → Templates has the slider, under the header,
// where the logos themselves are chosen.
//
// Published in px because that is the unit the control is calibrated in — see
// the `logoHeight` constraint in inc/tokens.php.
$bridge_logo_height = max(1, (int) $bridge_header['logo']['height']);

// How far the copyright strip sits off the footer's own colour, as an overlay
// rather than a second palette colour: a negative setting lifts it towards
// white and a positive one presses it towards black, so one control covers
// both directions on any of the six grounds — and it lands on top of the
// gradient as readily as on a flat band.
$bridge_shade = (int) $bridge_footer['legalShade'];

// Published on the element rather than :root, because the editor canvas
// renders this block through a REST preview that never runs the theme's
// front-end enqueue hooks — a colour named in a stylesheet would resolve to
// nothing there.
$bridge_ground = sprintf(
	'--bridge-footer-bg: var(--wp--preset--color--%1$s);'
		. '--bridge-band-ground: var(--wp--preset--color--%1$s);'
		. '--bridge-footer-label: %2$s;'
		. '--bridge-footer-legal-ink: %3$s;'
		. '--bridge-footer-legal-shade: %4$d%%;'
		. '--bridge-footer-logo-height: %5$dpx;'
		. '%6$s',
	$bridge_slug,
	$bridge_label,
	$bridge_shade < 0 ? '#fff' : '#000',
	abs( $bridge_shade ),
	$bridge_logo_height,
	// Declared only when there is one. An empty `url()` is not "no image": it
	// is an invalid value that some browsers resolve against the current
	// document, which sends a second request for the page itself.
	'' !== $bridge_image ? '--bridge-footer-image: ' . $bridge_image . ';' : ''
);

// The row's own colour, and the text that reads on it — asked of the row's
// colour rather than the footer's, since the two can differ in lightness.
if ( '' !== $bridge_legal_color ) {
	$bridge_ground .= sprintf(
		'--bridge-footer-legal-bg: var(--wp--preset--color--%1$s);--bridge-footer-legal-text: %2$s;',
		$bridge_legal_color,
		bridge_is_light_color( $bridge_legal_hex )
			? 'var(--wp--preset--color--text, #1f2937)'
			: 'var(--wp--preset--color--background, #fff)'
	);
}

// The site's mask shape behind the columns, set in Theme Options → Templates →
// Footer with the controls the section blocks have, and drawn by the same
// helper. On the body rather than the wrapper: the wrapper's `::before` is the
// background image, and the copyright row is a strip of its own the shape has
// no business crossing.
list( $bridge_mask_class, $bridge_mask_style ) = function_exists( 'bridge_band_mask' )
	? bridge_band_mask( $bridge_footer )
	: array( '', '' );

$bridge_wrapper = get_block_wrapper_attributes(
	array(
		'class' => implode( ' ', $bridge_classes ),
		'style' => $bridge_ground,
	)
);
?>
<div <?php echo $bridge_wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped — pre-escaped by core. ?>>
	<?php
	// The Hybrid footer's locations bar: the Site Options list, above the
	// columns. Drawn only when switched on and there is a location to show.
	if ( $bridge_hybrid && ! empty( $bridge_footer['locations']['enabled'] ) && function_exists( 'bridge_locations_list' ) ) {
		$bridge_loc_list = bridge_locations_list( bridge_site_locations(), ! empty( $bridge_footer['locations']['showAddress'] ) );

		if ( '' !== $bridge_loc_list ) {
			list( $bridge_loc_classes, $bridge_loc_style ) = bridge_locations_band( $bridge_footer['locations'] );

			// The block's stylesheet, which the footer is not a block page of.
			wp_enqueue_style( 'bridge-locations-style' );

			printf(
				'<div class="%1$s bridge-footer__locations"%2$s>%3$s</div>',
				esc_attr( $bridge_loc_classes ),
				'' !== $bridge_loc_style ? ' style="' . esc_attr( $bridge_loc_style ) . '"' : '',
				$bridge_loc_list // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped — built from escaped parts.
			);
		}
	}
	?>
	<div class="bridge-footer__body<?php echo esc_attr( $bridge_mask_class ); ?>"<?php echo '' !== $bridge_mask_style ? ' style="' . esc_attr( $bridge_mask_style ) . '"' : ''; ?>>
		<div class="bridge-footer__inner">
			<div class="bridge-footer__col bridge-footer__col--identity">
				<?php echo bridge_footer_logo(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped — built from escaped parts. ?>
				<?php echo $bridge_description; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped — built from escaped parts. ?>
				<?php echo $bridge_tagline; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped — built from escaped parts. ?>
			</div>

			<?php if ( $bridge_explore > 0 ) : ?>
				<div class="bridge-footer__col bridge-footer__col--menu">
					<?php
					// An h2, not a styled paragraph. These are the headings of a
					// landmark's sections, and a screen-reader user listing the
					// headings on a page should find "Explore" among them.
					?>
					<h2 class="bridge-footer__heading"><?php echo esc_html( bridge_footer_label( 'explore' ) ); ?></h2>
					<?php echo bridge_footer_nav( $bridge_explore, bridge_footer_label( 'explore' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped — core block output. ?>
				</div>
			<?php endif; ?>

			<?php if ( $bridge_services > 0 ) : ?>
				<div class="bridge-footer__col bridge-footer__col--menu">
					<h2 class="bridge-footer__heading"><?php echo esc_html( bridge_footer_label( 'services' ) ); ?></h2>
					<?php echo bridge_footer_nav( $bridge_services, bridge_footer_label( 'services' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped — core block output. ?>
				</div>
			<?php endif; ?>

			<?php if ( $bridge_hybrid && $bridge_has_contact ) : ?>
				<div class="bridge-footer__col bridge-footer__col--actions">
					<?php echo $bridge_social; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped — built from escaped parts. ?>
					<?php echo $bridge_cta; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped — built from escaped parts. ?>
				</div>
			<?php elseif ( $bridge_has_contact ) : ?>
				<div class="bridge-footer__col bridge-footer__col--contact">
					<h2 class="bridge-footer__heading"><?php echo esc_html( bridge_footer_label( 'contact' ) ); ?></h2>
					<?php echo $bridge_contact; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped — built from escaped parts. ?>
					<?php echo $bridge_social; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped — built from escaped parts. ?>
				</div>
			<?php endif; ?>
		</div>
	</div>

	<div class="bridge-footer__legal">
		<div class="bridge-footer__legal-inner">
			<p class="bridge-footer__copyright"><?php echo esc_html( bridge_footer_copyright() ); ?></p>
			<?php echo bridge_footer_nav( $bridge_legal, bridge_footer_label( 'legal' ), 'horizontal' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped — core block output. ?>
		</div>
	</div>
</div>
