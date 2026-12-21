<?php
namespace VideoInArticle;

defined( 'ABSPATH' ) || exit;

$is_product = 'product' === $post->post_type;
wp_nonce_field( 'via_save_' . $post->ID, 'via_nonce', false );
?>
<div id="via-panel" data-items="<?php echo esc_attr( wp_json_encode( $items ) ); ?>">
	<input type="hidden" name="via_videos" disabled>
	<div class="via-intro">
		<p>
			<?php
			echo $is_product
				? esc_html__( 'Select videos, then place each shortcode in the product description. Save the product to keep your changes.', 'video-in-article' )
				: esc_html__( 'Select videos, then place each shortcode anywhere in this post. Save the post to keep your changes.', 'video-in-article' );
			?>
		</p>
		<button type="button" class="button button-primary via-add">
			<span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>
			<?php esc_html_e( 'Add video', 'video-in-article' ); ?>
		</button>
	</div>
	<div class="via-list"></div>

	<template id="via-card-template">
		<section class="via-card">
			<div class="via-head">
				<div class="via-file">
					<span class="dashicons dashicons-video-alt3" aria-hidden="true"></span>
					<strong class="via-name" dir="auto"></strong>
					<span class="via-size" dir="ltr"></span>
				</div>
				<button type="button" class="button-link via-replace"><?php esc_html_e( 'Replace', 'video-in-article' ); ?></button>
				<button type="button" class="button-link button-link-delete via-remove"><?php esc_html_e( 'Remove', 'video-in-article' ); ?></button>
			</div>

			<div class="via-fields">
				<fieldset>
					<legend><?php esc_html_e( 'Width', 'video-in-article' ); ?></legend>
					<div class="via-width-group">
						<input type="text" inputmode="numeric" dir="ltr" data-field="width" aria-label="<?php esc_attr_e( 'Width', 'video-in-article' ); ?>">
						<select data-field="unit" aria-label="<?php esc_attr_e( 'Width unit', 'video-in-article' ); ?>">
							<option value="%"><?php esc_html_e( 'Percent', 'video-in-article' ); ?></option>
							<option value="px"><?php esc_html_e( 'Pixels', 'video-in-article' ); ?></option>
						</select>
					</div>
				</fieldset>
				<label>
					<?php esc_html_e( 'Height', 'video-in-article' ); ?>
					<select data-field="mode">
						<option value="auto"><?php esc_html_e( 'Automatic', 'video-in-article' ); ?></option>
						<option value="fixed"><?php esc_html_e( 'Custom height', 'video-in-article' ); ?></option>
						<?php foreach ( RATIOS as $ratio ) : ?>
							<option dir="ltr" value="<?php echo esc_attr( $ratio ); ?>"><?php echo esc_html( str_replace( '/', ':', $ratio ) ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label class="via-height" hidden>
					<?php esc_html_e( 'Height (px)', 'video-in-article' ); ?>
					<input type="text" inputmode="numeric" dir="ltr" data-field="height">
				</label>
				<label class="via-fit" hidden>
					<?php esc_html_e( 'Inside the frame', 'video-in-article' ); ?>
					<select data-field="fit">
						<option value="contain"><?php esc_html_e( 'Show entire video', 'video-in-article' ); ?></option>
						<option value="cover"><?php esc_html_e( 'Crop to fill', 'video-in-article' ); ?></option>
					</select>
				</label>
				<fieldset>
					<legend><?php esc_html_e( 'Alignment', 'video-in-article' ); ?></legend>
					<div class="via-alignment" dir="ltr">
						<?php
						$labels = array(
							'left'   => __( 'Left', 'video-in-article' ),
							'center' => __( 'Center', 'video-in-article' ),
							'right'  => __( 'Right', 'video-in-article' ),
						);
						foreach ( $labels as $value => $label ) :
							?>
							<button type="button" class="button" data-align="<?php echo esc_attr( $value ); ?>" aria-label="<?php echo esc_attr( $label ); ?>" title="<?php echo esc_attr( $label ); ?>">
								<span class="dashicons dashicons-editor-align<?php echo esc_attr( $value ); ?>" aria-hidden="true"></span>
							</button>
						<?php endforeach; ?>
					</div>
				</fieldset>
			</div>

			<details class="via-preview">
				<summary><?php esc_html_e( 'Preview', 'video-in-article' ); ?></summary>
				<div class="via-stage">
					<video playsinline controls preload="metadata"></video>
					<p class="via-error" role="alert" hidden></p>
				</div>
			</details>

			<div class="via-footer">
				<input class="via-code" type="text" dir="ltr" readonly aria-label="<?php esc_attr_e( 'Shortcode', 'video-in-article' ); ?>">
				<button type="button" class="button via-copy">
					<span class="dashicons dashicons-clipboard" aria-hidden="true"></span>
					<?php esc_html_e( 'Copy shortcode', 'video-in-article' ); ?>
				</button>
				<button type="button" class="button via-insert">
					<?php
					echo $is_product
						? esc_html__( 'Insert into product description', 'video-in-article' )
						: esc_html__( 'Insert into post', 'video-in-article' );
					?>
				</button>
				<span class="via-status" role="status"></span>
			</div>
		</section>
	</template>
</div>
