<?php
/**
 * @package     MCP for CS Learning Loop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Status;

\defined('_JEXEC') or die;

use Cybersalt\Component\CSLearningLoop\Administrator\Helper\FieldsHelper;
use Cybersalt\Component\CSLearningLoop\Administrator\Helper\QuizHelper;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\CsLearningLoopBootTrait;
use Joomla\CMS\User\User;

/**
 * The repair CS Learning Loop runs itself when the article editor or one
 * of its admin screens opens, and at install: FieldsHelper::ensureFields() and
 * ensureSchema(), then a question id for every question that has none.
 */
final class RepairFieldsTool extends AbstractTool
{
	use CsLearningLoopBootTrait;

	public function getName(): string { return 'repair_cslearningloop_fields'; }

	public function getDescription(): string
	{
		return 'Run CS Learning Loop\'s own repair: recreate the "Learning" field group and its four article fields if '
			. 'missing, republish them, fix a changed field type, move a field back to Learning when its group was deleted, add '
			. 'missing table columns, and give every quiz question without one a fixed id. The same thing the extension does when '
			. 'the article editor opens. Safe to run any time; reports what changed.';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if ($error = $this->cslCheck()) {
			return $error;
		}

		$this->cslRefuseUnknownArguments($arguments, true);
		$this->cslRequire($actor, 'write');

		$before = $this->snapshot();

		FieldsHelper::ensureSchema($this->db);
		FieldsHelper::ensureFields($this->db);
		$numbered = QuizHelper::assignAllQuestionIds($this->db);

		$after   = $this->snapshot();
		$changes = [];

		foreach ($after as $name => $row) {
			if (($before[$name] ?? null) !== $row) {
				$changes[$name] = ['before' => $before[$name] ?? '(missing)', 'after' => $row];
			}
		}

		if ($changes !== [] || $numbered > 0) {
			$this->cslCleanCache();
		}

		return ToolResult::json([
			'ok'                          => true,
			'field_changes'               => $changes,
			'articles_given_question_ids' => $numbered,
			'fields'                      => $after,
		]);
	}

	/** @return array<string,array<string,mixed>> */
	private function snapshot(): array
	{
		$db  = $this->db;
		$out = [];

		foreach (self::CSL_FIELDS as $name) {
			$row = $db->setQuery(
				$db->createQuery()
					->select($db->quoteName(['id', 'type', 'state', 'group_id']))
					->from($db->quoteName('#__fields'))
					->where($db->quoteName('name') . ' = :name')
					->where($db->quoteName('context') . ' = ' . $db->quote(FieldsHelper::CONTEXT))
					->order($db->quoteName('id') . ' ASC')
					->bind(':name', $name),
				0,
				1
			)->loadAssoc();

			$out[$name] = $row ? array_map('strval', $row) : ['missing' => '1'];
		}

		return $out;
	}
}
