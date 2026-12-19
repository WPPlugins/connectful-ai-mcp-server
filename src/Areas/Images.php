<?php
/**
 * Image attachments named by the assistant.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Areas;

use Connectful\Connector\Content\Access;
use Connectful\Connector\Content\ContentTypes;
use Connectful\Connector\Rest\ApiError;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** A logo or icon must be a visible image of the media library. */
class Images {

	/**
	 * @param int    $id    Attachment id, 0 for none.
	 * @param string $field Wire field name for errors.
	 * @return int
	 * @throws ApiError invalid_value when it is not a visible image.
	 */
	public static function check( $id, $field ) {
		if ( 0 === $id ) {
			return 0;
		}
		$file = get_post( $id );
		if ( ! Access::is_visible( $file ) || ContentTypes::MEDIA !== $file->post_type || ! wp_attachment_is_image( $id ) ) {
			throw ApiError::value( esc_html( $field ), 'Use the id of a visible image in the media library, or 0.' );
		}
		return $id;
	}

	/**
	 * @param string $json Encoded value.
	 * @return string 64 hex characters.
	 */
	public static function hash( $json ) {
		return hash( 'sha256', $json );
	}

	/**
	 * @param mixed $value Value.
	 * @return string Stable JSON.
	 */
	public static function json( $value ) {
		return (string) wp_json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	}
}
