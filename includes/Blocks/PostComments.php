<?php

namespace Zolo\Blocks;

use Zolo\Classes\ZoloAJAX;
use Zolo\Helpers\ZoloHelpers;
defined( 'ABSPATH' ) || exit;

/**
 * Post Category block
 */
class PostComments extends PostBlock {

	/**
	 * Default block attributes
	 *
	 * @var string[]
	 */
	protected $default_block_attributes = [
		'preset'           => 'style-1',
		'showTitle'        => true,
		'showText'         => true,
		'textLimit'        => 30,
		'showAuthor'       => true,
		'authorMiddleText' => '@',
		'showDate'         => true,
		'itemHoverOpacity' => 1,
	];

	/**
	 * Marge attributes
	 *
	 * @return array|mixed|string[]
	 */
	public function get_default_attributes() {
		return array_merge( parent::$default_attributes, $this->default_block_attributes );
	}

	/**
	 * Post category block frontend.
	 *
	 * @param array $attributes .
	 * @return false|string
	 */
	public function render( $attributes ) {

		$attributes                 = wp_parse_args( $attributes, $this->get_default_attributes() );
		$textLimit                  = $attributes['textLimit'] ?? 30;
		$avatarSize                 = $attributes['avatarSize'] ?? '80';
		$commentQuery               = $attributes['commentQuery'] ?? [];
		$commentQuery['textLimit']  = $textLimit;
		$commentQuery['avatarSize'] = $avatarSize;

		// Pending (held) comments are shown only on posts written by someone who could
		// moderate them; anyone who can edit a post can add this block.
		$post_id      = get_the_ID();
		$owner_id     = $post_id ? (int) get_post_field( 'post_author', $post_id ) : 0;
		$can_moderate = (bool) apply_filters( 'zoloblocks/post_comments/show_unapproved', $owner_id && user_can( $owner_id, 'moderate_comments' ), $owner_id );

		$comments = ZoloAJAX::comments_query( $commentQuery, $can_moderate );
		// array to object convert.
		$comments_json   = wp_json_encode( $comments );
		$comments_object = json_decode( $comments_json );

		ob_start();
		ZoloHelpers::views(
			'post-comments',
			[
				'settings'     => $attributes,
				'className'    => '',
				'class_object' => $this,
				'comments'     => $comments_object,
			]
		);
		return ob_get_clean();
	}
}
