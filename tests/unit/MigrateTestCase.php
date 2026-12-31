<?php
/**
 * Shared set-up for the importer tests: the store's pages and the core
 * functions the readers' map() calls.
 *
 * @package AccountCustomizerForWooCommerce
 */

namespace ACFW\Tests\Unit;

use Brain\Monkey\Functions;

abstract class MigrateTestCase extends TestCase {

	/**
	 * The store's pages, as ACFW_Migrate::menu_defaults() returns them.
	 */
	const DEFAULTS = array(
		'dashboard'       => 'Dashboard',
		'orders'          => 'Orders',
		'downloads'       => 'Downloads',
		'edit-address'    => 'Addresses',
		'payment-methods' => 'Payment methods',
		'edit-account'    => 'Account details',
		'customer-logout' => 'Log out',
	);

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'absint' )->alias(
			function ( $value ) {
				return abs( (int) $value );
			}
		);
		Functions\when( '_n' )->alias(
			function ( $single, $plural, $n ) {
				return 1 === (int) $n ? $single : $plural;
			}
		);
		Functions\when( 'sanitize_html_class' )->alias(
			function ( $value ) {
				return preg_replace( '/[^A-Za-z0-9_-]/', '', preg_replace( '|%[a-fA-F0-9][a-fA-F0-9]|', '', (string) $value ) );
			}
		);
		// Like WP_List_Util::pluck(): entries without the field are skipped.
		Functions\when( 'wp_list_pluck' )->alias(
			function ( $list, $field ) {
				$out = array();
				foreach ( (array) $list as $key => $row ) {
					if ( is_array( $row ) && isset( $row[ $field ] ) ) {
						$out[ $key ] = $row[ $field ];
					}
				}
				return $out;
			}
		);
	}

	/**
	 * A notes list holds a sentence containing $needle.
	 *
	 * @param string $needle Part of the sentence.
	 * @param array  $notes  Notes.
	 */
	protected function assertNote( $needle, $notes ) {
		foreach ( $notes as $note ) {
			if ( false !== strpos( $note, $needle ) ) {
				$this->addToAssertionCount( 1 );
				return;
			}
		}
		$this->fail( 'No note contains "' . $needle . '". Notes: ' . implode( ' | ', $notes ) );
	}
}
