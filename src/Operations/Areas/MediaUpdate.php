<?php
/**
 * Operation media.update.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Operations\Areas;

use Connectful\Connector\Content\Access;
use Connectful\Connector\Content\CodeGuard;
use Connectful\Connector\Content\ContentTypes;
use Connectful\Connector\Content\Revision;
use Connectful\Connector\Content\Sanitizer;
use Connectful\Connector\Operations\Arguments;
use Connectful\Connector\Operations\CallContext;
use Connectful\Connector\Rest\ApiError;
use Connectful\Connector\Write\Plan;
use Connectful\Connector\Write\State;
use Connectful\Connector\Write\WriteOperation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Title, alternative text, caption and description of a file. The file itself never changes. */
class MediaUpdate extends WriteOperation {

	const LIMITS = array(
		'title'       => 300,
		'alt'         => 1000,
		'caption'     => 5000,
		'description' => 100000,
	);

	/** {@inheritDoc} */
	public function scope( array $args, CallContext $context ) {
		$file = self::file( $args );
		$context->target_id = $file->ID;
		return new Plan( 'media' );
	}

	/** {@inheritDoc} */
	public function prepare( Plan $plan, array $args, CallContext $context ) {
		$input = new Arguments( $args, array_merge( array( 'id', 'revision_hash' ), array_keys( self::LIMITS ) ) );
		$file  = Access::post( $input->positive( 'id' ), 'write', $context->admin_id() );
		$hash  = $input->revision();
		$input->require_one( array_keys( self::LIMITS ) );
		if ( ! hash_equals( Revision::hash( $file ), $hash ) ) {
			throw ApiError::stale();
		}
		$cells = array(
			'title'       => array( 'k' => 'post', 'id' => $file->ID, 'field' => 'title' ),
			'caption'     => array( 'k' => 'post', 'id' => $file->ID, 'field' => 'excerpt' ),
			'description' => array( 'k' => 'post', 'id' => $file->ID, 'field' => 'content' ),
			'alt'         => array( 'k' => 'meta', 'id' => $file->ID, 'key' => '_wp_attachment_image_alt' ),
		);
		$current = array(
			'title'       => $file->post_title,
			'caption'     => $file->post_excerpt,
			'description' => $file->post_content,
			'alt'         => (string) get_post_meta( $file->ID, '_wp_attachment_image_alt', true ),
		);
		foreach ( self::LIMITS as $key => $max ) {
			$value = $input->text( $key, $max );
			if ( null === $value ) {
				continue;
			}
			// Every field passes CodeGuard: new code is refused, code already there stays exactly as it is.
			if ( 'title' === $key ) {
				$clean = Sanitizer::clean( 'title', $value, $current[ $key ], $key );
			} elseif ( 'alt' === $key ) {
				$clean = sanitize_text_field( $value );
				CodeGuard::demand( $clean, $current[ $key ], $key );
			} else {
				$clean = Sanitizer::clean( 'caption' === $key ? 'excerpt' : 'content', $value, $current[ $key ], $key );
			}
			if ( $clean !== $current[ $key ] ) {
				$plan->writes[] = array(
					'cell'   => $cells[ $key ],
					'exists' => ! ( 'alt' === $key && '' === $clean ),
					'value'  => $clean,
				);
			}
		}
		if ( ! $plan->writes ) {
			throw ApiError::invalid( 'Nothing to change: every value is already the same.' );
		}
		$plan->target = 'attachment ' . $file->ID;
		$plan->title  = $file->post_title;
		$plan->before = State::read( array_column( $plan->writes, 'cell' ) );
		$plan->data   = array( 'id' => $file->ID );
	}

	/** {@inheritDoc} */
	public function apply( Plan $plan, CallContext $context ) {
		$done        = parent::apply( $plan, $context );
		$done['id']  = $plan->data['id'];
		$done['url'] = (string) wp_get_attachment_url( $plan->data['id'] );
		return $done;
	}

	/**
	 * @param array $args Raw args.
	 * @return \WP_Post A visible attachment.
	 * @throws ApiError invalid_request or not_found.
	 */
	public static function file( array $args ) {
		if ( ! isset( $args['id'] ) || ! is_int( $args['id'] ) || $args['id'] < 1 ) {
			throw ApiError::invalid( 'Bad argument: id.' );
		}
		$file = Access::find( $args['id'] );
		if ( ContentTypes::MEDIA !== $file->post_type ) {
			throw ApiError::invalid( 'This id is not a file. Use content.update.' );
		}
		return $file;
	}
}
