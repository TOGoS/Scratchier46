<?php

/**
 * A compact gallery of every 3D part: name, a thumbnail rendering, and a link to
 * its part page. Deliberately isolated (own action + template) as a candidate
 * for rework/deletion.
 *
 * @see S46_C15004_Parts for the predicate vocabulary and helpers.
 */
class S46_C15004_PageAction_ShowPartsPage extends S46_C15004_PageAction
{
	protected function getTemplateName() { return 'parts'; }

	protected function getTemplateParameters() {
		$partSubjects = 'SELECT subject FROM statement WHERE predicate = ? AND object = ?';
		// Three bounded queries (subjects, their summaries, their thumbnails)
		// rather than one per part, so the gallery stays cheap at any row count.
		$subjects = $this->database->fetchAll(
			$partSubjects, [S46_C15004_Parts::RDF_TYPE, S46_C15004_Parts::TYPE_PART]
		);
		$names = $this->lookup(
			'SELECT subject, object FROM statement WHERE predicate = ? AND subject IN ('.$partSubjects.')',
			array_merge([S46_C15004_Parts::GENERAL.'shortDescription', S46_C15004_Parts::RDF_TYPE, S46_C15004_Parts::TYPE_PART])
		);
		$thumbs = $this->lookup(
			'SELECT subject, object FROM statement WHERE predicate = ? AND subject IN ('.$partSubjects.')',
			array_merge([S46_C15004_Parts::PARTS.'openscadRendering', S46_C15004_Parts::RDF_TYPE, S46_C15004_Parts::TYPE_PART])
		);

		$parts = [];
		foreach( $subjects as $row ) {
			$iri = $row['subject'];
			$parts[] = [
				'iri' => $iri,
				'name' => isset($names[$iri]) ? S46_C15004_Parts::literalText($names[$iri]) : null,
				'thumb' => isset($thumbs[$iri]) && S46_C15004_Parts::isHttp($thumbs[$iri])
					? $thumbs[$iri] : null,
			];
		}
		usort($parts, function( $a, $b ) {
			$ka = S46_C15004_Parts::sortKey($a['iri']);
			$kb = S46_C15004_Parts::sortKey($b['iri']);
			return $ka[0] === $kb[0] ? strcmp($ka[1], $kb[1]) : ($ka[0] < $kb[0] ? -1 : 1);
		});
		return ['parts' => $parts];
	}

	/** Fetch rows as [subject => object] (first object wins per subject). */
	private function lookup( $sql, array $params ) {
		$out = [];
		foreach( $this->database->fetchAll($sql, $params) as $row ) {
			if( !isset($out[$row['subject']]) ) $out[$row['subject']] = $row['object'];
		}
		return $out;
	}
}
