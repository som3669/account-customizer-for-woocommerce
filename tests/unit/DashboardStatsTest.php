<?php
/**
 * Tests for the average order, wishlist and spending-by-month numbers.
 *
 * @package AccountCustomizerForWooCommerce
 */

namespace ACFW\Tests\Unit;

use ACFW_Order_Stats;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use DateTimeImmutable;
use DateTimeZone;

class DashboardStatsTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'wc_get_is_paid_statuses' )->justReturn( array( 'processing', 'completed' ) );
		Functions\when( 'absint' )->alias(
			function ( $value ) {
				return abs( (int) $value );
			}
		);
		$this->today( '2026-03-31 10:00' );
	}

	/**
	 * Set "now" in a site timezone ahead of UTC.
	 *
	 * @param string $when Local date and time.
	 */
	private function today( string $when ): void {
		$now = new DateTimeImmutable( $when, new DateTimeZone( 'Asia/Kathmandu' ) );
		Functions\when( 'current_datetime' )->justReturn( $now );
	}

	/**
	 * A stand-in order placed in a month, for an amount.
	 *
	 * @param string $month Y-m.
	 * @param float  $total Order total.
	 * @return object
	 */
	private function order( string $month, float $total ) {
		$created = new class( $month ) {
			private $month;
			public function __construct( $month ) {
				$this->month = $month;
			}
			public function date( $format ) {
				return 'Y-m' === $format ? $this->month : '';
			}
		};
		return new class( $created, $total ) {
			private $created;
			private $total;
			public function __construct( $created, $total ) {
				$this->created = $created;
				$this->total   = $total;
			}
			public function get_date_created() {
				return $this->created;
			}
			public function get_total() {
				return $this->total;
			}
		};
	}

	public function test_average_order_divides_spend_by_paid_orders_only(): void {
		$by_status = array(
			'completed'  => 3,
			'processing' => 1,
			'pending'    => 2,
			'refunded'   => 1,
		);

		$this->assertSame( 50.0, acfw_average_order_value( 200, $by_status ) );
	}

	public function test_average_order_is_zero_before_anything_is_paid(): void {
		$this->assertSame( 0.0, acfw_average_order_value( 0, array( 'pending' => 2 ) ) );
		$this->assertSame( 0.0, acfw_average_order_value( 0, array() ) );
	}

	public function test_the_last_twelve_months_end_this_month_oldest_first(): void {
		$months = acfw_last_months( 12 );

		$this->assertCount( 12, $months );
		$this->assertSame( '2025-04', array_key_first( $months ) );
		$this->assertSame( '2026-03', array_key_last( $months ) );
		$this->assertArrayHasKey( '2026-02', $months, 'The 31st must not skip February' );
		$this->assertSame( 0.0, array_sum( $months ) );
	}

	public function test_the_wishlist_card_is_off_without_a_wishlist_plugin(): void {
		$this->assertNull( acfw_wishlist_count() );
	}

	public function test_a_filter_can_supply_the_wishlist_count(): void {
		Filters\expectApplied( 'acfw_wishlist_count' )->once()->with( null )->andReturn( '4' );

		$this->assertSame( 4, acfw_wishlist_count() );
	}

	public function test_monthly_spending_adds_up_paid_orders_per_month_and_caches_them(): void {
		$query = array();
		$saved = array();
		Functions\when( 'get_user_meta' )->justReturn( '' );
		Functions\when( 'wc_get_orders' )->alias(
			function ( $args ) use ( &$query ) {
				$query = $args;
				return array(
					$this->order( '2026-03', 20.5 ),
					$this->order( '2026-03', 9.5 ),
					$this->order( '2025-04', 12 ),
					$this->order( '2025-03', 99 ),
				);
			}
		);
		Functions\when( 'update_user_meta' )->alias(
			function ( $uid, $key, $value ) use ( &$saved ) {
				$saved[ $key ] = $value;
				return true;
			}
		);

		$months = ACFW_Order_Stats::monthly( 7 );

		$this->assertSame( 30.0, $months['2026-03'] );
		$this->assertSame( 12.0, $months['2025-04'] );
		$this->assertArrayNotHasKey( '2025-03', $months, 'Older than 12 months is left out' );
		$this->assertSame( 42.0, array_sum( $months ) );
		$this->assertSame( array( 'processing', 'completed' ), $query['status'] );
		$this->assertSame( 7, $query['customer_id'] );
		$start = new DateTimeImmutable( '2025-04-01 00:00', new DateTimeZone( 'Asia/Kathmandu' ) );
		$this->assertSame( '>=' . $start->getTimestamp(), $query['date_created'] );
		$this->assertSame( $months, $saved[ ACFW_Order_Stats::MONTHLY_META ]['months'] );
	}

	public function test_monthly_spending_reuses_a_fresh_cache(): void {
		$cached            = acfw_last_months( 12 );
		$cached['2026-01'] = 15.0;
		Functions\when( 'get_user_meta' )->justReturn(
			array(
				'time'   => time() - 60,
				'months' => $cached,
			)
		);
		Functions\expect( 'wc_get_orders' )->never();

		$this->assertSame( $cached, ACFW_Order_Stats::monthly( 7 ) );
	}

	public function test_monthly_spending_rebuilds_a_cache_from_last_month(): void {
		$this->today( '2026-02-10 10:00' );
		$old = acfw_last_months( 12 );
		$this->today( '2026-03-02 10:00' );
		Functions\when( 'get_user_meta' )->justReturn(
			array(
				'time'   => time() - 60,
				'months' => $old,
			)
		);
		Functions\expect( 'wc_get_orders' )->once()->andReturn( array() );
		Functions\when( 'update_user_meta' )->justReturn( true );

		$months = ACFW_Order_Stats::monthly( 7 );

		$this->assertSame( '2026-03', array_key_last( $months ) );
	}

	public function test_monthly_spending_is_empty_for_visitors(): void {
		Functions\expect( 'wc_get_orders' )->never();

		$this->assertSame( 0.0, array_sum( ACFW_Order_Stats::monthly( 0 ) ) );
	}
}
