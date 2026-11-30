<?php

/**
 * A "nice" view of one subject, oriented at 3D parts: heading from
 * name/title/short description, body text from comments, renderings inline,
 * STL/model files as direct links, then a compact all-predicates table.
 *
 * Works for any subject; non-parts just get little of the curated treatment.
 * Expects a `uri` query parameter. Kept deliberately isolated (its own action
 * + template) as a candidate for rework/deletion.
 *
 * @see S46_C15004_Parts for the predicate vocabulary and helpers.
 */
class S46_C15004_PageAction_ShowPartPage extends S46_C15004_PageAction
{
	protected function getTemplateName() { return 'part'; }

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
			'rows' => $rows,
			'count' => count($rows),
		];
	}
}
