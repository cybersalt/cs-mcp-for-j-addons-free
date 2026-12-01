<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Servers;

\defined('_JEXEC') or die;

use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records\CreateRecordBase;
use Joomla\CMS\User\User;

/**
 * Creates a server of one type. Proclaim's form shows the type's own params and
 * media fields once a type is picked (CwmserverController::setType()/typeFields());
 * here the type is a field and its params are checked against that type.
 */
final class CreateServerTool extends CreateRecordBase
{
	use ServerToolTrait;

	public function getName(): string { return 'create_proclaim_server'; }

	protected function type(): string { return 'server'; }

	protected function extraDescription(): string
	{
		return ' Required: server_name and type (a key from list_proclaim_server_types; "legacy" cannot be chosen). params and media take '
			. 'that type\'s fields only (list_proclaim_server_types shows them). Credential fields (API keys, client ids and secrets, tokens) '
			. 'can be set by Super Users only. YouTube OAuth is connected afterwards in a browser (get_proclaim_server gives the link).';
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
