<?php

/**
 * @package ThemePlate
 */

namespace Tests;

use ThemePlate\CPT\Taxonomy;
use WP_UnitTestCase;

class TaxonomyTest extends WP_UnitTestCase {
	use TestProvider;

	public function test_register(): void {
		$config = array(
			'name'     => 'classification',
			'plural'   => 'Classifications',
			'singular' => 'Classification',
			'args'     => array(
				'description'  => 'A classification',
				'hierarchical' => true,
			),
		);

		( new Taxonomy( $config['name'] ) )
			->description( $config['args']['description'] )
			->hierarchical( $config['args']['hierarchical'] )
			->labels( $config['singular'], $config['plural'] )
			->register();

		$this->assertArrayHasKey( $config['name'], get_taxonomies() );

		$tax = get_taxonomy( $config['name'] );

		$this->assertNotFalse( $tax );
		$this->assertSame( $config['plural'], $tax->label );
		$this->assertSame( $config['args']['description'], $tax->description );
		$this->assertSame( $config['args']['hierarchical'], $tax->hierarchical );
		$this->assertTrue( $tax->public );
		$this->assertTrue( $tax->show_in_rest );
		$this->assertIsArray( $tax->rewrite );
		$this->assertFalse( $tax->rewrite['with_front'] );
	}

	public function test_defaults_applied(): void {
		$name = 'test';
		$tax  = new Taxonomy( $name );

		$tax->register();

		$object = get_taxonomy( $name );

		$this->assertNotFalse( $object );

		foreach ( $tax->defaults() as $key => $value ) {
			$this->assertObjectHasProperty( $key, $object );

			if ( is_array( $value ) ) {
				continue;
			}

			$this->assertSame( $value, $object->$key );
		}
	}

	public function test_late_post_type_association(): void {
		( new Taxonomy( 'test' ) )->associate( 'this' )->register();

		$tax = get_taxonomy( 'test' );

		$this->assertNotFalse( $tax );
		$this->assertArrayHasKey( 'this', array_fill_keys( $tax->object_type, '' ) );
	}

	/**
	 * @dataProvider for_name_parsing
	 */
	public function test_minimal_register( string $name, string $slug, string $singular, string $plural ): void {
		( new Taxonomy( $name ) )->register();

		$tax = get_taxonomy( $name );

		$this->assertNotFalse( $tax );
		$this->assertSame( $singular, $tax->labels->singular_name );
		$this->assertSame( $plural, $tax->label );
		$this->assertIsArray( $tax->rewrite );
		$this->assertSame( $slug, $tax->rewrite['slug'] );
	}

	public function test_slug_applied_is_from_parsed_name(): void {
		$name   = 'test';
		$expect = 'tests';

		( new Taxonomy( $name ) )->register();

		$type = get_taxonomy( $name );

		$this->assertNotFalse( $type );
		$this->assertIsArray( $type->rewrite );
		$this->assertSame( $expect, $type->rewrite['slug'] );
	}

	public function test_slug_applied_is_from_plural_label(): void {
		$name = 'test';

		( new Taxonomy( $name ) )->labels( 'Want', 'Wants' )->register();

		$type = get_taxonomy( $name );

		$this->assertNotFalse( $type );
		$this->assertIsArray( $type->rewrite );
		$this->assertSame( strtolower( $type->label ), $type->rewrite['slug'] );
	}

	public function test_slug_applied_is_from_custom_arg(): void {
		$name = 'test';
		$args = array( 'rewrite' => array( 'slug' => 'custom' ) );

		( new Taxonomy( $name, $args ) )->labels( 'Want', 'Wants' )->register();

		$type = get_taxonomy( $name );

		$this->assertNotFalse( $type );
		$this->assertIsArray( $type->rewrite );
		$this->assertNotSame( strtolower( $type->label ), $type->rewrite['slug'] );
		$this->assertSame( $args['rewrite']['slug'], $type->rewrite['slug'] );
	}

	public function test_constructor_slug_survives_labels_even_if_derived(): void {
		$args = $this->registered_args(
			'register_taxonomy_args',
			function () {
				( new Taxonomy( 'test', array( 'rewrite' => array( 'slug' => 'tests' ) ) ) )->labels( 'Want', 'Wants' )->register();
			}
		);

		$this->assertSame( 'tests', $args['rewrite']['slug'] );
	}

	public function test_rewrite_if_non_public(): void {
		$name = 'test';
		$args = array( 'public' => false );

		( new Taxonomy( $name, $args ) )->labels( 'Want', 'Wants' )->register();

		$type = get_taxonomy( $name );

		$this->assertNotFalse( $type );
		$this->assertFalse( $type->rewrite );
	}

	public function test_constructor_labels_win_over_generated(): void {
		$labels = array(
			'name'      => 'Custom Tests',
			'menu_name' => 'Custom Menu',
		);

		( new Taxonomy( 'test', compact( 'labels' ) ) )->register();

		$tax = get_taxonomy( 'test' );

		$this->assertNotFalse( $tax );
		$this->assertSame( $labels['name'], $tax->labels->name );
		$this->assertSame( $labels['menu_name'], $tax->labels->menu_name );
		$this->assertSame( 'Test', $tax->labels->singular_name );
	}

	public function test_constructor_labels_win_after_labels_calls(): void {
		$labels = array(
			'name'      => 'Custom Tests',
			'menu_name' => 'Custom Menu',
		);

		( new Taxonomy( 'test', compact( 'labels' ) ) )->labels( 'Want', 'Wants' )->labels( 'Thing', 'Things' )->register();

		$tax = get_taxonomy( 'test' );

		$this->assertNotFalse( $tax );
		$this->assertSame( $labels['name'], $tax->labels->name );
		$this->assertSame( $labels['menu_name'], $tax->labels->menu_name );
		$this->assertSame( 'Thing', $tax->labels->singular_name );
	}

	/** @dataProvider for_explicit_rewrite */
	public function test_constructor_rewrite_wins_over_non_public( mixed $rewrite, mixed $expect ): void {
		$args = $this->registered_args(
			'register_taxonomy_args',
			function () use ( $rewrite ) {
				( new Taxonomy( 'test', compact( 'rewrite' ) + array( 'public' => false ) ) )->labels( 'Want', 'Wants' )->register();
			}
		);

		$this->assertFalse( $args['public'] );
		$this->assertSame( $expect, $args['rewrite'] );
	}

	public function test_constructor_rewrite_true_reaches_wordpress(): void {
		$args = $this->registered_args(
			'register_taxonomy_args',
			function () {
				( new Taxonomy( 'test', array( 'rewrite' => true ) ) )->labels( 'Want', 'Wants' )->register();
			}
		);

		$this->assertTrue( $args['rewrite'] );
	}

	public function test_setters_win_over_constructor_array(): void {
		$args = $this->registered_args(
			'register_taxonomy_args',
			function () {
				( new Taxonomy(
					'test',
					array(
						'show_admin_column' => false,
						'rewrite'           => array( 'slug' => 'custom' ),
					)
				) )->column( true )->public( false )->labels( 'Want', 'Wants' )->register();
			}
		);

		$this->assertTrue( $args['show_admin_column'] );
		$this->assertFalse( $args['public'] );
		$this->assertFalse( $args['rewrite'] );
	}

	public function test_for_messages_filter(): void {
		$taxonomy = 'test';

		( new Taxonomy( $taxonomy ) )->register();

		$output = apply_filters( 'term_updated_messages', array() );

		$this->assertArrayHasKey( $taxonomy, $output );
	}
}
