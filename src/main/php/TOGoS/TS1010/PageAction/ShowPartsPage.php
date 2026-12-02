<?php

/**
 * A compact gallery of 3D parts: name, thumbnail, link to the part page --
 * filterable via TOGoS_TS1010_PartFilter (`?anyText:containsWords=...`,
 * `?type=...`), with the "all parts" view being simply the unfiltered case.
 * Includes a chip row to PartSet/PartCategory pages when unfiltered.
 * Deliberately isolated (own action + templates) as a candidate for
 * rework/deletion.
 *
 * @see TOGoS_TS1010_Parts for the predicate vocabulary and card building.
 */
class TOGoS_TS1010_PageAction_ShowPartsPage extends TOGoS_TS1010_PageAction
{
	protected function getTemplateName() { return 'parts'; }

	protected function getTemplateParameters() {
		$filter = TOGoS_TS1010_PartFilter::fromParams($this->queryParams);
		list($subjectsSql, $params) = $filter->subjectsSql();
		$viewVars = [
			'parts' => TOGoS_TS1010_Parts::partCards($this->database, $subjectsSql, $params),
			'filter' => $filter,
			'searchWords' => implode(' ', $filter->words()),
		];
		if( !$filter->isFiltered() ) {
			// Groups = explicitly typed sets/categories, plus anything a part
			// claims membership in via isMemberOf (e.g. p2470, untyped).
			$partSubjects = 'SELECT subject FROM statement WHERE predicate = ? AND object = ?';
			$groupsSubjects = 'SELECT subject FROM statement WHERE predicate = ? AND object IN (?, ?)'
				.' UNION SELECT object AS subject FROM statement WHERE predicate = ?'
				.' AND subject IN ('.$partSubjects.')';
			$viewVars['groups'] = TOGoS_TS1010_Parts::partCards($this->database, $groupsSubjects, [
				TOGoS_TS1010_Parts::RDF_TYPE, TOGoS_TS1010_Parts::TYPE_PART_SET,
				TOGoS_TS1010_Parts::TYPE_PART_CATEGORY, TOGoS_TS1010_Parts::IS_MEMBER_OF,
				TOGoS_TS1010_Parts::RDF_TYPE, TOGoS_TS1010_Parts::TYPE_PART,
			]);
		} else {
			$viewVars['groups'] = [];
		}
		return $viewVars;
	}
}
