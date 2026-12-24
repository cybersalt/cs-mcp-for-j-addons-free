<?php
/**
 * @package     MCP for Failed Login Attempts
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjfailedloginsfree\Tools;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Filter\InputFilter;
use Joomla\CMS\User\User;

final class SetBlockPageTool extends FailedloginsToolBase
{
	protected const NEEDS = ['core.admin'];

	public function getName(): string { return 'set_failedlogins_block_page'; }

	public function getDescription(): string
	{
		return 'The page blocked visitors of Failed Login Attempts see instead of the site. The message is HTML and goes through Joomla\'s safe-HTML filter and your text filters, so scripts are removed. Empty goes back to the built-in message. Needs the component\'s Configure permission.';
	}

	public function getInputSchema(): array
	{
		return $this->flSchema(['block_message' => ['type' => 'string', 'maxLength' => 10000, 'description' => 'HTML of the page. Empty: the built-in message.']], ['block_message']);
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function handle(array $arguments, User $actor): ToolResult
	{
		$message = $this->flText($arguments, 'block_message', 10000) ?? throw $this->flBad('block_message is missing.');
		$clean   = trim(ComponentHelper::filterText((string) InputFilter::getInstance([], [], 1, 1)->clean($message, 'html')));
		if ($clean === '' && trim($message) !== '') {
			throw $this->flBad('Nothing of block_message is left after Joomla\'s text filter.');
		}
		$changed = $this->flSaveOptions($arguments, ['block_message' => $clean]);

		return ToolResult::json(['ok' => true, 'changed' => $changed !== [], 'block_page' => $this->flSettingsView()['block_page']]
			+ ($clean !== trim($message) ? ['filtered' => 'Joomla\'s text filter changed the message; the answer shows what was stored.'] : []));
	}
}
