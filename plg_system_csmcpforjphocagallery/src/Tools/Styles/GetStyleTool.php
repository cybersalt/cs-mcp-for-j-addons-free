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

final class GetStyleTool extends AbstractTool
{
	use PhocaGalleryBootTrait;
	use StyleSupportTrait;

	public function getName(): string { return 'get_phocagallery_style'; }

	public function getDescription(): string
	{
		return 'One Phoca Gallery style with its CSS source, as its style edit screen shows it.';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']], 'required' => ['id'], 'additionalProperties' => false];
	}

	public function getRequiredPermission(): string { return 'use'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->pgInstalled()) {
			return $this->pgNotInstalledError();
		}

		$this->pgRequire($actor);

		$id  = $this->requirePositiveInt($arguments, 'id');
		$row = $this->pgStyleRow($id);

		if (!$row) {
			throw new \InvalidArgumentException('No Phoca Gallery style with id ' . $id . '.');
		}

		$out  = $this->pgFormatStyle($row);
		$file = JPATH_ROOT . '/' . $out['file'];

		$out['source'] = is_file($file) ? (string) file_get_contents($file) : null;

		return ToolResult::json(['style' => $out]);
	}
}
