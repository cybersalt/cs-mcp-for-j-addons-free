<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Templates;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records\SetRecordStateBase;
use Joomla\CMS\User\User;

final class SetTemplateStateTool extends SetRecordStateBase
{
	use TemplateAccessTrait;

	public function getName(): string { return 'set_proclaim_template_state'; }

	protected function type(): string { return 'template'; }

	/**
	 * CwmtemplateModel::publish() silently drops the default template (id 1)
	 * from anything but publish; say so plainly instead of "still published".
	 */
	protected function run(array $arguments, User $actor): ToolResult
	{
		$ids = array_map('intval', (array) ($arguments['ids'] ?? []));

		if (\in_array(1, $ids, true) && $this->pcInstalled() && $this->pcParseState($arguments['state'] ?? '') !== 1) {
			throw new \InvalidArgumentException('The default template (id 1) cannot be unpublished, archived or trashed, as in Proclaim. Leave it out of ids. Nothing was changed.');
		}

		return parent::run($arguments, $actor);
	}
}
