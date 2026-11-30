<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\MediaFiles;

\defined('_JEXEC') or die;

use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records\UpdateRecordBase;
use Joomla\CMS\User\User;

final class UpdateMediaFileTool extends UpdateRecordBase
{
	use MediaFileSupportTrait;

	public function getName(): string { return 'update_proclaim_media_file'; }

	protected function type(): string { return 'mediafile'; }

	protected function extraDescription(): string
	{
		return ' Media settings live in params (an object patch: only the keys you pass change), e.g. params.filename, '
			. 'params.mime_type, params.player. podcast_id: podcast ids as a list or "1,2". createdate is stored exactly as '
			. 'sent. Leaving playlist_id out keeps the file\'s playlists; passing it replaces them. Chapters, captions and '
			. 'protected storage have their own tools (set_proclaim_media_file_chapters, set_proclaim_media_file_captions, '
			. 'set_proclaim_media_file_protection).';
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
