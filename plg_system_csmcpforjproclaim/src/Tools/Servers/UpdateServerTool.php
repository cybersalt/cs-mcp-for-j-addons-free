<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Servers;

\defined('_JEXEC') or die;

use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records\UpdateRecordBase;
use Joomla\CMS\User\User;

/** Changes a server; params and media are patches checked against the server's (new) type. */
final class UpdateServerTool extends UpdateRecordBase
{
	use ServerToolTrait;

	public function getName(): string { return 'update_proclaim_server'; }

	protected function type(): string { return 'server'; }

	protected function extraDescription(): string
	{
		return ' params and media are patches: only the keys you pass change (null removes one). Keys must be fields of the server\'s type '
			. '(list_proclaim_server_types). Credential fields are for Super Users only; get_proclaim_server shows them as "set"/"not set", so '
			. 'leave a credential out to keep it. Changing type drops the old type\'s settings, as Proclaim\'s form does. Proclaim refuses to '
			. 'save a server that is unpublished or trashed while media files still use it.';
	}

	protected function preprocessData(array $data, ?array $row, User $actor): array
	{
		return $this->svPrepareWrite($data, $row, $actor);
	}

	/** The type's filtered params/media, not the server form's catch-all params/media fields. */
	protected function afterValidate(array $valid, array $data, ?array $row, User $actor): array
	{
		$valid['params'] = $data['params'];
		$valid['media']  = $data['media'];

		return $valid;
	}

	protected function decorateItem(array $shape, array $row, User $actor): array
	{
		return $this->svDecorate(parent::decorateItem($shape, $row, $actor), $row, $actor);
	}
}
