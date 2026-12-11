<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Badges;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Joomla\CMS\User\User;

/** Create or change one record of HikaShop product badges (an image shown on matching products; HikaShop → Marketing → Badges) through HikaShop's own save, so its checks and plugins run. */
final class SaveBadgeTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'save_hikashop_badge'; }

	public function getDescription(): string
	{
		return 'Create or change one record of HikaShop product badges (an image shown on matching products; HikaShop → Marketing → Badges) through HikaShop\'s own save, so its checks and plugins run. Only the columns you give change. Columns: badge_name, badge_image (file name in HikaShop\'s upload folder), badge_product_id / badge_category_id (comma lists), badge_position, badge_size, badge_start / badge_end (unix), badge_published.';
	}

	public function getInputSchema(): array { return $this->hkSaveSchema('badge', 'Columns: badge_name, badge_image (file name in HikaShop\'s upload folder), badge_product_id / badge_category_id (comma lists), badge_position, badge_size, badge_start / badge_end (unix), badge_published.'); }

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		return $this->hkGenericSave('badge', $arguments, $actor);
	}
}
