<?php
/**
 * Operation data.write.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Operations\Data;

use Connectful\Connector\Content\CodeGuard;
use Connectful\Connector\Content\Fields;
use Connectful\Connector\Content\Sanitizer;
use Connectful\Connector\Data\BuilderSaves;
use Connectful\Connector\Data\Path;
use Connectful\Connector\Data\SeedProdMirror;
use Connectful\Connector\Data\Target;
use Connectful\Connector\Data\TypeCheck;
use Connectful\Connector\Operations\Arguments;
use Connectful\Connector\Operations\CallContext;
use Connectful\Connector\Rest\ApiError;
use Connectful\Connector\Security\Secrets;
use Connectful\Connector\Storage\Permissions;
use Connectful\Connector\Write\Plan;
use Connectful\Connector\Write\State;
use Connectful\Connector\Write\WriteOperation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Writes one typed location through its driver. The value is checked against the schema sent with the signed
 * request and against the deny list; it is stored as data and never executed.
 */
class DataWrite extends WriteOperation {

	/** {@inheritDoc} */
	public function scope( array $args, CallContext $context ) {
		list( $area, $post ) = Target::area_of( $args );
		if ( $post ) {
			$context->target_id = $post->ID;
		}
		$plan = new Plan( $area );
		return $plan;
	}

	/** {@inheritDoc} */
	public function prepare( Plan $plan, array $args, CallContext $context ) {
		$input = new Arguments( $args, array( 'component', 'location', 'post_id', 'value', 'revision_hash', 'path' ) );
		$hash  = $input->revision();
		$parts = $input->has( 'path' ) ? Path::parse( $input->raw( 'path' ) ) : array();
		if ( ! $input->has( 'value' ) ) {
			throw ApiError::invalid( 'Bad argument: value.' );
		}
		$target = Target::resolve( $args, true, $context->admin_id() );
		foreach ( $target->extra_areas() as $extra ) {
			( new Permissions() )->demand( $extra, 'write' );
		}
		$current = $target->current();
		if ( ! hash_equals( Target::revision( $current ), $hash ) ) {
			throw ApiError::stale();
		}
		$value = $this->checked( $target, $input->raw( 'value' ), $current['value'], $parts );
		if ( $current['exists'] && $value === $current['value'] ) {
			throw ApiError::invalid( 'Nothing to change: the value is already the same.' );
		}
		$plan->target = $target->label();
		$plan->title  = $target->post ? $target->post->post_title : $target->name;
		$plan->data   = array(
			'target' => $target,
			'value'  => $value,
		);
		$cell = $target->cell();
		$plan->before   = array( $current['raw'] );
		$plan->writes[] = array(
			'cell'   => $cell,
			'exists' => true,
			'value'  => $target->encode( $value, $current['exists'] ),
		);
		if ( 'builder_data' === $target->kind && Target::SEEDPROD === $target->name ) {
			$this->seedprod_mirror( $plan, $target, $current['value'], $value );
		}
	}

	/**
	 * SeedProd's front end shows post_content, the HTML its editor rendered. Changed text is carried over there
	 * in the same post save; what cannot be carried over is named in a notice.
	 *
	 * @param Plan   $plan    Plan being prepared.
	 * @param Target $target  SeedProd location.
	 * @param mixed  $old     Stored layout.
	 * @param array  $new     New layout.
	 */
	private function seedprod_mirror( Plan $plan, Target $target, $old, array $new ) {
		$html   = (string) $target->post->post_content;
		$mirror = SeedProdMirror::mirror( $old, $new, $html );
		// The mirrored page is new content like any other: wp_kses_post cleans every tag the stored page did not
		// already have byte for byte, so nothing the layout carries over can add script or event handlers.
		if ( $mirror['html'] !== $html ) {
			$mirror['html'] = Sanitizer::clean( 'content', $mirror['html'], $html, 'value' );
		}
		if ( $mirror['html'] !== $html ) {
			$cell           = array(
				'k'     => 'post',
				'id'    => $target->post->ID,
				'field' => 'content',
			);
			$plan->before[] = State::read( array( $cell ) )[0];
			$plan->writes[] = array(
				'cell'   => $cell,
				'exists' => true,
				'value'  => $mirror['html'],
			);
		}
		if ( ! $mirror['complete'] ) {
			$plan->data['notice'] = SeedProdMirror::NOTICE;
		}
	}

	/**
	 * The new whole value: the sent value, or the stored value with the node at path replaced.
	 *
	 * @param Target   $target  Location.
	 * @param mixed    $sent    Sent value.
	 * @param mixed    $current Stored value (decoded).
	 * @param string[] $parts   Path, empty for the whole value.
	 * @return mixed
	 * @throws ApiError invalid_value, not_found.
	 */
	private function checked( Target $target, $sent, $current, array $parts ) {
		$builder = 'builder_data' === $target->kind;
		$check   = new TypeCheck( $builder );
		$check->remember( $current );
		if ( $builder && ! $parts && is_string( $sent ) && null !== Target::decode_json( $sent ) ) {
			throw ApiError::value( 'value', 'Send the builder tree itself as JSON, not as a JSON text.' );
		}
		if ( ! $parts ) {
			$value = $check->value( $target->type, $sent, $current );
		} else {
			$type = TypeCheck::at( $target->type, $parts );
			if ( null === $type ) {
				throw ApiError::value( 'value', 'The schema does not describe this path.' );
			}
			$node  = Path::get( $current, $parts );
			$value = Path::set( $current, $parts, $check->value( $type, $sent, $node, 'value.' . implode( '.', $parts ) ) );
		}
		if ( $builder && ! is_array( $value ) ) {
			throw ApiError::value( 'value', 'Builder data is a tree: a list or an object.' );
		}
		// Shortcodes in any text a builder prints (Elementor's text editor and shortcode widget, dynamic tags kept
		// URL-encoded, Beaver Builder modules): no code shortcode or code attribute is added or changed.
		CodeGuard::demand_tree( $value, $current, 'value' );
		return $value;
	}

	/** {@inheritDoc} */
	public function apply( Plan $plan, CallContext $context ) {
		$target = $plan->data['target'];
		if ( $target->elementor_document() ) {
			return $this->elementor_save( $plan, $target );
		}
		if ( BuilderSaves::saves_itself( $target ) ) {
			// Beaver Builder keeps stdClass nodes and a draft copy.
			$done = BuilderSaves::save( $target, $plan->data['value'] );
		} else {
			$done = parent::apply( $plan, $context );
		}
		$target->after_builder_save();
		if ( $target->post ) {
			$done['id'] = $target->post->ID;
		}
		if ( ! empty( $plan->data['notice'] ) ) {
			$done['extra'] = array( 'notice' => $plan->data['notice'] );
		}
		return $done;
	}

	/**
	 * Saves through Elementor's own document, so its edit mode, version and CSS are updated as by the editor.
	 * The method names are fixed here; nothing comes from the request.
	 *
	 * @param Plan   $plan   Prepared plan.
	 * @param Target $target Location.
	 * @return array
	 * @throws ApiError When Elementor refuses.
	 */
	private function elementor_save( Plan $plan, Target $target ) {
		$document = \Elementor\Plugin::$instance->documents->get( $target->post->ID );
		if ( ! $document || ! method_exists( $document, 'save' ) ) {
			throw ApiError::unsupported( 'Elementor cannot open this item as a document.' );
		}
		if ( false === $document->save( array( 'elements' => $plan->data['value'] ) ) ) {
			throw new ApiError( 'internal_error', 500, 'Elementor refused to save the page.' );
		}
		clean_post_cache( $target->post->ID );
		wp_cache_delete( $target->post->ID, 'post_meta' );
		return array(
			'after' => State::read( array( $target->cell() ) ),
			'id'    => $target->post->ID,
		);
	}

}
