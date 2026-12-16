<?php
/**
 * @package     MCP for Phoca Gallery
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Styles;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\PhocaGalleryBootTrait;
use Joomla\CMS\User\User;

/** Phoca Gallery's Styles list. Like the list screen, it first registers CSS files on disk that have no row yet (the styles model's checkItems()). */
final class ListStylesTool extends AbstractTool
{
	use PhocaGalleryBootTrait;
	use StyleSupportTrait;

	public function getName(): string { return 'list_phocagallery_styles'; }

	public function getDescription(): string
	{
		return 'List Phoca Gallery\'s styles (its CSS files: "main" ones shipped with Phoca Gallery, "custom" ones yours), whether '
			. 'each is published, its order and the menu items it is limited to. As its Styles screen does, CSS files found on disk '
			. 'without a row are added first.';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false];
	}

	// Adding rows for CSS files found on disk is a write, as on Phoca Gallery's Styles screen.
	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->pgInstalled()) {
			return $this->pgNotInstalledError();
		}

		$this->pgRequire($actor);

		$before = $this->pgCount('phocagallery_styles');

		$this->pgRun($actor, function (): void {
			$this->pgModel('PhocaGalleryEfs')->checkItems();
		});

		$rows = $this->db->setQuery('SELECT * FROM ' . $this->db->quoteName('#__phocagallery_styles') . ' ORDER BY type, ordering, id')->loadAssocList() ?: [];

		return ToolResult::json([
			'styles'          => array_map(fn (array $r): array => $this->pgFormatStyle($r), $rows),
			'registered_now'  => \count($rows) - $before,
		]);
	}
}
