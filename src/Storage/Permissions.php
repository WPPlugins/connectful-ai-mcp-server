<?php
/**
 * What the owner granted: a level per area and four switches.
 *
 * @package Connectful\Connector
 */

namespace Connectful\Connector\Storage;

use Connectful\Connector\Content\ContentTypes;
use Connectful\Connector\Rest\ApiError;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The one place permissions are read, written and enforced.
 * Levels: off, read, write. "write" applies changes directly unless the ask-first switch is on.
 */
class Permissions {

	const OPTION   = 'connectful_permissions';
	const VERSION  = 3;
	const LEVELS   = array( 'off', 'read', 'write' );
	const AREAS    = array( 'media', 'menus', 'seo', 'settings', 'appearance', 'plugins', 'themes' );

	/** Areas that stay off unless chosen: only the full preset opens them. */
	const CLOSED = array();
	const SWITCHES = array( 'ask_first', 'delete', 'install', 'irreversible', 'skip_approvals' );

	/** Areas set to write by the edit preset; content types are always write in it. */
	const EDIT_AREAS = array( 'media', 'menus', 'seo' );
	const PRESETS    = array( 'view', 'edit', 'full' );

	/** Areas that can never be written. */
	// This edition lists plugins and themes but never changes them.
	const READ_ONLY = array( 'plugins', 'themes' );

	/** @var array|null */
	private $cache;

	/**
	 * @param string $area Area key: content.<type> or one of AREAS.
	 * @return string off, read or write.
	 */
	public function level( $area ) {
		if ( 'full' === $area ) {
			// Calls no single area covers (block validation): write needs the full preset.
			return $this->is_full() ? 'write' : 'read';
		}
		$state = $this->state();
		if ( 0 === strpos( $area, 'content.' ) ) {
			$type = substr( $area, 8 );
			if ( ContentTypes::MEDIA === $type ) {
				return $state['areas']['media'];
			}
			return ContentTypes::is_offered( $type ) ? $this->fit( 'content', isset( $state['content'][ $type ] ) ? $state['content'][ $type ] : ( isset( $state['type_default'] ) ? $state['type_default'] : ( empty( $state['upgraded'] ) ? 'read' : 'off' ) ) ) : 'off';
		}
		return isset( $state['areas'][ $area ] ) ? $state['areas'][ $area ] : 'off';
	}

	/**
	 * @param string $area   Area key.
	 * @param string $needed read or write.
	 * @return bool
	 */
	public function can( $area, $needed ) {
		$level = $this->level( $area );
		return 'write' === $level || ( 'read' === $needed && 'read' === $level );
	}

	/**
	 * @param string $area   Area key.
	 * @param string $needed read or write.
	 * @throws ApiError When the owner did not grant it.
	 */
	public function demand( $area, $needed ) {
		if ( ! $this->can( $area, $needed ) ) {
			throw ApiError::not_allowed( esc_html( 'The site owner has not given the assistant ' . $needed . ' access to ' . $area . '.' ) );
		}
	}

	/**
	 * @param string $name One of SWITCHES.
	 * @return bool
	 */
	public function switched_on( $name ) {
		$state = $this->state();
		return ! empty( $state['switches'][ $name ] );
	}

	/** @return array The wire shape of site.info. */
	public function wire() {
		$state   = $this->state();
		$content = array();
		foreach ( array_keys( ContentTypes::offered() ) as $type ) {
			if ( ContentTypes::MEDIA !== $type ) {
				$content[ $type ] = $this->level( 'content.' . $type );
			}
		}
		return array(
			'permissions' => array_merge( array( 'content' => $content ), $state['areas'], array( 'preset' => $this->preset() ) ),
			'switches'    => $state['switches'],
		);
	}

	/**
	 * Saves the whole table. Areas or types left out become off; switches left out become false.
	 *
	 * @param array<string,string> $content  Type to level.
	 * @param array<string,string> $areas    Area to level.
	 * @param array<string,bool>   $switches Switch to state.
	 */
	public function save( array $content, array $areas, array $switches ) {
		$state = array(
			'version'  => self::VERSION,
			'content'  => array(),
			'areas'    => array(),
			'switches' => array(),
		);
		foreach ( array_keys( ContentTypes::offered() ) as $type ) {
			if ( ContentTypes::MEDIA !== $type ) {
				$state['content'][ $type ] = $this->fit( 'content', isset( $content[ $type ] ) ? $content[ $type ] : 'off' );
			}
		}
		foreach ( self::AREAS as $area ) {
			$state['areas'][ $area ] = $this->fit( $area, isset( $areas[ $area ] ) ? $areas[ $area ] : 'off' );
		}
		foreach ( self::SWITCHES as $name ) {
			$state['switches'][ $name ] = ! empty( $switches[ $name ] );
		}
		update_option( self::OPTION, $state, false );
		$this->cache = null;
	}

	/**
	 * @param string $name view, edit or full.
	 * @return array{0: array<string,string>, 1: array<string,string>}|null Content levels and area levels.
	 */
	public static function preset_levels( $name ) {
		if ( ! in_array( $name, self::PRESETS, true ) ) {
			return null;
		}
		$content = array();
		foreach ( array_keys( ContentTypes::offered() ) as $type ) {
			if ( ContentTypes::MEDIA !== $type ) {
				$content[ $type ] = 'view' === $name ? 'read' : 'write';
			}
		}
		$areas = array();
		foreach ( self::AREAS as $area ) {
			$write          = 'full' === $name || ( 'edit' === $name && in_array( $area, self::EDIT_AREAS, true ) );
			$areas[ $area ] = $write && ! in_array( $area, self::READ_ONLY, true ) ? 'write' : 'read';
			if ( 'full' !== $name && in_array( $area, self::CLOSED, true ) ) {
				$areas[ $area ] = 'off';
			}
		}
		return array( $content, $areas );
	}

	/**
	 * Fills the levels from a preset; switches stay as they are.
	 *
	 * @param string $name view, edit or full.
	 * @return bool False for an unknown preset.
	 */
	public function apply_preset( $name ) {
		$levels = self::preset_levels( $name );
		if ( ! $levels ) {
			return false;
		}
		$state = $this->state();
		$this->save( $levels[0], $levels[1], self::preset_switches( $name, $state['switches'] ) );
		return true;
	}

	/**
	 * The switches a preset sets; the others stay as they are.
	 *
	 * @param string             $name     view, edit or full.
	 * @param array<string,bool> $switches Current switches.
	 * @return array<string,bool>
	 */
	public static function preset_switches( $name, array $switches ) {
		if ( 'edit' === $name ) {
			// Edit content can trash (undoable) and permanently delete (waits for approval); never installs.
			$switches['delete']       = true;
			$switches['irreversible'] = true;
			$switches['install']      = false;
		}
		if ( 'full' === $name ) {
			// Full access means it: the power switches come on too. Approvals still guard irreversible changes
			// unless the owner also turns on "Skip approvals".
			$switches['delete']       = true;
			$switches['irreversible'] = true;
			// Nothing in this edition installs anything.
			$switches['install'] = false;
		}
		return $switches;
	}

	/**
	 * What a proposed table would open beyond the current one: a higher level for a content type or an area, or
	 * a permission switch (delete, install, irreversible) turned on. The approval switches (ask_first,
	 * skip_approvals) only say where changes are approved, so they never count.
	 *
	 * @param array<string,string> $content  Type to level.
	 * @param array<string,string> $areas    Area to level.
	 * @param array<string,bool>   $switches Switch to state.
	 * @return string[] Keys that would be raised, empty when nothing is.
	 */
	public function raises( array $content, array $areas, array $switches ) {
		$rank   = array_flip( self::LEVELS );
		$raised = array();
		foreach ( $content as $type => $level ) {
			if ( ContentTypes::MEDIA !== $type && $rank[ $this->fit( 'content', $level ) ] > $rank[ $this->level( 'content.' . $type ) ] ) {
				$raised[] = 'content.' . $type;
			}
		}
		$state = $this->state();
		foreach ( $areas as $area => $level ) {
			if ( in_array( $area, self::AREAS, true ) && $rank[ $this->fit( $area, $level ) ] > $rank[ $state['areas'][ $area ] ] ) {
				$raised[] = $area;
			}
		}
		foreach ( array( 'delete', 'install', 'irreversible' ) as $name ) {
			if ( ! empty( $switches[ $name ] ) && empty( $state['switches'][ $name ] ) ) {
				$raised[] = $name;
			}
		}
		return $raised;
	}

	/**
	 * A new pairing starts from clean switches: what the current preset turns on, nothing else (no ask first,
	 * no skipped approvals). Levels stay as they are.
	 */
	public function reset_switches() {
		$preset   = $this->preset();
		$switches = array_fill_keys( self::SWITCHES, false );
		if ( 'edit' === $preset || 'full' === $preset ) {
			$switches['delete']       = true;
			$switches['irreversible'] = true;
			$switches['install'] = false;
		}
		$content = array();
		foreach ( array_keys( ContentTypes::offered() ) as $type ) {
			if ( ContentTypes::MEDIA !== $type ) {
				$content[ $type ] = $this->level( 'content.' . $type );
			}
		}
		$state = $this->state();
		$this->save( $content, $state['areas'], $switches );
	}

	/** @return string view, edit, full, or custom when the levels were changed by hand. */
	public function preset() {
		foreach ( self::PRESETS as $name ) {
			list( $content, $areas ) = self::preset_levels( $name );
			$same = true;
			foreach ( $content as $type => $level ) {
				$same = $same && $this->level( 'content.' . $type ) === $level;
			}
			foreach ( $areas as $area => $level ) {
				$same = $same && $this->level( $area ) === $level;
			}
			if ( $same ) {
				return $name;
			}
		}
		return 'custom';
	}

	/** @return bool Whether every area may be written (the full preset): needed where no single area fits. */
	public function is_full() {
		return 'full' === $this->preset();
	}

	/** @return array{version: int, content: array, areas: array, switches: array} Normalised state. */
	public function state() {
		if ( null === $this->cache ) {
			$this->cache = $this->normalise( get_option( self::OPTION, null ) );
		}
		return $this->cache;
	}

	/**
	 * @param string $area  Area or "content".
	 * @param mixed  $level Stored or submitted level.
	 * @return string A level the area supports; anything unknown is off.
	 */
	private function fit( $area, $level ) {
		if ( ! in_array( $level, self::LEVELS, true ) ) {
			return 'off';
		}
		return 'write' === $level && in_array( $area, self::READ_ONLY, true ) ? 'read' : $level;
	}

	/**
	 * @param mixed $stored Option value.
	 * @return array
	 */
	private function normalise( $stored ) {
		if ( null === $stored ) {
			// A fresh install starts with the edit preset (contract v4); every switch is off.
			$state = $this->defaults( 'read' );
			foreach ( self::EDIT_AREAS as $area ) {
				$state['areas'][ $area ] = 'write';
			}
			foreach ( self::CLOSED as $area ) {
				$state['areas'][ $area ] = 'off';
			}
			$state['type_default']             = 'write';
			$state['switches']['delete']       = true;
			$state['switches']['irreversible'] = true;
			return $state;
		}
		if ( ! is_array( $stored ) ) {
			$state             = $this->defaults( 'off' );
			$state['upgraded'] = true;
			return $state;
		}
		if ( isset( $stored['version'] ) && self::VERSION === $stored['version'] ) {
			$state = $this->defaults( 'off' );
			foreach ( isset( $stored['content'] ) && is_array( $stored['content'] ) ? $stored['content'] : array() as $type => $level ) {
				$state['content'][ (string) $type ] = $this->fit( 'content', $level );
			}
			foreach ( self::AREAS as $area ) {
				$state['areas'][ $area ] = $this->fit( $area, isset( $stored['areas'][ $area ] ) ? $stored['areas'][ $area ] : 'off' );
			}
			foreach ( self::SWITCHES as $name ) {
				$state['switches'][ $name ] = isset( $stored['switches'][ $name ] ) && true === $stored['switches'][ $name ];
			}
			return $state;
		}
		return $this->upgrade( $stored );
	}

	/**
	 * Settings of 0.1 (levels) and 0.2 (actions per type). Upgrading never widens: anything granted becomes read,
	 * anything else off, and the areas that did not exist yet start off.
	 *
	 * @param array $stored Old option.
	 * @return array
	 */
	private function upgrade( array $stored ) {
		$state = $this->defaults( 'off' );
		if ( isset( $stored['version'] ) ) {
			$types = 2 === $stored['version'] && isset( $stored['types'] ) && is_array( $stored['types'] ) ? $stored['types'] : array();
			foreach ( $types as $type => $actions ) {
				$level = is_array( $actions ) && in_array( 'read', $actions, true ) ? 'read' : 'off';
				if ( ContentTypes::MEDIA === $type ) {
					$state['areas']['media'] = $level;
				} else {
					$state['content'][ (string) $type ] = $level;
				}
			}
		} else {
			foreach ( array(
				'posts' => 'post',
				'pages' => 'page',
			) as $area => $type ) {
				$level                     = isset( $stored[ $area ] ) && is_string( $stored[ $area ] ) ? $stored[ $area ] : 'off';
				$state['content'][ $type ] = in_array( $level, array( 'read', 'draft' ), true ) ? 'read' : 'off';
			}
		}
		$state['upgraded'] = true;
		return $state;
	}

	/**
	 * @param string $level Level of every area.
	 * @return array
	 */
	private function defaults( $level ) {
		$areas = array();
		foreach ( self::AREAS as $area ) {
			$areas[ $area ] = $level;
		}
		return array(
			'version'  => self::VERSION,
			'content'  => array(),
			'areas'    => $areas,
			'switches' => array_fill_keys( self::SWITCHES, false ),
		);
	}
}
