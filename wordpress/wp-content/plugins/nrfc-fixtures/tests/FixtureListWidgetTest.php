<?php

declare(strict_types=1);

namespace NRFC\Fixtures\Tests;

use NRFCFixtures\FixtureListWidget;
use PHPUnit\Framework\TestCase;

final class FixtureListWidgetTest extends TestCase {

	public function test_weekday_selections_are_saved_and_validated(): void {
		$widget   = new FixtureListWidget();
		$instance = $widget->update(
			array(
				'title'       => 'Fixtures',
				'always_show' => array( 'sunday', 'monday', 'sunday', 'invalid', array( 'friday' ) ),
			),
			array()
		);

		self::assertSame( 'Fixtures', $instance['title'] );
		self::assertSame( array( 'monday', 'sunday' ), $instance['always_show'] );
	}

	public function test_missing_or_invalid_weekday_selections_are_cleared(): void {
		$widget = new FixtureListWidget();

		self::assertSame( array(), $widget->update( array(), array( 'always_show' => array( 'monday' ) ) )['always_show'] );
		self::assertSame( array(), $widget->update( array( 'always_show' => 'monday' ), array() )['always_show'] );
	}

	public function test_form_displays_all_weekdays_and_restores_selections(): void {
		$widget = new FixtureListWidget();

		ob_start();
		$widget->form( array( 'always_show' => array( 'monday', 'sunday' ) ) );
		$html = ob_get_clean();

		self::assertStringContainsString( '<legend>Always show</legend>', $html );
		self::assertSame( 7, substr_count( $html, 'name="widget-fixture[always_show][]"' ) );
		foreach ( array( 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday' ) as $day ) {
			self::assertStringContainsString( $day, $html );
		}
		self::assertSame( 2, substr_count( $html, 'checked="checked"' ) );
		self::assertMatchesRegularExpression( '/value="monday"\s+checked="checked"/', $html );
		self::assertMatchesRegularExpression( '/value="sunday"\s+checked="checked"/', $html );
	}
}
