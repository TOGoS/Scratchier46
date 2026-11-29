<?php

/**
 * Base class for registry-managed components. Keeps a reference to the
 * Registry and reaches sibling components through ComponentGears.
 */
class S46_C15004_Component
{
	protected $registry;

	use S46_C15004_ComponentGears;

	public function __construct( S46_C15004_Registry $registry ) {
		$this->registry = $registry;
	}
}
