<?php

/**
 * A "nice" view of one subject, oriented at 3D parts: heading from
 * name/title/short description, body text from comments, renderings inline,
 * STL/model files as direct links, then a compact all-predicates table.
 *
 * Works for any subject; non-parts just get little of the curated treatment.
 * Expects an `iri` query parameter. Kept deliberately isolated (its own action
 * + template) as a candidate for rework/deletion.
 *
 * @see S46_C15004_Parts for the predicate vocabulary and helpers.
 */
class S46_C15004_PageAction_ShowPartPage extends S46_C15004_PageAction
{
	protected function getTemplateName() { return 'part'; }

	protected function getTemplateParameters() {
		$iri = $this->requireParam('iri');
		$rows = $this->database->fetchAll(
			'SELECT source, location, predicate, object FROM statement'
			.' WHERE subject = ? ORDER BY predicate, source, location',
			[$iri]
		);
		$byPred = S46_C15004_Parts::groupByPredicate($rows);

		// Groups this part belongs to, either direction: the part's own
		// isMemberOf refs, and sets that name it in a forward member row.
		$parentRows = $this->database->fetchAll(
			'SELECT DISTINCT object AS iri FROM statement WHERE predicate = ? AND subject = ?'
			.' UNION SELECT DISTINCT subject AS iri FROM statement WHERE predicate = ? AND object = ?',
			[S46_C15004_Parts::IS_MEMBER_OF, $iri, S46_C15004_Parts::MEMBER, $iri]
		);

		$heading = S46_C15004_Parts::firstText($byPred, S46_C15004_Parts::NAMES)
			?: S46_C15004_Parts::firstText($byPred, S46_C15004_Parts::SUMMARY);
		$summary = S46_C15004_Parts::firstText($byPred, S46_C15004_Parts::SUMMARY);

		return [
			'iri' => $iri,
			'heading' => $heading,
			'summary' => ($summary !== $heading) ? $summary : null,
			'declaredType' => S46_C15004_Parts::firstText($byPred, [S46_C15004_Parts::CONTENT_TYPE]),
			'texts' => S46_C15004_Parts::texts($byPred, S46_C15004_Parts::TEXT),
			'images' => S46_C15004_Parts::files($byPred, S46_C15004_Parts::IMAGES),
			'downloads' => S46_C15004_Parts::files($byPred, S46_C15004_Parts::DOWNLOADS),
			'links' => S46_C15004_Parts::files($byPred, S46_C15004_Parts::LINKS),
			'memberOf' => S46_C15004_Parts::sortIris(array_column($parentRows, 'iri')),
			'rows' => $rows,
			'count' => count($rows),
		];
	}
}
