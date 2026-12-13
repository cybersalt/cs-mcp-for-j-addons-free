<?php
/**
 * @package     MCP for AcyMailing
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjacymailingfree\Tools\Sending;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjacymailingfree\Tools\AcymailingBootTrait;
use Joomla\CMS\User\User;

/**
 * queue_acym_campaign's dry run as a read-only tool. queue_acym_campaign is a
 * restricted tool on MCP for J 2.17.0+ ("Send mass mail"), and a restricted
 * tool is refused as a whole, dry run included; this keeps the preview
 * available to anyone who may see the campaign.
 */
final class PreviewCampaignSendTool extends AbstractTool
{
	use AcymailingBootTrait;

	public function getName(): string { return 'preview_acym_campaign_send'; }

	public function getDescription(): string
	{
		return 'Read-only preview of sending a DRAFT AcyMailing campaign: the deduplicated recipient count (the number '
			. 'queue_acym_campaign\'s expected_recipients must match), the per-list breakdown, the envelope (From, '
			. 'Reply-To, bounce address and any BCC, which gets a copy of every personalised email) and what processes '
			. 'the queue on this edition. Sends nothing. Refuses the same campaigns queue_acym_campaign refuses (not a '
			. 'send-now draft, no body, no lists, segment / A/B / resend parameters).';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'required'   => ['campaign_id'],
			'properties' => [
				'campaign_id' => ['type' => 'integer', 'minimum' => 1],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->acyRequire($actor, 'campaigns');

		if ($this->acyAdminBase() === null) {
			return $this->notInstalledError();
		}
		if (!$this->ensureAcyLoaded()) {
			return ToolResult::error('Could not load the AcyMailing framework.');
		}

		$cid  = $this->requirePositiveInt($arguments, 'campaign_id');
		$plan = $this->acyQueuePlan($cid, true);
		if (isset($plan['error'])) {
			return ToolResult::error($plan['error']);
		}

		$tool = $plan['campaign']['sending_type'] === 'scheduled' ? 'schedule_acym_campaign (MCP for AcyMailing Pro)' : 'queue_acym_campaign';

		return ToolResult::json(['ok' => true, 'dry_run' => true, 'queued' => 0] + $plan['summary'] + [
			'to_send' => $tool . ' with campaign_id ' . $cid . ', dry_run: false, confirm: true, expected_recipients: '
				. $plan['reach']['distinct_recipients'] . (trim((string) ($plan['mail']['bcc'] ?? '')) !== '' ? ', allow_bcc: true' : '')
				. ' (a restricted tool: "Send mass mail" must be switched on in MCP for J\'s Options).',
		]);
	}
}
