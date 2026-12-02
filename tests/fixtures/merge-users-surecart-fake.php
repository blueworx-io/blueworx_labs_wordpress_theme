<?php
/**
 * Test fixture — NOT part of the plugin.
 *
 * Stands in for the parts of SureCart's models the merge asks about. Its
 * results come back in a collection that hands out `data` through __get() and
 * has no __isset(), like the real one. Which customer is asked about is read
 * from $GLOBALS['fake_sc_customer'].
 *
 * @package BlueWorxLabsTests
 */

namespace SureCart\Models;

/**
 * A result list, as SureCart returns it.
 */
class Fake_Collection {
	/**
	 * Records.
	 *
	 * @var array
	 */
	private $items;

	/**
	 * Wraps the records.
	 *
	 * @param array $items Records.
	 */
	public function __construct( $items ) {
		$this->items = $items;
	}

	/**
	 * Hands out `data`, and nothing else.
	 *
	 * @param string $name Property.
	 * @return mixed
	 */
	public function __get( $name ) {
		return 'data' === $name ? $this->items : null;
	}
}

/**
 * A model that is asked for one customer's records.
 */
class Purchase {
	/**
	 * Starts a query.
	 *
	 * @param array $args Filters.
	 * @return static
	 */
	public static function where( $args ) {
		return new static();
	}

	/**
	 * Runs it.
	 *
	 * @param array $args Paging.
	 * @return Fake_Collection
	 */
	public function paginate( $args ) {
		return new Fake_Collection( $this->records( (string) ( $GLOBALS['fake_sc_customer'] ?? '' ) ) );
	}

	/**
	 * What this model holds for a customer.
	 *
	 * @param string $customer Customer ID.
	 * @return array
	 */
	protected function records( $customer ) {
		return 'cus_with_purchases' === $customer ? array( array( 'id' => 'pur_1' ) ) : array();
	}
}

/**
 * Orders: none for anybody.
 */
class Order extends Purchase {
	/**
	 * Records.
	 *
	 * @param string $customer Customer ID.
	 * @return array
	 */
	protected function records( $customer ) {
		return array();
	}
}

/**
 * Subscriptions: none for anybody.
 */
class Subscription extends Order {}

/**
 * A customer, with the store credit SureCart's own screen reads from `balances`.
 * One customer has some, one had some that came back to nothing.
 */
class Customer {
	/**
	 * Which customer.
	 *
	 * @var string
	 */
	private $id = '';

	/**
	 * Asks for related records too.
	 *
	 * @param array $relations Relations.
	 * @return static
	 */
	public static function with( $relations ) {
		return new static();
	}

	/**
	 * Loads a customer.
	 *
	 * @param string $id Customer ID.
	 * @return static
	 */
	public static function find( $id ) {
		$customer     = new static();
		$customer->id = $id;

		return $customer;
	}

	/**
	 * Changes the customer. SureCart returns false when something cancels it.
	 *
	 * @param array $attributes New values.
	 * @return static|false
	 */
	public function update( $attributes ) {
		return 'cus_cancelled' === $this->id ? false : $this;
	}

	/**
	 * Hands out `balances`, as a collection.
	 *
	 * @param string $name Property.
	 * @return mixed
	 */
	public function __get( $name ) {
		if ( 'email' === $name ) {
			return 'old@example.invalid';
		}

		if ( 'balances' !== $name || 'cus_nobalances' === $this->id ) {
			return null;
		}

		if ( 'cus_credit' === $this->id ) {
			return new Fake_Collection( array( (object) array( 'amount' => -500 ) ) );
		}

		return new Fake_Collection( 'cus_credit_spent' === $this->id ? array( (object) array( 'amount' => 0 ) ) : array() );
	}
}
