<?php
/**
 * Tests for the importer's shared helpers and the key every item is saved under.
 *
 * @package AccountCustomizerForWooCommerce
 */

namespace ACFW\Tests\Unit;

use ACFW_Migrate;
use ACFW_Migrate_Source;
use ReflectionMethod;

class MigrateHelpersTest extends MigrateTestCase {

	/**
	 * Call a protected static method.
	 *
	 * @param string $class  Class.
	 * @param string $method Method.
	 * @param array  $args   Arguments.
	 * @return mixed
	 */
	private function call( $class, $method, array $args ) {
		$ref = new ReflectionMethod( $class, $method );
		$ref->setAccessible( true );
		return $ref->invokeArgs( null, $args );
	}

	public function test_icon_maps_font_awesome_4_5_and_6_names_and_dashicons() {
		$this->assertSame( 'fas fa-heart', $this->call( ACFW_Migrate_Source::class, 'icon', array( 'fa fa-heart' ) ) );
		$this->assertSame( 'fas fa-home', $this->call( ACFW_Migrate_Source::class, 'icon', array( 'fa-solid fa-house' ) ) );
		$this->assertSame( 'fas fa-shopping-cart', $this->call( ACFW_Migrate_Source::class, 'icon', array( 'fas fa-cart-shopping' ) ) );
		$this->assertSame( 'dashicons-cart', $this->call( ACFW_Migrate_Source::class, 'icon', array( 'dashicons dashicons-cart' ) ) );
		$this->assertSame( 'dashicons-star-filled', $this->call( ACFW_Migrate_Source::class, 'icon', array( 'dashicons-star-filled' ) ) );
	}

	public function test_icon_is_empty_when_we_ship_nothing_like_it() {
		$this->assertSame( '', $this->call( ACFW_Migrate_Source::class, 'icon', array( 'fa fa-not-an-icon-we-ship' ) ) );
		$this->assertSame( '', $this->call( ACFW_Migrate_Source::class, 'icon', array( 'material-icons cart' ) ) );
		$this->assertSame( '', $this->call( ACFW_Migrate_Source::class, 'icon', array( '' ) ) );
	}

	public function test_hex_keeps_solid_colours_and_drops_see_through_ones() {
		$this->assertSame( '#ff0000', $this->call( ACFW_Migrate_Source::class, 'hex', array( 'rgb(255, 0, 0)' ) ) );
		$this->assertSame( '#008000', $this->call( ACFW_Migrate_Source::class, 'hex', array( 'rgba(0,128,0,1)' ) ) );
		$this->assertSame( '#abc', $this->call( ACFW_Migrate_Source::class, 'hex', array( '#ABC' ) ) );
		$this->assertSame( '', $this->call( ACFW_Migrate_Source::class, 'hex', array( 'rgba(0,0,0,0.05)' ) ) );
		$this->assertSame( '', $this->call( ACFW_Migrate_Source::class, 'hex', array( 'red' ) ) );
	}

	public function test_tags_rewrites_known_tags_and_collects_the_rest() {
		$unknown = array();
		$out     = $this->call( ACFW_Migrate_Source::class, 'tags', array( 'Hi {{ first_name }} at {{site_name}} on {{page_url}}', array( 'site_name' => 'site_title' ), true, &$unknown ) );
		$this->assertSame( 'Hi {first_name} at {site_title} on {{page_url}}', $out );
		$this->assertSame( array( '{{page_url}}' ), array_keys( $unknown ) );

		$unknown = array();
		$out     = $this->call( ACFW_Migrate_Source::class, 'tags', array( '{display_name} {user_ip_address}', array(), false, &$unknown ) );
		$this->assertSame( '{display_name} {user_ip_address}', $out );
		$this->assertSame( array( '{user_ip_address}' ), array_keys( $unknown ) );
	}

	public function test_on_reads_every_stored_flag_shape() {
		foreach ( array( true, 1, '1', 'yes', '01', 'on', 'true', 't', 'YES' ) as $value ) {
			$this->assertTrue( $this->call( ACFW_Migrate_Source::class, 'on', array( $value ) ), var_export( $value, true ) );
		}
		foreach ( array( false, 0, '0', 'no', '', 'f', null ) as $value ) {
			$this->assertFalse( $this->call( ACFW_Migrate_Source::class, 'on', array( $value ) ), var_export( $value, true ) );
		}
	}

	public function test_complete_plan_fills_every_part() {
		$plan = ACFW_Migrate_Source::complete_plan( array( 'items' => array( 'orders' => array() ) ) );
		$this->assertSame( array( 'items', 'unlisted', 'design', 'settings', 'fields', 'avatar', 'wc_slugs', 'aliases', 'notes' ), array_keys( $plan ) );
		$this->assertSame( array( 'orders' => array() ), $plan['items'] );
		$this->assertSame( 'show', $plan['unlisted'] );
		$this->assertSame( array(), ACFW_Migrate_Source::complete_plan( null )['items'] );
	}

	public function test_final_key_keeps_store_pages_and_moves_others_off_taken_names() {
		$used     = array();
		$reserved = array( 'orders', 'page', 'customer-logout' );
		$endpoint = array( 'type' => 'endpoint' );

		$this->assertSame( 'orders', $this->call( ACFW_Migrate::class, 'final_key', array( 'orders', $endpoint, self::DEFAULTS, $reserved, &$used ) ) );
		// The same page twice: the second is left out.
		$this->assertSame( '', $this->call( ACFW_Migrate::class, 'final_key', array( 'orders', $endpoint, self::DEFAULTS, $reserved, &$used ) ) );
		// A link or a page with its own slug may not take a store page's name.
		$this->assertSame( 'orders-2', $this->call( ACFW_Migrate::class, 'final_key', array( 'orders', array( 'type' => 'link' ), self::DEFAULTS, $reserved, &$used ) ) );
		$this->assertSame( 'downloads-2', $this->call( ACFW_Migrate::class, 'final_key', array( 'downloads', array( 'type' => 'endpoint', 'slug' => 'files' ), self::DEFAULTS, $reserved, &$used ) ) );
		$this->assertSame( 'page-2', $this->call( ACFW_Migrate::class, 'final_key', array( 'page', $endpoint, self::DEFAULTS, $reserved, &$used ) ) );
		$this->assertSame( 'rewards', $this->call( ACFW_Migrate::class, 'final_key', array( 'Rewards', $endpoint, self::DEFAULTS, $reserved, &$used ) ) );
		$this->assertSame( 'rewards-2', $this->call( ACFW_Migrate::class, 'final_key', array( 'rewards', $endpoint, self::DEFAULTS, $reserved, &$used ) ) );
		$this->assertSame( '', $this->call( ACFW_Migrate::class, 'final_key', array( '%e0%a4%ae', $endpoint, self::DEFAULTS, $reserved, &$used ) ) );
		$this->assertSame( '', $this->call( ACFW_Migrate::class, 'final_key', array( 'x', 'not an item', self::DEFAULTS, $reserved, &$used ) ) );
	}
}
