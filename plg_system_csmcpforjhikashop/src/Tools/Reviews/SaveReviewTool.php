<?php
/**
 * @package     MCP for HikaShop
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\Reviews;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjhikashop\Tools\HikashopBootTrait;
use Joomla\CMS\User\User;

/** Create or change one record of HikaShop customer reviews and votes (HikaShop → Customers → Votes). */
final class SaveReviewTool extends AbstractTool
{
	use HikashopBootTrait;

	public function getName(): string { return 'save_hikashop_review'; }

	public function getDescription(): string
	{
		return 'Create or change one record of HikaShop customer reviews and votes (HikaShop → Customers → Votes). E-mail and IP show only to accounts that may manage users through HikaShop\'s own save, so its checks and plugins run. Only the columns you give change. To moderate: vote_published 1 / 0. You can also edit vote_comment, vote_rating, vote_answer (the shop\'s reply).';
	}

	public function getInputSchema(): array { return $this->hkSaveSchema('vote', 'To moderate: vote_published 1 / 0. You can also edit vote_comment, vote_rating, vote_answer (the shop\'s reply).'); }

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		return $this->hkGenericSave('vote', $arguments, $actor);
	}
}
