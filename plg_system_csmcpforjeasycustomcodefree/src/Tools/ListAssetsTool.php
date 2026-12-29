<?php
/**
 * @package     MCP for Easy Custom Code
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjeasycustomcodefree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

final class ListAssetsTool extends EasycustomcodeToolBase
{
	protected const WHEN_OFF = true;

	public function getName(): string { return 'list_easycustomcode_assets'; }

	public function getDescription(): string
	{
		return 'List the codes (assets) of Easy Custom Code in page order: id, title, type, position, published, whether the site runs it, on which pages, its size and hash, and which other servers are named in it. The code itself is left out because it can hold keys; get_easycustomcode_asset shows one.';
	}

	public function getInputSchema(): array
	{
		return $this->ecSchema([
			'type'      => ['type' => 'string', 'enum' => array_keys(self::POSITIONS)],
			'published' => ['type' => 'boolean', 'description' => 'Only published ones, or only switched-off ones.'],
			'title'     => ['type' => 'string', 'description' => 'Part of the title.'],
			'limit'     => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'default' => 50],
			'offset'    => ['type' => 'integer', 'minimum' => 0, 'default' => 0],
		]);
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$type   = $this->ecChoice($arguments, 'type', array_keys(self::POSITIONS));
		$on     = $this->ecBool($arguments, 'published');
		$title  = $this->ecLine($arguments, 'title', 255);
		$limit  = $this->ecInt($arguments, 'limit', 1, 200) ?? 50;
		$offset = $this->ecInt($arguments, 'offset', 0, 4294967295) ?? 0;
		$rows   = $this->ecRows();
		$runs   = $this->ecRunning($rows);
		$found  = array_filter($rows, static fn ($row) => ($type === null || $row['type'] === $type)
			&& ($on === null || ($row['published'] === 1) === $on)
			&& ($title === null || $title === '' || mb_stripos($row['title'], $title) !== false));
		$out    = ['total' => count($found), 'assets' => array_map(fn ($row) => $this->ecView($row, $runs), array_values(array_slice($found, $offset, $limit)))];
		if (array_filter($out['assets'], static fn ($one) => in_array($one['type'], self::SCRIPTS, true)) !== []) {
			$out['about_servers'] = 'servers_named holds what stands in the code. ' . self::HIDDEN_SERVERS;
		}
		if (($why = $this->ecSilent()) !== null) {
			$out['note'] = $why . ', so no code runs on the site.';
		}

		return ToolResult::json($out);
	}
}
