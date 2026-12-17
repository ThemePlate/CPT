<?php

/**
 * @package ThemePlate
 */

namespace Tests;

use ThemePlate\CPT\PostType;
use WP_UnitTestCase;

class PostTypeTest extends WP_UnitTestCase {
	use TestProvider;

	public function test_register(): void {
		$config = array(
			'name'     => 'portfolio',
			'plural'   => 'Portfolios',
			'singular' => 'Portfolio',
			'args'     => array(
				'has_archive'   => true,
				'menu_position' => 5,
				'menu_icon'     => 'dashicons-media-document',
				'supports'      => array( 'title', 'editor', 'thumbnail' ),
				'capabilities'  => array( 'story', 'stories' ),
			),
		);

		( new PostType( $config['name'] ) )
			->archive( $config['args']['has_archive'] )
			->position( $config['args']['menu_position'] )
			->icon( $config['args']['menu_icon'] )
			->supports( ...$config['args']['supports'] )
			->capabilities( ...$config['args']['capabilities'] )
			->labels( $config['singular'], $config['plural'] )
			->register();

		$this->assertArrayHasKey( $config['name'], get_post_types() );

		$type = get_post_type_object( $config['name'] );

		$this->assertNotNull( $type );
		$this->assertSame( $config['plural'], $type->label );
		$this->assertSame( $config['args']['has_archive'], $type->has_archive );
		$this->assertSame( $config['args']['menu_position'], $type->menu_position );
		$this->assertSame( $config['args']['menu_icon'], $type->menu_icon );
		$this->assertTrue( $type->public );
		$this->assertTrue( $type->show_in_rest );
		$this->assertIsArray( $type->rewrite );
		$this->assertFalse( $type->rewrite['with_front'] );

		foreach ( $config['args']['supports'] as $feature ) {
			$this->assertTrue( post_type_supports( $config['name'], $feature ) );
		}
	}

	public function test_defaults_applied(): void {
		$name = 'test';
		$type = new PostType( $name );

		$type->register();

		$object = get_post_type_object( $name );

		$this->assertNotNull( $object );

		foreach ( $type->defaults() as $key => $value ) {
			$this->assertObjectHasProperty( $key, $object );

			if ( is_array( $value ) ) {
				continue;
			}

			$this->assertSame( $value, $object->$key );
		}
	}

	public function test_late_taxonomy_association(): void {
		( new PostType( 'test' ) )->associate( 'this' )->register();

		$type = get_post_type_object( 'test' );

		$this->assertNotNull( $type );
		$this->assertArrayHasKey( 'this', array_fill_keys( $type->taxonomies, '' ) );
	}

	/**
	 * @dataProvider for_name_parsing
	 */
	public function test_minimal_register( string $name, string $slug, string $singular, string $plural ): void {
		( new PostType( $name ) )->register();

		$type = get_post_type_object( $name );

		$this->assertNotNull( $type );
		$this->assertSame( $singular, $type->labels->singular_name );
		$this->assertSame( $plural, $type->label );
		$this->assertIsArray( $type->rewrite );
		$this->assertSame( $slug, $type->rewrite['slug'] );
	}

	/**
	 * @dataProvider for_name_parsing
	 */
	public function test_pluralized_capabilities( string $name, string $slug ): void {
		( new PostType( $name ) )->capabilities( $name )->register();

		$type = get_post_type_object( $name );

		$this->assertNotNull( $type );
		$this->assertSame( 'edit_' . $name, $type->cap->edit_post );
		$this->assertSame( 'edit_' . $slug, $type->cap->edit_posts );
	}

	public function test_slug_applied_is_from_parsed_name(): void {
		$name   = 'test';
		$expect = 'tests';

		( new PostType( $name ) )->register();

		$type = get_post_type_object( $name );

		$this->assertNotNull( $type );
		$this->assertIsArray( $type->rewrite );
		$this->assertSame( $expect, $type->rewrite['slug'] );
	}

	public function test_slug_applied_is_from_plural_label(): void {
		$name = 'test';

		( new PostType( $name ) )->labels( 'Want', 'Wants' )->register();

		$type = get_post_type_object( $name );

		$this->assertNotNull( $type );
		$this->assertIsArray( $type->rewrite );
		$this->assertSame( strtolower( $type->label ), $type->rewrite['slug'] );
	}

	public function test_slug_applied_is_from_custom_arg(): void {
		$name = 'test';
		$args = array( 'rewrite' => array( 'slug' => 'custom' ) );

		( new PostType( $name, $args ) )->labels( 'Want', 'Wants' )->register();

		$type = get_post_type_object( $name );

		$this->assertNotNull( $type );
		$this->assertIsArray( $type->rewrite );
		$this->assertNotSame( strtolower( $type->label ), $type->rewrite['slug'] );
		$this->assertSame( $args['rewrite']['slug'], $type->rewrite['slug'] );
	}

	public function test_constructor_slug_survives_labels_even_if_derived(): void {
		$args = $this->registered_args(
			'register_post_type_args',
			function () {
				( new PostType( 'test', array( 'rewrite' => array( 'slug' => 'tests' ) ) ) )->labels( 'Want', 'Wants' )->register();
			}
		);

		$this->assertSame( 'tests', $args['rewrite']['slug'] );
	}

	public function test_constructor_labels_win_over_generated(): void {
		$labels = array(
			'name'      => 'Custom Tests',
			'menu_name' => 'Custom Menu',
		);

		( new PostType( 'test', compact( 'labels' ) ) )->register();

		$type = get_post_type_object( 'test' );

		$this->assertNotNull( $type );
		$this->assertSame( $labels['name'], $type->labels->name );
		$this->assertSame( $labels['menu_name'], $type->labels->menu_name );
		$this->assertSame( 'Test', $type->labels->singular_name );
	}

	public function test_constructor_labels_win_after_labels_calls(): void {
		$labels = array(
			'name'      => 'Custom Tests',
			'menu_name' => 'Custom Menu',
		);

		( new PostType( 'test', compact( 'labels' ) ) )->labels( 'Want', 'Wants' )->labels( 'Thing', 'Things' )->register();

		$type = get_post_type_object( 'test' );

		$this->assertNotNull( $type );
		$this->assertSame( $labels['name'], $type->labels->name );
		$this->assertSame( $labels['menu_name'], $type->labels->menu_name );
		$this->assertSame( 'Thing', $type->labels->singular_name );
	}

	/** @dataProvider for_explicit_rewrite */
	public function test_constructor_rewrite_wins_over_non_public( mixed $rewrite, mixed $expect ): void {
		$args = $this->registered_args(
			'register_post_type_args',
			function () use ( $rewrite ) {
				( new PostType( 'test', compact( 'rewrite' ) + array( 'public' => false ) ) )->labels( 'Want', 'Wants' )->register();
			}
		);

		$this->assertFalse( $args['public'] );
		$this->assertSame( $expect, $args['rewrite'] );
	}

	public function test_constructor_rewrite_true_reaches_wordpress(): void {
		$args = $this->registered_args(
			'register_post_type_args',
			function () {
				( new PostType( 'test', array( 'rewrite' => true ) ) )->labels( 'Want', 'Wants' )->register();
			}
		);

		$this->assertTrue( $args['rewrite'] );
	}

	public function test_overridden_apply_opts_out_of_constructor_rules(): void {
		$args = $this->registered_args(
			'register_post_type_args',
			function () {
				$type = new class( 'test', array(
					'labels'  => array( 'name' => 'Custom Tests' ),
					'rewrite' => array( 'slug' => 'tests' ),
				) ) extends PostType {
					/** @param array<string, string> $labels */
					protected function apply( array $labels, string $plural ): void {
						$this->args['labels'] = array_merge( $this->args['labels'], $labels );

						if ( false !== $this->args['rewrite'] && $this->defaults['rewrite']['slug'] === $this->args['rewrite']['slug'] ) {
							$this->args['rewrite']['slug'] = $this->slugify( $plural );
						}
					}
				};

				$type->labels( 'Want', 'Wants' )->register();
			}
		);

		$this->assertSame( 'Wants', $args['labels']['name'] );
		$this->assertSame( 'wants', $args['rewrite']['slug'] );
	}

	public function test_setters_win_over_constructor_array(): void {
		$args = $this->registered_args(
			'register_post_type_args',
			function () {
				( new PostType(
					'test',
					array(
						'menu_position' => 3,
						'rewrite'       => array( 'slug' => 'custom' ),
					)
				) )->position( 9 )->public( false )->labels( 'Want', 'Wants' )->register();
			}
		);

		$this->assertSame( 9, $args['menu_position'] );
		$this->assertFalse( $args['public'] );
		$this->assertFalse( $args['rewrite'] );
	}

	public function test_rewrite_if_non_public(): void {
		$name = 'test';

		( new PostType( $name ) )->public( false )->labels( 'Want', 'Wants' )->register();

		$type = get_post_type_object( $name );

		$this->assertNotNull( $type );
		$this->assertFalse( $type->rewrite );
	}

	/** @return array<string, array<int, null|bool>> */
	public function for_use_editor(): array {
		return array(
			'nothing set' => array( null, true ),
			'set classic' => array( true, false ),
			'force block' => array( false, true ),
		);
	}

	/** @dataProvider for_use_editor */
	public function test_use_editor( ?bool $classic_editor, bool $expect ): void {
		$post_type = 'test';

		$type = new PostType( $post_type );

		if ( null !== $classic_editor ) {
			$type->classic( $classic_editor );
		}

		$type->register();

		$this->assertSame( $expect, use_block_editor_for_post_type( $post_type ) );
	}

	/** @dataProvider for_use_editor */
	public function test_use_editor_from_constructor( ?bool $classic_editor, bool $expect ): void {
		$post_type = 'test';
		$args      = null === $classic_editor ? array() : compact( 'classic_editor' );

		$passed = $this->registered_args(
			'register_post_type_args',
			function () use ( $post_type, $args ) {
				( new PostType( $post_type, $args ) )->register();
			}
		);

		$this->assertArrayNotHasKey( 'classic_editor', $passed );
		$this->assertSame( $expect, use_block_editor_for_post_type( $post_type ) );
	}

	public function test_for_messages_filter(): void {
		$post_type = 'test';

		( new PostType( $post_type ) )->register();
		global $post, $post_type_object;

		$type = $this->factory()->post->create( compact( 'post_type' ) );

		// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited
		$post             = get_post( $type );
		$post_type_object = get_post_type_object( $post_type );
		$output           = apply_filters( 'post_updated_messages', array() );
		// phpcs:enable WordPress.WP.GlobalVariablesOverride.Prohibited

		$this->assertArrayHasKey( $post_type, $output );
	}

	public function test_for_bulk_messages_filter(): void {
		$post_type = 'test';

		( new PostType( $post_type ) )->register();
		global $post, $post_type_object;

		$type = $this->factory()->post->create( compact( 'post_type' ) );

		// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited
		$post             = get_post( $type );
		$post_type_object = get_post_type_object( $post_type );
		$bulk_counts      = array(
			'updated'   => 0,
			'locked'    => 0,
			'deleted'   => 0,
			'trashed'   => 0,
			'untrashed' => 0,
		);
		// phpcs:enable WordPress.WP.GlobalVariablesOverride.Prohibited

		$output = apply_filters( 'bulk_post_updated_messages', array(), $bulk_counts );

		$this->assertArrayHasKey( $post_type, $output );
		$this->assertSame( array_keys( $bulk_counts ), array_keys( $output[ $post_type ] ) );
	}
}
