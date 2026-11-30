<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Locations;

\defined('_JEXEC') or die;

use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records\DeleteRecordBase;

final class DeleteLocationTool extends DeleteRecordBase
{
	public function getName(): string { return 'delete_proclaim_location'; }

	protected function type(): string { return 'location'; }
}
