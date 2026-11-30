<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Templates;

\defined('_JEXEC') or die;

use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records\ListRecordsBase;

final class ListTemplatesTool extends ListRecordsBase
{
	public function getName(): string { return 'list_proclaim_templates'; }

	protected function type(): string { return 'template'; }
}
