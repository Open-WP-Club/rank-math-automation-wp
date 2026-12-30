<?php
// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * The sync fills Rank Math's title, description and focus keyword only where
 * they are empty: what an editor wrote in Rank Math is never replaced. What
 * the plugin wrote is kept in _wrms_written, so "Remove" takes away only that.
 */

const WRMS_SEO_KEYS = array( 'rank_math_title', 'rank_math_description', 'rank_math_focus_keyword' );

function wrms_auto_sync_enabled() {
	return get_option( 'wrms_auto_sync', '0' ) === '1' && is_plugin_active( 'seo-by-rank-math/rank-math.php' );
}

/**
 * Plain text for a meta description: no tags, shortcodes or extra spaces.
 */
function wrms_seo_text( $text, $words = 30 ) {
	$text = wp_strip_all_tags( strip_shortcodes( (string) $text ) );
	$text = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( $text, ENT_QUOTES, 'UTF-8' ) ) );
	return $text === '' ? '' : wp_trim_words( $text, $words, '...' );
}

/**
 * A value counts as empty when it is blank or the "Auto Draft" title that an
 * earlier version copied from new posts before they had a title.
 */
function wrms_meta_is_empty( $value ) {
	$value = trim( (string) $value );
	return $value === '' || $value === 'Auto Draft' || $value === __( 'Auto Draft' ); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- core's own string
}

/**
 * Write the values whose field is empty, and remember what was written.
 *
 * @param string $meta_type post|term
 */
function wrms_fill_meta( $meta_type, $id, array $values ) {
	$written = get_metadata( $meta_type, $id, '_wrms_written', true );
	$written = is_array( $written ) ? $written : array();

	foreach ( $values as $key => $value ) {
		$value = (string) $value;
		if ( $value === '' || ! wrms_meta_is_empty( get_metadata( $meta_type, $id, $key, true ) ) ) {
			continue;
		}
		update_metadata( $meta_type, $id, $key, $value );
		$written[ $key ] = $value;
	}

	update_metadata( $meta_type, $id, '_wrms_written', $written );
	update_metadata( $meta_type, $id, '_wrms_synced', '1' );
}

/**
 * Remove only the values the plugin wrote and that nobody has changed since.
 * For items synced before 0.0.8, which have no record, a value is removed
 * only when it is exactly what the plugin would write now.
 *
 * @param string $meta_type post|term
 */
function wrms_unfill_meta( $meta_type, $id, array $candidates ) {
	$written = get_metadata( $meta_type, $id, '_wrms_written', true );
	$written = is_array( $written ) ? $written : $candidates;

	foreach ( WRMS_SEO_KEYS as $key ) {
		$current = (string) get_metadata( $meta_type, $id, $key, true );
		if ( isset( $written[ $key ] ) && $current !== '' && $current === (string) $written[ $key ] ) {
			delete_metadata( $meta_type, $id, $key );
		}
	}

	delete_metadata( $meta_type, $id, '_wrms_written' );
	delete_metadata( $meta_type, $id, '_wrms_synced' );
}

// -----------------------------------------------------------------------------
// What each type would get
// -----------------------------------------------------------------------------

function wrms_product_candidates( $post_id ) {
	$product = function_exists( 'wc_get_product' ) ? wc_get_product( $post_id ) : null;
	if ( ! $product ) {
		return array();
	}

	$name        = $product->get_name();
	$description = wrms_seo_text( $product->get_short_description() );
	if ( $description === '' ) {
		$description = wrms_seo_text( $product->get_description() );
	}

	return array(
		'rank_math_title'         => $name,
		'rank_math_description'   => $description,
		'rank_math_focus_keyword' => wrms_add_secondary_keywords( $name, (int) $post_id ),
	);
}

function wrms_post_candidates( $post_id ) {
	$title = get_the_title( $post_id );
	$text  = has_excerpt( $post_id ) ? get_post_field( 'post_excerpt', $post_id ) : get_post_field( 'post_content', $post_id );

	return array(
		'rank_math_title'         => $title,
		'rank_math_description'   => wrms_seo_text( $text ),
		'rank_math_focus_keyword' => $title,
	);
}

function wrms_media_candidates( $post_id ) {
	$title       = get_the_title( $post_id );
	$caption     = wp_get_attachment_caption( $post_id );
	$description = $caption ? $caption : get_post_meta( $post_id, '_wp_attachment_image_alt', true );

	return array(
		'rank_math_title'         => $title,
		'rank_math_description'   => wrms_seo_text( $description ),
		'rank_math_focus_keyword' => $title,
	);
}

function wrms_category_candidates( $term_id ) {
	$term = get_term( $term_id, 'product_cat' );
	if ( ! $term || is_wp_error( $term ) ) {
		return array();
	}

	return array(
		'rank_math_title'         => $term->name,
		'rank_math_description'   => wrms_seo_text( $term->description ),
		'rank_math_focus_keyword' => $term->name,
	);
}

// -----------------------------------------------------------------------------
// Sync one item (manual sync, daily sync and the save hooks)
// -----------------------------------------------------------------------------

function wrms_sync_product_meta( $post_id ) {
	$values = wrms_product_candidates( $post_id );
	if ( $values ) {
		wrms_fill_meta( 'post', $post_id, $values );
	}
}

function wrms_sync_post_meta( $post_id ) {
	wrms_fill_meta( 'post', $post_id, wrms_post_candidates( $post_id ) );
}

function wrms_sync_media_meta( $post_id ) {
	wrms_fill_meta( 'post', $post_id, wrms_media_candidates( $post_id ) );
}

function wrms_sync_category_meta( $term_id ) {
	$values = wrms_category_candidates( $term_id );
	if ( $values ) {
		wrms_fill_meta( 'term', $term_id, $values );
	}
}

/**
 * Whether a saved post is one to sync: not a revision, an autosave, or a
 * new post that has no title yet.
 */
function wrms_is_syncable_save( $post_id, $post ) {
	if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
		return false;
	}
	$post = $post instanceof WP_Post ? $post : get_post( $post_id );
	return $post && ! in_array( $post->post_status, array( 'auto-draft', 'trash' ), true );
}

// -----------------------------------------------------------------------------
// Automatic sync on save
// -----------------------------------------------------------------------------

add_action( 'save_post_product', 'wrms_maybe_sync_product', 10, 3 );
function wrms_maybe_sync_product( $post_id, $post = null, $update = false ) {
	if ( wrms_auto_sync_enabled() && wrms_is_syncable_save( $post_id, $post ) ) {
		wrms_sync_product_meta( $post_id );
	}
}

add_action( 'edited_product_cat', 'wrms_maybe_sync_category', 10, 2 );
add_action( 'created_product_cat', 'wrms_maybe_sync_category', 10, 2 );
function wrms_maybe_sync_category( $term_id, $tt_id = 0 ) {
	if ( wrms_auto_sync_enabled() ) {
		wrms_sync_category_meta( $term_id );
	}
}

add_action( 'save_post_page', 'wrms_maybe_sync_page', 10, 3 );
function wrms_maybe_sync_page( $post_id, $post = null, $update = false ) {
	if ( wrms_auto_sync_enabled() && wrms_is_syncable_save( $post_id, $post ) ) {
		wrms_sync_post_meta( $post_id );
	}
}

add_action( 'add_attachment', 'wrms_maybe_sync_media' );
add_action( 'edit_attachment', 'wrms_maybe_sync_media' );
function wrms_maybe_sync_media( $post_id ) {
	if ( wrms_auto_sync_enabled() ) {
		wrms_sync_media_meta( $post_id );
	}
}

add_action( 'save_post_post', 'wrms_maybe_sync_post', 10, 3 );
function wrms_maybe_sync_post( $post_id, $post = null, $update = false ) {
	if ( wrms_auto_sync_enabled() && wrms_is_syncable_save( $post_id, $post ) ) {
		wrms_sync_post_meta( $post_id );
	}
}

// -----------------------------------------------------------------------------
// Sync everything (daily cron)
// -----------------------------------------------------------------------------

function wrms_sync_all_posts() {
	foreach ( get_posts(
		array(
			'post_type'      => 'post',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	) as $id ) {
		wrms_sync_post_meta( $id );
	}
}

function wrms_sync_all_products() {
	foreach ( get_posts(
		array(
			'post_type'      => 'product',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	) as $id ) {
		wrms_sync_product_meta( $id );
	}
}

function wrms_sync_all_categories() {
	$categories = get_terms(
		array(
			'taxonomy'   => 'product_cat',
			'hide_empty' => false,
			'fields'     => 'ids',
		)
	);
	if ( is_wp_error( $categories ) ) {
		return;
	}
	foreach ( $categories as $term_id ) {
		wrms_sync_category_meta( $term_id );
	}
}

function wrms_sync_all_pages() {
	foreach ( get_posts(
		array(
			'post_type'      => 'page',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	) as $id ) {
		wrms_sync_post_meta( $id );
	}
}

function wrms_sync_all_media() {
	foreach ( get_posts(
		array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	) as $id ) {
		wrms_sync_media_meta( $id );
	}
}
