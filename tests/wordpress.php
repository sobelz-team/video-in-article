<?php
/**
 * Run with wp eval-file tests/wordpress.php --user=<administrator> on a disposable WordPress site.
 * Activate WooCommerce to include the product editor and description checks.
 */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

if ( ! shortcode_exists( 'via_video' ) || ! current_user_can( 'manage_options' ) ) {
	WP_CLI::error( 'Activate Video in Article and select an administrator with --user.' );
}

// WP-CLI normally skips the post editor.
if ( ! is_admin() ) {
	require_once dirname( __DIR__ ) . '/includes/editor.php';
	VideoInArticle\register_editor_hooks();
}

$check = static function ( $result, $message ) {
	if ( ! $result ) {
		throw new RuntimeException( $message );
	}
	WP_CLI::log( 'PASS ' . $message );
};

$original_user = get_current_user_id();
$original_post = $GLOBALS['post'] ?? null;
$original_form = $_POST;
$posts         = array();
$files         = array();

try {
	foreach ( array( 'Article', 'Other article' ) as $title ) {
		$posts[] = wp_insert_post( array( 'post_title' => $title, 'post_status' => 'draft' ), true );
	}
	$check( ! is_wp_error( $posts[0] ) && ! is_wp_error( $posts[1] ), 'Created two test posts' );

	foreach ( array( 'mp4' => 'video/mp4', 'jpg' => 'image/jpeg' ) as $extension => $type ) {
		$name    = 'via-test-' . wp_generate_uuid4() . '.' . $extension;
		$files[] = wp_insert_attachment(
			array( 'post_mime_type' => $type, 'post_title' => $name, 'post_status' => 'inherit' ),
			$name,
			$posts[0]
		);
	}
	$check( $files[0] && $files[1], 'Created video and image records' );

	$post_id = $posts[0];
	$key     = 'v12345678';
	$code    = '[via_video id="' . $key . '"]';
	$video   = array( 'attachment' => $files[0], 'width' => 480, 'unit' => 'px', 'align' => 'right' );
	$submit  = static function ( $data, $nonce = true ) use ( $post_id ) {
		$_POST['via_nonce']  = $nonce ? wp_create_nonce( 'via_save_' . $post_id ) : '';
		$_POST['via_videos'] = wp_slash( is_string( $data ) ? $data : wp_json_encode( $data ) );
		VideoInArticle\save_videos( $post_id );
	};

	$GLOBALS['post'] = get_post( $post_id );
	$submit( array( $key => $video ) );
	$html = do_shortcode( $code );
	$check( str_contains( $html, '<video controls playsinline' ) && str_contains( $html, 'width:480px' )
		&& str_contains( $html, 'max-width:100%' ) && str_contains( $html, 'margin:0 0 0 auto' ), 'Responsive right-aligned player' );

	$GLOBALS['post'] = get_post( $posts[1] );
	$check( '' === do_shortcode( $code ), 'Shortcodes stay in their own post' );
	$GLOBALS['post'] = get_post( $post_id );
	$check( '' === do_shortcode( '[via_video]' ) && '' === do_shortcode( '[via_video id="vabcdef01"]' ), 'Unknown shortcodes produce no player' );

	$submit( array(), false );
	$check( do_shortcode( $code ) === $html, 'Invalid nonce cannot clear settings' );
	wp_set_current_user( 0 );
	$submit( array() );
	wp_set_current_user( $original_user );
	$check( do_shortcode( $code ) === $html, 'Users without edit permission cannot clear settings' );
	$submit( '{broken' );
	$check( do_shortcode( $code ) === $html, 'Malformed JSON preserves settings' );
	$submit( array( $key => array( 'attachment' => $files[1] ) ) );
	$check( do_shortcode( $code ) === $html, 'Reject non-video replacements' );

	$submit(
		array(
			$key => array(
				'attachment' => $files[0],
				'width'      => 999,
				'unit'       => ';color:red',
				'mode'       => 'fixed',
				'height'     => -88,
				'align'      => array( 1 ),
				'fit'        => 'cover;opacity:0',
			),
		)
	);
	$html = do_shortcode( $code );
	$check( str_contains( $html, 'width:100%' ) && str_contains( $html, 'height:1px' ) && str_contains( $html, 'object-fit:contain' )
		&& ! str_contains( $html, 'opacity' ) && ! str_contains( $html, 'color:red' ), 'Clamp dimensions and allow only known CSS values' );

	$submit( array( $key => $video + array( 'mode' => '9/16', 'fit' => 'cover' ) ) );
	$check( str_contains( do_shortcode( $code ), 'aspect-ratio:9/16;object-fit:cover' ), 'The same shortcode reflects new settings' );

	if ( post_type_exists( 'product' ) ) {
		$meta = get_registered_meta_keys( 'post', 'product' );
		$check( isset( $meta['_via_videos'] ) && post_type_supports( 'product', 'revisions' ) === $meta['_via_videos']['revisions_enabled'],
			'Product video metadata respects product revision support' );

		$product_id = wp_insert_post( array( 'post_type' => 'product', 'post_title' => 'Test product', 'post_status' => 'draft' ), true );
		$posts[]    = $product_id;
		$check( ! is_wp_error( $product_id ), 'Created a test product' );
		$GLOBALS['post'] = get_post( $product_id );
		do_action( 'add_meta_boxes_product', $GLOBALS['post'] );
		$check( isset( $GLOBALS['wp_meta_boxes']['product']['normal']['high']['via-videos'] ), 'Product editor includes the video panel' );
		$check( '' === do_shortcode( $code ), 'Products do not inherit article videos' );

		$_POST['via_nonce']  = wp_create_nonce( 'via_save_' . $product_id );
		$_POST['via_videos'] = wp_slash( wp_json_encode( array( $key => $video ) ) );
		wp_update_post( array( 'ID' => $product_id, 'post_content' => $code, 'post_excerpt' => 'Short description' ) );
		$GLOBALS['post'] = get_post( $product_id );
		$description     = apply_filters( 'the_content', $GLOBALS['post']->post_content );
		$check( str_contains( $description, '<video controls playsinline' ) && str_contains( $description, 'width:480px' )
			&& 'Short description' === $GLOBALS['post']->post_excerpt, 'Product saves and displays the player in the main description' );

		$_POST['via_videos'] = '{}';
		$_POST['via_nonce']  = wp_create_nonce( 'via_save_' . $post_id );
		wp_update_post( array( 'ID' => $product_id ) );
		$check( '' !== do_shortcode( $code ), 'An article nonce cannot clear product videos' );
		$_POST['via_nonce'] = wp_create_nonce( 'via_save_' . $product_id );
		wp_update_post( array( 'ID' => $product_id ) );
		$check( ! metadata_exists( 'post', $product_id, '_via_videos' ) && '' === do_shortcode( $code ), 'Product videos can be removed' );
		$GLOBALS['post'] = get_post( $post_id );
		$check( str_contains( do_shortcode( $code ), 'aspect-ratio:9/16;object-fit:cover' ), 'Product changes leave the article intact' );
	} else {
		WP_CLI::log( 'SKIP Product tests require the product post type.' );
	}

	wp_delete_attachment( $files[0], true );
	$check( '' === do_shortcode( $code ), 'Missing attachments leave no broken player' );
	$submit( array() );
	$check( ! metadata_exists( 'post', $post_id, '_via_videos' ), 'Removing the final video clears the metadata' );
} finally {
	$_POST            = $original_form;
	$GLOBALS['post'] = $original_post;
	wp_set_current_user( $original_user );
	foreach ( $files as $id ) {
		if ( $id ) {
			wp_delete_attachment( $id, true );
		}
	}
	foreach ( $posts as $id ) {
		if ( is_int( $id ) && $id > 0 ) {
			wp_delete_post( $id, true );
		}
	}
}
