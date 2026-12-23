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

	public function test_renders_calendar_download_link_for_fixtures_with_matching_filters(): void {
		$this->setFixtures(
			array(
				(object) array(
					'ID'         => 10,
					'post_type'  => Fixtures::CPT,
					'post_title' => 'First fixture',
				),
			)
		);

		$html = $this->fixtures->render_fixtures_block(
			array(
				'teamId'    => 23,
				'startDate' => '2026-04-01',
				'endDate'   => '2026-04-30',
			)
		);

		self::assertStringContainsString( 'Download fixtures as iCalendar', $html );
		self::assertStringContainsString( 'action=nrfc_fixtures_ical', $html );
		self::assertStringContainsString( 'teamId=23', $html );
		self::assertStringContainsString( 'startDate=2026-04-01', $html );
		self::assertStringContainsString( 'endDate=2026-04-30', $html );
	}

	public function test_does_not_render_calendar_download_link_for_only_placeholder_dates(): void {
		$html = $this->fixtures->render_fixtures_block(
			array(
				'startDate'   => '2026-04-06',
				'endDate'     => '2026-04-06',
				'always_show' => array( 'monday' ),
			)
		);

		self::assertStringContainsString( '<td>2026-04-06</td>', $html );
		self::assertStringNotContainsString( 'nrfc_fixtures_ical', $html );
	}

	public function test_icalendar_serializes_timed_and_all_day_events_with_escaped_text(): void {
		$method = ( new ReflectionClass( Fixtures::class ) )->getMethod( 'generate_icalendar' );
		$calendar = $method->invoke(
			$this->fixtures,
			array(
				array(
					'id'          => 10,
					'title'       => "Norwich, Home; \\\nFixture",
					'date'        => '2026-04-08',
					'time'        => '14:30',
					'venue'       => "Pitch, 1; \\\nGate",
					'competition' => 'League, Cup; Special',
				),
				array(
					'id'          => 11,
					'title'       => 'Festival fixture',
					'date'        => '2026-04-12',
					'time'        => '00:00:00',
					'venue'       => '',
					'competition' => '',
				),
				array(
					'id'          => 12,
					'title'       => 'Invalid date fixture',
					'date'        => '2026-02-30',
					'time'        => '14:30',
					'venue'       => '',
					'competition' => '',
				),
				array(
					'id'          => 13,
					'title'       => str_repeat( 'Long fixture title ', 6 ),
					'date'        => '2026-04-18',
					'time'        => '12:00',
					'venue'       => '',
					'competition' => '',
				),
				array(
					'id'          => 14,
					'title'       => 'Time unspecified fixture',
					'date'        => '2026-04-15',
					'time'        => '',
					'venue'       => '',
					'competition' => '',
				),
				array(
					'id'          => 15,
					'title'       => 'U16B &#8211; County Cup &amp; Café&#44; Home&#59;&#10;Fixture',
					'date'        => '2026-04-19',
					'time'        => '12:00',
					'venue'       => '',
					'competition' => '',
				),
			)
		);

		self::assertStringContainsString( 'DTSTART:20260408T133000Z', $calendar );
		self::assertStringContainsString( 'DTEND:20260408T153000Z', $calendar );
		self::assertStringContainsString( 'DTSTART;VALUE=DATE:20260412', $calendar );
		self::assertStringContainsString( 'DTEND;VALUE=DATE:20260413', $calendar );
		self::assertStringContainsString( 'DTSTART;VALUE=DATE:20260415', $calendar );
		self::assertStringContainsString( 'UID:fixture-10@example.org', $calendar );
		self::assertStringContainsString( 'SUMMARY:Norwich\\, Home\\; \\\\\nFixture', $calendar );
		self::assertStringContainsString( "SUMMARY:U16B – County Cup & Café\\, Home\\;\\nFixture", $calendar );
		self::assertStringNotContainsString( '&#8211;', $calendar );
		self::assertStringContainsString( 'LOCATION:Pitch\\, 1\\; \\\\\nGate', $calendar );
		self::assertStringContainsString( 'DESCRIPTION:League\\, Cup\\; Special', $calendar );
		self::assertStringNotContainsString( 'Invalid date fixture', $calendar );
		self::assertSame( 5, substr_count( $calendar, 'BEGIN:VEVENT' ) );
		self::assertStringContainsString( "\r\n ", $calendar );
		foreach ( explode( "\r\n", trim( $calendar, "\r\n" ) ) as $line ) {
			self::assertLessThanOrEqual( 75, strlen( $line ) );
		}
		self::assertDoesNotMatchRegularExpression( '/(?<!\r)\n/', $calendar );
		self::assertStringEndsWith( "\r\n", $calendar );
	}

	public function test_rejects_malformed_calendar_download_filters(): void {
		$method = ( new ReflectionClass( Fixtures::class ) )->getMethod( 'get_ical_export_filters' );
		$original_get = $_GET ?? array();

		try {
			$_GET = array( 'teamId' => array( '23' ) );
			self::assertInstanceOf( \WP_Error::class, $method->invoke( $this->fixtures ) );

			$_GET = array( 'startDate' => array( '2026-04-08' ) );
			self::assertInstanceOf( \WP_Error::class, $method->invoke( $this->fixtures ) );

			$_GET = array( 'startDate' => '2026-02-30' );
			self::assertInstanceOf( \WP_Error::class, $method->invoke( $this->fixtures ) );
		} finally {
			$_GET = $original_get;
		}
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