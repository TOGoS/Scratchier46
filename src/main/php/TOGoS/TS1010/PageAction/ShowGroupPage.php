<?php

/**
 * A "nice" view of a PartSet or PartCategory: its own heading/description,
 * shared files, and a gallery of member part cards (reusing the parts-grid
 * fragment). Members come from two sources:
 *  - forward: set `general:member` objects;
 *  - reverse: parts whose `general:isMemberOf` points here (categories).
 *
 * Expects a `uri` query parameter. Isolated (own action + template) as a
 * candidate for rework/deletion.
 *
 * @see TOGoS_TS1010_Parts for the predicate vocabulary and card building.
 */
class TOGoS_TS1010_PageAction_ShowGroupPage extends TOGoS_TS1010_PageAction
{
	protected function getTemplateName() { return 'group'; }

	protected function getTemplateParameters() {
		$uri = $this->requireParam('uri');
		$rows = $this->database->fetchAll(
			'SELECT source, location, predicate, object FROM statement'
			.' WHERE subject = ? ORDER BY predicate, source, location',
			[$uri]
		);
		$byPred = TOGoS_TS1010_Parts::groupByPredicate($rows);

		$heading = TOGoS_TS1010_Parts::firstText($byPred, TOGoS_TS1010_Parts::NAMES)
			?: TOGoS_TS1010_Parts::firstText($byPred, TOGoS_TS1010_Parts::SUMMARY);
		$summaryText = TOGoS_TS1010_Parts::firstText($byPred, TOGoS_TS1010_Parts::SUMMARY);

		$membersSql = 'SELECT object AS subject FROM statement WHERE predicate = ? AND subject = ?'
			.' UNION SELECT subject FROM statement WHERE predicate = ? AND object = ?';
		$members = TOGoS_TS1010_Parts::partCards($this->database, $membersSql, [
			TOGoS_TS1010_Parts::MEMBER, $uri, TOGoS_TS1010_Parts::IS_MEMBER_OF, $uri,
		]);

		$summaryText = TOGoS_TS1010_Parts::firstText($byPred, TOGoS_TS1010_Parts::SUMMARY);
		return [
			'uri' => $uri,
			'typeLabel' => TOGoS_TS1010_Parts::typeLabel($byPred),
			'heading' => $heading,
			'summary' => ($summaryText !== $heading)
				? TOGoS_TS1010_Parts::firstObject($byPred, TOGoS_TS1010_Parts::SUMMARY) : null,
			'fallbackType' => TOGoS_TS1010_Parts::firstText($byPred, [TOGoS_TS1010_Parts::CONTENT_TYPE]),
			'texts' => TOGoS_TS1010_Parts::texts($byPred, TOGoS_TS1010_Parts::TEXT),
			'images' => TOGoS_TS1010_Parts::files($byPred, TOGoS_TS1010_Parts::IMAGES),
			'downloads' => TOGoS_TS1010_Parts::files($byPred, TOGoS_TS1010_Parts::DOWNLOADS),
			'links' => TOGoS_TS1010_Parts::files($byPred, TOGoS_TS1010_Parts::LINKS),
			'seeAlso' => TOGoS_TS1010_Parts::seeAlsoLinks($this->pageUtil, $this->database, $byPred),
			'memberOf' => TOGoS_TS1010_Parts::memberOfLinks($this->pageUtil, $this->database, $uri),
			'members' => $members,
			'rows' => $rows,
			'count' => count($rows),
		];
	}
}
