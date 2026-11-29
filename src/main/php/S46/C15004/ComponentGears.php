<?php

/**
 * Mixin giving components registry-property access, so a component can
 * reach sibling components as $this->database, $this->config, etc.
 */
trait S46_C15004_ComponentGears
{
	public function __get( $attrName ) {
		return $this->registry->$attrName;
	}
}
