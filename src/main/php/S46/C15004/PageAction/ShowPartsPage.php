<?php

/**
 * A compact gallery of every 3D part: name, a thumbnail rendering, and a link to
 * its part page, plus a chip row linking to each PartSet/PartCategory page.
 * Deliberately isolated (own action + templates) as a candidate for
 * rework/deletion.
 *
 * @see S46_C15004_Parts for the predicate vocabulary and card building.
 */
class S46_C15004_PageAction_ShowPartsPage extends S46_C15004_PageAction
{
	protected function getTemplateName() { return 'parts'; }

	protected function getTemplateParameters() {
		$partSubjects = 'SELECT subject FROM statement WHERE predicate = ? AND object = ?';
		$groupsSubjects = 'SELECT subject FROM statement WHERE predicate = ? AND object IN (?, ?)'
			.' UNION SELECT object AS subject FROM statement WHERE predicate = ?'
			.' AND subject IN ('.$partSubjects.')';
		return [
			'parts' => S46_C15004_Parts::partCards(
				$this->database, $partSubjects,
				[S46_C15004_Parts::RDF_TYPE, S46_C15004_Parts::TYPE_PART]
			),
			// Groups = explicitly typed sets/categories, plus anything a part
			// claims membership in via isMemberOf (e.g. p2470, untyped).
			'groups' => S46_C15004_Parts::partCards($this->database, $groupsSubjects, [
				S46_C15004_Parts::RDF_TYPE, S46_C15004_Parts::TYPE_PART_SET,
				S46_C15004_Parts::TYPE_PART_CATEGORY, S46_C15004_Parts::IS_MEMBER_OF,
				S46_C15004_Parts::RDF_TYPE, S46_C15004_Parts::TYPE_PART,
			]),
		];
	}
}
