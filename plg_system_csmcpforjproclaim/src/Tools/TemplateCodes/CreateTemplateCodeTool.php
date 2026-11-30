<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\TemplateCodes;

\defined('_JEXEC') or die;

use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records\CreateRecordBase;
use Joomla\CMS\User\User;

final class CreateTemplateCodeTool extends CreateRecordBase
{
	use TemplateCodeAccessTrait;

	public function getName(): string { return 'create_proclaim_template_code'; }

	protected function type(): string { return 'templatecode'; }

	protected function extraDescription(): string
	{
		return ' Template code is PHP: Proclaim writes it to the layout folder for its type (1 messages list, 2 message, '
			. '3 teachers, 4 teacher, 5 series list, 6 series, 7 module) as default_<filename>.php, and the front end runs it '
			. 'when a template points at it. Super Users only. Proclaim refuses its own layout names (main, simple, custom, ...). '
			. 'Fields: type, filename, templatecode, optional location_id.';
	}

	protected function decorateItem(array $shape, array $row, User $actor): array
	{
		$shape['layout_file'] = $this->layoutFileInfo($row);

		return $shape;
	}
}
