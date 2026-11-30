<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\TemplateCodes;

\defined('_JEXEC') or die;

use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records\GetRecordBase;
use Joomla\CMS\User\User;

final class GetTemplateCodeTool extends GetRecordBase
{
	use TemplateCodeAccessTrait;

	public function getName(): string { return 'get_proclaim_template_code'; }

	protected function type(): string { return 'templatecode'; }

	protected function extraDescription(): string
	{
		return ', including the PHP and whether its layout file on disk matches. Needs Configure ACL & Options (core.admin) on Proclaim';
	}

	protected function decorateItem(array $shape, array $row, User $actor): array
	{
		$shape['layout_file'] = $this->layoutFileInfo($row);

		return $shape;
	}
}
