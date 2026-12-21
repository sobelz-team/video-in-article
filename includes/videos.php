<?php
namespace VideoInArticle;

defined( 'ABSPATH' ) || exit;

const RATIOS  = array( '16/9', '4/3', '1/1', '9/16' );
const MARGINS = array(
	'left'   => '0 auto 0 0',
	'center' => '0 auto',
	'right'  => '0 0 0 auto',
);

function valid_key( $key ) {
	return is_string( $key ) && preg_match( '/^v[a-f0-9]{8}$/D', $key );
}

function videos_for_post( $post_id ) {
	$videos = get_post_meta( $post_id, META_KEY, true );
	return is_array( $videos ) ? $videos : array();
}

/** Only a library video can supply the URL. No URL or HTML comes from the shortcode. */
function video_attachment( $id ) {
	$attachment = $id > 0 ? get_post( $id ) : null;
	if ( ! $attachment || 'attachment' !== $attachment->post_type ||
		'trash' === $attachment->post_status || ! wp_attachment_is( 'video', $attachment ) ) {
		return null;
	}
	return $attachment;
}

function dimension( $value, $default, $max ) {
	return is_numeric( $value ) ? max( 1, min( $max, (int) $value ) ) : $default;
}

/** Used for both form input and stored metadata, including restored revisions. */
function normalize_video( array $video ) {
	$unit  = 'px' === ( $video['unit'] ?? '' ) ? 'px' : '%';
	$mode  = $video['mode'] ?? 'auto';
	$align = $video['align'] ?? 'center';
	$file  = $video['attachment'] ?? 0;

	return array(
		'attachment' => is_numeric( $file ) ? (int) $file : 0,
		'width'      => dimension( $video['width'] ?? null, 100, 'px' === $unit ? 7680 : 100 ),
		'unit'       => $unit,
		'mode'       => ( 'fixed' === $mode || in_array( $mode, RATIOS, true ) ) ? $mode : 'auto',
		'height'     => dimension( $video['height'] ?? null, 360, 7680 ),
		'align'      => is_string( $align ) && isset( MARGINS[ $align ] ) ? $align : 'center',
		'fit'        => 'cover' === ( $video['fit'] ?? '' ) ? 'cover' : 'contain',
	);
}

function render_video( $atts ) {
	$key     = $atts['id'] ?? '';
	$post_id = get_the_ID();
	if ( ! valid_key( $key ) || ! $post_id ||
		! in_array( get_post_type( $post_id ), POST_TYPES, true ) || post_password_required( $post_id ) ) {
		return '';
	}

	$videos = videos_for_post( $post_id );
	if ( ! isset( $videos[ $key ] ) || ! is_array( $videos[ $key ] ) ) {
		return '';
	}

	$video = normalize_video( $videos[ $key ] );
	$file  = video_attachment( $video['attachment'] );
	$url   = $file ? esc_url( wp_get_attachment_url( $file->ID ), array( 'http', 'https' ) ) : '';
	if ( ! $url ) {
		return '';
	}

	$height = 'fixed' === $video['mode'] ? $video['height'] . 'px' : 'auto';
	$ratio  = in_array( $video['mode'], RATIOS, true ) ? $video['mode'] : 'auto';
	$meta   = wp_get_attachment_metadata( $file->ID );
	if ( 'auto' === $video['mode'] && ! empty( $meta['width'] ) && ! empty( $meta['height'] ) ) {
		// Reserve the right amount of space before the video's metadata loads.
		$ratio = sprintf( 'auto %d/%d', absint( $meta['width'] ), absint( $meta['height'] ) );
	}

	// Keep the outer block in the theme's content column. Align the player inside it.
	$style = sprintf(
		'display:block;box-sizing:border-box;width:%s !important;max-width:100%% !important;height:%s !important;aspect-ratio:%s;object-fit:%s;margin:%s !important;background:#000;',
		$video['width'] . $video['unit'],
		$height,
		$ratio,
		$video['fit'],
		MARGINS[ $video['align'] ]
	);

	return sprintf(
		'<div class="via-video"><video controls playsinline preload="metadata" style="%s" aria-label="%s" src="%s"><a href="%s">%s</a></video></div>',
		esc_attr( $style ),
		esc_attr( get_the_title( $file ) ?: __( 'Video', 'video-in-article' ) ),
		$url,
		$url,
		esc_html__( 'Open video', 'video-in-article' )
	);
}
