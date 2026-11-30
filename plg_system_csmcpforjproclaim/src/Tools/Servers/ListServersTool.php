<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Servers;

\defined('_JEXEC') or die;

use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records\ListRecordsBase;
use Joomla\CMS\User\User;

final class ListServersTool extends ListRecordsBase
{
	public function getName(): string { return 'list_proclaim_servers'; }

	protected function type(): string { return 'server'; }

	protected function extraDescription(): string
	{
		return ' Credentials are never listed; get_proclaim_server shows whether each one is set. type filters by server type key '
			. '(list_proclaim_server_types).';
	}

	protected function extraProperties(): array
	{
		return ['location' => ['type' => 'integer', 'description' => 'Filter by location (campus) id.']];
	}

	protected function applyExtraFilters(object $model, array $arguments, User $actor): void
	{
		if (!empty($arguments['location'])) {
			$model->setState('filter.location', (int) $arguments['location']);
		}
	}
}
