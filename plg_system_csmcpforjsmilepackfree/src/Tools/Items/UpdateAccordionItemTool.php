<?php
/**
 * @package     MCP for Smile Pack
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjsmilepackfree\Tools\Items;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjsmilepackfree\Tools\SmilepackToolBase;
use Joomla\CMS\User\User;

final class UpdateAccordionItemTool extends SmilepackToolBase
{
	public function getName(): string { return 'update_smilepack_accordion_item'; }

	public function getDescription(): string
	{
		return 'Changes the title or content of one panel in a Smile Pack accordion. Both are HTML and follow the account\'s Joomla text filters.';
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	public function getInputSchema(): array
	{
		return $this->spSchema([
			'id' => ['type' => 'integer', 'description' => 'The module.'],
			'ref'     => ['type' => 'string', 'description' => 'The panel, as get_smilepack_module gives it.'],
			'title'   => ['type' => 'string'],
			'content' => ['type' => 'string', 'description' => 'The whole new content.'],
		], ['id', 'ref']);
	}

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$row   = $this->spModuleOf('accordion', $arguments['id'], 'core.edit');
		$items = $this->spRawItems('accordion', $row['params']);
		$i     = $this->spFind($items, $arguments['ref'], 'ref', $row);
		$sent  = array_diff_key($arguments, ['id' => 1, 'ref' => 1]);
		if ($sent === []) {
			$this->spBad('Say what to change: title or content.');
		}
		$items[$i] = $this->spPanel($sent, $items[$i], 'panel');

		return $this->spSaveItem($row, $items, $i, ['title', 'content']);
	}
}
