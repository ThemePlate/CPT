# Upgrade guide

## From 2.x to 3.0

> Draft: this section is incomplete until v3.0.0 is tagged.

### Requirements

- PHP 8.2 or later.
- WordPress 6.5 or later.
- For maintainers only (require-dev): `themeplate/tester` `^3`.

### Breaking changes

#### `config()` is removed

- Affects: code that calls `config()` on a `PostType` or `Taxonomy`, including through a
  `CommonInterface` type, and subclasses that override `config()` or call `parent::config()`.
- If not migrated: a call fails with `Error`, for example
  `Call to undefined method ThemePlate\CPT\PostType::config()`. A subclass's own
  `config()` method is no longer called during construction, so the logic it held stops
  running silently.
- Migrate: the constructor array is now the only way to pass settings in bulk. Use one of
  the recipes below.

##### 1. Fold the settings into the constructor

This is the default recipe. Build the array before constructing, and replay what happened
before the `config()` call in its original order:

- Delete an earlier fluent setter only when the array replaces everything that setter
  wrote, because in 2.x the array value won. Keep any other setter, which now runs after
  construction. For example, keep `labels()` and move only `menu_name` into the
  constructor, where it now wins:

  ```php
  // 2.x
  ( new PostType( 'book' ) )
  	->labels( 'Book', 'Books' )
  	->config( array( 'labels' => array( 'menu_name' => 'Library' ) ) );
  // 3.0
  ( new PostType( 'book', array( 'labels' => array( 'menu_name' => 'Library' ) ) ) )
  	->labels( 'Book', 'Books' );
  ```

- `public( false )` wrote both `public` and `rewrite => false`, so delete it in both of
  these cases:

  ```php
  // 2.x
  ( new PostType( 'book' ) )->public( false )->config( array( 'public' => true ) );
  ( new PostType( 'book' ) )->public( false )->config( array( 'rewrite' => array( 'slug' => 'library' ) ) );
  // 3.0
  new PostType( 'book', array( 'public' => true, 'rewrite' => false ) );
  new PostType( 'book', array( 'public' => false, 'rewrite' => array( 'slug' => 'library' ) ) );
  ```

  The second case also needs the step in "A late partial `rewrite` loses WordPress's
  defaults" below to keep its 2.x rewrite settings.
- List keys (`supports`, `taxonomies`, `capability_type`) take the full list that 2.x's
  merge by index produced. `PostType::associate()` writes `taxonomies`;
  `Taxonomy::associate()` keeps its post types apart and is unaffected:

  ```php
  // 2.x: taxonomies ends up as array( 'z', 't2' )
  ( new PostType( 'book' ) )->associate( 't1' )->associate( 't2' )->config( array( 'taxonomies' => array( 'z' ) ) );
  // 3.0
  new PostType( 'book', array( 'taxonomies' => array( 'z', 't2' ) ) );
  ```

- Pass the final 2.x rewrite slug explicitly.
- Assemble an array that was added conditionally or across several `config()` calls before
  constructing.

##### 2. Keep the update in place

Use this when code observes the object's earlier state or its registration. For example,
after registration a late label change still changes the bulk messages, which read the
labels when their filter runs.

- Write a helper of your own in a subclass. It writes `$this->args` with 2.x's merge and
  `public`/`rewrite` handling.
- The same subclass overrides the protected `apply()` with 2.x's body. This opts the object
  out of 3.0's label and slug rules, so later `labels()` calls behave as in 2.x.
- Replace each `config()` call on a plain object with a call to the helper. A subclass's own
  `config()` method keeps its logic, and its `parent::config()` call becomes a call to the
  helper.

```php
use ThemePlate\CPT\PostType;

class BookType extends PostType {

	/** @param array<string, mixed> $config */
	public function merge_args( array $config ): self {

		$this->args = array_replace_recursive( $this->defaults, $this->args, $config );

		if ( isset( $config['public'] ) && ! $config['public'] ) {
			$this->args['rewrite'] = false;
		}

		return $this;

	}

	/** @param array<string, string> $labels */
	protected function apply( array $labels, string $plural ): void {

		$this->args['labels'] = array_merge( $this->args['labels'], $labels );

		if ( false !== $this->args['rewrite'] && $this->defaults['rewrite']['slug'] === $this->args['rewrite']['slug'] ) {
			$this->args['rewrite']['slug'] = $this->slugify( $plural );
		}

	}

}

// 2.x
$book = new PostType( 'book' );
$book->config( array( 'menu_icon' => 'dashicons-book' ) );
// 3.0
$book = new BookType( 'book' );
$book->merge_args( array( 'menu_icon' => 'dashicons-book' ) );
```

When the helper's subclass replaces a plain `PostType`, keep the plain class's registration
timing as well. `register()` before `init` hooks a plain `PostType` at priority 10 and any
subclass at 9; once `init` has fired, both register at once. Add this to the subclass:

```php
public function register(): void {

	if ( did_action( 'init' ) ) {
		$this->hook();
	} else {
		add_action( 'init', array( $this, 'hook' ), 10 );
	}

}
```

This recipe also covers code that relied on a late `classic_editor` key reaching WordPress.

##### 3. Subclasses

- Pre-processing that a `config()` override did before its `parent::config()` call moves
  into the subclass constructor, before `parent::__construct()`. A direct `Base` subclass
  does it before its `$this->initialize()` call.
- Pre-processing that touches `classic_editor` is the exception, and uses the
  `initialize()` override below: in 2.x it ran after the `PostType` constructor had already
  taken the key out.
- Other subclass methods that call `parent::config()` after construction use the helper
  from recipe 2.
- An override that reads initialized state, or runs logic after `parent::config()`, moves
  into an override of the protected `initialize()`. Keep 2.x's `initialize()` body, with the
  old override's logic and your own copy of 2.x's merge where 2.x called
  `$this->config( $args )`:

  ```php
  /** @param array<string, mixed> $args */
  protected function initialize( string $type, array $args ): void {

  	$names = $this->parse( $type );

  	$this->defaults['rewrite']['slug'] = $names['slug'];

  	// Logic your config() override ran before parent::config().

  	// 2.x's config() body:
  	$this->args = array_replace_recursive( $this->defaults, $this->args, $args );

  	if ( isset( $args['public'] ) && ! $args['public'] ) {
  		$this->args['rewrite'] = false;
  	}

  	// Logic your config() override ran after parent::config().

  	// 2.x's own initialize() step:
  	if ( isset( $args['public'] ) && ! $args['public'] ) {
  		$this->args['rewrite'] = false;
  	}

  	$this->labels( $names['singular'], $names['plural'] );

  }
  ```

  This override also keeps 2.x's label and slug behaviour: constructor labels do not win
  over generated ones, and a constructor slug equal to the derived one follows `labels()`.

### Behaviour changes

#### Constructor labels take effect

- Affects: constructor arrays, including ones folded from a `config()` call, whose `labels`
  set keys that the generated labels also set, such as `name` or `menu_name`.
- If not migrated: nothing fails. Those keys now take effect, at construction and after
  every `labels()` call, where 2.x replaced them with the generated labels.
- Migrate: to keep the 2.x labels, drop those keys from the constructor's `labels`:

  ```php
  // 2.x: the name label is "Books"
  new PostType( 'book', array( 'labels' => array( 'name' => 'Library' ) ) );
  // 3.0, same labels as 2.x
  new PostType( 'book' );
  ```

#### An explicit constructor `rewrite` wins over `public => false`

- Affects: constructor arrays with both `public => false` and a `rewrite` value.
- If not migrated: nothing fails. WordPress receives the given `rewrite` (`true` or an
  array) where 2.x sent `false`.
- Migrate: to keep the 2.x result, set `'rewrite' => false`:

  ```php
  // 2.x: rewrite is false
  new PostType( 'book', array( 'public' => false, 'rewrite' => array( 'slug' => 'library' ) ) );
  // 3.0, same result as 2.x
  new PostType( 'book', array( 'public' => false, 'rewrite' => false ) );
  ```

#### An explicit constructor slug survives `labels()`

- Affects: a constructor slug equal to the slug derived from the name, followed by a
  `labels()` call, which in 2.x replaced it with a slug from the new plural label.
- If not migrated: nothing fails. The constructor slug is kept.
- Migrate: to keep the 2.x result, omit the slug, or pass the final 2.x slug:

  ```php
  // 2.x: the slug is "volumes"
  ( new PostType( 'book', array( 'rewrite' => array( 'slug' => 'books' ) ) ) )->labels( 'Volume', 'Volumes' );
  // 3.0, same result as 2.x
  ( new PostType( 'book' ) )->labels( 'Volume', 'Volumes' );
  ```

#### A late partial `rewrite` loses WordPress's defaults

- Affects: settings folded from a `config()` call that set `rewrite` to an array when
  `rewrite` was not an array: after `public( false )`, or after a constructor
  `rewrite => false` or `rewrite => true`.
- If not migrated: nothing fails. In 2.x such a `config()` call replaced the rewrite array
  wholesale, so `with_front` fell back to WordPress's default `true`, and a missing slug fell
  back to the registered name. In the constructor, ThemePlate's defaults fill those keys
  instead: `with_front => false` and the derived slug.
- Migrate: to keep the 2.x result, add `'with_front' => true` when the array does not set
  `with_front`, and add the registered name as the slug only when the array sets no slug:

  ```php
  // 2.x
  ( new PostType( 'book' ) )->public( false )->config( array( 'rewrite' => array( 'pages' => false ) ) );
  // 3.0, same rewrite settings as 2.x
  new PostType( 'book', array( 'public' => false, 'rewrite' => array( 'pages' => false, 'with_front' => true, 'slug' => 'book' ) ) );
  ```

#### `classic_editor` from a late `config()` takes effect

- Affects: `config( array( 'classic_editor' => ... ) )` calls on a `PostType`, folded into
  the constructor.
- If not migrated: nothing fails. In 2.x the key never switched the editor, and it was
  passed on to `register_post_type()`. In the constructor it selects the editor, and it is
  not passed on.
- Migrate: to keep the 2.x editor selection, drop the key:

  ```php
  // 2.x: the block editor stays on
  ( new PostType( 'book' ) )->config( array( 'classic_editor' => true ) );
  // 3.0, same editor as 2.x
  new PostType( 'book' );
  ```
