<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\TemplateCodes;

\defined('_JEXEC') or die;

use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records\UpdateRecordBase;
use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Templates\TemplateCampusTrait;
use Joomla\CMS\User\User;

final class UpdateTemplateCodeTool extends UpdateRecordBase
{
	use TemplateCodeAccessTrait;
	use TemplateCampusTrait;

	public function getName(): string { return 'update_proclaim_template_code'; }

	protected function type(): string { return 'templatecode'; }

	protected function extraDescription(): string
	{
		return ' Saving rewrites the PHP layout file (default_<filename>.php) the front end runs. Super Users only.';
	}

	/** CwmtemplatecodeController::allowEdit()'s campus rule (a Super User always passes it). */
	protected function preprocessData(array $data, ?array $row, User $actor): array
	{
		if ($row !== null) {
			$this->requireOwnCampus($row, $actor, 'Template code ' . (int) $row['id']);
		}

		return $data;
	}

	protected function decorateItem(array $shape, array $row, User $actor): array
	{
		$shape['layout_file'] = $this->layoutFileInfo($row);

		return $shape;
	}
}
