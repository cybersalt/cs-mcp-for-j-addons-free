<?php
/**
 * @package     MCP for Phoca Gallery
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Categories;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\PhocaGalleryBootTrait;
use Joomla\CMS\User\User;

final class UpdateCategoryTool extends AbstractTool
{
	use PhocaGalleryBootTrait;
	use CategorySupportTrait;

	public function getName(): string { return 'update_phocagallery_category'; }

	public function getDescription(): string
	{
		return 'Change a Phoca Gallery category: send only the fields to change (same fields as create_phocagallery_category; '
			. 'parent_id moves it, never under itself). Everything else is kept. Saved by Phoca Gallery\'s own category model. '
			. 'Publishing or approval changes need Edit State as well as Edit.';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']] + $this->pgCategoryProperties(), 'required' => ['id'], 'additionalProperties' => false];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->pgInstalled()) {
			return $this->pgNotInstalledError();
		}

		$actions = ['core.edit'];

		if (\array_key_exists('published', $arguments) || \array_key_exists('approved', $arguments)) {
			$actions[] = 'core.edit.state';
		}

		$this->pgRequire($actor, ...$actions);

		$id       = $this->requirePositiveInt($arguments, 'id');
		$existing = $this->pgCategoryRow($id);

		if (!$existing) {
			throw new \InvalidArgumentException('No Phoca Gallery category with id ' . $id . '.');
		}

		$args = $arguments;
		unset($args['id']);

		$saved = $this->pgSaveCategory($actor, $args, $existing);
		$row   = $this->pgCategoryRow($id);

		return ToolResult::json([
			'ok'       => (bool) $row,
			'changed'  => $saved['changed'],
			'category' => $row ? $this->pgFormatCategory($row, true) : null,
			'warnings' => $saved['warnings'],
		], !$row);
	}
}
