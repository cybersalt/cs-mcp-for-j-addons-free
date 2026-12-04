<?php
/**
 * @package     MCP for Kunena
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Ranks;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjkunena\Tools\KunenaBootTrait;
use Joomla\CMS\User\User;

final class ListRanksTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'list_kunena_ranks'; }

	public function getDescription(): string
	{
		return 'List Kunena user ranks: title, minimum posts (post-count ranks), special flag (ranks given by hand), image, and how '
			. 'many users hold each special rank. Also the rank images available in media/kunena/ranks. Read-only.';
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

		$rows   = $this->db->setQuery('SELECT * FROM ' . $this->db->quoteName('#__kunena_ranks') . ' ORDER BY rankSpecial, rankMin, rankId')->loadAssocList() ?: [];
		$images = array_values(array_filter(
			array_map('basename', glob(JPATH_ROOT . '/media/kunena/ranks/*') ?: []),
			static fn (string $f): bool => (bool) preg_match('/\.(png|gif|jpe?g|svg|webp)$/i', $f)
		));

		return ToolResult::json([
			'ranks'  => array_map(fn (array $r): array => [
				'id' => (int) $r['rankId'], 'title' => (string) $r['rankTitle'], 'min_posts' => (int) $r['rankMin'], 'special' => (bool) $r['rankSpecial'],
				'image' => (string) $r['rankImage'], 'users_with_it' => (int) $r['rankSpecial'] ? $this->kuCount('kunena_users', '`rank` = ' . (int) $r['rankId']) : null,
			], $rows),
			'images' => $images,
		]);
	}
}
