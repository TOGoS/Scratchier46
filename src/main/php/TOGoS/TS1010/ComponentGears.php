<?php

/**
 * Mixin giving components registry-property access, so a component can
 * reach sibling components as $this->database, $this->config, etc.
 */
trait TOGoS_TS1010_ComponentGears
{
	public function __get( $attrName ) {
		return $this->registry->$attrName;
	}
}
