<?php

/**
 * Bridge design tokens — storage, resolution and sanitisation.
 *
 * The token record is the single source of truth for the site's design
 * system. It is resolved from three layers, lowest priority first:
 *
 *   1. bridge_token_defaults()   Hardcoded, always complete. The theme still
 *                                works if every other layer is missing.
 *   2. design/tokens.json        Per-client seed, committed to the repo. Where
 *                                a Figma export lands.
 *   3. bridge_theme_options      What an operator saved in the admin.
 *
 * The resolved array is then sanitised into a guaranteed-complete, valid
 * structure — every consumer can read it without defensive checks.
 *
 * Nothing here knows about theme.json. Compilation lives in inc/theme-json.php.
 *
 * @package Bridge
 */

declare(strict_types=1);

if (! defined('ABSPATH')) {
	exit;
}

/**
 * Where operator-saved values live. Autoloaded — it is read on every request.
 */
define('BRIDGE_TOKENS_OPTION', 'bridge_theme_options');

/**
 * Fingerprint of the current token set, refreshed whenever tokens change.
 *
 * Not a cache-buster for dist/main.css — that file compiles no token values,
 * it only references the CSS custom properties WordPress prints inline. This
 * is a change signal for token-derived artefacts that arrive in later phases
 * (font preloads, the icon sprite) and for external cache purging.
 */
define('BRIDGE_TOKENS_VERSION_OPTION', 'bridge_tokens_version');

/**
 * The palette slugs the theme guarantees, in editor display order.
 *
 * Fixed by the theme, never by the client. Slugs are written into post content
 * as class names (`has-primary-color`, `has-surface-background-color`), so
 * renaming or removing one silently restyles every page that used it. Only the
 * hex and the display name are configurable.
 *
 * @return array<string, string> Slug => default display name.
 */
function bridge_palette_slugs(): array
{
	return array(
		'primary'    => 'Primary',
		'secondary'  => 'Secondary',
		// Added later than the others, for a third brand colour — a mid tone
		// a band can be painted in. A site that has never set it gets its own
		// Primary here (see bridge_sanitize_tokens()), so it changes nothing
		// until someone chooses a colour for it.
		'tertiary'   => 'Tertiary',
		'accent'     => 'Accent',
		'background' => 'Background',
		'surface'    => 'Surface',
		'text'       => 'Text',
	);
}

/**
 * The palette slug that contrasts with a given one.
 *
 * Which is a question about meaning, not about luminance. `bridge_is_light_color()`
 * can say whether two colours are far apart on one axis, and a site whose
 * Primary and Secondary are two shades of the same navy would fail that test
 * while still being the pair the brand was drawn with. So this is a stated map
 * rather than a measurement: the answer to "what is the other one" is a
 * decision the palette already encodes.
 *
 * The three pairs:
 *
 *   primary ↔ secondary   The brand's two voices. Whichever is the ground, the
 *                         other is the mark on it.
 *   background ↔ surface   The page and its near neighbour. A deliberately
 *                         quiet pair: a strip painted the page's own colour
 *                         should not light up in a brand colour under the
 *                         pointer — the top bar is the quietest thing in the
 *                         header and a rollover is not the place to stop being
 *                         quiet.
 *   accent → primary      Accent is a mark rather than a ground, so it has no
 *                         opposite number in the palette; it borrows the
 *                         brand's first colour.
 *   text → background     The strongest flip there is, and the only sensible
 *                         one: nothing contrasts with a near-black ground
 *                         except the page.
 *
 * @param string $slug A palette slug.
 * @return string Another palette slug, always one this palette has.
 */
function bridge_palette_contrast_slug(string $slug): string
{
	$pairs = array(
		'primary'    => 'secondary',
		'secondary'  => 'primary',
		// A ground, like Primary, but a mid tone that Secondary may not stand
		// out on. The page colour always does.
		'tertiary'   => 'background',
		'accent'     => 'primary',
		'background' => 'surface',
		'surface'    => 'background',
		'text'       => 'background',
	);

	return $pairs[$slug] ?? 'surface';
}

/**
 * A palette slug from untrusted input, or the fallback.
 *
 * The check is `is_string()` before the comparison rather than a cast after
 * it. A cast looks equivalent and is not: the options screen posts JSON, and
 * an array arriving where a slug belongs — a malformed request, an older
 * client, a hand-rolled REST call — makes `(string)` emit an "Array to string
 * conversion" warning before returning the useless value "Array". The
 * sanitiser's whole job is that nothing reaches the tokens except a value it
 * recognises, and a warning on the way to rejecting one is a bug in the
 * rejecting.
 *
 * @param mixed  $value    Candidate, from anywhere.
 * @param string $fallback Slug to use when the candidate is not one.
 * @return string A slug in bridge_palette_slugs().
 */
function bridge_pick_palette_slug($value, string $fallback): string
{
	if (! is_string($value) || ! isset(bridge_palette_slugs()[$value])) {
		return $fallback;
	}

	return $value;
}

/**
 * The hex a palette slug currently resolves to.
 *
 * Read from the token record rather than from the compiled global settings:
 * the tokens are the source, the palette in theme.json is a copy of them, and
 * a caller that wants to reason about a colour — pick a readable foreground
 * against it, most often — should ask the thing that decides rather than the
 * thing that was told.
 *
 * @param string $slug Palette slug.
 * @return string A `#rrggbb` value, or '' when the slug is not a theme colour.
 */
function bridge_palette_hex(string $slug): string
{
	$palette = bridge_get_tokens()['brand']['palette'];

	return isset($palette[$slug]['color']) ? (string) $palette[$slug]['color'] : '';
}

/**
 * The attachment id of the site's mask shape, or 0.
 *
 * Set in Theme Options → Templates, beside the logos, and stored on `brand`
 * rather than on any one region — see the note there.
 */
function bridge_mask_shape_id(): int
{
	return max(0, (int) (bridge_get_tokens()['brand']['maskShapeId'] ?? 0));
}

/**
 * The URL of the site's mask shape, or an empty string.
 *
 * Empty covers both "none chosen" and "chosen, then deleted from the media
 * library" — the caller has one thing to check, and either way there is no
 * shape to cut with, so the image renders whole.
 */
function bridge_mask_shape_url(): string
{
	$id = bridge_mask_shape_id();

	if ($id <= 0) {
		return '';
	}

	$url = wp_get_attachment_url($id);

	return is_string($url) ? $url : '';
}

/**
 * Spacing preset slugs generated by the theme's 7-step spacing scale.
 *
 * The step count is deliberately not configurable: WordPress derives these
 * slugs from it, and theme.json plus the SCSS layer reference them by name.
 * Changing the count would renumber every existing spacing choice.
 *
 * Cast back to strings: PHP turns the numeric keys of bridge_spacing_steps()
 * into integers, and the slugs are compared strictly against submitted values,
 * which arrive from REST as strings.
 *
 * @return string[]
 */
function bridge_spacing_slugs(): array
{
	return array_map('strval', array_keys(bridge_spacing_steps()));
}

/**
 * The spacing scale, slug to the name an operator sees.
 *
 * The slugs are numbers because WordPress derives them from the step count and
 * writes them into post content; the names are t-shirt sizes because "L" is a
 * thing a person can choose between and `spacing--70` is not. One scale, named
 * once, offered by every control that spends spacing — block gap, page side
 * padding, section padding — so a site can be tightened or opened up by moving
 * several settings through the same vocabulary.
 *
 * @return array<string, string> Slug => display name, smallest first.
 */
function bridge_spacing_steps(): array
{
	return array(
		'20' => 'XS',
		'30' => 'S',
		'40' => 'M',
		'50' => 'L',
		'60' => 'XL',
		'70' => '2XL',
		'80' => '3XL',
	);
}

/**
 * The grounds a card can sit on, and what it is painted when it does.
 *
 * A card has no single background, because the band behind it does not. The
 * four entries here are the four grounds this theme actually paints — the page
 * itself, and the three section skins — so "the card background" is four
 * colours an operator sets once, not one colour that is wrong on three of
 * them. A card resolves its own by inheriting `--bridge-card-bg`, which the
 * skin sets; the default is `light`.
 *
 * `ground` and `text` name the palette slugs the band wears, which is what
 * lets the options page draw each card on its real ground rather than on a
 * guess. They mirror bridge_section_skins() and have to stay in step with it.
 *
 * Deliberately *not* palette slugs of their own. Adding these to the palette
 * would put them in every colour picker in the editor, where a card colour is
 * not a thing anyone should be painting a paragraph with — and palette slugs
 * are written into post content as class names, so they could never be taken
 * back. These are read only by abstracts/_card.scss.
 *
 * The defaults are literals rather than derived from the palette: a card is a
 * step away from its ground in a direction only a designer can choose, and a
 * formula that lightened every ground by a fixed amount would be wrong on at
 * least one of them. They are a starting point, and every one is editable.
 *
 * @return array<string, array<string, string>>
 */
function bridge_card_grounds(): array
{
	return array(
		'light'   => array(
			'label'   => __('Light card', 'bridge'),
			'ground'  => 'background',
			'text'    => 'text',
			'default' => '#f5f5f4',
		),
		'surface' => array(
			'label'   => __('Surface card', 'bridge'),
			'ground'  => 'surface',
			'text'    => 'text',
			'default' => '#ffffff',
		),
		'primary' => array(
			'label'   => __('Primary card', 'bridge'),
			'ground'  => 'primary',
			// The Inverted skin's foreground. A card on this ground inherits
			// it, which is the whole reason the card colour has to be dark.
			'text'    => 'background',
			'default' => '#1e293b',
		),
		'accent'  => array(
			'label'   => __('Accent card', 'bridge'),
			'ground'  => 'accent',
			'text'    => 'text',
			'default' => '#ffffff',
		),
		// The Alternative skin's cards. A site that never set one takes its
		// own Primary card colour, as Tertiary takes its own Primary — see
		// bridge_sanitize_tokens().
		'tertiary' => array(
			'label'   => __('Tertiary card', 'bridge'),
			'ground'  => 'tertiary',
			'text'    => 'background',
			'default' => '#1e293b',
		),
	);
}

/**
 * The card grounds as a list, for the options page.
 *
 * @return array<int, array<string, string>>
 */
function bridge_card_ground_choices(): array
{
	$choices = array();

	foreach (bridge_card_grounds() as $key => $entry) {
		$choices[] = array(
			'key'    => (string) $key,
			'label'  => (string) $entry['label'],
			'ground' => (string) $entry['ground'],
			'text'   => (string) $entry['text'],
		);
	}

	return $choices;
}

/**
 * The card shadow presets, slug to its two states.
 *
 * Named steps rather than a free-text box, for the same reason the spacing
 * scale offers XS through 3XL: a box-shadow is four numbers and a colour, and
 * an operator asked to type one produces either the default back or something
 * that does not match the other five cards on the page. Four steps is the
 * whole useful range — off, and three degrees of lift.
 *
 * `hover` is the raised state, spent by the one card that is itself a link.
 * Kept beside the resting value rather than derived from it, because a shadow
 * that lifts is not the resting one scaled — it moves further and softens.
 *
 * Filterable, so a client build with a house elevation scale can name its own
 * without a theme edit. The slugs are what the token record stores, so a
 * filter that renames one strands the sites already using it.
 *
 * @return array<string, array<string, string>>
 */
function bridge_card_shadows(): array
{
	/**
	 * One form each, and it is a `box-shadow`.
	 *
	 * A box shadow is drawn around the card's *box*, so it squares off a card
	 * whose corner has been cut — which is why a cut card is given no shadow at
	 * all rather than a shadow that disagrees with its shape. That rule lives in
	 * bridge_compile_theme_json(), so nothing on this list has to know about it.
	 */
	/**
	 * `room` is how far each preset's shadow actually reaches past the card, in
	 * pixels: `above` and `below`.
	 *
	 * It exists because one place on the site clips: a carousel is a scroll
	 * container, and `overflow-x: auto` drags the block axis to `auto` with it
	 * whatever the stylesheet asks for — so a row of cards had its shadow cut
	 * off square at the top and bottom edges of the track while the same cards
	 * in a wrapped grid kept theirs. The track opens up that much padding and
	 * takes it straight back as a negative margin, which costs the layout
	 * nothing and gives the shadow somewhere to land.
	 *
	 * Derived from the values beside it rather than guessed: the reach of a
	 * `box-shadow` is its vertical offset plus its blur, taken from whichever
	 * of the two layers reaches furthest, and measured against the *hover*
	 * shadow because that is the biggest either card ever draws. The hover
	 * state also lifts the card 2px, which is added above and would have been
	 * subtracted below — left in, as the margin the rounding was going to need
	 * anyway.
	 *
	 * So it is a figure to keep in step with the shadows, not an independent
	 * setting: change a preset's blur and change its room in the same edit.
	 */
	return (array) apply_filters(
		'bridge_card_shadows',
		array(
			'none'   => array(
				'name'   => __('None', 'bridge'),
				'shadow' => 'none',
				'hover'  => 'none',
				'room'   => array('above' => 0, 'below' => 0),
			),
			'soft'   => array(
				'name'   => __('Soft', 'bridge'),
				'shadow' => '0 1px 3px rgba(0, 0, 0, 0.08), 0 4px 12px rgba(0, 0, 0, 0.06)',
				'hover'  => '0 4px 12px rgba(0, 0, 0, 0.1), 0 12px 24px rgba(0, 0, 0, 0.08)',
				'room'   => array('above' => 14, 'below' => 36),
			),
			'medium' => array(
				'name'   => __('Medium', 'bridge'),
				'shadow' => '0 2px 6px rgba(0, 0, 0, 0.1), 0 8px 20px rgba(0, 0, 0, 0.08)',
				'hover'  => '0 6px 16px rgba(0, 0, 0, 0.12), 0 18px 36px rgba(0, 0, 0, 0.1)',
				'room'   => array('above' => 20, 'below' => 54),
			),
			'strong' => array(
				'name'   => __('Strong', 'bridge'),
				'shadow' => '0 4px 10px rgba(0, 0, 0, 0.12), 0 14px 32px rgba(0, 0, 0, 0.12)',
				'hover'  => '0 8px 20px rgba(0, 0, 0, 0.16), 0 24px 48px rgba(0, 0, 0, 0.14)',
				'room'   => array('above' => 26, 'below' => 72),
			),
		)
	);
}

/**
 * The three layouts a single post can be drawn in.
 *
 * All three are the same template and the same blocks. What differs is where
 * the featured image sits relative to the title, which is the only decision
 * that actually changes how a post reads:
 *
 *   classic  the image under the title, in the text column;
 *   cover    the image behind the title, full width;
 *   feature  the image beside the title, two up.
 *
 * ---- Why one template and not three files ---------------------------------
 *
 * Three `single-*.html` files would be three copies of six core blocks, and a
 * change to the byline would have to be made in all of them — with the Site
 * Editor able to fork any one into the database, where it stops following the
 * theme. The head of the article is a full-width band with a constrained inner
 * column, exactly as every section block is, and all three layouts are that one
 * structure under a different grid. So the choice is a class on <body> and a
 * stylesheet, not a template to resolve.
 *
 * ---- Why global and not per post ------------------------------------------
 *
 * Deliberately not registered in theme.json's `customTemplates`, which is what
 * would put a template picker on each post. A site whose posts are laid out
 * three different ways is a site with no article design; the decision belongs
 * to whoever owns the design system, once, which is what this record is.
 *
 * Filterable so a client build can add a fourth without a theme edit. The slugs
 * are what the token record stores and what the body class is built from, so a
 * filter that renames one strands the sites already using it.
 *
 * @return array<string, array<string, string>>
 */
function bridge_post_templates(): array
{
	return (array) apply_filters(
		'bridge_post_templates',
		array(
			'classic' => array(
				'name'        => __('Classic', 'bridge'),
				'description' => __('Title, byline, then the photograph across the text column. The most forgiving of the three — it reads correctly whatever shape the image is, and it is the only one that never crops.', 'bridge'),
			),
			'cover'   => array(
				'name'        => __('Cover', 'bridge'),
				'description' => __('The photograph full width with the title laid over it. The strongest opening, and the one that asks most of the image: it is cropped to a band, so a picture whose subject is at the edge will lose it.', 'bridge'),
			),
			'feature' => array(
				'name'        => __('Feature', 'bridge'),
				'description' => __('The photograph beside the title, two up, with the article below. Magazine-like, and the one to pick when headlines are long — the title has a column of its own to run down.', 'bridge'),
			),
		)
	);
}

/**
 * The shapes a post's lead image may be cut to.
 *
 * A second decision about the head of an article, and deliberately not a
 * fourth layout: all three arrangements put a photograph on the page and all
 * three can wear any of these corners, so folding the two together would have
 * made nine tiles out of two questions.
 *
 * Three and not a radius slider. A number would let an operator draw a 40px
 * corner on a lead image while every other picture on the site wears the card
 * radius, which is not a design decision so much as a way to break one. These
 * are the three shapes the design system already knows how to draw: its own
 * corner, no corner, and the cut the cards take.
 *
 * Filterable for the same reason `bridge_post_templates()` is, and with the
 * same warning: the slugs are what the token record stores and what the body
 * class is built from, so a filter that renames one strands the sites already
 * using it.
 *
 * @return array<string, array<string, string>>
 */
function bridge_post_image_shapes(): array
{
	return (array) apply_filters(
		'bridge_post_image_shapes',
		array(
			'rounded' => array(
				'name'        => __('Rounded', 'bridge'),
				'description' => __('The same small corner every other picture on the site has, taken from the card radius — so a post does not introduce a second idea of what a photograph looks like. The default, and the safe answer.', 'bridge'),
			),
			'square'  => array(
				'name'        => __('Square', 'bridge'),
				'description' => __('No corner at all. Reads as editorial rather than as a card, and it is the one shape that never fights a photograph whose subject runs to the edge of the frame.', 'bridge'),
			),
			'cut'     => array(
				'name'        => __('Cut corner', 'bridge'),
				'description' => __('The top left taken off at 45°, the same cut the cards can wear. The most deliberate of the three and the one that asks the most of a photograph: it takes a bite out of the frame, so a picture whose subject sits at the top left will lose part of it.', 'bridge'),
			),
		)
	);
}

/**
 * The post templates as a list, for the options page.
 *
 * @return array<int, array<string, string>>
 */
function bridge_post_template_choices(): array
{
	$choices = array();

	foreach (bridge_post_templates() as $slug => $entry) {
		$choices[] = array(
			'slug'        => (string) $slug,
			'name'        => (string) ($entry['name'] ?? $slug),
			'description' => (string) ($entry['description'] ?? ''),
		);
	}

	return $choices;
}

/**
 * The lead-image shapes as a list, for the options page.
 *
 * @return array<int, array<string, string>>
 */
function bridge_post_image_shape_choices(): array
{
	$choices = array();

	foreach (bridge_post_image_shapes() as $slug => $entry) {
		$choices[] = array(
			'slug'        => (string) $slug,
			'name'        => (string) ($entry['name'] ?? $slug),
			'description' => (string) ($entry['description'] ?? ''),
		);
	}

	return $choices;
}

/**
 * The font-size slugs a card heading may be set to.
 *
 * The site's own scale, not a list of lengths. `bridge_compile_font_sizes()`
 * builds five fluid steps from the base size and the scale ratio, and a card
 * heading is one of them — so a client who picks a more dramatic ratio moves
 * their card headings with everything else, and a card can never be the one
 * piece of type on the site that is off the scale.
 *
 * Ordered small to large, because the control offers them in that order and a
 * serialised JSON object carries no promise of key order.
 *
 * @return array<int, string>
 */
function bridge_font_size_slugs(): array
{
	return array('small', 'medium', 'large', 'x-large', 'xx-large');
}

/**
 * The crops a card's image may be cut to.
 *
 * Named ratios rather than a free-text `aspect-ratio`, for the reason the
 * shadow presets give: an operator asked to type one produces either the
 * default back or a number that makes every photograph on the site a different
 * shape. These four are the crops photography is actually shot and delivered
 * in.
 *
 * `value` is a CSS `aspect-ratio`, published as a custom property and read by
 * the card's image frame. Team is absent on purpose — its image is a
 * circle, and a circle has one ratio.
 *
 * @return array<string, array<string, string>>
 */
function bridge_card_ratios(): array
{
	return (array) apply_filters(
		'bridge_card_ratios',
		array(
			'16-9' => array('name' => __('Widescreen (16:9)', 'bridge'), 'value' => '16 / 9'),
			'3-2'  => array('name' => __('Photograph (3:2)', 'bridge'), 'value' => '3 / 2'),
			'4-3'  => array('name' => __('Classic (4:3)', 'bridge'), 'value' => '4 / 3'),
			'1-1'  => array('name' => __('Square (1:1)', 'bridge'), 'value' => '1 / 1'),
			// The only upright crop, and the one Cover is drawn at: a poster is
			// taller than it is wide, and a title laid over a landscape band has
			// nowhere to sit.
			'3-4'  => array('name' => __('Upright (3:4)', 'bridge'), 'value' => '3 / 4'),
		)
	);
}

/**
 * The ratios as a list, for the options page.
 *
 * @return array<int, array<string, string>>
 */
function bridge_card_ratio_choices(): array
{
	$choices = array();

	foreach (bridge_card_ratios() as $slug => $entry) {
		$choices[] = array(
			'slug'  => (string) $slug,
			'name'  => (string) ($entry['name'] ?? $slug),
			'value' => (string) ($entry['value'] ?? '16 / 9'),
		);
	}

	return $choices;
}

/**
 * How large a Team card's avatar is drawn.
 *
 * Three steps rather than a slider, because the number is not one number: the
 * avatar's width is a `min()` of a percentage of the card and a fixed ceiling,
 * and the two have to move together. Set only the percentage and a single card
 * in a one-column grid becomes a photograph the height of the viewport; set only
 * the ceiling and the avatar stops filling a wide card.
 *
 * `fraction` is the same percentage as a number, and it is not decoration: it
 * is what the block spends on the image's `sizes` attribute, so the browser
 * fetches a file the size of the slot rather than the size of the column. The
 * two must stay in step — see the note in the Cards block's render.php.
 *
 * @return array<string, array<string, mixed>>
 */
function bridge_card_avatar_sizes(): array
{
	return (array) apply_filters(
		'bridge_card_avatar_sizes',
		array(
			's' => array(
				'name'     => __('Small', 'bridge'),
				'width'    => 'min(56%, 11rem)',
				'fraction' => 0.56,
			),
			'm' => array(
				'name'     => __('Medium', 'bridge'),
				'width'    => 'min(72%, 14rem)',
				'fraction' => 0.72,
			),
			'l' => array(
				'name'     => __('Large', 'bridge'),
				'width'    => 'min(88%, 17rem)',
				'fraction' => 0.88,
			),
		)
	);
}

/**
 * The avatar sizes as a list, for the options page.
 *
 * @return array<int, array<string, mixed>>
 */
function bridge_card_avatar_size_choices(): array
{
	$choices = array();

	foreach (bridge_card_avatar_sizes() as $slug => $entry) {
		$choices[] = array(
			'slug'  => (string) $slug,
			'name'  => (string) ($entry['name'] ?? $slug),
			'width' => (string) ($entry['width'] ?? 'min(72%, 14rem)'),
		);
	}

	return $choices;
}

/**
 * The three card styles, and which settings each one has.
 *
 * The `bridge/cards` block draws one of three shapes, and they do not take the
 * same settings: Summary, Tile and Cover crop a photograph to a ratio, Team draws
 * a circle and takes a size instead. Rather than give every style every field
 * and hide two of them, each style declares the fields it has and the
 * sanitiser, the compiler and the options page all walk this list.
 *
 * That is what makes a fourth style an entry here rather than an edit in five
 * files.
 *
 * ---- Why these are per style and not per ground ----------------------------
 *
 * Cards already have a per-ground setting — their background, which has to
 * change with the band because contrast does. Nothing here does. A heading is
 * the same size on a white page and a dark one, because size is hierarchy and
 * ground is contrast; splitting them per ground would give one card four
 * heading sizes with no design reason for any of them.
 *
 * The other half of that rule is the one abstracts/_card.scss states: a card
 * never names its own text colour, it inherits the band's. So the grounds get
 * colour and the styles get everything else, and neither list has to grow when
 * the other does.
 *
 * @return array<string, array<string, mixed>>
 */
function bridge_card_styles(): array
{
	return (array) apply_filters(
		'bridge_card_styles',
		array(
			'summary'  => array(
				'name'        => __('Summary', 'bridge'),
				'description' => __('A photograph, a heading and a few lines of the post itself. For a list of things to read.', 'bridge'),
				'fields'      => array('heading', 'ratio'),
				'heading'     => 'large',
				'ratio'       => '16-9',
			),
			'tile'     => array(
				'name'        => __('Tile', 'bridge'),
				'description' => __('A large heading over a photograph, with a chip carrying the “distance” field. For places rather than articles.', 'bridge'),
				'fields'      => array('heading', 'ratio'),
				'heading'     => 'x-large',
				'ratio'       => '16-9',
			),
			'cover'   => array(
				'name'        => __('Cover', 'bridge'),
				'description' => __('The photograph is the whole card, with the title laid over it. A poster rather than a summary: it wants a strong image and a short title.', 'bridge'),
				'fields'      => array('heading', 'ratio', 'wash'),
				'heading'     => 'x-large',
				'ratio'       => '3-4',
				// Primary is what the Inverted section skin paints a band, so
				// out of the box a Cover card and an Inverted band are the same
				// dark. A brand that wants its washes in Secondary changes this
				// once and every Cover card on the site follows.
				'wash'        => 'primary',
			),
			/**
			 * Team — built, styled, and deliberately not offered yet.
			 *
			 * It is drawn for a Team post type that does not exist on this site
			 * yet: a circular photograph arching over a panel, a name, a role
			 * line from the `subtitle` field, and a button. Offering it in the
			 * Cards tab today would put a control in front of an operator that
			 * makes every ordinary post look like a staff profile.
			 *
			 * `hidden` keeps it out of the pickers — the options page and the
			 * block inspector both read `bridge_card_style_choices()` — while
			 * the sanitiser and the compiler still walk the full list, so its
			 * tokens compile, its stylesheet ships, and a block already set to
			 * it keeps rendering. Un-hiding it is deleting one line.
			 */
			'team'    => array(
				'name'        => __('Team', 'bridge'),
				'description' => __('Used automatically for Team content. Design 1: a round photo arching over a panel. Design 2: a tall photo with the name and role below.', 'bridge'),
				'hidden'      => true,
				// Offered in Theme Options once a Team post type exists.
				'postType'    => 'team',
				'fields'      => array('design', 'heading', 'avatar'),
				'design'      => 'arch',
				'heading'     => 'large',
				'avatar'      => 'm',
			),
		)
	);
}

/**
 * Which option list a card-style field is chosen from.
 *
 * One map so the sanitiser, the REST payload and the options page cannot
 * disagree about what a field may hold. Keyed by field name; every field named
 * in a style's `fields` must appear here or it is dropped.
 *
 * @return array<string, array<int, string>>
 */
function bridge_card_style_options(): array
{
	return array(
		'heading' => bridge_font_size_slugs(),
		'ratio'   => array_keys(bridge_card_ratios()),
		'avatar'  => array_keys(bridge_card_avatar_sizes()),
		// The whole palette. Every slug is a legitimate wash on some brand —
		// and the one that would swallow its own title is made legible by the
		// compiler deriving the ink from it, rather than forbidden here. The
		// same argument the button fills make.
		'wash'    => array_keys(bridge_palette_slugs()),
		// The Team card's two designs: the round photo over a panel, and a
		// tall photo with the words below.
		'design'  => array('arch', 'photo'),
	);
}

/**
 * The card styles as a list, for the options page.
 *
 * @return array<int, array<string, mixed>>
 */
function bridge_card_style_choices(): array
{
	$choices = array();

	foreach (bridge_card_styles() as $slug => $entry) {
		// A hidden style is one the theme draws but does not offer — see the
		// note on `team` above. Everything else still walks the full list, so
		// hiding a style takes nothing away from a site already using it.
		// A hidden style tied to a post type is shown here once that post
		// type exists — the Team card, on a site with Team content.
		$shown_for_type = ! empty($entry['postType'])
			&& function_exists('post_type_exists')
			&& post_type_exists((string) $entry['postType']);

		if (! empty($entry['hidden']) && ! $shown_for_type) {
			continue;
		}

		$choices[] = array(
			'slug'        => (string) $slug,
			'name'        => (string) ($entry['name'] ?? $slug),
			'description' => (string) ($entry['description'] ?? ''),
			'fields'      => array_values((array) ($entry['fields'] ?? array())),
		);
	}

	return $choices;
}

/**
 * The shadow presets as a list, for the options page.
 *
 * A list rather than the map above, because the order is the meaning — the
 * control offers them from off to strongest — and JSON objects carry no
 * promise of key order once they have been through a serialiser.
 *
 * @return array<int, array<string, string>>
 */
function bridge_card_shadow_choices(): array
{
	$choices = array();

	foreach (bridge_card_shadows() as $slug => $entry) {
		$choices[] = array(
			'slug'   => (string) $slug,
			'name'   => (string) ($entry['name'] ?? $slug),
			'shadow' => (string) ($entry['shadow'] ?? 'none'),
			'hover'  => (string) ($entry['hover'] ?? 'none'),
		);
	}

	return $choices;
}

/**
 * The three button skins, and the geometry each one is.
 *
 * A skin is the *shape* of every button on the site — corner, padding,
 * tracking, how it answers a pointer — and it is one choice, not a set of
 * them. Offering an operator eleven properties would produce a button no
 * designer drew; offering three finished designs produces one of three that
 * were.
 *
 * Colour is deliberately absent from this list. What a button is painted
 * depends on the band it lands in, which is a separate question answered per
 * ground in bridge_button_grounds() — so a skin can be swapped without
 * revisiting four colour decisions, and a colour can be moved without
 * redrawing the button.
 *
 * Every value is CSS, published as a `--wp--custom--button--*` property, so
 * the front end, the editor and the options preview all draw the same button
 * from the same numbers.
 *
 *   radius         Corner. `edge` is 0 on purpose: a squared button is the
 *                  one shape the other two cannot be mistaken for.
 *   paddingBlock   Air above and below the label. The floor under the tap
 *                  target is enforced separately — see `minSize` in
 *                  bridge_compile_theme_json().
 *   paddingInline  Air either side.
 *   weight         Label weight. 600 throughout: a button is an action, and
 *                  500 reads as a link that happens to have a box.
 *   transform      `uppercase` on `edge` alone, where the tracking is set to
 *                  match — uppercase at normal tracking is a wall.
 *   letterSpacing  Tracking. Positive only where the case demands it.
 *   borderWidth    The boundary. Filled buttons carry one too, in their own
 *                  fill colour, so the two styles are exactly the same size
 *                  and a fill that has no edge of its own at all can be given
 *                  one without the button changing dimensions.
 *   shadow         Resting elevation.
 *   shadowHover    Elevation under the pointer.
 *   sweep          Height of the rule that draws itself under the label on
 *                  hover. 0 on the skins that answer with fill and elevation
 *                  instead, which costs them nothing: a 0-height bar paints
 *                  nothing.
 *   wipe           1 where the hover fill moves into the button from an edge,
 *                  0 where it simply changes colour. Read as the moving
 *                  layer's opacity and, through a `color-mix()`, as the switch
 *                  that holds the box at its resting colour while the layer
 *                  covers it — see the `fill` mixin. Suppressed under
 *                  `prefers-reduced-motion`, where the same colour arrives
 *                  without the movement.
 *   wipeWidth      How much of the layer is uncovered at rest, which is what
 *   wipeHeight     decides the direction it grows in: `100%`/`0px` climbs from
 *                  the bottom edge, `0px`/`100%` sweeps in from the leading
 *                  one. Both go to 100% under the pointer. A length or a
 *                  percentage, never a bare `0` — the clip that reveals the
 *                  layer subtracts these from 100% and `calc()` cannot take a
 *                  number off a percentage; bridge_button_wipe_extent() is
 *                  what stops an old filtered skin from breaking on it.
 *                  Ignored where `wipe` is 0, since nothing is drawn to move.
 *
 * There was a `lift` here too — a vertical nudge under the pointer, and a 1px
 * sink on the press. Both are gone: a button that moves under the cursor moves
 * out from under the cursor, and on the options screen, where the same button
 * is a control being clicked repeatedly, it read as the page flinching. Hover
 * is fill and elevation now, and the Edge skin's sweep, which moves a rule
 * rather than the target.
 *   fill           How far the fill shades on hover, 0–1 of the distance to
 *                  black or white. Not CSS — the shading happens server-side
 *                  so the hover colour is a known hex whose contrast can be
 *                  measured. See bridge_button_schemes().
 *
 * Filterable so a client build can ship another. The slugs are stored in the
 * token record, so a filter that renames one strands the sites using it.
 *
 * @return array<string, array<string, string|float>>
 */
function bridge_button_skins(): array
{
	return (array) apply_filters(
		'bridge_button_skins',
		array(
			'solid'   => array(
				'name'          => __('Solid', 'bridge'),
				'description'   => __('A softly rounded filled button. Under the pointer the deeper fill climbs it from the bottom edge and a shadow comes up with it. The safe, contemporary default — at home on a corporate site and on a shop.', 'bridge'),
				'radius'        => '6px',
				'paddingBlock'  => '0.85rem',
				'paddingInline' => '1.65rem',
				'weight'        => '600',
				'transform'     => 'none',
				'letterSpacing' => '0',
				'borderWidth'   => '2px',
				'shadow'        => 'none',
				'shadowHover'   => '0 6px 16px rgba(0, 0, 0, 0.16)',
				'sweep'         => '0px',
				// The filled, softly rounded button — a shape with room for
				// the movement to be read — and the default, so this is the
				// hover most of these sites will actually have.
				'wipe'          => '1',
				// Up from the floor.
				'wipeWidth'     => '100%',
				'wipeHeight'    => '0px',
				'fill'          => 0.12,
			),
			'edge'    => array(
				'name'          => __('Edge', 'bridge'),
				'description'   => __('Square corners, small uppercase label, wide tracking. A rule draws itself under the label on hover as the fill deepens. Editorial and architectural — the skin for a brand that does not want a rounded anything.', 'bridge'),
				// The one skin with no corner radius at all.
				'radius'        => '0',
				'paddingBlock'  => '0.9rem',
				'paddingInline' => '1.75rem',
				'weight'        => '600',
				'transform'     => 'uppercase',
				'letterSpacing' => '0.08em',
				'borderWidth'   => '2px',
				'shadow'        => 'none',
				// Flat by design, and now flat in every skin: a square button
				// that rose read as a tile that came loose.
				'shadowHover'   => 'none',
				'sweep'         => '2px',
				// The rule under the label is this skin's answer to a pointer.
				// A moving fill as well would be two of them.
				'wipe'          => '0',
				'wipeWidth'     => '100%',
				'wipeHeight'    => '0px',
				'fill'          => 0.18,
			),
			'pill'    => array(
				'name'          => __('Pill', 'bridge'),
				'description'   => __('Fully rounded with generous side padding and a resting shadow. Under the pointer the deeper fill sweeps across it from the leading edge and the shadow deepens with it. Friendly and app-like — the skin for consumer and service brands.', 'bridge'),
				// Far past half the height of any button this theme draws, so
				// the ends stay true semicircles at every font size.
				'radius'        => '999px',
				'paddingBlock'  => '0.9rem',
				'paddingInline' => '2rem',
				'weight'        => '600',
				'transform'     => 'none',
				'letterSpacing' => '0.01em',
				'shadow'        => '0 1px 2px rgba(0, 0, 0, 0.12), 0 4px 10px rgba(0, 0, 0, 0.08)',
				'borderWidth'   => '2px',
				'shadowHover'   => '0 4px 10px rgba(0, 0, 0, 0.16), 0 12px 24px rgba(0, 0, 0, 0.12)',
				'sweep'         => '0px',
				'wipe'          => '1',
				// Across from the leading edge rather than up from the floor.
				// A fill climbing inside a 999px radius reads as a vessel
				// filling; travelling the long way along a shape that is
				// mostly length reads as the button answering.
				'wipeWidth'     => '0px',
				'wipeHeight'    => '100%',
				'fill'          => 0.12,
			),
			'block'   => array(
				'name'          => __('Block', 'bridge'),
				'description'   => __('An outline at rest: square corners, a 2px border and a bold uppercase label, white on a dark band and dark on a light one. Under the pointer a panel in the same colour slides up from the bottom and fills it, and the label flips to read on it. Its own stylesheet — see src/scss/button-block.scss.', 'bridge'),
				'radius'        => '0',
				'paddingBlock'  => '0.75rem',
				'paddingInline' => '1.75rem',
				// Bold rather than the 600 the others use: an outline carries
				// less ink than a fill, and the label has to make up for it.
				'weight'        => '700',
				'transform'     => 'uppercase',
				'letterSpacing' => '0.04em',
				'borderWidth'   => '2px',
				'shadow'        => 'none',
				'shadowHover'   => 'none',
				'sweep'         => '0px',
				'wipe'          => '1',
				'wipeWidth'     => '100%',
				'wipeHeight'    => '0px',
				'fill'          => 0.12,
			),
			/*
			 * Pill's movement — the deeper fill sweeping in from the leading
			 * edge, the shadow coming up with it — on a crisper shape: a corner
			 * twice Solid's, a small uppercase label with wide
			 * tracking, and a hairline border so the outline variant reads as
			 * drawn rather than stamped. Last in the list so every existing
			 * site's choice, and the order an operator has learnt, are where
			 * they were.
			 */
			'rounded' => array(
				'name'          => __('Rounded', 'bridge'),
				'description'   => __('Generously rounded corners, a small uppercase label with wide tracking, and a fine 1px border on the outline version. Under the pointer the deeper fill sweeps across it from the leading edge, as on Pill, and a shadow comes up with it. Considered and quietly premium — for healthcare, professional and hospitality brands.', 'bridge'),
				/*
				 * Every measurement is a global token rather than a number of
				 * its own: the radius scale's largest step (half as round
				 * again, 12px at the default 8), the spacing
				 * scale for the padding, and the Small font size — so the
				 * button moves with the site's scales instead of beside them.
				 */
				'radius'        => 'calc(var(--wp--custom--radius--large) * 1.5)',
				'paddingBlock'  => 'var(--wp--preset--spacing--30)',
				'paddingInline' => 'var(--wp--preset--spacing--50)',
				'weight'        => '600',
				'transform'     => 'uppercase',
				'letterSpacing' => '0.1em',
				'borderWidth'   => '1px',
				// The two optional keys. A label size of its own — Small,
				// named so the header's call to action is drawn at it too —
				// and no floor, so the padding and the label set the height
				// rather than a fixed number (about 40px; WCAG 2.2 asks 24).
				'fontSize'      => 'var(--wp--preset--font-size--small)',
				'minSize'       => '0px',
				'shadow'        => 'none',
				'shadowHover'   => '0 6px 16px rgba(0, 0, 0, 0.16)',
				'sweep'         => '0px',
				'wipe'          => '1',
				// Across from the leading edge, as on Pill, rather than up
				// from the floor as on Solid.
				'wipeWidth'     => '0px',
				'wipeHeight'    => '100%',
				'fill'          => 0.12,
			),
		)
	);
}

/**
 * The skins as a list, for the options page.
 *
 * A list rather than the map, for the reason bridge_card_shadow_choices()
 * gives: the order is the meaning, and a serialised object does not promise to
 * keep it.
 *
 * @return array<int, array<string, string|float>>
 */
function bridge_button_skin_choices(): array
{
	$choices = array();

	foreach (bridge_button_skins() as $slug => $entry) {
		$choices[] = array('slug' => (string) $slug) + $entry;
	}

	return $choices;
}

/**
 * The grounds a button can sit on, and what fills it on each.
 *
 * The same four grounds cards answer for — the page itself and the three
 * section skins — because they are the four backgrounds this theme actually
 * paints. A button cannot name its own fill for the same reason a card cannot
 * name its own surface: the primary-coloured button that anchors a white page
 * is invisible on an Inverted band.
 *
 * `ground` and `text` are the palette slugs the band wears, and they mirror
 * bridge_section_skins() and bridge_card_grounds() — all three have to stay in
 * step. `fill` is the palette slug the filled button defaults to there.
 *
 * The operator picks the fill and nothing else. Every other colour in the
 * scheme — the label, both hover colours, the boundary, the focus ring — is
 * computed from that choice in bridge_button_schemes(), because each of them
 * has one right answer given a fill and a ground, and a control that let
 * someone choose the wrong one would be a control for failing an audit.
 *
 * @return array<string, array<string, string>>
 */
function bridge_button_grounds(): array
{
	return array(
		'default'  => array(
			'label'  => __('Default', 'bridge'),
			'ground' => 'background',
			'text'   => 'text',
			'fill'   => 'primary',
		),
		'surface'  => array(
			'label'  => __('Surface', 'bridge'),
			'ground' => 'surface',
			'text'   => 'text',
			'fill'   => 'primary',
		),
		'accent'   => array(
			'label'  => __('Accent', 'bridge'),
			'ground' => 'accent',
			'text'   => 'text',
			// The accent band is already the loudest thing on the page, so its
			// button answers with weight rather than more colour.
			'fill'   => 'primary',
		),
		'inverted' => array(
			'label'  => __('Inverted', 'bridge'),
			'ground' => 'primary',
			// The Inverted skin's foreground, which the band sets and
			// everything inside it inherits.
			'text'   => 'background',
			// A dark button on a dark band is a hole. Inverted, it becomes the
			// brightest thing in the section, which is what a primary action
			// on a dark band should be.
			'fill'   => 'background',
		),
		// The Alternative skin, on Tertiary. Light text like Inverted, so the
		// same light button. A site that never set one copies its Inverted
		// fill — see bridge_sanitize_tokens().
		'alternative' => array(
			'label'  => __('Alternative', 'bridge'),
			'ground' => 'tertiary',
			'text'   => 'background',
			'fill'   => 'background',
		),
	);
}

/**
 * The grounds as a list, for the options page.
 *
 * @return array<int, array<string, string>>
 */
function bridge_button_ground_choices(): array
{
	$choices = array();

	foreach (bridge_button_grounds() as $key => $entry) {
		$choices[] = array('key' => (string) $key) + $entry;
	}

	return $choices;
}

/**
 * Resolve every button colour, on every ground, from the four fill choices.
 *
 * One function, because these colours are a system rather than a list: the
 * hover fill is the resting fill shaded, the label is whichever palette colour
 * is legible on the fill, the hover label is re-checked against the shaded
 * fill, and the boundary only appears when the fill is too close to the band
 * behind it to have an edge of its own. Computed together, they cannot
 * disagree; computed in four stylesheets, they did.
 *
 * What each scheme guarantees, and the criterion it is guaranteeing:
 *
 *   1.4.3  Contrast (minimum) — the label is picked by ratio against the fill
 *          it sits on, from the palette first and black or white as a
 *          backstop. Every colour reaches at least 4.58:1 against one of
 *          those two, so a label that fails is not reachable from here.
 *   1.4.11 Non-text contrast — a filled button is identified by its fill and
 *          the label on it, both of which are measured above, so its edge is
 *          its own fill and a chosen colour is the whole button. The one
 *          promotion left is the degenerate case: a fill under
 *          BRIDGE_BUTTON_EDGE_FLOOR of its band is not a quiet button but an
 *          invisible one, and takes a border in the band's foreground. See the
 *          border rule in bridge_button_scheme() for why this is not 3:1.
 *   2.4.11 Focus not obscured / focus appearance — the ring is the band's
 *          foreground, offset far enough to clear the button's own boundary.
 *
 * The audit alongside each scheme is the arithmetic itself, so the options
 * page can show the ratios rather than assert that they are fine, and so a
 * client asking "does this pass" gets a number.
 *
 * @param array<string, mixed> $tokens A sanitised token set.
 * @return array<string, array<string, mixed>> Ground key => colours + audit.
 */
function bridge_button_schemes(array $tokens): array
{
	$palette = $tokens['brand']['palette'];
	$skins   = bridge_button_skins();
	$skin    = $skins[$tokens['buttons']['skin']] ?? reset($skins);
	$shade   = (float) ($skin['fill'] ?? 0.12);

	$hex = static function (string $slug) use ($palette): string {
		return (string) ($palette[$slug]['color'] ?? '#000000');
	};

	// The two palette colours a label is allowed to be, in preference order.
	// Offered before black and white so a brand's own near-white beats #ffffff
	// when both are legible.
	$labels = array($hex('background'), $hex('text'));

	$schemes = array();

	foreach (bridge_button_grounds() as $key => $entry) {
		$schemes[$key] = bridge_button_scheme(
			$hex((string) ($tokens['buttons']['colors'][$key] ?? $entry['fill'])),
			$hex($entry['ground']),
			$hex($entry['text']),
			$shade,
			$labels
		);
	}

	return $schemes;
}

/**
 * The same arithmetic, once for every colour in the palette.
 *
 * The four grounds answer "what does a button look like on this band". This
 * answers the other question an editor asks: "make that button green". A
 * painted button is still a button — it needs a label that can be read on its
 * fill, a hover shade, a border when its colour is too close to the page to
 * have an edge of its own, and a focus ring — and none of that is something an
 * editor should have to pick, or could pick reliably. So the palette goes
 * through bridge_button_scheme() exactly as the grounds do and comes back as
 * complete a button.
 *
 * The Default ground is what each one is measured against, because that is
 * where a painted button almost always is: the page's own background. A
 * Primary button dropped on an Inverted band will have been given its border
 * against the wrong backdrop — the cost of letting a colour be chosen without
 * also asking what it is standing on, and cheap next to a control that asked
 * both questions.
 *
 * @param array<string, mixed> $tokens A sanitised token set.
 * @return array<string, array<string, mixed>> Palette slug => colours + audit.
 */
function bridge_button_palette_schemes(array $tokens): array
{
	$palette = $tokens['brand']['palette'];
	$skins   = bridge_button_skins();
	$skin    = $skins[$tokens['buttons']['skin']] ?? reset($skins);
	$shade   = (float) ($skin['fill'] ?? 0.12);

	$hex = static function (string $slug) use ($palette): string {
		return (string) ($palette[$slug]['color'] ?? '#000000');
	};

	$labels  = array($hex('background'), $hex('text'));
	$grounds = bridge_button_grounds();
	$on      = $grounds['default'];

	$schemes = array();

	foreach (array_keys(bridge_palette_slugs()) as $slug) {
		$schemes[$slug] = bridge_button_scheme(
			$hex($slug),
			$hex($on['ground']),
			$hex($on['text']),
			$shade,
			$labels
		);
	}

	return $schemes;
}

/**
 * The contrast at which a fill stops being its own edge.
 *
 * Not 3:1. See the border rule in bridge_button_scheme(): a filled button is
 * identified by its fill and its label, so the edge follows the fill, and this
 * is the floor below which there is no fill to follow — a button the same
 * colour as the page it sits on.
 *
 * Two measured pairs set it, and it has to sit between them:
 *
 *   1.42  A yellow button on a cream Surface band (#ffcb2e on #faf7f0). Two
 *         colours a designer chose, one clearly on the other. It keeps its own
 *         edge. This was 1.5 briefly, which put a dark outline on that button
 *         at rest while its hover shade — a fraction darker, at 1.84 — kept
 *         the fill. A rule that changes a button's border when the pointer
 *         arrives is worse than either answer on its own.
 *   1.01  A near-white fill on a white page (#fefefe on #ffffff), and the
 *         `background` slug on the Default ground at 1.00. Not a quiet button,
 *         no button: nothing marks where it is. These are given a border.
 *
 * Set it to 0 to drop the promotion altogether and let a fill be its own edge
 * unconditionally. The cost is that the pairs on the second line render as an
 * invisible control, and the Buttons tab can reach them.
 */
define('BRIDGE_BUTTON_EDGE_FLOOR', 1.1);



/**
 * One button's colours, derived from its fill and the ground it stands on.
 *
 * Split out of bridge_button_schemes() so the four grounds in
 * bridge_button_grounds() are not the only places a button can be painted.
 * The header is the other one: it sits on whichever palette colour an operator
 * chose for it, or on a hero photograph when a landing page overlays it, so it
 * cannot be a fixed entry in that list — but its call to action still has to
 * be a complete button rather than a fill with the default ground's border
 * around it. Every rule in the docblock above is applied here; that function
 * is now the loop, and this is the arithmetic.
 *
 * @param string   $fill       The button's own colour, as a hex.
 * @param string   $ground     The band behind it, as a hex.
 * @param string   $foreground The band's own text colour, as a hex.
 * @param float    $shade      How far the skin shades a fill on hover.
 * @param string[] $labels     Palette colours a label may be, in preference
 *                             order.
 * @return array<string, mixed> Colours, plus the `audit` arithmetic.
 */
function bridge_button_scheme(string $fill, string $ground, string $foreground, float $shade, array $labels): array
{
	$hover_fill  = bridge_shade_hex($fill, $shade);
	$label       = bridge_readable_on($fill, $labels);
	// The resting label first, so a hover state only changes colour when
	// the shaded fill genuinely stopped carrying it.
	$hover_label = bridge_readable_on($hover_fill, array_merge(array($label), $labels));

	$edge       = bridge_contrast_ratio($fill, $ground);
	$hover_edge = bridge_contrast_ratio($hover_fill, $ground);

	/**
	 * The band's own foreground, promoted if it cannot do the job.
	 *
	 * These three — the border a fill is given when it has no edge of its
	 * own, the focus ring, and the Outline button — were the band's
	 * foreground outright, on the reasoning that a colour legible enough
	 * to be the band's text is legible enough to draw a line in.
	 *
	 * That holds for a palette anyone would design and fails for one the
	 * sanitiser will nonetheless accept. A brand of mid-greys puts its
	 * text at 1.01:1 against its own background; a brand that recolours
	 * `text` for a dark background leaves it at 1.95:1 on the Accent band.
	 * In both, the border drawn to satisfy 1.4.11 was as invisible as the
	 * fill it was covering for, and the focus ring with it.
	 *
	 * So each is asked for at the threshold it actually has to meet — 3:1
	 * for a boundary, 4.5:1 for the Outline button's label — and falls
	 * back to black or white when the palette cannot supply it, which
	 * always clears both. On a palette that was already fine, every one of
	 * these is the foreground, unchanged.
	 */
	$boundary = bridge_readable_on($ground, array($foreground), 3.0);
	$ghost    = bridge_readable_on($ground, array($foreground), 4.5);

	/**
	 * The border follows the fill.
	 *
	 * This used to promote at 3:1: a fill within that of its own band was given
	 * the band's foreground as an edge, on the strict reading of WCAG 1.4.11.
	 * The cost was that an Accent button — amber at 2.08:1 on a white page, and
	 * the single most common brand button there is — came wrapped in a near-black
	 * outline nobody designed. 1.4.11 asks for a boundary at 3:1 where the
	 * boundary is what identifies the control; a filled button carrying a label
	 * at 4.5:1 is identified by the fill and the label, and Understanding 1.4.11
	 * says as much. So a chosen colour is now the whole button: pick Accent and
	 * the edge is Accent.
	 *
	 * BRIDGE_BUTTON_EDGE_FLOOR is the exception, and it is not an aesthetic one.
	 * Below it the fill is not a quiet edge, it is no edge: `background` on the
	 * Default ground is a white button on a white page, which without a border
	 * is an invisible control rather than a subtle one. 1.5 sits under every
	 * two-colour pairing a brand would choose — Accent on white clears it by
	 * half again — and over the pairings that are the same colour twice.
	 */
	$border       = $edge >= BRIDGE_BUTTON_EDGE_FLOOR ? $fill : $boundary;
	$hover_border = $hover_edge >= BRIDGE_BUTTON_EDGE_FLOOR ? $hover_fill : $boundary;

	// The darker of the two label colours, for the Block skin on a light
	// band. See `block` below.
	$darkest = $labels[0] ?? '#000000';

	foreach ($labels as $candidate) {
		if (bridge_relative_luminance($candidate) < bridge_relative_luminance($darkest)) {
			$darkest = $candidate;
		}
	}

	$block = bridge_is_light_color($ground) ? $darkest : '#ffffff';

	return array(
		'bg'          => strtolower($fill),
		'fg'          => strtolower($label),
		'hoverBg'     => strtolower($hover_fill),
		'hoverFg'     => strtolower($hover_label),
		'border'      => strtolower($border),
		'hoverBorder' => strtolower($hover_border),
		// The Outline button. Transparent, carrying the band's own
		// foreground as its label and boundary — the one treatment legible
		// on all four grounds — and filling with that foreground on hover,
		// which is a change of state no colour blindness can miss.
		//
		// Its hover label used to be the band's own colour, so the button
		// inverted into the band exactly. That is the tidier idea and it put an
		// unreadable label on the one ground where the band's colour is not a
		// label colour: on Inverted the Outline button filled with white and
		// wrote Primary on it — a mid-dark brand colour where the palette has a
		// text colour meant for exactly this. So the label is picked the way
		// every other label in this function is picked, by ratio against the
		// thing it sits on. On the grounds where the band's colour was already
		// the readable answer, it still is.
		'ghost'       => strtolower($ghost),
		'ghostHover'  => strtolower(bridge_readable_on($ghost, $labels)),
		// The Block skin's ink: its border, its resting label and the panel
		// that slides up on hover. White on a dark band, the palette's darkest
		// label colour on a light one. `blockFg` is the label once the panel
		// has filled the button, picked by ratio like every other label here
		// — dark on the white panel, light on the dark one.
		'block'       => strtolower($block),
		'blockFg'     => strtolower(bridge_readable_on($block, $labels)),
		// Focus. Offset clear of the button's own edge, so the ring is
		// measured against the band rather than against the button.
		'ring'        => strtolower($boundary),
		// The arithmetic, for the options screen to show and for anyone
		// who has to answer "does this pass" with a number rather than a
		// reassurance. `fill` is the ratio of the button's own colour
		// against its band and `boundary` the ratio of whatever actually
		// draws its edge — the same figure until the fill is too close to
		// the band to have an edge, at which point the border it was given
		// is what 1.4.11 is measuring.
		'audit'       => array(
			'label'      => bridge_contrast_ratio($fill, $label),
			'hoverLabel' => bridge_contrast_ratio($hover_fill, $hover_label),
			'fill'       => $edge,
			'boundary'   => $edge >= BRIDGE_BUTTON_EDGE_FLOOR ? $edge : bridge_contrast_ratio($border, $ground),
			'ghost'      => bridge_contrast_ratio($ground, $ghost),
			'ring'       => bridge_contrast_ratio($ground, $boundary),
			// True when the fill could not be its own edge and was given
			// one — now only when it had no edge at all. See the border rule.
			'bordered'   => $edge < BRIDGE_BUTTON_EDGE_FLOOR,
		),
	);
}

/**
 * The valid range or option set for every numeric and enumerated token.
 *
 * One source of truth, consumed by both the sanitiser and the REST route that
 * feeds the options page. Split across two definitions, a slider would sooner
 * or later offer a value the server silently clamps — which reads to the
 * operator as the page ignoring them.
 *
 * @return array<string, array<string, array<string, mixed>>>
 */
function bridge_token_constraints(): array
{
	return array(
		'typography' => array(
			// Below 0.75rem body copy stops being readable; above 1.5rem the
			// fluid clamps at the top of the scale start to overlap.
			'baseSize'          => array('min' => 0.75, 'max' => 1.5, 'step' => 0.0625, 'unit' => 'rem'),
			// Below ~1.05 the scale collapses into one size; above 2.0 an h1
			// dwarfs a phone viewport even after fluid compression.
			'scaleRatio'        => array('min' => 1.05, 'max' => 2.0, 'step' => 0.005),
			'bodyLineHeight'    => array('min' => 1.1, 'max' => 2.2, 'step' => 0.05),
			'headingLineHeight' => array('min' => 0.9, 'max' => 1.8, 'step' => 0.05),
			'headingWeight'     => array('options' => array('300', '400', '500', '600', '700', '800', '900')),
			'headingCase'       => array('options' => array('none', 'uppercase')),
		),
		'icons'      => array(
			'weight' => array('options' => array('regular', 'bold')),
		),
		'buttons'    => array(
			'skin' => array('options' => array_keys(bridge_button_skins())),
			// The fill an operator may choose per ground. The whole palette,
			// because every slug in it is a legitimate button on some ground —
			// and the ones that would be illegible are made legible by the
			// scheme rather than forbidden here.
			'fill' => array('options' => array_keys(bridge_palette_slugs())),
		),
		'cards'      => array(
			// The same spacing vocabulary every other padding control speaks,
			// so a site tightened a step tightens its cards with everything
			// else rather than needing a number found by trial.
			'padding' => array('options' => bridge_spacing_slugs()),
			// 0 is a legitimate look — square cards are a design, not an
			// error. Past about 32px the corner starts eating the content of
			// a narrow card rather than framing it.
			'radius'  => array('min' => 0, 'max' => 32, 'step' => 1, 'unit' => 'px'),
			// How much of the card's *width* the cut corner takes. A
			// percentage rather than a length so the notch keeps its
			// proportion on a card given a third of the page and one given a
			// whole row — a 20px cut is a detail on the first and a gesture on
			// the second. Below 1% it is a rendering artefact rather than a
			// design; past about a quarter it has stopped cutting a corner and
			// started cutting the card in half.
			'cutSize' => array('min' => 1, 'max' => 25, 'step' => 1, 'unit' => '%'),
			'shadow'  => array('options' => array_keys(bridge_card_shadows())),
			// The site's default excerpt length, in words, for every Cards
			// block that has not been given one of its own. Ten is about the
			// shortest run of prose that still reads as a sentence rather than
			// a fragment; past a hundred the card has stopped summarising and
			// started reproducing.
			'excerpt' => array('min' => 10, 'max' => 100, 'step' => 1),
		),
		'posts'      => array(
			'template' => array('options' => array_keys(bridge_post_templates())),
			'image'    => array('options' => array_keys(bridge_post_image_shapes())),
			// The tallest the Cover band may stand, as a share of the window
			// height. Below ~20vh the headline has no photograph left around
			// it; at 100 the article starts entirely below the fold.
			'coverMaxHeight' => array('min' => 20, 'max' => 100, 'step' => 1, 'unit' => 'vh'),
		),
		'header'     => array(
			// Every layout stacks or rows the same two elements; none puts the
			// menu in a fixed centre column, which would cap how many items it
			// can hold as a client's services grow.
			// `hybrid` is the menu button, the logo and then the menu bar, on
			// one row — the panel the button opens is the whole site, so the
			// bar beside the logo can drop out when it runs short of room
			// without anything becoming unreachable.
			// `burger-left` is Hybrid without the locations dropdown: the same
			// button, logo and bar, drawn by the same markup and styles.
			// Appended, never inserted — the stored value is the word.
			'layout'       => array('options' => array('left', 'centre', 'two-row', 'hybrid', 'burger-left')),
			'contrast'     => array('options' => array('auto', 'light', 'dark')),
			// The primary menu's type size, as a font-size preset slug. Only the
			// two steps that read as a menu bar: `small` is what the header has
			// always used, `medium` matches body copy. The top bar is not offered
			// this — it stays at `small` as the quieter of the two menus.
			// `x-small` is for a menu set small and airy — a long row of
			// short labels beside a logo. It shrinks the bar and its
			// dropdowns only; the mobile panel's rows keep their own size.
			'navFontSize'  => array('options' => array('x-small', 'small', 'medium')),
			// The menus' weight. 500 is what the stylesheet set before this
			// was a setting; the fonts are self-hosted with every weight from
			// 300 to 900, so each of these is a real cut, never a faux bold.
			'navWeight'    => array('options' => array('400', '500', '600', '700')),
			'logoHeight'   => array('min' => 16, 'max' => 120, 'step' => 2, 'unit' => 'px'),
			// 0 is a header whose logo touches the edges of its ground — flush
			// is a legitimate look, so it is a legitimate value. Above ~80 the
			// bar stops reading as a header and starts reading as a section.
			'paddingBlock' => array('min' => 0, 'max' => 80, 'step' => 2, 'unit' => 'px'),
		),
		'footer'     => array(
			// `hybrid` appended, never inserted: the stored value is the word,
			// but the options screen lists them in this order.
			'style'           => array('options' => array('simple', 'columns', 'hybrid')),
			'ctaStyle'        => array('options' => array('outline', 'fill')),
			// Where the Columns and Hybrid footers set their content: `left`
			// is every footer drawn before this existed; `center-mobile`
			// centres it on phones only.
			'align'           => array('options' => array('left', 'center-mobile')),
			'locationsNameSize' => array('options' => array('large', 'x-large')),
			'backgroundColor' => array('options' => array_keys(bridge_palette_slugs())),
			// How far the copyright row is pushed off the footer's own colour.
			// Signed, because the answer runs in both directions from one
			// control: below zero the row is lifted towards white, above it is
			// pressed towards black, and zero is the row the footer had before
			// this existed. Past about 60% the strip has stopped being a shade
			// of the footer and become a second colour.
			'legalShade'      => array('min' => -60, 'max' => 60, 'step' => 5, 'unit' => '%'),
			// The mask shape, on the same scales the section blocks offer —
			// see src/editor/band-mask.js and bridge_band_mask().
			'maskShade'       => array('min' => -100, 'max' => 100, 'step' => 5, 'unit' => '%'),
			'maskSize'        => array('min' => 10, 'max' => 200, 'step' => 5, 'unit' => ''),
			'maskEdge'        => array('options' => array('left', 'right')),
			'maskBleed'       => array('min' => 0, 'max' => 90, 'step' => 5, 'unit' => '%'),
		),
		// Not a range and not a list of options — the shape of a declared post
		// type. Sent to the options page so the form can refuse a slug before
		// the round trip rather than showing the operator their typing snap
		// back after it.
		'postTypes'  => array(
			'max'           => bridge_post_type_limit(),
			// WordPress stores a post type name in a VARCHAR(20). A longer
			// one is not rejected, it is silently truncated, and the
			// truncated name is what every later lookup misses.
			'slugMaxLength' => 20,
			'reserved'      => bridge_reserved_post_type_slugs(),
			'icons'         => bridge_post_type_icons(),
		),
		'layout'     => array(
			'contentSize'      => array('min' => 320, 'max' => 1600, 'step' => 10, 'unit' => 'px'),
			'wideSize'         => array('min' => 480, 'max' => 2400, 'step' => 10, 'unit' => 'px'),
			'spacingBase'      => array('min' => 0.5, 'max' => 4.0, 'step' => 0.25, 'unit' => 'rem'),
			'spacingIncrement' => array('min' => 1.1, 'max' => 2.0, 'step' => 0.05),
			'blockGap'         => array('options' => bridge_spacing_slugs()),
			'rootPadding'      => array('options' => bridge_spacing_slugs()),
			'sectionPadding'   => array('options' => bridge_spacing_slugs()),
			'headingGap'       => array('options' => bridge_spacing_slugs()),
			'buttonsGap'       => array('options' => bridge_spacing_slugs()),
		),
	);
}

/**
 * Complete fallback token set.
 *
 * Mirrors the shipped design/tokens.json, but lives in code so the theme can
 * never be left without a valid design system.
 *
 * @return array<string, mixed>
 */
function bridge_token_defaults(): array
{
	$palette = array();
	foreach (bridge_palette_slugs() as $slug => $name) {
		$palette[$slug] = array(
			'color' => '#000000',
			'name'  => $name,
		);
	}

	$palette['primary']['color']    = '#0F172A';
	$palette['secondary']['color']  = '#2563EB';
	$palette['tertiary']['color']   = '#0F172A';
	$palette['accent']['color']     = '#F59E0B';
	$palette['background']['color'] = '#FFFFFF';
	$palette['surface']['color']    = '#F5F5F4';
	$palette['text']['color']       = '#1F2937';

	// Each style's own defaults, taken from the style list rather than repeated
	// here — the list is where a style says what it is, and a second copy of
	// the same three values is a second copy to forget to update.
	$card_styles = array();
	foreach (bridge_card_styles() as $slug => $entry) {
		$style = array();

		foreach ((array) ($entry['fields'] ?? array()) as $field) {
			if (isset($entry[$field])) {
				$style[$field] = $entry[$field];
			}
		}

		$card_styles[$slug] = $style;
	}

	$card_colors = array();
	foreach (bridge_card_grounds() as $key => $entry) {
		$card_colors[$key] = $entry['default'];
	}

	$button_colors = array();
	foreach (bridge_button_grounds() as $key => $entry) {
		$button_colors[$key] = $entry['fill'];
	}

	return array(
		'brand'      => array(
			'palette'     => $palette,
			// An attachment id, or 0 for none. A shape the theme can clip
			// imagery to — part of the site's identity rather than of any one
			// region, which is why it sits beside the palette rather than
			// under `header` with the logos.
			'maskShapeId' => 0,
			// The second brand image: the drawn stroke under the footer's
			// strapline. Only the stroke — the words themselves are typed into
			// Site Options and set in the script face, because they are
			// wording an operator should be able to change without opening
			// Illustrator. 0 for none, and the strapline is drawn without it.
			'swooshId'    => 0,
		),
		'typography' => array(
			'fontSet'           => 'system',
			'googleFonts'       => false,
			'googleHeading'     => '',
			'googleBody'        => '',
			'baseSize'          => 1.0,
			'scaleRatio'        => 1.5,
			'headingWeight'     => '600',
			'headingCase'       => 'none',
			'bodyLineHeight'    => 1.6,
			'headingLineHeight' => 1.2,
		),
		'icons'      => array(
			'weight' => 'regular',
		),
		// One shape for every button on the site, and one fill per ground.
		// The defaults are the skin closest to what the theme drew before this
		// was a setting, and each ground's own preferred fill, so a site that
		// never opens the control keeps the buttons it had.
		'buttons'    => array(
			'skin'   => 'solid',
			'colors' => $button_colors,
		),
		// What every card block draws: the post cards, downloads, feature
		// panels, price cards and testimonials. One set of three values rather
		// than five stylesheets each choosing its own, which is what they did
		// before this was a setting. The defaults are what they had settled
		// on, so a site that never opens the control keeps the look it had.
		'cards'      => array(
			'padding' => '40',
			'radius'  => 6,
			// Off, and 5% when it is turned on. A cut corner is a strong
			// house style rather than a neutral default — every card on the
			// site wears it — so a theme nobody has configured draws the
			// ordinary rounded card it always drew.
			'cutCorner' => false,
			'cutSize'   => 5,
			'shadow'  => 'soft',
			'colors'  => $card_colors,
			// The excerpt length a Cards block uses when it has not been given
			// one. Twenty is what the block's own default was, so a site that
			// never opens the control keeps the cards it had.
			'excerpt' => 20,
			'styles'  => $card_styles,
		),
		// How a single post is laid out. Classic is what the theme drew before
		// this was a setting, so a site that never opens the control keeps the
		// article it had.
		'posts'      => array(
			'template'   => 'classic',
			// The trail above the headline. On by default because a post is
			// the one template a visitor arrives at from outside the site,
			// with no idea where in it they have landed; a brochure site whose
			// posts are all one flat category can switch it off.
			'breadcrumb' => true,
			// Which of the three facts the byline states. All three on,
			// because that is the byline the theme drew before they were
			// separable — a site that never opens the control keeps the
			// article it had. Each is a real editorial decision and not a
			// tidying-up: an evergreen guide is worse for carrying a date, a
			// site with one category says nothing by naming it, and a
			// single-author site has no byline worth printing.
			'meta'       => array(
				'date'     => true,
				'category' => true,
				'author'   => true,
			),
			// The corner the lead image is cut to. The card radius is what the
			// theme drew before this was a setting, so a site that never opens
			// the control keeps the picture it had.
			'image'      => 'rounded',
			// The Cover band's height, in vh. 52 is the share of the window
			// the stylesheet aimed for before this was a setting.
			'coverMaxHeight' => 52,
			// Whether a single post sits on `surface` rather than on the page
			// colour every other template uses. Off, because the page colour
			// is what the theme drew before this was a setting.
			//
			// A boolean rather than a palette slug, and deliberately: the
			// question this answers is "is an article set apart from the rest
			// of the site", and the theme's answer to that is surface — the
			// slug whose job in the palette is exactly to be the near-neighbour
			// of the page. A free choice of six would let an operator put a
			// long read on `primary` with black text on it, which is not a
			// setting so much as a way to break one template.
			'surface'    => false,
		),
		'header'     => array(
			'layout'          => 'left',
			'topBar'          => false,
			// The site's phone number as the last item of the top bar, and the
			// last row of the mobile panel. Off by default, and offered only
			// when Site Options actually holds a number — a switch that adds
			// nothing is not a setting.
			'topBarPhone'     => false,
			// A search icon at the end of the menu, opening a field in the
			// header itself rather than sending a visitor to an empty results
			// page. Off by default: a brochure site with nine pages has
			// nothing to search, and an icon that finds nothing is worse than
			// no icon.
			'search'          => false,
			// 0 means "let core pick" — a fresh site has no menus yet, and a
			// header that renders nothing until someone visits a settings page
			// is worse than one that guesses.
			//
			// `burger` is read only by the Hybrid layout, where 0 means "the
			// main menu again" rather than "let core pick": the button then
			// opens exactly what it opened before the choice existed.
			'menus'           => array('primary' => 0, 'utility' => 0, 'burger' => 0, 'locations' => 0),
			'background'      => 'solid',
			'backgroundColor' => 'background',
			// The top bar's own ground. Listed here so the seed carries the
			// key, but the sanitiser does not fall back to this value — it
			// falls back to whatever the header's background resolved to, so a
			// site upgrading into this setting keeps the strip it had, which
			// was the header's ground and nothing else. See the note there.
			'topBarColor'     => 'background',
			'contrast'        => 'auto',
			'sticky'          => false,
			'border'          => false,
			// The other way a header can say where it ends: a drop shadow
			// under the bar instead of, or as well as, the hairline above.
			// Off by default, so a site that never opens the control keeps the
			// flat header it had.
			'shadow'          => false,
			// The air above and below the logo at full width, in pixels. Near
			// the 0.67rem the header used before this was a setting, so a site
			// that never opens the control keeps the height it had.
			'paddingBlock'    => 12,
			// Two images of one wordmark: `id` is the dark logo, drawn for a
			// light ground, and `lightId` the light one for a dark ground.
			// Either may be 0 — a site with a single logo uses it everywhere.
			// `faviconId` is the browser-tab icon, a PNG or SVG; 0 leaves
			// WordPress's own Site Icon in charge.
			'logo'            => array('id' => 0, 'lightId' => 0, 'faviconId' => 0, 'height' => 40),
			// `color` is the button's fill, as a palette slug rather than a hex, so
			// the CTA follows the brand when it changes. Accent because that is
			// what the header hard-coded before this was a setting, so a site that
			// never opens the control keeps the button it had.
			// `textColor` empty is Auto: the label is worked out against the
			// fill for contrast, which is all it ever was before the setting.
			'cta'             => array('enabled' => false, 'label' => '', 'url' => '', 'color' => 'accent', 'textColor' => ''),
			// A dropdown beside the call to action listing one menu's links —
			// a practice's branches, a firm's offices. Off unless switched on,
			// and drawn only once its menu has links in it. An empty label is
			// the theme's own wording, "Locations".
			// `source`: `menu` reads the dropdown's links from the menu chosen
			// below, as it always has; `site` reads them from the locations in
			// Site Options. Menu by default, so a site that set one keeps it.
			'locations'       => array('enabled' => false, 'label' => '', 'source' => 'menu'),
			// The three colours the menu bar paints that are not the header's own
			// ground: the surface under a hovered item, the dropdown that hangs
			// off it, and the mark that lights the item you are on. Defaults are
			// what the stylesheet hard-coded before they were settings, so a site
			// that never opens the controls keeps the menu it had.
			'nav'             => array(
				'rollover'      => 'surface',
				'child'         => 'surface',
				'accent'        => 'accent',
				// Whether the accent is drawn at all. On by default, because
				// the mark is what the stylesheet drew before any of this was
				// a setting — a site that never opens the control keeps the
				// menu it had. Off takes away the bar and leaves the current
				// page's label in the dropdown its own colour; the slug above
				// stays stored either way, so turning it back on restores the
				// colour that was chosen rather than the default.
				'accentEnabled' => true,
				// The primary menu's font-size preset. `small` is what the
				// header hard-coded before this was a setting. The top bar is
				// not governed by it.
				'fontSize'      => 'small',
				// The weight of the main menu and the top bar. 500 is the
				// value the stylesheet carried before this was a setting.
				'weight'        => '500',
			),
		),
		'footer'     => array(
			'style'           => 'simple',
			// The horizontal wash the three section skins can wear, on the
			// footer's own ground. Off by default: a footer that has never
			// been configured should look like the flat band it always was.
			'gradient'        => false,
			// Level with the footer, which is the strip every site had before
			// the control existed.
			'legalShade'      => 0,
			// A palette colour for the copyright row. Empty means the footer's
			// own colour, which is the row every site had before this existed;
			// the shade above is then applied to whichever one it is.
			'legalColor'      => '',
			// The hairline along the top of the copyright row. On by default,
			// because every footer drew it before this was a setting.
			'legalBorder'     => true,
			// The site's mask shape behind the columns, with the same four
			// settings and defaults a section block gives it. Off by default,
			// for the reason the gradient is.
			'mask'            => false,
			'maskShade'       => -20,
			'maskSize'        => 60,
			'maskEdge'        => 'right',
			'maskBleed'       => 0,
			// The ground the footer sits on. Surface, because that is the
			// colour both footer parts were painted before this was a
			// setting — a site that never opens the control keeps the footer
			// it had.
			'backgroundColor' => 'surface',
			// 0 means no menu chosen. Unlike the header's primary slot, there
			// is no "let core pick" fallback here: a footer column with a menu
			// nobody selected is a list of links nobody intended, and the
			// column simply does not render.
			// Three slots, two of which are columns. `explore` was called
			// `quick` while the footer had two menu columns instead of three;
			// the sanitiser reads the old key when the new one is empty, so a
			// site saved before the rename keeps the menu it chose. `legal` is
			// no longer a column at all — it runs along the bottom row beside
			// the copyright, which is where a privacy link belongs.
			'menus'           => array('explore' => 0, 'services' => 0, 'legal' => 0),
			// The headings over the footer's columns, and the name of the
			// legal links. Empty means the theme's own wording ("Explore",
			// "Services", "Get in touch", "Legal"), resolved at render time by
			// bridge_footer_label() — stored empty rather than as the words
			// themselves so a site that never changes them keeps getting them
			// translated.
			'labels'          => array('explore' => '', 'services' => '', 'contact' => '', 'legal' => ''),
			// The short accent rule under each column heading. On by default,
			// because every footer drew it before this was a setting.
			'headingAccent'   => true,
			// Left, as every footer was before this was a setting;
			// `center-mobile` centres each column and the bottom row while
			// the footer is one column (under 38rem).
			'align'           => 'left',
			// The Hybrid layout's button, under the social icons in its last
			// column. Off until switched on, and drawn only with a label and a
			// link — the same rule the header's call to action follows.
			'cta'             => array('enabled' => false, 'label' => '', 'url' => '', 'style' => 'outline'),
			// The Hybrid footer's locations bar, above the columns, reading the
			// list in Site Options. Off by default. An empty background is the
			// footer's own colour; an empty border is no line.
			'locations'       => array(
				'enabled'     => false,
				'background'  => '',
				'borderColor' => '',
				'nameSize'    => 'large',
				'showAddress' => false,
			),
		),
		// Deviations from the theme's curated block set, not the set itself.
		// Storing the whole list would freeze it: a block added by a later
		// theme release would arrive switched off, because it could not be in
		// a list written before it existed.
		'blocks'     => array(
			'enabled'          => array(),
			'disabled'         => array(),
			// Off by default, so a site that never opens the control keeps
			// the editor it had: core's Block Directory, which offers to
			// install third-party blocks from WordPress.org when an inserter
			// search finds nothing. See bridge_disable_block_directory().
			'disableDirectory' => false,
		),
		'layout'     => array(
			'contentSize'      => 720,
			'wideSize'         => 1200,
			'spacingBase'      => 1.5,
			'spacingIncrement' => 1.5,
			'blockGap'         => '40',
			// XL: about 26px a side on a phone, 36px on a wide screen.
			'rootPadding'      => '60',
			// The air above and below a section. Two steps above the page's
			// side padding: vertical rhythm carries the separation between one
			// section and the next, where the horizontal gutter only has to
			// keep text off the edge of the screen.
			'sectionPadding'   => '70',
			// The two gaps that differ from the block gap: a heading sits
			// closer to the text it introduces, and a row of buttons stands
			// further off the text around it. See base/_rhythm.scss.
			'headingGap'       => '40',
			'buttonsGap'       => '60',
		),
		// Content types the client asked for, declared rather than coded.
		// Empty by default: a theme that shipped with a "Projects" post type
		// would put an empty menu item in front of every site that never
		// wanted one. See inc/post-types.php.
		'postTypes'  => array(),
		// Not design: what WordPress serves *alongside* the pages. Grouped
		// apart from the visual tokens because nothing here compiles into
		// theme.json — these values are read by inc/wp-clean.php, which only
		// ever removes output.
		'site'       => array(
			'feeds' => false,
		),
	);
}

/**
 * The curated font sets, keyed by slug.
 *
 * @return array<string, array<string, mixed>>
 */
function bridge_font_sets(): array
{
	static $sets = null;

	if (null !== $sets) {
		return $sets;
	}

	$sets = array();
	$path = get_theme_file_path('design/font-sets.json');

	if (file_exists($path)) {
		$data = wp_json_file_decode($path, array('associative' => true));

		if (is_array($data)) {
			foreach ($data as $slug => $set) {
				// Skip the "$comment" key and any malformed entry.
				if (! is_array($set) || empty($set['families']) || ! is_array($set['families'])) {
					continue;
				}

				$sets[(string) $slug] = $set;
			}
		}
	}

	// A set named `system` is the guaranteed fallback for an invalid choice, so
	// synthesise one if the manifest is missing or unreadable.
	if (! isset($sets['system'])) {
		$sets['system'] = array(
			'name'     => 'System',
			'families' => array(
				'sans'  => "system-ui, -apple-system, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif",
				'serif' => "Georgia, 'Times New Roman', Times, serif",
				'mono'  => 'ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace',
			),
		);
	}

	return $sets;
}

/**
 * The committed per-client seed, or an empty array if none ships.
 *
 * @return array<string, mixed>
 */
function bridge_token_seed(): array
{
	static $seed = null;

	if (null !== $seed) {
		return $seed;
	}

	$seed = array();
	$path = get_theme_file_path('design/tokens.json');

	if (file_exists($path)) {
		$data = wp_json_file_decode($path, array('associative' => true));

		if (is_array($data)) {
			$seed = $data;
		}
	}

	return $seed;
}

/**
 * Recursively merge $overrides into $base, associative keys only.
 *
 * Unlike array_merge_recursive() this replaces scalars rather than collecting
 * them into arrays, which is what layering partial token overrides needs.
 *
 * A list — `blocks.disabled`, `blocks.enabled` — is one value, not a map of
 * positions, so it is replaced whole. Merging it by index would let a list
 * grow but never shrink: dropping a block from `disabled` would leave the
 * lower layer's entry sitting at the same index, and switching a block back on
 * would silently do nothing.
 *
 * @param array<string, mixed> $base      Lower-priority values.
 * @param array<string, mixed> $overrides Higher-priority values.
 * @return array<string, mixed>
 */
function bridge_merge_deep(array $base, array $overrides): array
{
	foreach ($overrides as $key => $value) {
		if (
			is_array($value)
			&& isset($base[$key])
			&& is_array($base[$key])
			&& ! array_is_list($value)
			&& ! array_is_list($base[$key])
		) {
			$base[$key] = bridge_merge_deep($base[$key], $value);
			continue;
		}

		$base[$key] = $value;
	}

	return $base;
}

/**
 * Runtime memo for the resolved token set.
 *
 * Kept in its own accessor so bridge_flush_tokens() can clear it — the
 * resolver may read tokens again later in the same request that saved them.
 *
 * @param array<string, mixed>|null $value Array to store, or null to read.
 * @param bool                      $clear Drop the stored value.
 * @return array<string, mixed>|null
 */
function bridge_tokens_memo(?array $value = null, bool $clear = false): ?array
{
	static $memo = null;

	if ($clear) {
		$memo = null;

		return null;
	}

	if (null !== $value) {
		$memo = $value;
	}

	return $memo;
}

/**
 * The resolved, sanitised, guaranteed-complete token set.
 *
 * @return array<string, mixed>
 */
function bridge_get_tokens(): array
{
	$memo = bridge_tokens_memo();

	if (null !== $memo) {
		return $memo;
	}

	$stored = get_option(BRIDGE_TOKENS_OPTION, array());
	$raw    = bridge_merge_deep(bridge_token_seed(), is_array($stored) ? $stored : array());

	$tokens = bridge_sanitize_tokens($raw);
	bridge_tokens_memo($tokens);

	return $tokens;
}

/**
 * Clamp a value into a numeric range, falling back when it isn't a number.
 *
 * @param mixed $value    Candidate.
 * @param float $min      Lower bound, inclusive.
 * @param float $max      Upper bound, inclusive.
 * @param float $fallback Used when $value is not numeric.
 */
function bridge_clamp_float($value, float $min, float $max, float $fallback): float
{
	if (! is_numeric($value)) {
		return $fallback;
	}

	return min($max, max($min, (float) $value));
}

/**
 * Clamp a token against its declared constraint.
 *
 * @param string $group    Token group: `typography` or `layout`.
 * @param string $key      Token key.
 * @param mixed  $value    Candidate.
 * @param float  $fallback Used when $value is not numeric.
 */
function bridge_clamp_token(string $group, string $key, $value, float $fallback): float
{
	$constraint = bridge_token_constraints()[$group][$key];

	return bridge_clamp_float($value, (float) $constraint['min'], (float) $constraint['max'], $fallback);
}

/**
 * Accept a token only if it is one of its declared options.
 *
 * @param string $group    Token group: `typography` or `layout`.
 * @param string $key      Token key.
 * @param mixed  $value    Candidate.
 * @param string $fallback Used when $value is not a valid option.
 */
function bridge_pick_token(string $group, string $key, $value, string $fallback): string
{
	$options = bridge_token_constraints()[$group][$key]['options'];

	// Scalar first, and `is_scalar()` rather than `is_string()`: the spacing
	// slugs are numeric strings ('20', '30', …), so a client posting a number
	// where one belongs is asking for something real and the cast should be
	// allowed to answer. An array is not, and casting one emits an "Array to
	// string conversion" warning on the way to rejecting it — a warning raised
	// by the code whose job is to reject quietly.
	if (! is_scalar($value)) {
		return $fallback;
	}

	return in_array((string) $value, $options, true) ? (string) $value : $fallback;
}

/**
 * The colour pairs the theme actually draws, and what each has to clear.
 *
 * A palette is not six independent choices. Six slugs produce a fixed set of
 * combinations, because the theme decides where each one lands: `text` on
 * `background` is every paragraph on the site, `background` on `primary` is
 * every word in an Inverted band, `secondary` on `background` is every link.
 * An operator picking a brand colour is picking one side of several pairs at
 * once, and until this existed the screen said nothing about the other side.
 *
 * Only pairs the theme genuinely renders are listed. `accent` on `surface`
 * would be a number about nothing — no rule in the stylesheet puts them
 * together — and a screen full of ratios for combinations that never happen
 * teaches an operator to ignore all of them.
 *
 * Every threshold here is 4.5:1, because every pair is body-sized text
 * (WCAG 2.2 §1.4.3). Headings are large text and would pass at 3:1, but they
 * are drawn in the same colour as the body on every one of these grounds, so
 * the stricter figure is the one that matters.
 *
 * @return array<int, array<string, mixed>>
 */
function bridge_palette_pairs(): array
{
	return array(
		array(
			'fg'    => 'text',
			'bg'    => 'background',
			'label' => __('Body text', 'bridge'),
			'on'    => __('on Background', 'bridge'),
			'min'   => 4.5,
			'note'  => __('Every paragraph on the site.', 'bridge'),
		),
		array(
			'fg'    => 'text',
			'bg'    => 'surface',
			'label' => __('Body text', 'bridge'),
			'on'    => __('on Surface', 'bridge'),
			'min'   => 4.5,
			'note'  => __('The Surface section skin, and any band painted with it.', 'bridge'),
		),
		array(
			'fg'    => 'text',
			'bg'    => 'accent',
			'label' => __('Body text', 'bridge'),
			'on'    => __('on Accent', 'bridge'),
			'min'   => 4.5,
			'note'  => __('The Accent skin keeps the dark foreground rather than inverting.', 'bridge'),
		),
		array(
			'fg'    => 'background',
			'bg'    => 'primary',
			'label' => __('Inverted text', 'bridge'),
			'on'    => __('on Primary', 'bridge'),
			'min'   => 4.5,
			'note'  => __('The Inverted skin: the light foreground on the brand’s dark ground.', 'bridge'),
		),
		array(
			'fg'    => 'background',
			'bg'    => 'tertiary',
			'label' => __('Inverted text', 'bridge'),
			'on'    => __('on Tertiary', 'bridge'),
			'min'   => 4.5,
			'note'  => __('The Alternative skin: the same light foreground on Tertiary.', 'bridge'),
		),
		array(
			'fg'    => 'secondary',
			'bg'    => 'background',
			'label' => __('Links', 'bridge'),
			'on'    => __('on Background', 'bridge'),
			'min'   => 4.5,
			'note'  => __('Every link in running text.', 'bridge'),
		),
		array(
			'fg'    => 'secondary',
			'bg'    => 'surface',
			'label' => __('Links', 'bridge'),
			'on'    => __('on Surface', 'bridge'),
			'min'   => 4.5,
			'note'  => __('The same links, inside a Surface band.', 'bridge'),
		),
	);
}

/**
 * Measure every pair the palette produces.
 *
 * The same arithmetic the buttons already report, pointed at the palette that
 * feeds them — which is where an inaccessible site actually starts. A button
 * scheme can rescue itself by picking a different label; body text cannot,
 * because the two colours in the pair are both the operator's choice.
 *
 * So this reports rather than repairs. There is no safe automatic fix: the
 * theme cannot darken a brand colour on the client's behalf, and a design
 * system that silently overrode the palette would be worse than one that says
 * plainly which pair fails and by how much.
 *
 * @param array<string, mixed> $tokens A sanitised token set.
 * @return array<int, array<string, mixed>>
 */
function bridge_palette_audit(array $tokens): array
{
	$palette = $tokens['brand']['palette'];
	$checks  = array();

	foreach (bridge_palette_pairs() as $pair) {
		$fg    = (string) ($palette[$pair['fg']]['color'] ?? '#000000');
		$bg    = (string) ($palette[$pair['bg']]['color'] ?? '#ffffff');
		$ratio = bridge_contrast_ratio($fg, $bg);

		$checks[] = array(
			'label' => $pair['label'],
			'on'    => $pair['on'],
			'note'  => $pair['note'],
			'fg'    => strtolower($fg),
			'bg'    => strtolower($bg),
			'ratio' => $ratio,
			'min'   => $pair['min'],
			'pass'  => $ratio >= $pair['min'],
		);
	}

	return $checks;
}

/**
 * Measure each card surface against the band it is painted on.
 *
 * Two questions per ground, and only one of them is a success criterion:
 *
 *   `text`  The band's foreground against the card, at 4.5:1. A card inherits
 *           its text from the band rather than naming its own, so this is
 *           1.4.3 for every word inside a card — and it is the check that
 *           catches the classic failure, a light card colour chosen on a light
 *           band while the words stay in the band's dark foreground.
 *
 *   `band`  The card against the band behind it. Reported as a number and
 *           deliberately *not* graded, because there is no threshold to grade
 *           it against: a card is meant to be a quiet step from its ground —
 *           the shipped Light card is 1.09:1 — and the shadow and the corner
 *           are what make it a card. Held to the 3:1 a control would owe, all
 *           four defaults fail, which would put four red badges on a design
 *           nothing is wrong with and teach an operator to ignore the two that
 *           mean something.
 *
 *           `flat` is the case that does mean something: a card the same
 *           colour as its band *and* carrying no shadow is not a quiet step,
 *           it is nothing at all.
 *
 * @param array<string, mixed> $tokens A sanitised token set.
 * @return array<int, array<string, mixed>>
 */
function bridge_card_audit(array $tokens): array
{
	$palette = $tokens['brand']['palette'];
	$colors  = $tokens['cards']['colors'];
	$lifted  = 'none' !== $tokens['cards']['shadow'];
	$checks  = array();

	foreach (bridge_card_grounds() as $key => $entry) {
		$card   = (string) ($colors[$key] ?? $entry['default']);
		$ground = (string) ($palette[$entry['ground']]['color'] ?? '#ffffff');
		$text   = (string) ($palette[$entry['text']]['color'] ?? '#000000');

		$on_card = bridge_contrast_ratio($card, $text);
		$on_band = bridge_contrast_ratio($card, $ground);

		$checks[] = array(
			'key'   => (string) $key,
			'label' => $entry['label'],
			'card'  => strtolower($card),
			'text'  => array(
				'ratio' => $on_card,
				'min'   => 4.5,
				'pass'  => $on_card >= 4.5,
			),
			'band'  => array(
				'ratio' => $on_band,
				// Indistinguishable from its ground, with nothing lifting it.
				'flat'  => $on_band < 1.05 && ! $lifted,
			),
		);
	}

	return $checks;
}

/**
 * A hex colour, or the fallback — for input that may be neither.
 *
 * `sanitize_hex_color()` has two ways of saying no, and only one of them is
 * `null`: an empty string it treats as "no colour" and hands straight back. A
 * plain `??` catches the null and not the empty string, so `{"color": ""}` —
 * which is what a cleared field, a hand-edited option or a partial import
 * produces — survived into the palette as an empty string. That compiles to a
 * custom property with no value, and reads as black to the contrast maths, so
 * the failure showed up as a button whose measured contrast was a fiction.
 *
 * Non-scalars are rejected before the cast rather than after: `(string)` on an
 * array is the literal "Array", which is not a colour and is not an error
 * either.
 *
 * @param mixed  $value    Candidate colour.
 * @param string $fallback Used when the candidate is not a usable colour.
 * @return string A `#rgb` or `#rrggbb` value.
 */
function bridge_hex_or($value, string $fallback): string
{
	$hex = is_scalar($value) ? sanitize_hex_color((string) $value) : null;

	return (is_string($hex) && '' !== $hex) ? $hex : $fallback;
}

/**
 * The footer's headings, as plain short strings.
 *
 * Always the four known slots, whatever arrives: unknown keys are dropped and
 * missing ones come back empty, which bridge_footer_label() reads as "use the
 * theme's wording". Plain text — a heading is not a place for markup — and
 * capped, because a heading that runs to a paragraph is a typo rather than a
 * choice.
 *
 * @param mixed $raw Candidate labels, keyed by slot.
 * @return array{explore: string, services: string, contact: string, legal: string}
 */
function bridge_sanitize_footer_labels($raw): array
{
	$raw    = is_array($raw) ? $raw : array();
	$labels = array();

	foreach (array('explore', 'services', 'contact', 'legal') as $slot) {
		$value          = is_scalar($raw[$slot] ?? null) ? sanitize_text_field((string) $raw[$slot]) : '';
		$labels[$slot] = function_exists('mb_substr') ? mb_substr($value, 0, 60) : substr($value, 0, 60);
	}

	return $labels;
}

/**
 * Reduce arbitrary input to a complete, valid token set.
 *
 * Total by design: anything missing, malformed or out of range is replaced
 * with the default rather than rejected, so a half-filled REST payload or a
 * hand-edited option can never produce a broken design system. This is the
 * only place token input is trusted — validate on write, not on read.
 *
 * @param array<string, mixed> $raw Candidate tokens, possibly partial.
 * @return array<string, mixed>
 */
function bridge_sanitize_tokens(array $raw): array
{
	$defaults = bridge_token_defaults();

	// ---- Brand palette ----------------------------------------------------
	$palette     = array();
	$raw_palette = isset($raw['brand']['palette']) && is_array($raw['brand']['palette'])
		? $raw['brand']['palette']
		: array();

	foreach (bridge_palette_slugs() as $slug => $default_name) {
		$entry = isset($raw_palette[$slug]) && is_array($raw_palette[$slug]) ? $raw_palette[$slug] : array();

		$name = isset($entry['name']) && is_scalar($entry['name'])
			? sanitize_text_field((string) $entry['name'])
			: '';

		$palette[$slug] = array(
			// A leading # and 3 or 6 hex digits, or the default — which is the
			// guarantee every piece of downstream contrast maths and every
			// line of compiled CSS is written against.
			'color' => bridge_hex_or(
				$entry['color'] ?? null,
				$defaults['brand']['palette'][$slug]['color']
			),
			'name'  => '' !== $name ? $name : $default_name,
		);
	}

	// Tertiary arrived after sites had saved their palettes. A record without
	// one takes that site's own Primary rather than the theme default, so a
	// site that has never opened the setting looks exactly as it did.
	if (! isset($raw_palette['tertiary']['color']) || ! is_string($raw_palette['tertiary']['color'])) {
		$palette['tertiary']['color'] = $palette['primary']['color'];
	}

	// ---- Mask shape -------------------------------------------------------
	//
	// An attachment id and nothing more. Not checked against the media library
	// here: the record is portable — `wp bridge export` carries it between
	// environments — and an id that is real on staging and missing on
	// production would be silently dropped on the first save at the far end.
	// Whatever renders it later resolves the id and draws nothing if it has
	// gone, which is the failure that can be seen and fixed.
	//
	// Negatives and non-numbers become 0, which is how "none" is spelled.
	$mask_shape_id = max(0, (int) ($raw['brand']['maskShapeId'] ?? 0));

	// The strapline's swoosh, read exactly as the shape above and for the same
	// reasons. `taglineId` was its name while the whole strapline — words and
	// stroke together — was one uploaded image; the key is read when the new
	// one is empty so a site that chose an image under the old arrangement
	// keeps it rather than being handed a blank picker.
	$swoosh_id = max(0, (int) ($raw['brand']['swooshId'] ?? 0));

	if ($swoosh_id <= 0) {
		$swoosh_id = max(0, (int) ($raw['brand']['taglineId'] ?? 0));
	}

	// ---- Typography -------------------------------------------------------
	$raw_type = isset($raw['typography']) && is_array($raw['typography']) ? $raw['typography'] : array();
	$dt       = $defaults['typography'];

	$font_set = isset($raw_type['fontSet']) ? sanitize_key((string) $raw_type['fontSet']) : '';
	if (! isset(bridge_font_sets()[$font_set])) {
		$font_set = $dt['fontSet'];
	}

	// Google families are validated against the curated catalogue, never
	// accepted as free text: the name is interpolated into an outbound URL and
	// becomes a directory name on disk.
	$google_on = ! empty($raw_type['googleFonts']);

	// Validated per role, not against the whole catalogue: the heading and
	// body lists differ, and a face chosen for the wrong job is a mistake
	// worth catching here rather than shipping to a client's homepage.
	$google_family = static function ($value, string $role) use ($google_on): string {
		$family = is_string($value) ? trim($value) : '';

		if (! $google_on || '' === $family || ! function_exists('bridge_google_families_for')) {
			return '';
		}

		return in_array($family, bridge_google_families_for($role), true) ? $family : '';
	};

	$typography = array(
		'fontSet'           => $font_set,
		'googleFonts'       => $google_on,
		'googleHeading'     => $google_family($raw_type['googleHeading'] ?? '', 'heading'),
		'googleBody'        => $google_family($raw_type['googleBody'] ?? '', 'body'),
		'baseSize'          => bridge_clamp_token('typography', 'baseSize', $raw_type['baseSize'] ?? null, (float) $dt['baseSize']),
		'scaleRatio'        => bridge_clamp_token('typography', 'scaleRatio', $raw_type['scaleRatio'] ?? null, (float) $dt['scaleRatio']),
		'headingWeight'     => bridge_pick_token('typography', 'headingWeight', $raw_type['headingWeight'] ?? '', $dt['headingWeight']),
		'headingCase'       => bridge_pick_token('typography', 'headingCase', $raw_type['headingCase'] ?? '', $dt['headingCase']),
		'bodyLineHeight'    => bridge_clamp_token('typography', 'bodyLineHeight', $raw_type['bodyLineHeight'] ?? null, (float) $dt['bodyLineHeight']),
		'headingLineHeight' => bridge_clamp_token('typography', 'headingLineHeight', $raw_type['headingLineHeight'] ?? null, (float) $dt['headingLineHeight']),
	);

	// ---- Layout -----------------------------------------------------------
	$raw_layout = isset($raw['layout']) && is_array($raw['layout']) ? $raw['layout'] : array();
	$dl         = $defaults['layout'];

	$content_size = (int) round(bridge_clamp_token('layout', 'contentSize', $raw_layout['contentSize'] ?? null, (float) $dl['contentSize']));
	$wide_size    = (int) round(bridge_clamp_token('layout', 'wideSize', $raw_layout['wideSize'] ?? null, (float) $dl['wideSize']));

	// A wide width narrower than the content width makes `alignwide` visibly
	// smaller than the default column — always a mistake, never a choice.
	if ($wide_size < $content_size) {
		$wide_size = $content_size;
	}

	$layout = array(
		'contentSize'      => $content_size,
		'wideSize'         => $wide_size,
		'spacingBase'      => bridge_clamp_token('layout', 'spacingBase', $raw_layout['spacingBase'] ?? null, (float) $dl['spacingBase']),
		'spacingIncrement' => bridge_clamp_token('layout', 'spacingIncrement', $raw_layout['spacingIncrement'] ?? null, (float) $dl['spacingIncrement']),
		'blockGap'         => bridge_pick_token('layout', 'blockGap', $raw_layout['blockGap'] ?? '', $dl['blockGap']),
		'rootPadding'      => bridge_pick_token('layout', 'rootPadding', $raw_layout['rootPadding'] ?? '', $dl['rootPadding']),
		'sectionPadding'   => bridge_pick_token('layout', 'sectionPadding', $raw_layout['sectionPadding'] ?? '', $dl['sectionPadding']),
		'headingGap'       => bridge_pick_token('layout', 'headingGap', $raw_layout['headingGap'] ?? '', $dl['headingGap']),
		'buttonsGap'       => bridge_pick_token('layout', 'buttonsGap', $raw_layout['buttonsGap'] ?? '', $dl['buttonsGap']),
	);

	// ---- Icons ------------------------------------------------------------
	$raw_icons = isset($raw['icons']) && is_array($raw['icons']) ? $raw['icons'] : array();

	$icons = array(
		'weight' => bridge_pick_token('icons', 'weight', $raw_icons['weight'] ?? '', $defaults['icons']['weight']),
	);

	// ---- Buttons ----------------------------------------------------------
	$raw_buttons = isset($raw['buttons']) && is_array($raw['buttons']) ? $raw['buttons'] : array();
	$db          = $defaults['buttons'];

	$raw_button_colors = isset($raw_buttons['colors']) && is_array($raw_buttons['colors']) ? $raw_buttons['colors'] : array();
	$button_fills      = array();

	// Palette slugs, not hex codes. A button fill has to be a colour the brand
	// already has — that is what keeps it tracking a palette change instead of
	// becoming a seventh colour hiding in a settings record. Keyed by ground
	// for the reason the card colours are: a payload missing one gets the
	// default, and one naming a ground this theme does not paint is dropped.
	foreach (bridge_button_grounds() as $key => $entry) {
		$button_fills[$key] = bridge_pick_token('buttons', 'fill', $raw_button_colors[$key] ?? '', $entry['fill']);
	}

	// The Alternative ground arrived after sites had saved their button
	// colours; one with none takes the Inverted fill, the other light-text
	// ground.
	if (! isset($raw_button_colors['alternative'])) {
		$button_fills['alternative'] = $button_fills['inverted'];
	}

	$buttons = array(
		'skin'   => bridge_pick_token('buttons', 'skin', $raw_buttons['skin'] ?? '', $db['skin']),
		'colors' => $button_fills,
	);

	// ---- Cards ------------------------------------------------------------
	$raw_cards = isset($raw['cards']) && is_array($raw['cards']) ? $raw['cards'] : array();
	$dc        = $defaults['cards'];

	$raw_card_colors = isset($raw_cards['colors']) && is_array($raw_cards['colors']) ? $raw_cards['colors'] : array();
	$card_colors     = array();

	// Keyed by ground rather than accumulated from what was submitted, so a
	// payload missing a ground gets the default for it and a payload naming a
	// ground the theme does not paint is dropped.
	foreach (bridge_card_grounds() as $key => $entry) {
		$card_colors[$key] = strtolower(
			bridge_hex_or($raw_card_colors[$key] ?? null, $entry['default'])
		);
	}

	// Likewise the Tertiary card: none saved takes the Primary card colour.
	if (! isset($raw_card_colors['tertiary'])) {
		$card_colors['tertiary'] = $card_colors['primary'];
	}

	/**
	 * The per-style settings.
	 *
	 * Walked from `bridge_card_styles()` rather than from what was submitted,
	 * the same way the grounds above are: a payload missing a style gets that
	 * style's defaults, a payload naming a style the theme does not draw is
	 * dropped, and a field a style does not have is dropped even if the style
	 * is real. So a saved record can only ever describe styles that exist,
	 * with fields those styles actually take.
	 */
	$raw_card_styles = isset($raw_cards['styles']) && is_array($raw_cards['styles']) ? $raw_cards['styles'] : array();
	$style_options   = bridge_card_style_options();
	$card_styles     = array();

	foreach (bridge_card_styles() as $slug => $entry) {
		$submitted = isset($raw_card_styles[$slug]) && is_array($raw_card_styles[$slug])
			? $raw_card_styles[$slug]
			: array();

		$style = array();

		foreach ((array) ($entry['fields'] ?? array()) as $field) {
			$allowed = $style_options[$field] ?? array();
			$default = (string) ($entry[$field] ?? '');

			// A field with no option list is a field the theme cannot check,
			// and an unchecked string is what the sanitiser exists to prevent.
			if (! $allowed) {
				continue;
			}

			$value = is_scalar($submitted[$field] ?? null) ? (string) $submitted[$field] : '';

			$style[$field] = in_array($value, $allowed, true) ? $value : $default;
		}

		$card_styles[$slug] = $style;
	}

	$cards = array(
		'padding' => bridge_pick_token('cards', 'padding', $raw_cards['padding'] ?? '', $dc['padding']),
		// Stored as a whole number of pixels. A radius is read off a design at
		// integer precision and nothing downstream wants 6.4px.
		'radius'  => (int) round(bridge_clamp_token('cards', 'radius', $raw_cards['radius'] ?? null, (float) $dc['radius'])),
		// The cut corner, and how big it is. The size is kept whether or not
		// the cut is on — an operator who turns it off to look at the card
		// without it, and back on, should find the notch the size they left
		// it, not back at five.
		'cutCorner' => ! empty($raw_cards['cutCorner']),
		'cutSize'   => (int) round(bridge_clamp_token('cards', 'cutSize', $raw_cards['cutSize'] ?? null, (float) $dc['cutSize'])),
		'shadow'  => bridge_pick_token('cards', 'shadow', $raw_cards['shadow'] ?? '', $dc['shadow']),
		// Words, so a whole number: wp_trim_words() counts them and half a
		// word is not a length.
		'excerpt' => (int) round(bridge_clamp_token('cards', 'excerpt', $raw_cards['excerpt'] ?? null, (float) $dc['excerpt'])),
		'colors'  => $card_colors,
		'styles'  => $card_styles,
	);

	// ---- Posts ------------------------------------------------------------
	// Which of the three article layouts every post wears, and whether the
	// trail above the headline is drawn. The slug becomes a class on <body>
	// (see bridge_post_body_class()), so it has to be one the theme actually
	// draws — an unrecognised value would produce a class no stylesheet
	// answers and a post with no layout at all.
	$raw_posts = isset($raw['posts']) && is_array($raw['posts']) ? $raw['posts'] : array();
	$raw_meta  = isset($raw_posts['meta']) && is_array($raw_posts['meta']) ? $raw_posts['meta'] : array();

	// The byline's switches, keyed off the defaults rather than a literal list
	// of three: a fourth fact added to the default record is sanitised without
	// a second edit here, and one removed cannot be left behind in a saved
	// record as a key nothing draws.
	$post_meta = array();

	foreach ($defaults['posts']['meta'] as $part => $on) {
		$post_meta[$part] = array_key_exists($part, $raw_meta)
			? (bool) $raw_meta[$part]
			: (bool) $on;
	}

	$posts     = array(
		'template'   => bridge_pick_token(
			'posts',
			'template',
			$raw_posts['template'] ?? '',
			$defaults['posts']['template']
		),
		// `array_key_exists` rather than `! empty()`, which is what the
		// default-off booleans above can afford: this one defaults to *on*, so
		// an absent key has to resolve to true and a saved `false` has to
		// survive. `! empty()` would read both as off and the switch would
		// never stay where it was put.
		'breadcrumb' => array_key_exists('breadcrumb', $raw_posts)
			? (bool) $raw_posts['breadcrumb']
			: (bool) $defaults['posts']['breadcrumb'],
		'meta'       => $post_meta,
		'image'      => bridge_pick_token(
			'posts',
			'image',
			$raw_posts['image'] ?? '',
			$defaults['posts']['image']
		),
		// Briefly stored in pixels (240–960) before it became vh. Anything
		// above 100 can only be one of those, so it falls to the default
		// rather than being clamped to a full-window band.
		'coverMaxHeight' => (int) round(bridge_clamp_token(
			'posts',
			'coverMaxHeight',
			(is_numeric($raw_posts['coverMaxHeight'] ?? null) && (float) $raw_posts['coverMaxHeight'] <= 100)
				? $raw_posts['coverMaxHeight']
				: null,
			(float) $defaults['posts']['coverMaxHeight']
		)),
		// Cast rather than defaulted, the way `site.feeds` is: this one
		// defaults to *off*, so "missing" and "off" are the same answer and
		// there is nothing for a fallback to disambiguate.
		'surface'    => ! empty($raw_posts['surface']),
	);

	// ---- Structure --------------------------------------------------------
	$raw_header = isset($raw['header']) && is_array($raw['header']) ? $raw['header'] : array();
	$raw_footer = isset($raw['footer']) && is_array($raw['footer']) ? $raw['footer'] : array();

	// The nested groups, read once. Without these the `?? ` fallbacks below
	// silently swallow an undefined variable and every logo and button setting
	// resolves to its default no matter what was saved.
	$raw_logo  = isset($raw_header['logo']) && is_array($raw_header['logo']) ? $raw_header['logo'] : array();
	$raw_cta   = isset($raw_header['cta']) && is_array($raw_header['cta']) ? $raw_header['cta'] : array();
	$raw_menus = isset($raw_header['menus']) && is_array($raw_header['menus']) ? $raw_header['menus'] : array();

	// `ctaBar` was this setting's name before the strip stopped holding the call
	// to action. Either key switches the bar on, so a site saved before the
	// rename keeps its bar. Deliberately an OR rather than "new key wins":
	// the seed ships `topBar` too, so an absent-key test would always find the
	// new key present and never reach the old one. Nothing is stuck on — the
	// options page submits a complete draft, so the first save writes the
	// record without the legacy key and this stops mattering.
	$top_bar = ! empty($raw_header['topBar']) || ! empty($raw_header['ctaBar']);

	// `inverseId` was the light logo's name while it was only ever shown under
	// a transparent header. Read when the new key is absent or empty rather
	// than only when it is absent: the seed ships `lightId`, so the merge hands
	// the sanitiser both keys and a plain `??` would always stop at the new
	// one. Nothing is lost by the looser test — 0 means "no light logo", which
	// is exactly when the old key is worth consulting.
	$light_id = max(0, (int) ($raw_logo['lightId'] ?? 0));

	if ($light_id <= 0) {
		$light_id = max(0, (int) ($raw_logo['inverseId'] ?? 0));
	}

	$cta_label = sanitize_text_field((string) ($raw_cta['label'] ?? ''));
	// esc_url_raw rather than a bare string: this becomes an href, and a
	// javascript: URL in a header would run on every page.
	$cta_url = esc_url_raw((string) ($raw_cta['url'] ?? ''));

	// The button used to be implied by having filled in both fields. Records
	// written under that rule carry no `enabled` key, so infer it from the
	// fields rather than switching an existing site's button off on upgrade.
	$cta_enabled = array_key_exists('enabled', $raw_cta)
		? ! empty($raw_cta['enabled'])
		: ('' !== $cta_label && '' !== $cta_url);

	// Checked against the palette rather than picked through bridge_pick_token()
	// for the same reason the header's own backgroundColor is: the valid set is
	// the palette's slugs, which is data, not a fixed list this schema can name.
	// A record written before the setting existed falls to the default, which is
	// the colour the header used to hard-code.
	$cta_color = bridge_pick_palette_slug($raw_cta['color'] ?? null, $defaults['header']['cta']['color']);

	// The menu bar's three colours, each a palette slug and nothing else. Same
	// check as the call to action's fill, three more times.
	$raw_nav = isset($raw_header['nav']) && is_array($raw_header['nav']) ? $raw_header['nav'] : array();

	$nav = array();

	foreach (array('rollover', 'child', 'accent') as $nav_key) {
		$nav[$nav_key] = bridge_pick_palette_slug(
			$raw_nav[$nav_key] ?? null,
			$defaults['header']['nav'][$nav_key]
		);
	}

	// Whether that third colour is spent. Not `! empty()` like the header's
	// other switches: those default to off, so a missing key and a stored
	// `false` mean the same thing and either reading is correct. This one
	// defaults to *on*, and a site upgrading into the setting has no key at
	// all — read the same way it would arrive switched off, and every menu on
	// every such site would silently lose its marker. So the absence of the
	// key is the default and only a value actually stored can turn it off.
	$nav['accentEnabled'] = isset($raw_nav['accentEnabled'])
		? (bool) $raw_nav['accentEnabled']
		: (bool) $defaults['header']['nav']['accentEnabled'];

	$nav['fontSize'] = bridge_pick_token(
		'header',
		'navFontSize',
		$raw_nav['fontSize'] ?? '',
		$defaults['header']['nav']['fontSize']
	);

	$nav['weight'] = bridge_pick_token(
		'header',
		'navWeight',
		$raw_nav['weight'] ?? '',
		$defaults['header']['nav']['weight']
	);

	$header_bg = bridge_pick_palette_slug(
		$raw_header['backgroundColor'] ?? null,
		$defaults['header']['backgroundColor']
	);

	/**
	 * The top bar's ground, defaulting to the header's own.
	 *
	 * The fallback is `$header_bg` and not `$defaults['header']['topBarColor']`,
	 * which is the one interesting thing about this line. Until this setting
	 * existed the strip had no colour of its own at all — it inherited the
	 * header's, whatever that was — so a site whose header is Primary has a
	 * Primary top bar today. Falling back to the *default* slug would repaint
	 * that strip Background on upgrade: a visible change to a site nobody
	 * touched, caused by adding a control.
	 *
	 * It only matters once. The options page submits a complete draft, so the
	 * first save writes an explicit value and the key is never absent again.
	 */
	$top_bar_color = bridge_pick_palette_slug($raw_header['topBarColor'] ?? null, $header_bg);

	$header = array(
		'layout'          => bridge_pick_token('header', 'layout', $raw_header['layout'] ?? '', $defaults['header']['layout']),
		'topBar'          => ! empty($top_bar),
		// Stored on its own rather than inferred from the number existing: an
		// operator who fills in a phone number for the footer has not thereby
		// asked for it in the header. Whether it renders is a second question,
		// asked at render time — see the block.
		'topBarPhone'     => ! empty($raw_header['topBarPhone']),
		'search'          => ! empty($raw_header['search']),
		// Structural validation only. Whether the id still points at a live
		// menu is a question for render time — a menu deleted after it was
		// chosen must not silently rewrite the stored setting to 0, or the
		// choice is lost the moment someone opens the options page.
		'menus'           => array(
			'primary' => max(0, (int) ($raw_menus['primary'] ?? 0)),
			'utility' => max(0, (int) ($raw_menus['utility'] ?? 0)),
			'burger'  => max(0, (int) ($raw_menus['burger'] ?? 0)),
			'locations' => max(0, (int) ($raw_menus['locations'] ?? 0)),
		),
		'locations'       => array(
			'enabled' => ! empty($raw_header['locations']['enabled']),
			'label'   => sanitize_text_field((string) ($raw_header['locations']['label'] ?? '')),
			'source'  => 'site' === ($raw_header['locations']['source'] ?? '') ? 'site' : 'menu',
		),
		// Not a setting any more, and pinned rather than merely hidden.
		//
		// A transparent header is a fact about a template, not about a site:
		// bridge_template_header_background() gives one to `page-landing`, which
		// opens on a hero and never consults this value. Every other template —
		// page, single, archive, search, 404 — opens on ordinary content, and a
		// site-wide `transparent` overlaid the header on it, sliding the first
		// section's text underneath. There was no template where the setting did
		// what an operator picking it would expect.
		//
		// Pinned rather than left to whatever is stored, because the control that
		// wrote it is gone: a site that had chosen `transparent` would otherwise
		// keep an overlaid header with nothing left in the UI to turn it off. The
		// three-way resolution in the header block is unchanged — a block
		// attribute and the template both still outrank this.
		'background'      => 'solid',
		'backgroundColor' => $header_bg,
		'topBarColor'     => $top_bar_color,
		'contrast'        => bridge_pick_token('header', 'contrast', $raw_header['contrast'] ?? '', $defaults['header']['contrast']),
		'sticky'          => ! empty($raw_header['sticky']),
		'border'          => ! empty($raw_header['border']),
		'shadow'          => ! empty($raw_header['shadow']),
		'paddingBlock'    => (int) round(bridge_clamp_token('header', 'paddingBlock', $raw_header['paddingBlock'] ?? null, (float) $defaults['header']['paddingBlock'])),
		'logo'            => array(
			'id'        => max(0, (int) ($raw_logo['id'] ?? 0)),
			'lightId'   => $light_id,
			'faviconId' => max(0, (int) ($raw_logo['faviconId'] ?? 0)),
			'height'    => (int) round(bridge_clamp_token('header', 'logoHeight', $raw_logo['height'] ?? null, (float) $defaults['header']['logo']['height'])),
		),
		'cta'             => array(
			'enabled'   => $cta_enabled,
			'label'     => $cta_label,
			'url'       => $cta_url,
			'color'     => $cta_color,
			// A palette slug, or empty for Auto.
			'textColor' => bridge_pick_palette_slug($raw_cta['textColor'] ?? null, ''),
		),
		'nav'             => $nav,
	);

	$raw_footer_menus = isset($raw_footer['menus']) && is_array($raw_footer['menus']) ? $raw_footer['menus'] : array();
	$raw_footer_cta   = isset($raw_footer['cta']) && is_array($raw_footer['cta']) ? $raw_footer['cta'] : array();
	$raw_footer_loc   = isset($raw_footer['locations']) && is_array($raw_footer['locations']) ? $raw_footer['locations'] : array();

	// `quick` was this slot's name while the footer's first menu column was
	// headed "Quick Links". Read when the new key is absent *or* zero, for the
	// reason the header's `inverseId` is: the defaults are merged in before
	// this runs, so `explore` is always present and a plain `??` would never
	// reach the old key. Zero means "no menu chosen", which is exactly when
	// the previous name is worth consulting — and a site that has since chosen
	// an Explore menu is unaffected, because its new key is not zero.
	$explore_menu = max(0, (int) ($raw_footer_menus['explore'] ?? 0));

	if ($explore_menu <= 0) {
		$explore_menu = max(0, (int) ($raw_footer_menus['quick'] ?? 0));
	}

	$footer = array(
		'style'           => bridge_pick_token('footer', 'style', $raw_footer['style'] ?? '', $defaults['footer']['style']),
		'backgroundColor' => bridge_pick_token(
			'footer',
			'backgroundColor',
			$raw_footer['backgroundColor'] ?? '',
			$defaults['footer']['backgroundColor']
		),
		// Cast rather than defaulted, for the reason `site.feeds` is: a
		// boolean's "missing" and "off" are the same answer.
		'gradient'        => ! empty($raw_footer['gradient']),
		// Rounded to an int because it is written into a percentage in a
		// `color-mix()`, and a shade is not a place fractions buy anything.
		'legalShade'      => (int) round(
			bridge_clamp_token('footer', 'legalShade', $raw_footer['legalShade'] ?? null, (float) $defaults['footer']['legalShade'])
		),
		// Ids only, never validated against the posts here: a menu deleted
		// after it was chosen should fall back quietly at render time rather
		// than rewrite the stored setting, which is what bridge_footer_menu_id()
		// is for. The same reasoning as the header's slots.
		'menus'           => array(
			'explore'  => $explore_menu,
			'services' => max(0, (int) ($raw_footer_menus['services'] ?? 0)),
			'legal'    => max(0, (int) ($raw_footer_menus['legal'] ?? 0)),
		),
		'labels'          => bridge_sanitize_footer_labels($raw_footer['labels'] ?? array()),
		// Empty, or a slug in the palette. A slug that has since gone falls
		// back to empty, which is the footer's own colour.
		'legalColor'      => bridge_pick_palette_slug($raw_footer['legalColor'] ?? '', ''),
		// Absent means on: a record saved before the switch existed drew the
		// accent, and should go on drawing it.
		'legalBorder'     => array_key_exists('legalBorder', $raw_footer) ? ! empty($raw_footer['legalBorder']) : true,
		'headingAccent'   => array_key_exists('headingAccent', $raw_footer) ? ! empty($raw_footer['headingAccent']) : true,
		'align'           => bridge_pick_token('footer', 'align', $raw_footer['align'] ?? '', $defaults['footer']['align']),
		'cta'             => array(
			'enabled' => ! empty($raw_footer_cta['enabled']),
			'label'   => sanitize_text_field((string) ($raw_footer_cta['label'] ?? '')),
			'url'     => esc_url_raw((string) ($raw_footer_cta['url'] ?? '')),
			'style'   => bridge_pick_token('footer', 'ctaStyle', $raw_footer_cta['style'] ?? '', $defaults['footer']['cta']['style']),
		),
		'locations'       => array(
			'enabled'     => ! empty($raw_footer_loc['enabled']),
			'background'  => bridge_pick_palette_slug($raw_footer_loc['background'] ?? '', ''),
			'borderColor' => bridge_pick_palette_slug($raw_footer_loc['borderColor'] ?? '', ''),
			'nameSize'    => bridge_pick_token('footer', 'locationsNameSize', $raw_footer_loc['nameSize'] ?? '', $defaults['footer']['locations']['nameSize']),
			'showAddress' => ! empty($raw_footer_loc['showAddress']),
		),
		// Stored under the attribute names the section blocks use, so the
		// footer hands this group to bridge_band_mask() as it stands.
		'mask'            => ! empty($raw_footer['mask']),
		'maskShade'       => (int) round(
			bridge_clamp_token('footer', 'maskShade', $raw_footer['maskShade'] ?? null, (float) $defaults['footer']['maskShade'])
		),
		'maskSize'        => (int) round(
			bridge_clamp_token('footer', 'maskSize', $raw_footer['maskSize'] ?? null, (float) $defaults['footer']['maskSize'])
		),
		'maskEdge'        => bridge_pick_token('footer', 'maskEdge', $raw_footer['maskEdge'] ?? '', $defaults['footer']['maskEdge']),
		'maskBleed'       => (int) round(
			bridge_clamp_token('footer', 'maskBleed', $raw_footer['maskBleed'] ?? null, (float) $defaults['footer']['maskBleed'])
		),
	);

	// ---- Site output ------------------------------------------------------
	$raw_site = isset($raw['site']) && is_array($raw['site']) ? $raw['site'] : array();

	// Cast rather than defaulted: a boolean's "missing" and "off" are the same
	// answer, so there is nothing for a fallback to disambiguate.
	$site = array(
		'feeds' => ! empty($raw_site['feeds']),
	);

	// ---- Post types -------------------------------------------------------
	//
	// A list, not a map, because the order is the order of the admin menu — and
	// because a map keyed by slug would make renaming a slug indistinguishable
	// from deleting one type and adding another.
	//
	// Everything here is rejected rather than corrected where correcting would
	// be a guess. A slug is the exception: it is derived from the singular name
	// when it is missing, because that is what an operator who left it blank
	// meant, and it is the only field of the three they should never have to
	// think about.
	$post_types = array();
	$taken      = bridge_reserved_post_type_slugs();
	$raw_types  = isset($raw['postTypes']) && is_array($raw['postTypes']) ? $raw['postTypes'] : array();

	foreach ($raw_types as $entry) {
		if (count($post_types) >= bridge_post_type_limit()) {
			break;
		}

		if (! is_array($entry)) {
			continue;
		}

		$singular = isset($entry['singular']) && is_scalar($entry['singular'])
			? sanitize_text_field((string) $entry['singular'])
			: '';
		$plural   = isset($entry['plural']) && is_scalar($entry['plural'])
			? sanitize_text_field((string) $entry['plural'])
			: '';

		// A type with no name is a row an operator started and abandoned, not
		// a content type. Dropped rather than saved as "Untitled", which would
		// put an unnamed menu item in the sidebar of a live site.
		if ('' === $singular) {
			continue;
		}

		if ('' === $plural) {
			$plural = $singular;
		}

		$slug = isset($entry['slug']) && is_scalar($entry['slug']) ? (string) $entry['slug'] : '';

		if ('' === trim($slug)) {
			$slug = $singular;
		}

		// Normalised in the same steps, in the same order, as toSlug() in
		// src/admin/tabs/cpt.jsx. The field an operator types into shows the
		// result live, and the two would be worth nothing if the server
		// disagreed with the preview — a slug that visibly changed on save is
		// the exact thing the live field exists to prevent.
		//
		// Underscores rather than dashes: a post type name may hold either,
		// and both the name and the rewrite slug are set from this one field,
		// so the stored value is the conservative one of the two.
		$slug = sanitize_key(str_replace(array(' ', '-'), '_', $slug));

		// A run of separators is one separator. Otherwise "case   study"
		// becomes `case___study`, which is nobody's intent and reads as a bug
		// in the URL rather than as a typo in a form.
		$slug = (string) preg_replace('/_+/', '_', $slug);

		// Must start with a letter. A leading digit is a legal column value
		// and an illegal query variable, so it is trimmed rather than used to
		// reject the row: "2024 Projects" is a name someone means, and
		// `projects` is what they meant by it.
		$slug = (string) preg_replace('/^[^a-z]+/', '', $slug);

		// Truncated here rather than left to the database, which stores a post
		// type name in a VARCHAR(20) and would do it silently. Trailing
		// separators go after the cut, not before it — the cut is what usually
		// leaves one.
		$slug = rtrim(substr($slug, 0, 20), '_');

		// Whatever is left has to be a post type name. Anything that
		// normalises to nothing — punctuation, a bare number — is a row with
		// no slug, and a row with no slug is not a content type.
		if (! preg_match('/^[a-z][a-z0-9_]*$/', $slug)) {
			continue;
		}

		// Reserved names and duplicates alike. Both are dropped rather than
		// suffixed into uniqueness — a `services_2` an operator never typed is
		// a URL they will not recognise later.
		if (in_array($slug, $taken, true)) {
			continue;
		}

		$taken[]      = $slug;
		$post_types[] = array(
			'singular'      => $singular,
			'plural'        => $plural,
			'slug'          => $slug,
			// Whether the type is registered at all. Absent means yes, for the
			// same reason `hasPages` reads that way: every record written
			// before this switch existed described a type that was on, and a
			// missing key must never be the thing that takes a live site's
			// content type away.
			//
			// Off is not a removal. The row stays in the record with its name,
			// its slug and its settings, and the posts stay in the database —
			// see inc/post-types.php for what stops being registered.
			'enabled'       => ! isset($entry['enabled']) || ! empty($entry['enabled']),
			// Whether the type gets pages of its own on the front end. Absent
			// means yes: a type declared before this field existed was a
			// public one, and a record from that version must not silently
			// take a site's archives away when it is next saved.
			'hasPages'      => ! isset($entry['hasPages']) || ! empty($entry['hasPages']),
			// Whether the type gets a category taxonomy of its own. Absent
			// means no, and this one is the other way round on purpose: the
			// two above describe something a record from an older version of
			// the theme already had, where a taxonomy is something it never
			// did. Reading a missing key as yes would put an empty Categories
			// box on every existing content type the first time anything
			// pressed Save.
			'hasCategories' => ! empty($entry['hasCategories']),
			// Whether items get a Link field — an address somewhere else and
			// the words for it. Only offered on a type with no pages, which
			// has no address of its own (see inc/simple-editor.php), but
			// stored as given. Absent means no, for the reason `hasCategories`
			// gives.
			'hasLink'       => ! empty($entry['hasLink']),
			// Whether items get a featured image. Only offered on a type with
			// no pages — a type with pages always has one — but stored as
			// given. Absent means no, for the reason `hasCategories` gives.
			'hasImage'      => ! empty($entry['hasImage']),
			// Whether items get team member fields — Position, Location and
			// LinkedIn — and are edited as Name and Profile. Pageless types
			// only (see inc/team-fields.php). Absent means no.
			'hasPerson'     => ! empty($entry['hasPerson']),
			// The sidebar icon. Empty means the default, which follows
			// `hasPages` — see bridge_post_type_icon(). Anything not on the
			// theme's list is dropped to empty rather than stored, so a stale
			// or mistyped name falls back to a real icon.
			'icon'          => isset($entry['icon']) && is_string($entry['icon'])
				&& in_array($entry['icon'], bridge_post_type_icons(), true)
				? $entry['icon']
				: '',
		);
	}

	// ---- Blocks -----------------------------------------------------------
	$raw_blocks = isset($raw['blocks']) && is_array($raw['blocks']) ? $raw['blocks'] : array();

	// Sorted and de-duplicated so two records describing the same set are
	// byte-identical — the options page compares them to decide whether there
	// is anything to save.
	$block_names = static function ($value): array {
		$names = array();

		foreach ((array) $value as $name) {
			if (! is_string($name)) {
				continue;
			}

			$name = strtolower(trim($name));

			// namespace/name is the only shape a block name takes, and this
			// value ends up in comparisons against the block registry.
			if (preg_match('#^[a-z][a-z0-9-]*/[a-z][a-z0-9-]*$#', $name)) {
				$names[] = $name;
			}
		}

		$names = array_values(array_unique($names));
		sort($names);

		return $names;
	};

	$disabled = $block_names($raw_blocks['disabled'] ?? array());
	$enabled  = $block_names($raw_blocks['enabled'] ?? array());

	// The editor cannot function without a few of these, so switching them off
	// is not a choice the record is allowed to hold.
	$disabled = array_values(array_diff($disabled, bridge_required_blocks()));

	// Off wins: a block in both lists is a contradiction, and the safer
	// reading of a contradiction in a locked-down theme is the narrower one.
	$enabled = array_values(array_diff($enabled, $disabled));

	return array(
		'brand'      => array('palette' => $palette, 'maskShapeId' => $mask_shape_id, 'swooshId' => $swoosh_id),
		'typography' => $typography,
		'icons'      => $icons,
		'buttons'    => $buttons,
		'cards'      => $cards,
		'posts'      => $posts,
		'header'     => $header,
		'footer'     => $footer,
		'layout'     => $layout,
		'blocks'     => array(
			'enabled'          => $enabled,
			'disabled'         => $disabled,
			// Cast rather than defaulted: a boolean's "missing" and "off" are
			// the same answer.
			'disableDirectory' => ! empty($raw_blocks['disableDirectory']),
		),
		'postTypes'  => $post_types,
		'site'       => $site,
	);
}

/**
 * Persist a token set, sanitising first.
 *
 * The full sanitised structure is stored rather than a sparse diff, so the
 * record is self-describing and portable to another site.
 *
 * @param array<string, mixed> $tokens Candidate tokens, possibly partial.
 * @return bool True when the stored value changed.
 */
function bridge_update_tokens(array $tokens): bool
{
	return update_option(BRIDGE_TOKENS_OPTION, bridge_sanitize_tokens($tokens), true);
}

/**
 * Merge a partial token fragment into what is already stored.
 *
 * @param array<string, mixed> $fragment Partial tokens.
 * @return bool True when the stored value changed.
 */
function bridge_patch_tokens(array $fragment): bool
{
	return bridge_update_tokens(bridge_merge_deep(bridge_get_tokens(), $fragment));
}

/**
 * Short fingerprint of the current token set.
 */
function bridge_tokens_fingerprint(): string
{
	return substr(md5((string) wp_json_encode(bridge_get_tokens())), 0, 12);
}

/**
 * The stored token fingerprint, for versioning token-derived assets.
 */
function bridge_tokens_version(): string
{
	$version = get_option(BRIDGE_TOKENS_VERSION_OPTION, '');

	return is_string($version) && '' !== $version ? $version : bridge_tokens_fingerprint();
}

/**
 * Drop every cached copy of the design system after a token change.
 *
 * Three caches matter, and missing any one produces the classic "I saved it
 * but nothing changed" report:
 *
 *   - Our own request-level memo.
 *   - WordPress's resolved theme.json (static properties on the resolver).
 *   - The generated global stylesheet in the object cache, which persists
 *     across requests wherever Redis or Memcached is configured.
 *
 * wp_clean_theme_json_cache() covers the last two.
 */
function bridge_flush_tokens(): void
{
	bridge_tokens_memo(null, true);

	if (function_exists('wp_clean_theme_json_cache')) {
		wp_clean_theme_json_cache();
	}

	$tokens = bridge_get_tokens();

	update_option(BRIDGE_TOKENS_VERSION_OPTION, bridge_tokens_fingerprint(), true);

	/**
	 * Fires after the design tokens change and every cache has been dropped.
	 *
	 * Later phases hang font preloading and icon sprite regeneration here;
	 * hosting-level cache purges belong here too.
	 *
	 * @param array<string, mixed> $tokens The newly resolved token set.
	 */
	do_action('bridge_tokens_changed', $tokens);
}

/**
 * Flush whenever the token option is written, however it was written.
 *
 * Hooking the generic option actions rather than the option-specific ones
 * catches direct update_option() calls from WP-CLI, migrations and future
 * REST handlers alike. All three pass the option name as the first argument.
 *
 * @param string $option Option name that changed.
 */
function bridge_maybe_flush_tokens($option): void
{
	if (BRIDGE_TOKENS_OPTION === $option) {
		bridge_flush_tokens();
	}
}
add_action('added_option', 'bridge_maybe_flush_tokens');
add_action('updated_option', 'bridge_maybe_flush_tokens');
add_action('deleted_option', 'bridge_maybe_flush_tokens');
