<?php

/**
 * Base class for registry-managed components. Keeps a reference to the
 * Registry and reaches sibling components through ComponentGears.
 */
class TOGoS_TS1010_Component
{
	protected $registry;

	use TOGoS_TS1010_ComponentGears;

	public function __construct( TOGoS_TS1010_Registry $registry ) {
		$this->registry = $registry;
	}
}
