<?php
/**
 * @package     MCP for Phoca Gallery
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Users;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\PhocaGalleryBootTrait;
use Joomla\CMS\User\User;

/** The Users screen's "Approve all" (the user model's approveall(): every image and every category). */
final class ApproveAllTool extends AbstractTool
{
	use PhocaGalleryBootTrait;

	public function getName(): string { return 'approve_all_phocagallery_items'; }

	public function getDescription(): string
	{
		return 'Phoca Gallery\'s "Approve all": approve every image and every category on the site at once (what members uploaded '
			. 'in the front end waits for approval). Without confirm: true it only counts what is waiting.';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'properties' => ['confirm' => ['type' => 'boolean']], 'additionalProperties' => false];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->pgInstalled()) {
			return $this->pgNotInstalledError();
		}

		$this->pgRequire($actor, 'core.edit.state');

		$waiting = ['images' => $this->pgCount('phocagallery', 'approved = 0'), 'categories' => $this->pgCount('phocagallery_categories', 'approved = 0')];

		if (empty($arguments['confirm'])) {
			return ToolResult::json(['dry_run' => true, 'waiting_for_approval' => $waiting, 'note' => 'Call again with confirm: true to approve them all.']);
		}

		$this->pgRun($actor, function (): void {
			$this->pgModel('PhocaGalleryUser')->approveall();
		});

		return ToolResult::json([
			'ok'       => true,
			'approved' => $waiting,
			'still_waiting' => ['images' => $this->pgCount('phocagallery', 'approved = 0'), 'categories' => $this->pgCount('phocagallery_categories', 'approved = 0')],
		]);
	}
}
