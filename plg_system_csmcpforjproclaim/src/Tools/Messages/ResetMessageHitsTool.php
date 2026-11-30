<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Messages;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\ProclaimBootTrait;
use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;

/**
 * The message edit screen's "Reset Hits" button (CwmmessageController::
 * resetHits(): one UPDATE setting the study's hits to 0). The button sits on
 * the edit screen, so this asks for what opening that screen needs (Edit, or
 * Edit Own, plus campus) rather than the bare component access the task
 * itself checks.
 */
final class ResetMessageHitsTool extends AbstractTool
{
	use ProclaimBootTrait;

	public function getName(): string { return 'reset_proclaim_message_hits'; }

	public function getDescription(): string
	{
		return 'Set one Proclaim message\'s hit (view) counter back to 0, like the Reset Hits button on Proclaim\'s message '
			. 'edit screen. Media-file plays and downloads are separate: reset_proclaim_media_file_counts. Needs Edit on '
			. 'Proclaim\'s message permissions and confirm: true. Returns the old and new count.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => [
				'id'      => ['type' => 'integer', 'description' => 'Message id.'],
				'confirm' => ['type' => 'boolean', 'description' => 'Must be true: the count cannot be restored.'],
			],
			'required'             => ['id', 'confirm'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if (!$this->pcInstalled()) {
			return $this->pcNotInstalledError();
		}

		$this->refuseUnknownArguments($arguments);
		$this->pcRequireRead($actor);

		$id  = $this->requirePositiveInt($arguments, 'id');
		$row = $this->pcRow('#__bsms_studies', $id);

		if ($row === null) {
			throw new \InvalidArgumentException('No Proclaim message with id ' . $id . '.');
		}

		$this->pcRequireCampusAccess($actor, $row, 'Message ' . $id);
		$this->pcRequireEdit($actor, 'message', '#__bsms_studies', $row, 'message');

		if (($arguments['confirm'] ?? false) !== true) {
			throw new \InvalidArgumentException('Message ' . $id . ' has ' . (int) $row['hits'] . ' hits. Pass confirm: true to set them to 0 (cannot be undone). Nothing was changed.');
		}

		$this->db->setQuery(
			$this->db->getQuery(true)
				->update($this->db->quoteName('#__bsms_studies'))
				->set($this->db->quoteName('hits') . ' = 0')
				->where($this->db->quoteName('id') . ' = :id')
				->bind(':id', $id, ParameterType::INTEGER)
		)->execute();

		$now = (int) ($this->pcRow('#__bsms_studies', $id)['hits'] ?? -1);

		if ($now !== 0) {
			throw new \RuntimeException('The hit counter of message ' . $id . ' is still ' . $now . ' after the reset.');
		}

		$this->pcLog('UPDATED', (string) $row['studytitle'], 'message', $id);

		return ToolResult::json(['ok' => true, 'id' => $id, 'title' => $row['studytitle'], 'hits_before' => (int) $row['hits'], 'hits' => 0]);
	}
}
