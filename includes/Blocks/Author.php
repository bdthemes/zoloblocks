<?php

namespace Zolo\Blocks;

use Zolo\Classes\ZoloAJAX;
use Zolo\Helpers\ZoloHelpers;
defined( 'ABSPATH' ) || exit;

/**
 * Post Category block
 */
class Author extends PostBlock {

	/**
	 * Default block attributes
	 *
	 * @var string[]
	 */
	protected $default_block_attributes = [
		'preset'           => 'grid',
		'showAvatar'       => true,
		'showName'         => true,
		'showDescription'  => false,
		'showRole'         => true,
		'showSocialLink'   => false,
		'showPostCount'    => true,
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
	 * Whether this block may list users who have not published anything and show
	 * e-mail links.
	 *
	 * The block can be added by anyone who can edit a post (a Contributor), and its
	 * query can name any role, so without this check such a user could publish every
	 * account's e-mail address. It is allowed when the author of the post that holds
	 * the block can list users (an Administrator building a team page).
	 *
	 * @return bool
	 */
	public static function can_show_private_user_data() {
		$post_id  = get_the_ID();
		$owner_id = $post_id ? (int) get_post_field( 'post_author', $post_id ) : 0;
		$allowed  = $owner_id && user_can( $owner_id, 'list_users' );

		/**
		 * Filters whether the Author block may list users who have not published
		 * anything and show their e-mail addresses.
		 *
		 * @param bool $allowed  Whether the author of the post holding the block can list users.
		 * @param int  $owner_id Author of that post, 0 if unknown.
		 */
		return (bool) apply_filters( 'zoloblocks/author/show_private_user_data', $allowed, $owner_id );
	}

	/**
	 * Post category block frontend.
	 *
	 * @param array $attributes .
	 * @return false|string
	 */
	public function render( $attributes ) {

		$attributes   = wp_parse_args( $attributes, $this->get_default_attributes() );
		$show_private = self::can_show_private_user_data();
		$users        = ZoloAJAX::author_query( $attributes['authorQuery'] ?? [], $show_private );

		if ( ! $show_private && ! empty( $attributes['socialLinks'] ) && is_array( $attributes['socialLinks'] ) ) {
			// E-mail addresses are account data, not public profile data.
			$attributes['socialLinks'] = array_values(
				array_filter(
					$attributes['socialLinks'],
					function ( $link ) {
						return ! ( is_array( $link ) && isset( $link['value'] ) && 'email' === $link['value'] );
					}
				)
			);
		}
		$user_json   = wp_json_encode( $users );
		$user_object = json_decode( $user_json );

		ob_start();
		ZoloHelpers::views(
			'author',
			[
				'settings'     => $attributes,
				'className'    => '',
				'class_object' => $this,
				'authors'      => $user_object,
			]
		);
		return ob_get_clean();
	}
}
