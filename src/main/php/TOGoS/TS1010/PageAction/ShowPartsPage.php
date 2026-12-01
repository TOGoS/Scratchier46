<?php

/**
 * A compact gallery of every 3D part: name, a thumbnail rendering, and a link to
 * its part page, plus a chip row linking to each PartSet/PartCategory page.
 * Deliberately isolated (own action + templates) as a candidate for
 * rework/deletion.
 *
 * @see TOGoS_TS1010_Parts for the predicate vocabulary and card building.
 */
class TOGoS_TS1010_PageAction_ShowPartsPage extends TOGoS_TS1010_PageAction
{
	protected function getTemplateName() { return 'parts'; }

	protected function getTemplateParameters() {
		$partSubjects = 'SELECT subject FROM statement WHERE predicate = ? AND object = ?';
		$groupsSubjects = 'SELECT subject FROM statement WHERE predicate = ? AND object IN (?, ?)'
			.' UNION SELECT object AS subject FROM statement WHERE predicate = ?'
			.' AND subject IN ('.$partSubjects.')';
		return [
			'parts' => TOGoS_TS1010_Parts::partCards(
				$this->database, $partSubjects,
				[TOGoS_TS1010_Parts::RDF_TYPE, TOGoS_TS1010_Parts::TYPE_PART]
			),
			// Groups = explicitly typed sets/categories, plus anything a part
			// claims membership in via isMemberOf (e.g. p2470, untyped).
			'groups' => TOGoS_TS1010_Parts::partCards($this->database, $groupsSubjects, [
				TOGoS_TS1010_Parts::RDF_TYPE, TOGoS_TS1010_Parts::TYPE_PART_SET,
				TOGoS_TS1010_Parts::TYPE_PART_CATEGORY, TOGoS_TS1010_Parts::IS_MEMBER_OF,
				TOGoS_TS1010_Parts::RDF_TYPE, TOGoS_TS1010_Parts::TYPE_PART,
			]),
		];
	}
}
