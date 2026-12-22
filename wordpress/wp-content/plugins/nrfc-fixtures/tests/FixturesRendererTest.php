<?php

declare(strict_types=1);

namespace NRFC\Fixtures\Tests;

use FixturesTestState;
use NRFCFixtures\Fixtures;
use NRFCFixtures\FixtureListWidget;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class FixturesRendererTest extends TestCase {

	private Fixtures $fixtures;

	protected function setUp(): void {
		FixturesTestState::reset();
		$this->fixtures = ( new ReflectionClass( Fixtures::class ) )->newInstanceWithoutConstructor();
	}

	public function test_renders_selected_weekdays_inclusive_when_no_fixtures_match(): void {
		$html = $this->fixtures->render_fixtures_block(
			array(
				'startDate'   => '2026-04-06',
				'endDate'     => '2026-04-12',
				'always_show' => array( 'monday', 'wednesday', 'sunday' ),
			)
		);

		self::assertSame( 4, substr_count( $html, '<tr>' ) );
		self::assertStringContainsString( '<td>2026-04-06</td>', $html );
		self::assertStringContainsString( '<td>2026-04-08</td>', $html );
		self::assertStringContainsString( '<td>2026-04-12</td>', $html );
		self::assertSame( 0, substr_count( $html, '<td>2026-04-07</td>' ) );
		self::assertSame( 0, substr_count( $html, '<td>2026-04-11</td>' ) );
	}

	public function test_renders_multiple_fixtures_on_a_selected_date_without_a_duplicate_placeholder(): void {
		$this->setFixtures(
			array(
				(object) array(
					'ID'         => 10,
					'post_type'  => Fixtures::CPT,
					'post_title' => 'First fixture',
				),
				(object) array(
					'ID'         => 11,
					'post_type'  => Fixtures::CPT,
					'post_title' => 'Second fixture',
				),
			)
		);

		$html = $this->fixtures->render_fixtures_block(
			array(
				'teamId'      => 23,
				'startDate'   => '2026-04-06',
				'endDate'     => '2026-04-10',
				'always_show' => array( 'monday', 'wednesday', 'friday' ),
			)
		);

		self::assertSame( 2, substr_count( $html, '<td>2026-04-08</td>' ) );
		self::assertSame( 1, substr_count( $html, '<td>2026-04-06</td>' ) );
		self::assertSame( 1, substr_count( $html, '<td>2026-04-10</td>' ) );
		self::assertStringContainsString( 'First fixture', $html );
		self::assertStringContainsString( 'Second fixture', $html );
		$placeholder_position = strpos( $html, '<td>2026-04-06</td>' );
		$fixture_position     = strpos( $html, '<td>First fixture</td>' );
		self::assertLessThan( $fixture_position, $placeholder_position );
		self::assertSame(
			array(
				array(
					'key'     => Fixtures::META_DATE,
					'value'   => '2026-04-06',
					'compare' => '>=',
					'type'    => 'DATE',
				),
				array(
					'key'     => Fixtures::META_DATE,
					'value'   => '2026-04-10',
					'compare' => '<=',
					'type'    => 'DATE',
				),
			),
			FixturesTestState::$last_query_args['meta_query']
		);
		self::assertSame(
			array(
				array(
					'taxonomy' => Fixtures::TAX_TEAM,
					'field'    => 'term_id',
					'terms'    => 23,
				),
			),
			FixturesTestState::$last_query_args['tax_query']
		);
	}

	public function test_invalid_or_incomplete_date_ranges_do_not_generate_placeholders(): void {
		$date_ranges = array(
			array( '', '2026-04-12' ),
			array( '2026-04-06', '' ),
			array( 'not-a-date', '2026-04-12' ),
			array( '2026-02-30', '2026-04-12' ),
			array( '2026-04-13', '2026-04-12' ),
		);

		foreach ( $date_ranges as list( $start_date, $end_date ) ) {
			$html = $this->fixtures->render_fixtures_block(
				array(
					'startDate'   => $start_date,
					'endDate'     => $end_date,
					'always_show' => array( 'monday' ),
				)
			);

			self::assertSame( '<p>No fixtures found.</p>', $html );
		}

		$html = $this->fixtures->render_fixtures_block(
			array(
				'startDate'   => '2026-04-06',
				'endDate'     => '2026-04-12',
				'always_show' => array(),
			)
		);

		self::assertSame( '<p>No fixtures found.</p>', $html );
	}

	public function test_widget_passes_weekday_selections_to_the_renderer(): void {
		$widget = new FixtureListWidget();
		ob_start();
		$widget->widget(
			array(
				'before_widget' => '',
				'after_widget'  => '',
				'before_title'  => '',
				'after_title'   => '',
			),
			array(
				'startDate'   => '2026-04-06',
				'endDate'     => '2026-04-06',
				'always_show' => array( 'monday' ),
			)
		);
		$html = ob_get_clean();

		self::assertStringContainsString( '<td>2026-04-06</td>', $html );
	}

	/**
	 * @param array<int, object> $posts
	 */
	private function setFixtures( array $posts ): void {
		FixturesTestState::$query_posts = $posts;
		foreach ( $posts as $post ) {
			FixturesTestState::$post_meta[ $post->ID ] = array(
				Fixtures::META_DATE          => '2026-04-08',
				Fixtures::META_KICK_OFF_TIME => '14:30',
				Fixtures::META_VENUE         => 'Home',
			);
		}
	}
}