<?php
/**
 * @package     MCP for Phoca Gallery
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\Images;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjphocagallery\Tools\PhocaGalleryBootTrait;
use Joomla\CMS\User\User;

final class UpdateImageTool extends AbstractTool
{
	use PhocaGalleryBootTrait;
	use ImageSupportTrait;

	public function getName(): string { return 'update_phocagallery_image'; }

	public function getDescription(): string
	{
		return 'Change a Phoca Gallery image: send only the fields to change (same fields as create_phocagallery_image; '
			. 'category_id moves it, filename swaps the file and makes its thumbnails). Its tags are kept unless you send tags. '
			. 'Saved by Phoca Gallery\'s own image model. Publishing or approval changes need Edit State as well as Edit.';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']] + $this->pgImageProperties(), 'required' => ['id'], 'additionalProperties' => false];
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
		$existing = $this->pgImageRow($id);

		if (!$existing) {
			throw new \InvalidArgumentException('No Phoca Gallery image with id ' . $id . '.');
		}

		$args = $arguments;
		unset($args['id']);

		$saved = $this->pgSaveImage($actor, $args, $existing);
		$row   = $this->pgImageRow($id);

		return ToolResult::json([
			'ok'         => (bool) $row,
			'changed'    => $saved['changed'],
			'image'      => $row ? $this->pgFormatImage($row, true) : null,
			'thumbnails' => $saved['thumbnails']['status'] ?? null,
			'warnings'   => $saved['warnings'],
		], !$row);
	}
}
