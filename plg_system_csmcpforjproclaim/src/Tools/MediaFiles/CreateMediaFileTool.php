<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\MediaFiles;

\defined('_JEXEC') or die;

use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records\CreateRecordBase;
use Joomla\CMS\User\User;

final class CreateMediaFileTool extends CreateRecordBase
{
	use MediaFileSupportTrait;

	public function getName(): string { return 'create_proclaim_media_file'; }

	protected function type(): string { return 'mediafile'; }

	protected function extraDescription(): string
	{
		return ' Required: study_id (the message) and server_id (list_proclaim_servers; Proclaim refuses a new file on a '
			. 'legacy server). The file itself goes in params.filename (a path on a local server, or the video/audio URL), '
			. 'with the server type\'s other params (mime_type, size, media_hours/minutes/seconds, player, popup...). '
			. 'Proclaim normalises the URL and detects size, type and duration where the server can. podcast_id: podcast '
			. 'ids as a list or "1,2". createdate is stored exactly as sent (no timezone shift). playlist_id: playlist ids.';
	}

	protected function preprocessData(array $data, ?array $row, User $actor): array
	{
		return $this->mfPreprocess($data, $row, $actor);
	}

	protected function afterValidate(array $valid, array $data, ?array $row, User $actor): array
	{
		return $this->mfAfterValidate($valid);
	}

	protected function decorateItem(array $shape, array $row, User $actor): array
	{
		return $this->mfDecorate(parent::decorateItem($shape, $row, $actor), $row, $actor);
	}
}
