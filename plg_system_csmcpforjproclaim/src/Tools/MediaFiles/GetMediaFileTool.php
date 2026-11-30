<?php
/**
 * @package     MCP for Proclaim
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\MediaFiles;

\defined('_JEXEC') or die;

use Cybersalt\Plugin\System\Csmcpforjproclaim\Tools\Records\GetRecordBase;
use Joomla\CMS\User\User;

final class GetMediaFileTool extends GetRecordBase
{
	use MediaFileSupportTrait;

	public function getName(): string { return 'get_proclaim_media_file'; }

	protected function type(): string { return 'mediafile'; }

	protected function extraDescription(): string
	{
		return ', with its server name and type, the message it belongs to (title, site URL), the file name or URL, its '
			. 'media params (secrets hidden), podcasts, playlists, whether it is in protected storage (or why it cannot be), '
			. 'chapters and subtitle tracks. Next: update_proclaim_media_file, set_proclaim_media_file_chapters, '
			. 'get_proclaim_media_file_captions, set_proclaim_media_file_protection';
	}

	protected function decorateItem(array $shape, array $row, User $actor): array
	{
		return $this->mfDecorate(parent::decorateItem($shape, $row, $actor), $row, $actor);
	}
}
