<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Messages;

\defined('_JEXEC') or die;

use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records\CreateRecordBase;
use Joomla\CMS\User\User;

final class CreateMessageTool extends CreateRecordBase
{
	use MessageSupportTrait;

	public function getName(): string { return 'create_proclaim_message'; }

	protected function type(): string { return 'message'; }

	protected function extraDescription(): string
	{
		return ' Related records go in the same fields object as plain lists: teachers (teacher ids, first = primary), '
			. 'scriptures ("Romans 8:28-39" or {"reference_text", "bible_version"}), topics (topic ids, or names: an '
			. 'unknown name creates that topic, as Proclaim\'s tag field does). studytitle is required; studydate, '
			. 'series_id, messagetype, location_id, studyintro, studytext, access, language are the usual others. '
			. 'Returns the saved message with its related records.';
	}

	protected function preprocessData(array $data, ?array $row, User $actor): array
	{
		return $this->msgPreprocess($data, $row);
	}

	protected function afterValidate(array $valid, array $data, ?array $row, User $actor): array
	{
		return $this->msgAfterValidate($valid);
	}

	protected function decorateItem(array $shape, array $row, User $actor): array
	{
		return $this->msgDecorate(parent::decorateItem($shape, $row, $actor), $row, $actor);
	}
}
