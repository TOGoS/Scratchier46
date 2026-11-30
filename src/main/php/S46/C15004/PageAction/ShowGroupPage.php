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
 * @see S46_C15004_Parts for the predicate vocabulary and card building.
 */
class S46_C15004_PageAction_ShowGroupPage extends S46_C15004_PageAction
{
	protected function getTemplateName() { return 'group'; }

	protected function getTemplateParameters() {
		$uri = $this->requireParam('uri');
		$rows = $this->database->fetchAll(
			'SELECT source, location, predicate, object FROM statement'
			.' WHERE subject = ? ORDER BY predicate, source, location',
			[$uri]
		);
		$byPred = S46_C15004_Parts::groupByPredicate($rows);

		$heading = S46_C15004_Parts::firstText($byPred, S46_C15004_Parts::NAMES)
			?: S46_C15004_Parts::firstText($byPred, S46_C15004_Parts::SUMMARY);
		$summaryText = S46_C15004_Parts::firstText($byPred, S46_C15004_Parts::SUMMARY);

		$membersSql = 'SELECT object AS subject FROM statement WHERE predicate = ? AND subject = ?'
			.' UNION SELECT subject FROM statement WHERE predicate = ? AND object = ?';
		$members = S46_C15004_Parts::partCards($this->database, $membersSql, [
			S46_C15004_Parts::MEMBER, $uri, S46_C15004_Parts::IS_MEMBER_OF, $uri,
		]);

		$summaryText = S46_C15004_Parts::firstText($byPred, S46_C15004_Parts::SUMMARY);
		return [
			'uri' => $uri,
			'typeLabel' => S46_C15004_Parts::typeLabel($byPred),
			'heading' => $heading,
			'summary' => ($summaryText !== $heading)
				? S46_C15004_Parts::firstObject($byPred, S46_C15004_Parts::SUMMARY) : null,
			'fallbackType' => S46_C15004_Parts::firstText($byPred, [S46_C15004_Parts::CONTENT_TYPE]),
			'texts' => S46_C15004_Parts::texts($byPred, S46_C15004_Parts::TEXT),
			'images' => S46_C15004_Parts::files($byPred, S46_C15004_Parts::IMAGES),
			'downloads' => S46_C15004_Parts::files($byPred, S46_C15004_Parts::DOWNLOADS),
			'links' => S46_C15004_Parts::files($byPred, S46_C15004_Parts::LINKS),
			'seeAlso' => S46_C15004_Parts::seeAlsoLinks($this->pageUtil, $this->database, $byPred),
			'memberOf' => S46_C15004_Parts::memberOfLinks($this->pageUtil, $this->database, $uri),
			'members' => $members,
			'rows' => $rows,
			'count' => count($rows),
		];
	}
}
