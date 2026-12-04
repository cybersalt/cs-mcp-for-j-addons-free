<?php
/**
 * @package     MCP for Kunena
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Smilies;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjkunena\Tools\KunenaBootTrait;
use Joomla\CMS\User\User;

final class ListSmiliesTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'list_kunena_smilies'; }

	public function getDescription(): string
	{
		return 'List Kunena\'s smilies (emoticons): the code typed in a post, the image file, and whether it shows on the editor\'s '
			. 'emoticon bar. Read-only.';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'properties' => [], 'additionalProperties' => false];
	}

	public function getRequiredPermission(): string { return 'use'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->kuInstalled()) {
			return $this->kuNotInstalledError();
		}

		$this->kuRequireManage($actor);

		$rows = $this->db->setQuery('SELECT * FROM ' . $this->db->quoteName('#__kunena_smileys') . ' ORDER BY id')->loadAssocList() ?: [];

		return ToolResult::json([
			'count'   => \count($rows),
			'smilies' => array_map(static fn (array $r): array => ['id' => (int) $r['id'], 'code' => (string) $r['code'], 'image' => (string) $r['location'], 'emoticon_bar' => (bool) $r['emoticonbar']], $rows),
		]);
	}
}
