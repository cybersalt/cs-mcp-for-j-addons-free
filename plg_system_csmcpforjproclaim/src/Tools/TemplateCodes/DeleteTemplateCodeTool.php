<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\TemplateCodes;

\defined('_JEXEC') or die;

use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records\DeleteRecordBase;

final class DeleteTemplateCodeTool extends DeleteRecordBase
{
	use TemplateCodeAccessTrait;

	public function getName(): string { return 'delete_proclaim_template_code'; }

	protected function type(): string { return 'templatecode'; }
}
