<?php
/**
 * @package     MCP for Cybersalt Release Manager
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjreleasemanager\Tools\Blacklist;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjreleasemanager\Tools\ReleaseManagerTrait;
use Joomla\CMS\User\User;

/**
 * Remove a blacklist entry, through BlacklistModel::delete() like the admin
 * screen's Delete button. The blacklist has no trash.
 */
final class DeleteReleaseManagerBlacklistEntryTool extends AbstractTool
{
	use ReleaseManagerTrait;

	public function getName(): string { return 'delete_release_manager_blacklist_entry'; }

	public function getDescription(): string
	{
		return 'Delete a Release Manager blacklist entry for good (the blacklist has no trash), so that domain or IP is no longer refused. '
			. 'Required: id and confirm:true. To stop an entry blocking but keep it, set state 0 with update_release_manager_blacklist_entry instead. '
			. 'Needs Release Manager\'s Delete permission.';
	}

	public function getInputSchema(): array
	{
		return [
			'type' => 'object',
			'required' => ['id', 'confirm'],
			'properties' => [
				'id'      => ['type' => 'integer', 'minimum' => 1],
				'confirm' => ['type' => 'boolean', 'enum' => [true]],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		if ($refusal = $this->requireReleaseManager($actor, 'core.delete')) {
			return $refusal;
		}

		if (empty($arguments['confirm'])) {
			return ToolResult::error('confirm:true is required to delete a blacklist entry.');
		}

		$id  = (int) ($arguments['id'] ?? 0);
		$row = $this->csrmBlacklistRow($id);

		if ($row === null) {
			return ToolResult::error('Blacklist entry ' . $id . ' not found.');
		}

		$model = $this->csrmModel('Blacklist');
		$pks   = [$id];

		if (!$model->delete($pks) || $this->csrmBlacklistRow($id) !== null) {
			return ToolResult::error('Release Manager did not delete entry ' . $id . ': ' . $this->csrmModelError($model->getError()) . '.');
		}

		return ToolResult::json(['ok' => true, 'deleted' => $row]);
	}
}
