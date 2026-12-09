<?php

declare(strict_types=1);

/*
 * Unit tests for NRFCFixtures\Fixtures.
 *
 * FixturesPrivateMethodsTest already covers team resolution, date parsing, title
 * building, Spond row/CSV generation, rewrite/REST registration and the team filter.
 * This file covers the remaining behaviour: hook wiring, activation/seeding, post
 * type & taxonomy registration, metaboxes, admin columns/sorting, CSV import, the
 * public export route guards, the fixtures block, roles/capabilities and the widget.
 *
 * The extra WordPress stubs needed for this are defined in the global namespace
 * below (guarded so they never clash with tests/bootstrap.php).
 */

namespace {

	final class FixturesUnitTestState {

		/** @var array<int, array{type: string, hook: string, callback: mixed, priority: int, args: int}> */
		public static array $hooks = array();

		/** @var array<string, array> */
		public static array $post_types = array();

		/** @var array<string, array{object_type: array, args: array}> */
		public static array $registered_taxonomies = array();

		/** @var array<int, array> */
		public static array $meta_boxes = array();

		/** @var array<int, array> */
		public static array $submenu_pages = array();

		/** @var array<int, array{name: string, taxonomy: string}> */
		public static array $inserted_terms = array();

		/** @var array<int, array> */
		public static array $inserted_posts = array();

		/** @var array<int, array> */
		public static array $updated_posts = array();

		/** @var array<int, array<string, array>> */
		public static array $set_object_terms = array();

		public static int $next_post_id = 1000;

		public static int $flush_rewrite_rules_calls = 0;

		public static bool $is_admin = false;

		public static bool $nonce_valid = true;

		public static ?object $page_by_path = null;

		/** @var array<int, string> */
		public static array $enqueued_styles = array();

		/** @var array<string, array> */
		public static array $registered_scripts = array();

		/** @var array<string, array> */
		public static array $localized_scripts = array();

		/** @var array<string, array> */
		public static array $block_types = array();

		/** @var array<int, string> */
		public static array $widgets = array();

		public static ?object $current_user = null;

		public static mixed $queried_object = null;

		/** @var array<string, array{display_name: string, capabilities: array}> */
		public static array $roles = array();

		/** @var array<int, object> */
		public static array $posts = array();

		/** @var array<int, array<int, string>> */
		public static array $post_categories = array();

		public static function reset(): void {
			self::$hooks                     = array();
			self::$post_types                = array();
			self::$registered_taxonomies     = array();
			self::$meta_boxes                = array();
			self::$submenu_pages             = array();
			self::$inserted_terms            = array();
			self::$inserted_posts            = array();
			self::$updated_posts             = array();
			self::$set_object_terms          = array();
			self::$next_post_id              = 1000;
			self::$flush_rewrite_rules_calls = 0;
			self::$is_admin                  = false;
			self::$nonce_valid               = true;
			self::$page_by_path              = null;
			self::$enqueued_styles           = array();
			self::$registered_scripts        = array();
			self::$localized_scripts         = array();
			self::$block_types               = array();
			self::$widgets                   = array();
			self::$current_user              = null;
			self::$queried_object            = null;
			self::$roles                     = array();
			self::$posts                     = array();
			self::$post_categories           = array();
		}

		/**
		 * @return array<int, array{type: string, hook: string, callback: mixed, priority: int, args: int}>
		 */
		public static function hooksFor( string $hook ): array {
			return array_values( array_filter( self::$hooks, static fn( array $h ): bool => $h['hook'] === $hook ) );
		}
	}

	/**
	 * Minimal stand-in for WP_Query as passed to pre_get_posts / posts_clauses.
	 */
	final class FixturesUnitTestQuery {

		/** @param array<string, mixed> $vars */
		public function __construct( public array $vars = array(), public bool $main = true ) {
		}

		public function is_main_query(): bool {
			return $this->main;
		}

		public function get( string $key ): mixed {
			return $this->vars[ $key ] ?? '';
		}

		public function set( string $key, mixed $value ): void {
			$this->vars[ $key ] = $value;
		}
	}

	if ( ! class_exists( 'WP_Post' ) ) {
		class WP_Post {

			public int $ID;

			public function __construct( int $id = 0 ) {
				$this->ID = $id;
			}
		}
	}

	if ( ! function_exists( 'add_action' ) ) {
		function add_action( string $hook, mixed $callback, int $priority = 10, int $accepted_args = 1 ): bool {
			FixturesUnitTestState::$hooks[] = array(
				'type'     => 'action',
				'hook'     => $hook,
				'callback' => $callback,
				'priority' => $priority,
				'args'     => $accepted_args,
			);
			return true;
		}
	}

	if ( ! function_exists( 'add_filter' ) ) {
		function add_filter( string $hook, mixed $callback, int $priority = 10, int $accepted_args = 1 ): bool {
			FixturesUnitTestState::$hooks[] = array(
				'type'     => 'filter',
				'hook'     => $hook,
				'callback' => $callback,
				'priority' => $priority,
				'args'     => $accepted_args,
			);
			return true;
		}
	}

	if ( ! function_exists( 'apply_filters' ) ) {
		function apply_filters( string $hook, mixed $value, mixed ...$args ): mixed {
			return $value;
		}
	}

	if ( ! function_exists( 'register_activation_hook' ) ) {
		function register_activation_hook( string $file, mixed $callback ): void {
			FixturesUnitTestState::$hooks[] = array(
				'type'     => 'activation',
				'hook'     => 'activate',
				'callback' => $callback,
				'priority' => 10,
				'args'     => 1,
			);
		}
	}

	if ( ! function_exists( 'register_deactivation_hook' ) ) {
		function register_deactivation_hook( string $file, mixed $callback ): void {
			FixturesUnitTestState::$hooks[] = array(
				'type'     => 'deactivation',
				'hook'     => 'deactivate',
				'callback' => $callback,
				'priority' => 10,
				'args'     => 1,
			);
		}
	}

	if ( ! function_exists( 'register_post_type' ) ) {
		function register_post_type( string $post_type, array $args = array() ): object {
			FixturesUnitTestState::$post_types[ $post_type ] = $args;
			return (object) $args;
		}
	}

	if ( ! function_exists( 'register_taxonomy' ) ) {
		function register_taxonomy( string $taxonomy, array|string $object_type, array $args = array() ): void {
			FixturesUnitTestState::$registered_taxonomies[ $taxonomy ] = array(
				'object_type' => (array) $object_type,
				'args'        => $args,
			);
		}
	}

	if ( ! function_exists( 'flush_rewrite_rules' ) ) {
		function flush_rewrite_rules( bool $hard = true ): void {
			++FixturesUnitTestState::$flush_rewrite_rules_calls;
		}
	}

	if ( ! function_exists( 'term_exists' ) ) {
		function term_exists( mixed $term, string $taxonomy = '' ): ?array {
			foreach ( FixturesTestState::$terms as $t ) {
				if ( $taxonomy !== '' && $t->taxonomy !== $taxonomy ) {
					continue;
				}
				if ( $t->name === (string) $term || $t->slug === (string) $term || ( is_int( $term ) && $t->term_id === $term ) ) {
					return array(
						'term_id'          => (string) $t->term_id,
						'term_taxonomy_id' => (string) $t->term_id,
					);
				}
			}
			return null;
		}
	}

	if ( ! function_exists( 'wp_insert_term' ) ) {
		function wp_insert_term( string $term, string $taxonomy, array $args = array() ): array {
			FixturesUnitTestState::$inserted_terms[] = array(
				'name'     => $term,
				'taxonomy' => $taxonomy,
			);
			return array(
				'term_id'          => count( FixturesUnitTestState::$inserted_terms ),
				'term_taxonomy_id' => count( FixturesUnitTestState::$inserted_terms ),
			);
		}
	}

	if ( ! function_exists( 'get_page_by_path' ) ) {
		function get_page_by_path( string $path, string $output = 'OBJECT', string|array $post_type = 'page' ): ?object {
			return FixturesUnitTestState::$page_by_path;
		}
	}

	if ( ! function_exists( 'wp_insert_post' ) ) {
		function wp_insert_post( array $postarr, bool $wp_error = false ): int {
			$id                                      = FixturesUnitTestState::$next_post_id++;
			FixturesUnitTestState::$inserted_posts[ $id ] = $postarr;
			return $id;
		}
	}

	if ( ! function_exists( 'wp_update_post' ) ) {
		function wp_update_post( array $postarr, bool $wp_error = false ): int {
			$id                                     = (int) $postarr['ID'];
			FixturesUnitTestState::$updated_posts[ $id ] = $postarr;
			return $id;
		}
	}

	if ( ! function_exists( 'update_post_meta' ) ) {
		function update_post_meta( int $post_id, string $meta_key, mixed $meta_value ): bool {
			FixturesTestState::$post_meta[ $post_id ][ $meta_key ] = $meta_value;
			return true;
		}
	}

	if ( ! function_exists( 'wp_set_object_terms' ) ) {
		function wp_set_object_terms( int $object_id, mixed $terms, string $taxonomy, bool $append = false ): array {
			FixturesUnitTestState::$set_object_terms[ $object_id ][ $taxonomy ] = (array) $terms;
			return (array) $terms;
		}
	}

	if ( ! function_exists( 'wp_verify_nonce' ) ) {
		function wp_verify_nonce( mixed $nonce, string|int $action = -1 ): int|false {
			return FixturesUnitTestState::$nonce_valid ? 1 : false;
		}
	}

	if ( ! function_exists( 'sanitize_textarea_field' ) ) {
		function sanitize_textarea_field( string $str ): string {
			return trim( strip_tags( $str ) );
		}
	}

	if ( ! function_exists( 'esc_textarea' ) ) {
		function esc_textarea( string $text ): string {
			return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
		}
	}

	if ( ! function_exists( 'esc_html_e' ) ) {
		function esc_html_e( string $text, string $domain = 'default' ): void {
			echo htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
		}
	}

	if ( ! function_exists( '_e' ) ) {
		function _e( string $text, string $domain = 'default' ): void {
			echo $text;
		}
	}

	if ( ! function_exists( 'selected' ) ) {
		function selected( mixed $selected, mixed $current = true, bool $echo = true ): string {
			$result = ( (string) $selected === (string) $current ) ? " selected='selected'" : '';
			if ( $echo ) {
				echo $result;
			}
			return $result;
		}
	}

	if ( ! function_exists( 'add_meta_box' ) ) {
		function add_meta_box( string $id, string $title, callable $callback, mixed $screen = null, string $context = 'advanced', string $priority = 'default', ?array $callback_args = null ): void {
			FixturesUnitTestState::$meta_boxes[] = array(
				'id'       => $id,
				'title'    => $title,
				'callback' => $callback,
				'screen'   => $screen,
				'context'  => $context,
				'priority' => $priority,
			);
		}
	}

	if ( ! function_exists( 'add_submenu_page' ) ) {
		function add_submenu_page( string $parent_slug, string $page_title, string $menu_title, string $capability, string $menu_slug, mixed $callback = '' ): string {
			FixturesUnitTestState::$submenu_pages[] = array(
				'parent'     => $parent_slug,
				'page_title' => $page_title,
				'menu_title' => $menu_title,
				'capability' => $capability,
				'slug'       => $menu_slug,
				'callback'   => $callback,
			);
			return $menu_slug;
		}
	}

	if ( ! function_exists( 'is_admin' ) ) {
		function is_admin(): bool {
			return FixturesUnitTestState::$is_admin;
		}
	}

	if ( ! function_exists( 'is_post_type_archive' ) ) {
		function is_post_type_archive( string|array $post_types = '' ): bool {
			return false;
		}
	}

	if ( ! function_exists( 'is_page' ) ) {
		function is_page( mixed $page = '' ): bool {
			return false;
		}
	}

	if ( ! function_exists( 'plugin_dir_url' ) ) {
		function plugin_dir_url( string $file ): string {
			return 'http://example.org/wp-content/plugins/nrfc-fixtures/';
		}
	}

	if ( ! function_exists( 'wp_enqueue_style' ) ) {
		function wp_enqueue_style( string $handle, string $src = '', array $deps = array(), string|bool|null $ver = false, string $media = 'all' ): void {
			FixturesUnitTestState::$enqueued_styles[] = $handle;
		}
	}

	if ( ! function_exists( 'wp_style_is' ) ) {
		function wp_style_is( string $handle, string $status = 'enqueued' ): bool {
			return in_array( $handle, FixturesUnitTestState::$enqueued_styles, true );
		}
	}

	if ( ! function_exists( 'wp_register_script' ) ) {
		function wp_register_script( string $handle, string|false $src, array $deps = array(), string|bool|null $ver = false, array|bool $args = array() ): bool {
			FixturesUnitTestState::$registered_scripts[ $handle ] = array(
				'src'  => $src,
				'deps' => $deps,
			);
			return true;
		}
	}

	if ( ! function_exists( 'wp_localize_script' ) ) {
		function wp_localize_script( string $handle, string $object_name, array $l10n ): bool {
			FixturesUnitTestState::$localized_scripts[ $handle ] = array(
				'object' => $object_name,
				'data'   => $l10n,
			);
			return true;
		}
	}

	if ( ! function_exists( 'register_block_type' ) ) {
		function register_block_type( string $block_type, array $args = array() ): object {
			FixturesUnitTestState::$block_types[ $block_type ] = $args;
			return (object) $args;
		}
	}

	if ( ! function_exists( 'register_widget' ) ) {
		function register_widget( string|object $widget ): void {
			FixturesUnitTestState::$widgets[] = is_object( $widget ) ? get_class( $widget ) : $widget;
		}
	}

	if ( ! function_exists( 'wp_get_current_user' ) ) {
		function wp_get_current_user(): object {
			return FixturesUnitTestState::$current_user ?? (object) array(
				'ID'    => 0,
				'roles' => array(),
			);
		}
	}

	if ( ! function_exists( 'get_queried_object' ) ) {
		function get_queried_object(): mixed {
			return FixturesUnitTestState::$queried_object;
		}
	}

	if ( ! function_exists( 'get_role' ) ) {
		function get_role( string $role ): ?object {
			return isset( FixturesUnitTestState::$roles[ $role ] ) ? (object) FixturesUnitTestState::$roles[ $role ] : null;
		}
	}

	if ( ! function_exists( 'add_role' ) ) {
		function add_role( string $role, string $display_name, array $capabilities = array() ): ?object {
			FixturesUnitTestState::$roles[ $role ] = array(
				'display_name' => $display_name,
				'capabilities' => $capabilities,
			);
			return (object) FixturesUnitTestState::$roles[ $role ];
		}
	}

	if ( ! function_exists( 'remove_role' ) ) {
		function remove_role( string $role ): void {
			unset( FixturesUnitTestState::$roles[ $role ] );
		}
	}

	if ( ! function_exists( 'get_post' ) ) {
		function get_post( mixed $post = null ): ?object {
			return FixturesUnitTestState::$posts[ (int) $post ] ?? null;
		}
	}

	if ( ! function_exists( 'has_category' ) ) {
		function has_category( string|int|array $category = '', mixed $post = null ): bool {
			$id = is_object( $post ) ? (int) $post->ID : (int) $post;
			return in_array( $category, FixturesUnitTestState::$post_categories[ $id ] ?? array(), true );
		}
	}
}

namespace NRFC\Fixtures\Tests {

	use FixturesTestState;
	use FixturesUnitTestQuery;
	use FixturesUnitTestState;
	use NRFCFixtures\Fixtures;
	use NRFCFixtures\FixtureListWidget;
	use PHPUnit\Framework\Attributes\DataProvider;
	use PHPUnit\Framework\TestCase;
	use ReflectionClass;
	use RuntimeException;
	use WP_Error;
	use WP_Post;
	use WP_REST_Request;
	use WP_Term;

	final class FixturesUnitTest extends TestCase {

		private Fixtures $fixtures;

		/** @var array<int, string> */
		private array $temp_files = array();

		protected function setUp(): void {
			FixturesTestState::reset();
			FixturesUnitTestState::reset();
			$_GET   = array();
			$_POST  = array();
			$_FILES = array();

			// Skip the constructor so hook registration doesn't pollute state; tested separately.
			$this->fixtures = ( new ReflectionClass( Fixtures::class ) )->newInstanceWithoutConstructor();
		}

		protected function tearDown(): void {
			foreach ( $this->temp_files as $file ) {
				if ( is_file( $file ) ) {
					unlink( $file );
				}
			}
			$_GET   = array();
			$_POST  = array();
			$_FILES = array();
			unset( $GLOBALS['wpdb'] );
		}

		// ------------------------------------------------------------------
		// Constructor / hook wiring
		// ------------------------------------------------------------------

		public function test_constructor_registers_expected_hooks(): void {
			$fixtures = new Fixtures();

			$expected = array(
				array( 'init', 'register_post_type' ),
				array( 'init', 'register_taxonomies' ),
				array( 'init', 'register_fixtures_block' ),
				array( 'init', 'register_landing_page_rewrite' ),
				array( 'add_meta_boxes', 'register_metaboxes' ),
				array( 'save_post_fixture', 'save_fixture_meta' ),
				array( 'manage_fixture_posts_columns', 'add_admin_columns' ),
				array( 'manage_fixture_posts_custom_column', 'render_admin_columns' ),
				array( 'manage_edit-fixture_sortable_columns', 'register_sortable_columns' ),
				array( 'pre_get_posts', 'handle_admin_sorting' ),
				array( 'restrict_manage_posts', 'filter_by_team' ),
				array( 'admin_menu', 'register_admin_pages' ),
				array( 'admin_init', 'maybe_handle_spond_export' ),
				array( 'admin_init', 'register_roles' ),
				array( 'admin_enqueue_scripts', 'enqueue_admin_styles' ),
				array( 'widgets_init', 'register_fixtures_widget' ),
				array( 'template_include', 'handle_landing_page_template' ),
				array( 'template_redirect', 'handle_public_export_route' ),
				array( 'query_vars', 'register_query_vars' ),
				array( 'rest_api_init', 'register_rest_routes' ),
				array( 'user_has_cap', 'check_edit_capability' ),
				array( 'activate', 'register_roles' ),
				array( 'deactivate', 'remove_roles' ),
			);

			foreach ( $expected as [ $hook, $method ] ) {
				$matches = array_filter(
					FixturesUnitTestState::hooksFor( $hook ),
					static fn( array $h ): bool => $h['callback'] === array( $fixtures, $method )
				);
				self::assertCount( 1, $matches, "Expected {$method} to be hooked to {$hook}" );
			}
		}

		public function test_constructor_registers_multi_argument_hooks_with_correct_arity(): void {
			new Fixtures();

			$custom_column = FixturesUnitTestState::hooksFor( 'manage_fixture_posts_custom_column' )[0];
			self::assertSame( 2, $custom_column['args'] );

			$restrict = FixturesUnitTestState::hooksFor( 'restrict_manage_posts' )[0];
			self::assertSame( 2, $restrict['args'] );

			$user_has_cap = FixturesUnitTestState::hooksFor( 'user_has_cap' )[0];
			self::assertSame( 3, $user_has_cap['args'] );
		}

		// ------------------------------------------------------------------
		// Activation / deactivation / registration
		// ------------------------------------------------------------------

		public function test_activate_registers_seeds_creates_page_and_flushes(): void {
			$this->fixtures->activate();

			self::assertArrayHasKey( Fixtures::CPT, FixturesUnitTestState::$post_types );
			self::assertCount( 4, FixturesUnitTestState::$registered_taxonomies );
			self::assertSame( 1, FixturesUnitTestState::$flush_rewrite_rules_calls );

			$expected_term_count = array_sum( array_map( 'count', Fixtures::TAX_DATA ) );
			self::assertCount( $expected_term_count, FixturesUnitTestState::$inserted_terms );

			self::assertCount( 1, FixturesUnitTestState::$inserted_posts );
			$page = array_values( FixturesUnitTestState::$inserted_posts )[0];
			self::assertSame( 'page', $page['post_type'] );
			self::assertSame( Fixtures::PAGE_SLUG, $page['post_name'] );
			self::assertSame( 'publish', $page['post_status'] );
		}

		public function test_activate_does_not_reseed_existing_terms_or_recreate_page(): void {
			FixturesTestState::$terms           = array(
				new WP_Term( 1, '1st XV', '1st-xv', Fixtures::TAX_TEAM ),
				new WP_Term( 2, 'Beccles', 'beccles', Fixtures::TAX_OPPOSING_CLUB ),
			);
			FixturesUnitTestState::$page_by_path = (object) array( 'ID' => 5 );

			$this->fixtures->activate();

			$inserted = array_map(
				static fn( array $t ): string => $t['taxonomy'] . ':' . $t['name'],
				FixturesUnitTestState::$inserted_terms
			);
			self::assertNotContains( Fixtures::TAX_TEAM . ':1st XV', $inserted );
			self::assertNotContains( Fixtures::TAX_OPPOSING_CLUB . ':Beccles', $inserted );
			self::assertContains( Fixtures::TAX_TEAM . ':Lions', $inserted );
			self::assertCount( array_sum( array_map( 'count', Fixtures::TAX_DATA ) ) - 2, FixturesUnitTestState::$inserted_terms );

			self::assertSame( array(), FixturesUnitTestState::$inserted_posts );
		}

		public function test_deactivate_flushes_rewrite_rules(): void {
			$this->fixtures->deactivate();

			self::assertSame( 1, FixturesUnitTestState::$flush_rewrite_rules_calls );
		}

		public function test_register_post_type_configuration(): void {
			$this->fixtures->register_post_type();

			$args = FixturesUnitTestState::$post_types[ Fixtures::CPT ];
			self::assertTrue( $args['public'] );
			self::assertTrue( $args['has_archive'] );
			self::assertSame( array( 'title' ), $args['supports'] );
			self::assertSame( array( 'slug' => 'fixtures' ), $args['rewrite'] );
			self::assertSame( 'Fixtures', $args['labels']['name'] );
			self::assertSame( 'Fixture', $args['labels']['singular_name'] );
			self::assertSame(
				array( Fixtures::TAX_TEAM, Fixtures::TAX_OPPOSING_CLUB, Fixtures::TAX_OPPOSING_TEAM, Fixtures::TAX_COMPETITION ),
				$args['taxonomies']
			);
		}

		public function test_register_taxonomies_uses_single_select_metabox_for_all(): void {
			$this->fixtures->register_taxonomies();

			$expected_labels = array(
				Fixtures::TAX_TEAM          => 'Team',
				Fixtures::TAX_OPPOSING_CLUB => 'Opposing Club',
				Fixtures::TAX_OPPOSING_TEAM => 'Opposing Team',
				Fixtures::TAX_COMPETITION   => 'Competition',
			);

			self::assertSame( array_keys( $expected_labels ), array_keys( FixturesUnitTestState::$registered_taxonomies ) );

			foreach ( $expected_labels as $taxonomy => $label ) {
				$registered = FixturesUnitTestState::$registered_taxonomies[ $taxonomy ];
				self::assertSame( array( Fixtures::CPT ), $registered['object_type'] );
				self::assertSame( $label, $registered['args']['label'] );
				self::assertTrue( $registered['args']['hierarchical'] );
				self::assertSame(
					array( $this->fixtures, 'render_single_select_taxonomy_metabox' ),
					$registered['args']['meta_box_cb']
				);
			}
		}

		public function test_register_metaboxes_adds_fixture_details_box(): void {
			$this->fixtures->register_metaboxes();

			self::assertCount( 1, FixturesUnitTestState::$meta_boxes );
			$box = FixturesUnitTestState::$meta_boxes[0];
			self::assertSame( 'fixture_details_metabox', $box['id'] );
			self::assertSame( Fixtures::CPT, $box['screen'] );
			self::assertSame( 'normal', $box['context'] );
			self::assertSame( 'high', $box['priority'] );
			self::assertSame( array( $this->fixtures, 'render_fixture_metabox' ), $box['callback'] );
		}

		public function test_register_admin_pages_adds_import_and_export_submenus(): void {
			$this->fixtures->register_admin_pages();

			self::assertCount( 2, FixturesUnitTestState::$submenu_pages );
			[ $import, $export ] = FixturesUnitTestState::$submenu_pages;

			self::assertSame( 'edit.php?post_type=fixture', $import['parent'] );
			self::assertSame( 'fixture-csv-import', $import['slug'] );
			self::assertSame( 'manage_options', $import['capability'] );
			self::assertSame( array( $this->fixtures, 'render_import_page' ), $import['callback'] );

			self::assertSame( 'edit.php?post_type=fixture', $export['parent'] );
			self::assertSame( 'fixture-spond-export', $export['slug'] );
			self::assertSame( 'manage_options', $export['capability'] );
			self::assertSame( array( $this->fixtures, 'render_spond_export_page' ), $export['callback'] );
		}

		public function test_register_fixtures_block_registers_script_and_block(): void {
			FixturesTestState::$terms = array( new WP_Term( 10, '1st XV', '1st-xv', Fixtures::TAX_TEAM ) );

			$this->fixtures->register_fixtures_block();

			self::assertArrayHasKey( 'nrfc-fixtures-block', FixturesUnitTestState::$registered_scripts );
			self::assertStringEndsWith( 'assets/fixtures-block.js', FixturesUnitTestState::$registered_scripts['nrfc-fixtures-block']['src'] );

			$localized = FixturesUnitTestState::$localized_scripts['nrfc-fixtures-block'];
			self::assertSame( 'NRFCFixturesBlockData', $localized['object'] );
			self::assertCount( 1, $localized['data']['teams'] );

			$block = FixturesUnitTestState::$block_types['nrfc-fixtures/fixtures-list'];
			self::assertSame( 'nrfc-fixtures-block', $block['editor_script'] );
			self::assertSame( array( $this->fixtures, 'render_fixtures_block' ), $block['render_callback'] );
			self::assertSame( array( 'teamId', 'startDate', 'endDate' ), array_keys( $block['attributes'] ) );

			// Front end: block styles are queued via wp_enqueue_scripts.
			self::assertCount( 1, FixturesUnitTestState::hooksFor( 'wp_enqueue_scripts' ) );
		}

		public function test_register_fixtures_block_skips_frontend_styles_in_admin(): void {
			FixturesUnitTestState::$is_admin = true;

			$this->fixtures->register_fixtures_block();

			self::assertCount( 0, FixturesUnitTestState::hooksFor( 'wp_enqueue_scripts' ) );
		}

		public function test_register_fixtures_widget(): void {
			$this->fixtures->register_fixtures_widget();

			self::assertSame( array( 'NRFCFixtures\\FixtureListWidget' ), FixturesUnitTestState::$widgets );
		}

		public function test_enqueue_style_helpers(): void {
			$this->fixtures->enqueue_admin_styles();
			$this->fixtures->enqueue_landing_page_styles();
			$this->fixtures->enqueue_block_styles();

			self::assertSame(
				array( 'nrfc-fixtures-admin-styles', 'nrfc-fixtures-page-styles', 'nrfc-fixtures-block-styles' ),
				FixturesUnitTestState::$enqueued_styles
			);
		}

		// ------------------------------------------------------------------
		// Metaboxes
		// ------------------------------------------------------------------

		public function test_render_single_select_taxonomy_metabox_marks_current_term(): void {
			FixturesTestState::$taxonomies[ Fixtures::TAX_TEAM ] = (object) array(
				'labels' => (object) array( 'singular_name' => 'Team' ),
			);
			FixturesTestState::$terms                            = array(
				new WP_Term( 10, '1st XV', '1st-xv', Fixtures::TAX_TEAM ),
				new WP_Term( 20, 'Lions', 'lions', Fixtures::TAX_TEAM ),
			);
			FixturesTestState::$object_terms[42]                 = array( Fixtures::TAX_TEAM => array( 20 ) );

			ob_start();
			$this->fixtures->render_single_select_taxonomy_metabox(
				(object) array( 'ID' => 42 ),
				array( 'args' => array( 'taxonomy' => Fixtures::TAX_TEAM ) )
			);
			$output = (string) ob_get_clean();

			self::assertStringContainsString( 'name="tax_input[fixture_team][]"', $output );
			self::assertStringContainsString( '<option value="0">Select Team</option>', $output );
			self::assertStringContainsString( '<option value="10" >1st XV</option>', $output );
			self::assertStringContainsString( "<option value=\"20\"  selected='selected'>Lions</option>", $output );
		}

		public function test_render_fixture_metabox_outputs_saved_values(): void {
			FixturesTestState::$post_meta[7] = array(
				Fixtures::META_DATE          => '2026-09-12',
				Fixtures::META_KICK_OFF_TIME => '15:00',
				Fixtures::META_VENUE         => 'Home',
				Fixtures::META_NOTES         => 'Bring <boots>',
			);

			ob_start();
			$this->fixtures->render_fixture_metabox( (object) array( 'ID' => 7 ) );
			$output = (string) ob_get_clean();

			self::assertStringContainsString( 'name="' . Fixtures::NONCE_METABOX . '"', $output );
			self::assertStringContainsString( 'name="fixture_date" id="fixture_date" value="2026-09-12"', $output );
			self::assertStringContainsString( 'value="15:00"', $output );
			self::assertStringContainsString( 'value="Home"', $output );
			self::assertStringContainsString( 'Bring &lt;boots&gt;</textarea>', $output );
		}

		public function test_save_fixture_meta_without_nonce_does_nothing(): void {
			$_POST = array( 'fixture_date' => '2026-09-12' );

			$this->fixtures->save_fixture_meta( 7 );

			self::assertSame( array(), FixturesTestState::$post_meta );
		}

		public function test_save_fixture_meta_with_invalid_nonce_does_nothing(): void {
			FixturesUnitTestState::$nonce_valid = false;
			$_POST                              = array(
				Fixtures::NONCE_METABOX => 'bad',
				'fixture_date'          => '2026-09-12',
			);

			$this->fixtures->save_fixture_meta( 7 );

			self::assertSame( array(), FixturesTestState::$post_meta );
		}

		public function test_save_fixture_meta_sanitises_and_saves_all_fields(): void {
			$_POST = array(
				Fixtures::NONCE_METABOX  => 'test_nonce',
				'fixture_date'           => ' 2026-09-12 ',
				'fixture_kick_off_time'  => '15:00',
				'fixture_venue'          => '<b>Home</b>',
				'fixture_notes'          => "  Cup match\n<script>x</script> ",
			);

			$this->fixtures->save_fixture_meta( 7 );

			self::assertSame(
				array(
					Fixtures::META_DATE          => '2026-09-12',
					Fixtures::META_KICK_OFF_TIME => '15:00',
					Fixtures::META_VENUE         => 'Home',
					Fixtures::META_NOTES         => "Cup match\nx",
				),
				FixturesTestState::$post_meta[7]
			);
		}

		public function test_save_fixture_meta_only_saves_submitted_fields(): void {
			$_POST = array(
				Fixtures::NONCE_METABOX => 'test_nonce',
				'fixture_venue'         => 'Away',
			);

			$this->fixtures->save_fixture_meta( 7 );

			self::assertSame( array( Fixtures::META_VENUE => 'Away' ), FixturesTestState::$post_meta[7] );
		}

		// ------------------------------------------------------------------
		// Admin columns / sorting
		// ------------------------------------------------------------------

		public function test_add_admin_columns_inserts_after_title(): void {
			$columns = $this->fixtures->add_admin_columns(
				array(
					'cb'    => '<input type="checkbox" />',
					'title' => 'Title',
					'date'  => 'Date',
				)
			);

			self::assertSame(
				array( 'cb', 'title', 'fixture_date', 'fixture_time', 'fixture_venue', 'date' ),
				array_keys( $columns )
			);
			self::assertSame( 'KO Time', $columns['fixture_time'] );
		}

		public function test_add_admin_columns_without_title_is_unchanged(): void {
			$columns = array(
				'cb'   => 'x',
				'date' => 'Date',
			);

			self::assertSame( $columns, $this->fixtures->add_admin_columns( $columns ) );
		}

		#[DataProvider( 'adminColumnProvider' )]
		public function test_render_admin_columns_outputs_escaped_meta( string $column, string $expected ): void {
			FixturesTestState::$post_meta[5] = array(
				Fixtures::META_DATE          => '2026-09-12',
				Fixtures::META_KICK_OFF_TIME => '15:00',
				Fixtures::META_VENUE         => 'Home & Away',
			);

			ob_start();
			$this->fixtures->render_admin_columns( $column, 5 );

			self::assertSame( $expected, ob_get_clean() );
		}

		/**
		 * @return array<string, array{string, string}>
		 */
		public static function adminColumnProvider(): array {
			return array(
				'date'    => array( 'fixture_date', '2026-09-12' ),
				'time'    => array( 'fixture_time', '15:00' ),
				'venue'   => array( 'fixture_venue', 'Home &amp; Away' ),
				'unknown' => array( 'something_else', '' ),
			);
		}

		public function test_register_sortable_columns(): void {
			$columns = $this->fixtures->register_sortable_columns( array( 'title' => 'title' ) );

			self::assertSame(
				array(
					'title'                 => 'title',
					'fixture_date'          => 'fixture_date',
					'taxonomy-fixture_team' => 'fixture_team',
				),
				$columns
			);
		}

		public function test_handle_admin_sorting_ignored_outside_admin(): void {
			$query = new FixturesUnitTestQuery(
				array(
					'post_type' => Fixtures::CPT,
					'orderby'   => 'fixture_date',
				)
			);

			$this->fixtures->handle_admin_sorting( $query );

			self::assertSame( 'fixture_date', $query->get( 'orderby' ) );
			self::assertSame( '', $query->get( 'meta_key' ) );
		}

		public function test_handle_admin_sorting_ignores_other_post_types_and_secondary_queries(): void {
			FixturesUnitTestState::$is_admin = true;

			$other_type = new FixturesUnitTestQuery(
				array(
					'post_type' => 'post',
					'orderby'   => 'fixture_date',
				)
			);
			$secondary  = new FixturesUnitTestQuery(
				array(
					'post_type' => Fixtures::CPT,
					'orderby'   => 'fixture_date',
				),
				false
			);

			$this->fixtures->handle_admin_sorting( $other_type );
			$this->fixtures->handle_admin_sorting( $secondary );

			self::assertSame( '', $other_type->get( 'meta_key' ) );
			self::assertSame( '', $secondary->get( 'meta_key' ) );
		}

		public function test_handle_admin_sorting_by_date_uses_meta_value(): void {
			FixturesUnitTestState::$is_admin = true;
			$query                           = new FixturesUnitTestQuery(
				array(
					'post_type' => Fixtures::CPT,
					'orderby'   => 'fixture_date',
				)
			);

			$this->fixtures->handle_admin_sorting( $query );

			self::assertSame( Fixtures::META_DATE, $query->get( 'meta_key' ) );
			self::assertSame( 'meta_value', $query->get( 'orderby' ) );
		}

		public function test_handle_admin_sorting_by_team_adds_posts_clauses_filter(): void {
			FixturesUnitTestState::$is_admin = true;
			$query                           = new FixturesUnitTestQuery(
				array(
					'post_type' => Fixtures::CPT,
					'orderby'   => 'fixture_team',
				)
			);

			$this->fixtures->handle_admin_sorting( $query );

			$hooks = FixturesUnitTestState::hooksFor( 'posts_clauses' );
			self::assertCount( 1, $hooks );
			self::assertSame( array( $this->fixtures, 'sort_by_team_taxonomy' ), $hooks[0]['callback'] );
			self::assertSame( 2, $hooks[0]['args'] );
		}

		public function test_sort_by_team_taxonomy_builds_join_and_order(): void {
			$GLOBALS['wpdb'] = $this->fakeWpdb();
			$query           = new FixturesUnitTestQuery(
				array(
					'orderby' => 'fixture_team',
					'order'   => 'ASC',
				)
			);

			$clauses = $this->fixtures->sort_by_team_taxonomy(
				array(
					'join'    => '',
					'where'   => ' AND 1=1',
					'groupby' => '',
					'orderby' => '',
				),
				$query
			);

			self::assertStringContainsString( 'LEFT OUTER JOIN wp_term_relationships ON wp_posts.ID = wp_term_relationships.object_id', $clauses['join'] );
			self::assertStringContainsString( 'LEFT OUTER JOIN wp_terms', $clauses['join'] );
			self::assertSame( " AND 1=1 AND (wp_term_taxonomy.taxonomy = 'fixture_team' OR wp_term_taxonomy.taxonomy IS NULL)", $clauses['where'] );
			self::assertSame( 'wp_posts.ID', $clauses['groupby'] );
			self::assertSame( 'wp_terms.name ASC', $clauses['orderby'] );
		}

		public function test_sort_by_team_taxonomy_defaults_to_desc(): void {
			$GLOBALS['wpdb'] = $this->fakeWpdb();
			$query           = new FixturesUnitTestQuery( array( 'orderby' => 'fixture_team' ) );

			$clauses = $this->fixtures->sort_by_team_taxonomy(
				array(
					'join'    => '',
					'where'   => '',
					'groupby' => '',
					'orderby' => '',
				),
				$query
			);

			self::assertSame( 'wp_terms.name DESC', $clauses['orderby'] );
		}

		public function test_sort_by_team_taxonomy_leaves_other_orderings_untouched(): void {
			$GLOBALS['wpdb'] = $this->fakeWpdb();
			$original        = array(
				'join'    => 'J',
				'where'   => 'W',
				'groupby' => 'G',
				'orderby' => 'O',
			);

			$clauses = $this->fixtures->sort_by_team_taxonomy( $original, new FixturesUnitTestQuery( array( 'orderby' => 'title' ) ) );

			self::assertSame( $original, $clauses );
		}

		// ------------------------------------------------------------------
		// Landing page / public export route / REST
		// ------------------------------------------------------------------

		public function test_handle_landing_page_template_passes_through_for_other_pages(): void {
			$result = $this->fixtures->handle_landing_page_template( '/path/to/template.php' );

			self::assertSame( '/path/to/template.php', $result );
			self::assertCount( 0, FixturesUnitTestState::hooksFor( 'wp_enqueue_scripts' ) );
		}

		public function test_handle_public_export_route_ignores_non_export_requests(): void {
			$_GET['team'] = '1st XV';

			$this->fixtures->handle_public_export_route();

			self::assertNull( FixturesTestState::$last_status_header );
			self::assertNull( FixturesTestState::$last_die_message );
		}

		public function test_handle_public_export_route_requires_team(): void {
			FixturesTestState::$query_vars['nrfc_fixtures_export'] = '1';

			try {
				$this->fixtures->handle_public_export_route();
				self::fail( 'Expected wp_die to be called' );
			} catch ( RuntimeException $e ) {
				self::assertSame( 400, FixturesTestState::$last_status_header );
				self::assertSame( 'A team parameter is required for export.', FixturesTestState::$last_die_message );
			}
		}

		public function test_handle_public_export_route_unknown_team_returns_404(): void {
			$_GET = array(
				'export' => 'spond',
				'team'   => 'Nobody <b>XV</b>',
			);

			try {
				$this->fixtures->handle_public_export_route();
				self::fail( 'Expected wp_die to be called' );
			} catch ( RuntimeException $e ) {
				self::assertSame( 404, FixturesTestState::$last_status_header );
				self::assertSame( 'Team "Nobody XV" not found.', FixturesTestState::$last_die_message );
			}
		}

		public function test_handle_public_export_route_accepts_team_name_parameter(): void {
			$_GET = array(
				'nrfc_fixtures_export' => '1',
				'team_name'            => 'Ghosts',
			);

			$this->expectException( RuntimeException::class );
			$this->expectExceptionMessage( 'Team "Ghosts" not found.' );

			$this->fixtures->handle_public_export_route();
		}

		public function test_rest_export_fixtures_falls_back_to_get_parameters(): void {
			$_GET['team_name'] = 'Missing Team';

			$error = $this->fixtures->rest_export_fixtures( new WP_REST_Request( array() ) );

			self::assertInstanceOf( WP_Error::class, $error );
			self::assertSame( 'team_not_found', $error->get_error_code() );
			self::assertSame( 'Team "Missing Team" not found.', $error->get_error_message() );
			self::assertSame( array( 'status' => 404 ), $error->get_error_data() );
		}

		public function test_rest_export_fixtures_without_request_uses_get_team(): void {
			$_GET['team'] = '   ';

			$error = $this->fixtures->rest_export_fixtures();

			self::assertInstanceOf( WP_Error::class, $error );
			self::assertSame( 'missing_team', $error->get_error_code() );
			self::assertSame( array( 'status' => 400 ), $error->get_error_data() );
		}

		public function test_rest_export_fixtures_prefers_team_over_team_name(): void {
			$error = $this->fixtures->rest_export_fixtures(
				new WP_REST_Request(
					array(
						'team'      => 'First',
						'team_name' => 'Second',
					)
				)
			);

			self::assertInstanceOf( WP_Error::class, $error );
			self::assertSame( 'Team "First" not found.', $error->get_error_message() );
		}

		// ------------------------------------------------------------------
		// Spond export admin handler
		// ------------------------------------------------------------------

		public function test_maybe_handle_spond_export_ignores_other_pages(): void {
			$_GET['page'] = 'something-else';
			$_POST        = array(
				Fixtures::NONCE_SPOND => 'x',
				'team_id'             => '10',
			);
			FixturesTestState::$terms = array( new WP_Term( 10, '1st XV', '1st-xv', Fixtures::TAX_TEAM ) );

			// Would exit() via stream_spond_csv if it reached the export.
			$this->fixtures->maybe_handle_spond_export();

			$this->addToAssertionCount( 1 );
		}

		public function test_maybe_handle_spond_export_with_invalid_nonce_does_nothing(): void {
			FixturesUnitTestState::$nonce_valid = false;
			$_GET['page']                       = 'fixture-spond-export';
			$_POST                              = array(
				Fixtures::NONCE_SPOND => 'bad',
				'team_id'             => '10',
			);
			FixturesTestState::$terms           = array( new WP_Term( 10, '1st XV', '1st-xv', Fixtures::TAX_TEAM ) );

			$this->fixtures->maybe_handle_spond_export();

			$this->addToAssertionCount( 1 );
		}

		public function test_maybe_handle_spond_export_returns_when_team_missing_or_unknown(): void {
			$_GET['page'] = 'fixture-spond-export';

			$_POST = array( Fixtures::NONCE_SPOND => 'ok' );
			$this->fixtures->maybe_handle_spond_export();

			$_POST = array(
				Fixtures::NONCE_SPOND => 'ok',
				'team_id'             => '999',
			);
			$this->fixtures->maybe_handle_spond_export();

			$this->addToAssertionCount( 1 );
		}

		// ------------------------------------------------------------------
		// Fixture cell content (landing page grid)
		// ------------------------------------------------------------------

		/**
		 * @param array<string, string> $meta
		 */
		#[DataProvider( 'cellContentProvider' )]
		public function test_get_fixture_cell_content( string $club, array $meta, string $expected ): void {
			if ( $club !== '' ) {
				FixturesTestState::$object_terms[9] = array(
					Fixtures::TAX_OPPOSING_CLUB => array( new WP_Term( 1, $club, sanitize_title( $club ), Fixtures::TAX_OPPOSING_CLUB ) ),
				);
			}
			FixturesTestState::$post_meta[9] = $meta;

			self::assertSame( $expected, $this->invokePrivateMethod( 'get_fixture_cell_content', 9 ) );
		}

		/**
		 * @return array<string, array{string, array<string, string>, string}>
		 */
		public static function cellContentProvider(): array {
			return array(
				'home abbreviated'       => array( 'Beccles', array( Fixtures::META_VENUE => 'Home' ), 'Beccles (H)' ),
				'away abbreviated'       => array( 'Holt', array( Fixtures::META_VENUE => 'away' ), 'Holt (A)' ),
				'named venue kept'       => array( 'Diss', array( Fixtures::META_VENUE => 'Mackintosh Road' ), 'Diss (Mackintosh Road)' ),
				'club venue and notes'   => array(
					'Diss',
					array(
						Fixtures::META_VENUE => 'Home',
						Fixtures::META_NOTES => 'Cup',
					),
					'Diss (H) - Cup',
				),
				'club only'              => array( 'UEA', array(), 'UEA' ),
				'club and notes'         => array( 'UEA', array( Fixtures::META_NOTES => 'Friendly' ), 'UEA - Friendly' ),
				'venue only'             => array( '', array( Fixtures::META_VENUE => 'Home' ), '(Home)' ),
				'venue and notes'        => array(
					'',
					array(
						Fixtures::META_VENUE => 'Away',
						Fixtures::META_NOTES => 'TBC',
					),
					'(Away) - TBC',
				),
				'notes only'             => array( '', array( Fixtures::META_NOTES => 'Festival' ), 'Festival' ),
				'nothing'                => array( '', array(), '' ),
			);
		}

		// ------------------------------------------------------------------
		// CSV import
		// ------------------------------------------------------------------

		public function test_handle_csv_upload_requires_file(): void {
			$result = $this->invokePrivateMethod( 'handle_csv_upload' );

			self::assertInstanceOf( WP_Error::class, $result );
			self::assertSame( 'no_file', $result->get_error_code() );
		}

		public function test_handle_csv_upload_reports_upload_errors(): void {
			$_FILES['fixture_csv'] = array(
				'tmp_name' => $this->writeCsv( "date,team\n" ),
				'error'    => 3,
			);

			$result = $this->invokePrivateMethod( 'handle_csv_upload' );

			self::assertInstanceOf( WP_Error::class, $result );
			self::assertSame( 'upload_error', $result->get_error_code() );
			self::assertSame( 'Upload error: 3', $result->get_error_message() );
		}

		public function test_handle_csv_upload_rejects_empty_file(): void {
			$this->uploadCsv( '' );

			$result = $this->invokePrivateMethod( 'handle_csv_upload' );

			self::assertInstanceOf( WP_Error::class, $result );
			self::assertSame( 'bad_csv', $result->get_error_code() );
		}

		#[DataProvider( 'missingColumnProvider' )]
		public function test_handle_csv_upload_requires_date_and_team_columns( string $header, string $missing ): void {
			$this->uploadCsv( $header . "\n" );

			$result = $this->invokePrivateMethod( 'handle_csv_upload' );

			self::assertInstanceOf( WP_Error::class, $result );
			self::assertSame( 'missing_column', $result->get_error_code() );
			self::assertSame( sprintf( 'CSV must include a "%s" column.', $missing ), $result->get_error_message() );
		}

		/**
		 * @return array<string, array{string, string}>
		 */
		public static function missingColumnProvider(): array {
			return array(
				'no date' => array( 'team,opposing_club', 'date' ),
				'no team' => array( 'date,opposing_club', 'team' ),
			);
		}

		public function test_handle_csv_upload_creates_fixture_with_meta_and_terms(): void {
			$this->seedImportTerms();
			$this->uploadCsv(
				"Date,Team,Opposing Club,Opposing Team,Competition Type,Kick Off Time,Venue,Notes\n" .
				"12/09/2026,1st XV,Beccles,1st XV,League,15:00,Home,\n"
			);

			$result = $this->invokePrivateMethod( 'handle_csv_upload' );

			self::assertSame(
				array(
					'created' => 1,
					'updated' => 0,
					'errors'  => array(),
				),
				$result
			);

			self::assertCount( 1, FixturesUnitTestState::$inserted_posts );
			$post_id = array_key_first( FixturesUnitTestState::$inserted_posts );
			self::assertSame(
				array(
					'post_type'   => Fixtures::CPT,
					'post_title'  => '1st XV vs Beccles',
					'post_status' => 'publish',
				),
				FixturesUnitTestState::$inserted_posts[ $post_id ]
			);

			self::assertSame(
				array(
					Fixtures::META_DATE          => '2026-09-12',
					Fixtures::META_KICK_OFF_TIME => '15:00',
					Fixtures::META_VENUE         => 'Home',
					Fixtures::META_NOTES         => '',
				),
				FixturesTestState::$post_meta[ $post_id ]
			);

			self::assertSame(
				array(
					Fixtures::TAX_TEAM          => array( 10 ),
					Fixtures::TAX_OPPOSING_CLUB => array( 1 ),
					Fixtures::TAX_OPPOSING_TEAM => array( 2 ),
					Fixtures::TAX_COMPETITION   => array( 3 ),
				),
				FixturesUnitTestState::$set_object_terms[ $post_id ]
			);
		}

		public function test_handle_csv_upload_normalises_team_aliases(): void {
			$this->seedImportTerms();
			$this->uploadCsv(
				"date,team,opposing_club,opposing_team,notes\n" .
				"2026-10-04,u15b,Beccles,1st XV,\n"
			);

			$result = $this->invokePrivateMethod( 'handle_csv_upload' );

			self::assertSame( 1, $result['created'] );
			$post_id = array_key_first( FixturesUnitTestState::$inserted_posts );
			self::assertSame( array( 20 ), FixturesUnitTestState::$set_object_terms[ $post_id ][ Fixtures::TAX_TEAM ] );
			// Kick off defaults when the column is absent.
			self::assertSame( '12:00', FixturesTestState::$post_meta[ $post_id ][ Fixtures::META_KICK_OFF_TIME ] );
		}

		public function test_handle_csv_upload_updates_existing_fixture(): void {
			$this->seedImportTerms();
			FixturesTestState::$query_posts = array( 555 );
			$this->uploadCsv(
				"date,team,opposing_club,opposing_team,venue,notes\n" .
				"2026-09-12,1st XV,Beccles,1st XV,Away,Rearranged\n"
			);

			$result = $this->invokePrivateMethod( 'handle_csv_upload' );

			self::assertSame( 0, $result['created'] );
			self::assertSame( 1, $result['updated'] );
			self::assertSame( array(), FixturesUnitTestState::$inserted_posts );
			self::assertSame( 555, FixturesUnitTestState::$updated_posts[555]['ID'] );
			self::assertSame( '1st XV vs Beccles - Rearranged', FixturesUnitTestState::$updated_posts[555]['post_title'] );
			self::assertSame( 'Away', FixturesTestState::$post_meta[555][ Fixtures::META_VENUE ] );
		}

		public function test_handle_csv_upload_collects_row_errors_and_skips_blank_rows(): void {
			$this->seedImportTerms();
			$this->uploadCsv(
				"date,team,opposing_club,opposing_team,notes\n" .
				",,,,\n" .
				"not-a-date,1st XV,Beccles,1st XV,\n" .
				"2026-09-12,Unknown XV,Beccles,1st XV,\n" .
				"2026-09-19,1st XV,Nowhere RFC,1st XV,\n" .
				"2026-09-26,1st XV,Beccles,1st XV,\n"
			);

			$result = $this->invokePrivateMethod( 'handle_csv_upload' );

			self::assertSame( 1, $result['created'] );
			self::assertSame( 0, $result['updated'] );
			self::assertCount( 3, $result['errors'] );
			self::assertStringContainsString( 'invalid date format: "not-a-date"', $result['errors'][0] );
			self::assertStringContainsString( 'unrecognised team: Unknown XV', $result['errors'][1] );
			self::assertStringContainsString( 'unrecognised opposing club : Nowhere RFC', $result['errors'][2] );
		}

		public function test_handle_csv_upload_allows_unknown_club_when_notes_present(): void {
			$this->seedImportTerms();
			$this->uploadCsv(
				"date,team,opposing_club,notes\n" .
				"2026-11-01,1st XV,,Training day\n"
			);

			$result = $this->invokePrivateMethod( 'handle_csv_upload' );

			self::assertSame( 1, $result['created'] );
			self::assertSame( array(), $result['errors'] );
			$post_id = array_key_first( FixturesUnitTestState::$inserted_posts );
			self::assertSame( '1st XV - Training day', FixturesUnitTestState::$inserted_posts[ $post_id ]['post_title'] );
			self::assertArrayNotHasKey( Fixtures::TAX_OPPOSING_TEAM, FixturesUnitTestState::$set_object_terms[ $post_id ] );
			self::assertArrayNotHasKey( Fixtures::TAX_COMPETITION, FixturesUnitTestState::$set_object_terms[ $post_id ] );
		}

		public function test_render_import_page_shows_import_results(): void {
			$this->seedImportTerms();
			$this->uploadCsv(
				"date,team,opposing_club,opposing_team\n" .
				"2026-09-12,1st XV,Beccles,1st XV\n" .
				"2026-09-19,Unknown XV,Beccles,1st XV\n"
			);
			$_POST = array( Fixtures::NONCE_IMPORT => 'ok' );

			ob_start();
			$this->fixtures->render_import_page();
			$output = (string) ob_get_clean();

			self::assertStringContainsString( 'Fixture CSV Import', $output );
			self::assertStringContainsString( '1 created, 0 updated, 1 errors', $output );
			self::assertStringContainsString( 'unrecognised team: Unknown XV', $output );
			self::assertStringContainsString( 'name="fixture_csv"', $output );
		}

		public function test_render_import_page_shows_upload_error(): void {
			$_POST = array( Fixtures::NONCE_IMPORT => 'ok' );

			ob_start();
			$this->fixtures->render_import_page();
			$output = (string) ob_get_clean();

			self::assertStringContainsString( 'notice-error', $output );
			self::assertStringContainsString( 'No CSV file uploaded.', $output );
		}

		public function test_render_import_page_without_post_shows_form_only(): void {
			ob_start();
			$this->fixtures->render_import_page();
			$output = (string) ob_get_clean();

			self::assertStringContainsString( '<form method="post" enctype="multipart/form-data">', $output );
			self::assertStringNotContainsString( 'notice-', $output );
		}

		// ------------------------------------------------------------------
		// Private term helper
		// ------------------------------------------------------------------

		public function test_get_term_returns_existing_id_or_zero(): void {
			FixturesTestState::$terms = array( new WP_Term( 77, 'Cup', 'cup', Fixtures::TAX_COMPETITION ) );

			self::assertSame( 77, $this->invokePrivateMethod( 'get_term', 'Cup', Fixtures::TAX_COMPETITION ) );
			self::assertSame( 0, $this->invokePrivateMethod( 'get_term', 'Cup', Fixtures::TAX_TEAM ) );
			self::assertSame( 0, $this->invokePrivateMethod( 'get_term', 'Plate', Fixtures::TAX_COMPETITION ) );
		}

		public function test_find_existing_fixture_returns_first_match_or_null(): void {
			self::assertNull( $this->invokePrivateMethod( 'find_existing_fixture', '2026-09-12', 10, 1 ) );

			FixturesTestState::$query_posts = array( 321, 654 );

			self::assertSame( 321, $this->invokePrivateMethod( 'find_existing_fixture', '2026-09-12', 10, 1 ) );
		}

		// ------------------------------------------------------------------
		// Fixtures block
		// ------------------------------------------------------------------

		public function test_render_fixtures_block_with_no_fixtures(): void {
			$output = $this->fixtures->render_fixtures_block(
				array(
					'teamId'    => '10',
					'startDate' => '2026-09-01',
					'endDate'   => '2027-05-01',
				)
			);

			self::assertSame( '<p>No fixtures found.</p>', $output );
		}

		public function test_render_fixtures_block_enqueues_styles_on_frontend_once(): void {
			$this->fixtures->render_fixtures_block( array() );
			$this->fixtures->render_fixtures_block( array() );

			self::assertSame( array( 'nrfc-fixtures-block-styles' ), FixturesUnitTestState::$enqueued_styles );
		}

		public function test_render_fixtures_block_does_not_enqueue_in_admin(): void {
			FixturesUnitTestState::$is_admin = true;

			$this->fixtures->render_fixtures_block( array() );

			self::assertSame( array(), FixturesUnitTestState::$enqueued_styles );
		}

		// ------------------------------------------------------------------
		// Roles & capabilities
		// ------------------------------------------------------------------

		public function test_register_roles_creates_editor_role_per_team(): void {
			$this->fixtures->register_roles();

			self::assertCount( count( Fixtures::TAX_DATA[ Fixtures::TAX_TEAM ] ), FixturesUnitTestState::$roles );
			self::assertArrayHasKey( '1st_xv_editor', FixturesUnitTestState::$roles );
			self::assertArrayHasKey( 'under_15_boys_editor', FixturesUnitTestState::$roles );
			self::assertSame( '1st XV Editor', FixturesUnitTestState::$roles['1st_xv_editor']['display_name'] );
			self::assertSame(
				array(
					'read'         => true,
					'edit_posts'   => true,
					'upload_files' => true,
				),
				FixturesUnitTestState::$roles['1st_xv_editor']['capabilities']
			);
		}

		public function test_register_roles_does_not_overwrite_existing_role(): void {
			FixturesUnitTestState::$roles['lions_editor'] = array(
				'display_name' => 'Custom Lions',
				'capabilities' => array( 'read' => true ),
			);

			$this->fixtures->register_roles();

			self::assertSame( 'Custom Lions', FixturesUnitTestState::$roles['lions_editor']['display_name'] );
		}

		public function test_remove_roles_removes_team_roles_only(): void {
			$this->fixtures->register_roles();
			FixturesUnitTestState::$roles['administrator'] = array(
				'display_name' => 'Administrator',
				'capabilities' => array(),
			);

			$this->fixtures->remove_roles();

			self::assertSame( array( 'administrator' ), array_keys( FixturesUnitTestState::$roles ) );
		}

		public function test_check_edit_capability_ignores_unrelated_caps(): void {
			$caps = array( 'read' => true );

			self::assertSame( $caps, $this->fixtures->check_edit_capability( $caps, 'read', array( 'read', 1, 5 ) ) );
		}

		public function test_check_edit_capability_blocks_non_series_editor_on_series_post(): void {
			FixturesUnitTestState::$posts[5]           = new WP_Post( 5 );
			FixturesUnitTestState::$post_categories[5] = array( 'series' );
			FixturesUnitTestState::$current_user       = (object) array(
				'ID'    => 2,
				'roles' => array( 'author' ),
			);

			$caps = $this->fixtures->check_edit_capability( array( 'edit_post' => true ), 'edit_post', array( 'edit_post', 2, 5 ) );

			self::assertFalse( $caps['edit_post'] );
		}

		/**
		 * @param array<int, string> $roles
		 */
		#[DataProvider( 'allowedSeriesRolesProvider' )]
		public function test_check_edit_capability_allows_privileged_roles_on_series_post( array $roles ): void {
			FixturesUnitTestState::$posts[5]           = new WP_Post( 5 );
			FixturesUnitTestState::$post_categories[5] = array( 'series' );
			FixturesUnitTestState::$current_user       = (object) array(
				'ID'    => 2,
				'roles' => $roles,
			);

			$caps = $this->fixtures->check_edit_capability( array( 'delete_post' => true ), 'delete_post', array( 'delete_post', 2, 5 ) );

			self::assertTrue( $caps['delete_post'] );
		}

		/**
		 * @return array<string, array{array<int, string>}>
		 */
		public static function allowedSeriesRolesProvider(): array {
			return array(
				'administrator' => array( array( 'administrator' ) ),
				'series editor' => array( array( 'series_editor' ) ),
			);
		}

		public function test_check_edit_capability_leaves_non_series_posts_alone(): void {
			FixturesUnitTestState::$posts[5]     = new WP_Post( 5 );
			FixturesUnitTestState::$current_user = (object) array(
				'ID'    => 2,
				'roles' => array( 'author' ),
			);

			$caps = $this->fixtures->check_edit_capability( array( 'edit_post' => true ), 'edit_post', array( 'edit_post', 2, 5 ) );

			self::assertTrue( $caps['edit_post'] );
		}

		public function test_check_edit_capability_without_post_id_or_unknown_post(): void {
			$caps = array( 'edit_post' => true );

			self::assertSame( $caps, $this->fixtures->check_edit_capability( $caps, 'edit_post', array( 'edit_post', 2 ) ) );
			self::assertSame( $caps, $this->fixtures->check_edit_capability( $caps, 'edit_post', array( 'edit_post', 2, 999 ) ) );
		}

		public function test_check_current_user_and_role_rejects_missing_or_non_fixture_posts(): void {
			$this->loginAs( 1, array( 'administrator' ) );
			FixturesUnitTestState::$posts[6] = (object) array(
				'ID'        => 6,
				'post_type' => 'post',
			);

			self::assertFalse( $this->fixtures->check_current_user_and_role( 999 ) );
			self::assertFalse( $this->fixtures->check_current_user_and_role( 6 ) );
		}

		public function test_check_current_user_and_role_guest_cannot_manage_fixture(): void {
			$this->seedLionsFixture( 5 );

			self::assertFalse( $this->fixtures->check_current_user_and_role( 5 ) );
		}

		/**
		 * @param array<int, string> $roles
		 */
		#[DataProvider( 'fixtureAdminRolesProvider' )]
		public function test_check_current_user_and_role_admin_roles_can_manage_any_fixture( array $roles ): void {
			$this->loginAs( 1, $roles );
			// A fixture with no team: only admin-level roles can manage it.
			FixturesUnitTestState::$posts[5] = (object) array(
				'ID'        => 5,
				'post_type' => Fixtures::CPT,
			);

			self::assertTrue( $this->fixtures->check_current_user_and_role( 5 ) );
			self::assertTrue( $this->fixtures->check_current_user_and_role( '5' ) );
		}

		/**
		 * @return array<string, array{array<int, string>}>
		 */
		public static function fixtureAdminRolesProvider(): array {
			return array(
				'super_admin'   => array( array( 'super_admin' ) ),
				'administrator' => array( array( 'administrator' ) ),
				'editor'        => array( array( 'editor' ) ),
				'author'        => array( array( 'author' ) ),
				'contributor'   => array( array( 'contributor' ) ),
			);
		}

		public function test_check_current_user_and_role_team_editor_can_manage_own_team_fixture(): void {
			$this->seedLionsFixture( 5 );
			$this->loginAs( 3, array( 'lions_editor' ) );

			self::assertTrue( $this->fixtures->check_current_user_and_role( 5 ) );
		}

		public function test_check_current_user_and_role_team_editor_cannot_manage_other_team_fixture(): void {
			$this->seedLionsFixture( 5 );
			$this->loginAs( 3, array( '1st_xv_editor', 'subscriber' ) );

			self::assertFalse( $this->fixtures->check_current_user_and_role( 5 ) );
		}

		public function test_check_current_user_and_role_team_editor_cannot_manage_fixture_without_team(): void {
			$this->loginAs( 3, array( 'lions_editor' ) );
			FixturesUnitTestState::$posts[5] = (object) array(
				'ID'        => 5,
				'post_type' => Fixtures::CPT,
			);

			self::assertFalse( $this->fixtures->check_current_user_and_role( 5 ) );
		}

		// ------------------------------------------------------------------
		// Widget
		// ------------------------------------------------------------------

		public function test_widget_update_sanitises_instance(): void {
			$widget = new FixtureListWidget();

			$instance = $widget->update(
				array(
					'title'     => ' <em>Upcoming</em> ',
					'teamId'    => '10',
					'startDate' => '2026-09-01',
				),
				array()
			);

			self::assertSame(
				array(
					'title'     => 'Upcoming',
					'teamId'    => '10',
					'startDate' => '2026-09-01',
					'endDate'   => '',
				),
				$instance
			);
		}

		public function test_widget_renders_wrapper_title_and_block(): void {
			$widget = new FixtureListWidget();

			ob_start();
			$widget->widget(
				array(
					'before_widget' => '<section>',
					'after_widget'  => '</section>',
					'before_title'  => '<h2>',
					'after_title'   => '</h2>',
				),
				array( 'title' => 'Fixtures' )
			);
			$output = (string) ob_get_clean();

			self::assertSame( '<section><h2>Fixtures</h2><p>No fixtures found.</p></section>', $output );
		}

		public function test_widget_omits_title_when_empty(): void {
			$widget = new FixtureListWidget();

			ob_start();
			$widget->widget(
				array(
					'before_widget' => '<div>',
					'after_widget'  => '</div>',
					'before_title'  => '<h2>',
					'after_title'   => '</h2>',
				),
				array()
			);
			$output = (string) ob_get_clean();

			self::assertSame( '<div><p>No fixtures found.</p></div>', $output );
		}

		// ------------------------------------------------------------------
		// Helpers
		// ------------------------------------------------------------------

		/**
		 * @param array<int, string> $roles
		 */
		private function loginAs( int $user_id, array $roles ): void {
			FixturesUnitTestState::$current_user = (object) array(
				'ID'    => $user_id,
				'roles' => $roles,
			);
		}

		private function seedLionsFixture( int $post_id ): void {
			$lions                                   = new WP_Term( 30, 'Lions', 'lions', Fixtures::TAX_TEAM );
			FixturesTestState::$terms[]              = $lions;
			FixturesTestState::$object_terms[ $post_id ] = array( Fixtures::TAX_TEAM => array( $lions ) );
			FixturesUnitTestState::$posts[ $post_id ]    = (object) array(
				'ID'        => $post_id,
				'post_type' => Fixtures::CPT,
			);
		}

		private function seedImportTerms(): void {
			FixturesTestState::$terms = array(
				new WP_Term( 10, '1st XV', '1st-xv', Fixtures::TAX_TEAM ),
				new WP_Term( 20, 'Under 15 Boys', 'under-15-boys', Fixtures::TAX_TEAM ),
				new WP_Term( 1, 'Beccles', 'beccles', Fixtures::TAX_OPPOSING_CLUB ),
				new WP_Term( 2, '1st XV', '1st-xv', Fixtures::TAX_OPPOSING_TEAM ),
				new WP_Term( 3, 'League', 'league', Fixtures::TAX_COMPETITION ),
			);
		}

		private function writeCsv( string $contents ): string {
			$path = tempnam( sys_get_temp_dir(), 'nrfc-fixtures-' );
			file_put_contents( $path, $contents );
			$this->temp_files[] = $path;
			return $path;
		}

		private function uploadCsv( string $contents ): void {
			$_FILES['fixture_csv'] = array(
				'tmp_name' => $this->writeCsv( $contents ),
				'error'    => 0,
			);
		}

		private function fakeWpdb(): object {
			return new class() {
				public string $posts              = 'wp_posts';
				public string $terms              = 'wp_terms';
				public string $term_taxonomy      = 'wp_term_taxonomy';
				public string $term_relationships = 'wp_term_relationships';

				public function prepare( string $query, mixed ...$args ): string {
					return vsprintf( str_replace( '%s', "'%s'", $query ), $args );
				}
			};
		}

		private function invokePrivateMethod( string $method_name, mixed ...$arguments ): mixed {
			$invoker = \Closure::bind(
				static function ( Fixtures $fixtures, string $method_name, array $arguments ): mixed {
					return $fixtures->{$method_name}( ...$arguments );
				},
				null,
				Fixtures::class
			);

			return $invoker( $this->fixtures, $method_name, $arguments );
		}
	}
}
