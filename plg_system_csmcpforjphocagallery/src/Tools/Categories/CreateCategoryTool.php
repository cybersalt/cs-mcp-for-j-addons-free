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

final class CreateCategoryTool extends AbstractTool
{
	use PhocaGalleryBootTrait;
	use CategorySupportTrait;

	public function getName(): string { return 'create_phocagallery_category'; }

	public function getDescription(): string
	{
		return 'Create a Phoca Gallery category with every field of its category form: parent, description, access level, '
			. 'front-end view / upload / delete rights, owner (user panel), upload folder, category image, geo, metadata, Imgur album. '
			. 'Saved by Phoca Gallery\'s own category model. Published and approved unless you say otherwise.';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'properties' => $this->pgCategoryProperties(), 'required' => ['title'], 'additionalProperties' => false];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->pgInstalled()) {
			return $this->pgNotInstalledError();
		}

		// As in Joomla forms: setting the state on a new item needs Edit State.
		$this->pgRequire($actor, 'core.create', ...(\array_key_exists('published', $arguments) || \array_key_exists('approved', $arguments) ? ['core.edit.state'] : []));

		$saved = $this->pgSaveCategory($actor, $arguments, null);
		$row   = $this->pgCategoryRow($saved['id']);

		return ToolResult::json([
			'ok'       => (bool) $row,
			'category' => $row ? $this->pgFormatCategory($row, true) : null,
			'warnings' => $saved['warnings'],
		], !$row);
	}
}
