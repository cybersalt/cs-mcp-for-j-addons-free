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
		return 'Change one HikaShop customer review or vote, created by shoppers in the shop (HikaShop → Customers → Votes). E-mail and IP show only to accounts that may manage users through HikaShop\'s own save, so its checks and plugins run. Only the columns you give change. To moderate: vote_published 1 / 0. You can also edit vote_comment, vote_rating, vote_answer (the shop\'s reply).';
	}

	public function getInputSchema(): array { return $this->hkSaveSchema('vote', 'To moderate: vote_published 1 / 0. You can also edit vote_comment, vote_rating, vote_answer (the shop\'s reply).'); }

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		return $this->hkGenericSave('vote', $arguments, $actor, static function (object $obj, ?array $before): ?string {
			// HikaShop 6.8.4 class.vote save() can't create a review in the
			// administrator: without vote_id it refuses, and with vote_id 0 it saves
			// the row and then fails on the product average (it "re-saves" the old
			// product of a vote that has none). Shoppers write reviews in the shop.
			if ($before === null) {
				return 'HikaShop creates reviews only from the shop (its administrator can\'t add one). Give the id of an existing review to change or moderate it.';
			}

			// Without vote_ref_id, save() swaps in the stored row and keeps only
			// vote_published, so every other change would be dropped silently.
			// Its own edit form always posts vote_ref_id.
			if (!isset($obj->vote_ref_id)) {
				$obj->vote_ref_id = (int) $before['vote_ref_id'];
			}

			return null;
		});
	}
}
