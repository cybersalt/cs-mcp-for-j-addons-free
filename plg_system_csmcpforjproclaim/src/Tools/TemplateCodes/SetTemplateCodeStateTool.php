<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\TemplateCodes;

\defined('_JEXEC') or die;

use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records\SetRecordStateBase;

final class SetTemplateCodeStateTool extends SetRecordStateBase
{
	use TemplateCodeAccessTrait;

	public function getName(): string { return 'set_proclaim_template_code_state'; }

	protected function type(): string { return 'templatecode'; }
}
