<?php
/**
 * Operation media.add.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Operations\Areas;

use Connectful\Connector\Areas\PublicAddress;
use Connectful\Connector\Content\Access;
use Connectful\Connector\Content\CodeGuard;
use Connectful\Connector\Content\ContentTypes;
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

/**
 * The site downloads a public https file (at most 10 MB, a type WordPress allows for uploads) into the media
 * library. Undo deletes it again while it is unchanged.
 */
class MediaAdd extends WriteOperation {

	const MAX_BYTES = 10485760;
	const KEYS      = array( 'url', 'filename', 'title', 'alt', 'caption', 'description', 'attach_to' );

	/** {@inheritDoc} */
	public function scope( array $args, CallContext $context ) {
		return new Plan( 'media' );
	}

	/** {@inheritDoc} */
	public function prepare( Plan $plan, array $args, CallContext $context ) {
		$input = new Arguments( $args, self::KEYS );
		$url   = self::url( (string) $input->text( 'url', 2000, true ) );
		$host  = (string) wp_parse_url( $url, PHP_URL_HOST );
		$name  = $input->text( 'filename', 200 );
		$name  = sanitize_file_name( null !== $name ? $name : wp_basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) );
		$type  = wp_check_filetype( $name, self::types() );
		if ( '' === $name || ! $type['type'] ) {
			throw ApiError::value( esc_html( null !== $input->raw( 'filename' ) ? 'filename' : 'url' ), 'Use a file name with an extension WordPress allows for uploads (for example .jpg, .png, .pdf).' );
		}
		// Text is checked before any network lookup: a value with code is refused without contacting the host.
		$title = $input->text( 'title', 300 );
		$text  = array(
			'title'       => null !== $title ? Sanitizer::clean( 'title', $title, '', 'title' ) : null,
			'alt'         => null !== $input->text( 'alt', 1000 ) ? self::alt( (string) $input->raw( 'alt' ) ) : null,
			'caption'     => null !== $input->text( 'caption', 5000 ) ? Sanitizer::clean( 'excerpt', (string) $input->raw( 'caption' ), '', 'caption' ) : null,
			'description' => null !== $input->text( 'description', 100000 ) ? Sanitizer::clean( 'content', (string) $input->raw( 'description' ), '', 'description' ) : null,
		);
		PublicAddress::resolve( $host );
		$parent = 0;
		if ( $input->has( 'attach_to' ) ) {
			$parent = $input->integer( 'attach_to', 0, PHP_INT_MAX );
			if ( $parent ) {
				$post = get_post( $parent );
				if ( ! Access::is_visible( $post ) || ContentTypes::MEDIA === $post->post_type || ! user_can( $context->admin_id(), 'edit_post', $parent ) ) {
					throw ApiError::value( 'attach_to', 'Use the id of a visible post or page, or 0.' );
				}
			}
		}
		if ( ! user_can( $context->admin_id(), 'upload_files' ) ) {
			throw ApiError::not_allowed( 'The administrator who connected the site cannot upload files.' );
		}
		$plan->target = 'attachment (new)';
		$plan->title  = null !== $text['title'] ? $text['title'] : $name;
		$plan->data   = array(
			'url'    => $url,
			'name'   => $name,
			'parent' => $parent,
		) + $text;
		$plan->writes = array(
			'file' => array(
				'url'      => $url,
				'filename' => $name,
			),
		);
	}

	/** {@inheritDoc} */
	public function apply( Plan $plan, CallContext $context ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$data = $plan->data;
		$tmp  = self::download( $data['url'] );
		$type = wp_check_filetype_and_ext( $tmp, $data['name'], self::types() );
		if ( ! $type['type'] || ! $type['ext'] ) {
			wp_delete_file( $tmp );
			throw ApiError::value( 'url', 'The downloaded file is not a type WordPress allows for uploads.' );
		}
		$name = $type['proper_filename'] ? $type['proper_filename'] : $data['name'];
		// Every text field is set here, so none is taken unchecked from the file's own metadata (IPTC, EXIF, ID3).
		$post = array(
			'post_title'   => null !== $data['title'] ? $data['title'] : sanitize_text_field( (string) preg_replace( '/\.[^.]+$/', '', $name ) ),
			'post_excerpt' => null !== $data['caption'] ? $data['caption'] : '',
			'post_content' => null !== $data['description'] ? $data['description'] : '',
		);
		$id = media_handle_sideload(
			array(
				'name'     => $name,
				'tmp_name' => $tmp,
			),
			$data['parent'],
			null,
			$post
		);
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $tmp );
			throw ApiError::value( 'url', esc_html( 'WordPress refused the file: ' . wp_strip_all_tags( $id->get_error_message() ) ) );
		}
		if ( null !== $data['alt'] && '' !== $data['alt'] ) {
			update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( $data['alt'] ) );
		}
		$context->target_id = (int) $id;
		return array(
			'after' => State::read( self::cells( (int) $id ) ),
			'id'    => (int) $id,
			'url'   => (string) wp_get_attachment_url( $id ),
		);
	}

	/**
	 * @param string $value Requested alternative text.
	 * @return string Plain text, with no code (CodeGuard).
	 * @throws ApiError invalid_value when it would add code.
	 */
	private static function alt( $value ) {
		$alt = sanitize_text_field( $value );
		CodeGuard::demand( $alt, '', 'alt' );
		return $alt;
	}

	/**
	 * @param int $id Attachment id.
	 * @return array[] Cells that tell whether the file was edited after it was added.
	 */
	private static function cells( $id ) {
		$cells = array();
		foreach ( array( 'title', 'excerpt', 'content', 'parent' ) as $field ) {
			$cells[] = array(
				'k'     => 'post',
				'id'    => $id,
				'field' => $field,
			);
		}
		$cells[] = array(
			'k'   => 'meta',
			'id'  => $id,
			'key' => '_wp_attachment_image_alt',
		);
		return $cells;
	}

	/**
	 * Upload types of this site that are media or documents: images, audio, video, PDF, plain text and office
	 * documents. Never a type a browser runs as a page or applies as code (HTML, SVG, JavaScript, CSS, XML) and never
	 * a program or archive, even when the site allows those for uploads by hand.
	 *
	 * @return array<string,string>
	 */
	private static function types() {
		$types = array();
		foreach ( get_allowed_mime_types() as $extensions => $mime ) {
			$media    = (bool) preg_match( '#^(?:image|audio|video)/#i', $mime );
			$document = (bool) preg_match( '#^(?:application/pdf|text/plain|text/csv|application/(?:msword|rtf|vnd\.ms-(?:excel|powerpoint|word)[\w.+-]*|vnd\.openxmlformats-officedocument\.[\w.+-]+|vnd\.oasis\.opendocument\.[\w.+-]+))$#i', $mime );
			$code     = (bool) preg_match( '/(^|\|)(html?|xhtml|svgz?|js|mjs|css|xml|xsl|swf|php\d?|phtml|phar|shtml)(\||$)/i', $extensions ) || preg_match( '#html|javascript|css|svg|macroenabled|(?:^|[/+])xml\b#i', $mime );
			if ( ( $media || $document ) && ! $code ) {
				$types[ $extensions ] = $mime;
			}
		}
		return $types;
	}

	/**
	 * Public https on port 443 only, without user info.
	 *
	 * @param string $url Requested address.
	 * @return string
	 * @throws ApiError invalid_value otherwise.
	 */
	public static function url( $url ) {
		$parts = wp_parse_url( $url );
		if ( ! $parts || ! isset( $parts['scheme'], $parts['host'] ) || 'https' !== strtolower( $parts['scheme'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || ( isset( $parts['port'] ) && 443 !== (int) $parts['port'] ) || preg_match( '/[\s\\\\]/', $url ) ) {
			throw ApiError::value( 'url', 'Use a public https address (port 443).' );
		}
		return $url;
	}

	/**
	 * @param string $url Checked address.
	 * @return string Temporary file.
	 * @throws ApiError When the download fails or is too large.
	 */
	private static function download( $url ) {
		$tmp = wp_tempnam( 'connectful-media' );
		if ( ! $tmp ) {
			throw new ApiError( 'internal_error', 500, 'No temporary file could be created.' );
		}
		// Resolved once here; the connection goes to one of these checked addresses, so a rebind cannot move it.
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		$ips  = PublicAddress::resolve( $host );
		try {
			$response = PublicAddress::pinned(
				$host,
				$ips,
				static function () use ( $url, $tmp ) {
					return wp_safe_remote_get(
						$url,
						array(
							'timeout'             => 30,
							'redirection'         => 0,
							'stream'              => true,
							'filename'            => $tmp,
							'limit_response_size' => self::MAX_BYTES + 1,
							'reject_unsafe_urls'  => true,
						)
					);
				}
			);
		} catch ( ApiError $error ) {
			wp_delete_file( $tmp );
			throw $error;
		}
		$code = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		$size = is_file( $tmp ) ? (int) filesize( $tmp ) : 0;
		if ( 200 !== $code || 0 === $size || $size > self::MAX_BYTES ) {
			wp_delete_file( $tmp );
			$why = $size > self::MAX_BYTES ? 'The file is larger than 10 MB.' : 'The file could not be downloaded (redirects are not followed).';
			throw ApiError::value( 'url', esc_html( $why ) );
		}
		return $tmp;
	}
}
