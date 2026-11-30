<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Teachers;

\defined('_JEXEC') or die;

use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records\CreateRecordBase;
use Joomla\CMS\User\User;

final class CreateTeacherTool extends CreateRecordBase
{
	public function getName(): string { return 'create_proclaim_teacher'; }

	protected function type(): string { return 'teacher'; }

	/** CwmteacherModel::save() reads image and contact unguarded; the form always posts them. */
	protected function preprocessData(array $data, ?array $row, User $actor): array
	{
		$data['image']   ??= '';
		$data['contact'] ??= 0;

		return $data;
	}
}
