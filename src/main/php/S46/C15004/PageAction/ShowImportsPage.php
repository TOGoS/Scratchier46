<?php

/** Lists the distinct sources (document imports) in the database. */
class S46_C15004_PageAction_ShowImportsPage extends S46_C15004_PageAction
{
	protected function getTemplateName() { return 'imports'; }

	protected function getTemplateParameters() {
		$rows = $this->database->fetchAll(
			'SELECT source, COUNT(*) AS statement_count'
			.' FROM statement GROUP BY source ORDER BY source'
		);
		return ['imports' => $rows];
	}
}
