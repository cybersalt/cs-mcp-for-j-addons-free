<?php
/**
 * @package     MCP for CS Learning Loop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\Attempts;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjcslearningloop\Tools\CsLearningLoopBootTrait;
use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;

/** The Progress screen's Delete (ProgressController::delete: write + core.delete, the same statement). */
final class DeleteAttemptsTool extends AbstractTool
{
	use CsLearningLoopBootTrait;
	use AttemptSupportTrait;

	private const MAX_IDS = 1000;

	public function getName(): string { return 'delete_cslearningloop_attempts'; }

	public function getDescription(): string
	{
		return 'Delete saved quiz attempts by id (the Progress screen\'s Delete). Up to 1000 per call. The learner\'s dashboard '
			. 'then no longer counts them (a passed quiz can show as not passed). Cannot be undone. Needs Write and Delete. '
			. 'Ids that do not exist are reported.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => ['attempt_ids' => ['type' => 'array', 'items' => ['type' => 'integer']]],
			'required'             => ['attempt_ids'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		if ($error = $this->cslCheck() ?? $this->cslAttemptsCheck()) {
			return $error;
		}

		$this->refuseUnknownArguments($arguments);
		$this->cslRequire($actor, 'write', 'core.delete');

		$ids = $this->cslIdList($arguments, 'attempt_ids');

		if (\count($ids) > self::MAX_IDS) {
			throw new \InvalidArgumentException('At most ' . self::MAX_IDS . ' ids per call; got ' . \count($ids) . '.');
		}

		$db       = $this->db;
		$existing = array_map('intval', $db->setQuery(
			$db->createQuery()->select($db->quoteName('id'))->from($db->quoteName(self::CSL_ATTEMPTS))
				->whereIn($db->quoteName('id'), $ids, ParameterType::INTEGER)
		)->loadColumn() ?: []);

		if ($existing !== []) {
			$db->setQuery(
				$db->createQuery()->delete($db->quoteName(self::CSL_ATTEMPTS))
					->whereIn($db->quoteName('id'), $existing, ParameterType::INTEGER)
			)->execute();
		}

		return ToolResult::json([
			'ok'        => true,
			'deleted'   => \count($existing),
			'ids'       => $existing,
			'not_found' => array_values(array_diff($ids, $existing)),
		]);
	}
}
