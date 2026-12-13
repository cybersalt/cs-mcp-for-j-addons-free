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
 * Pause / resume a campaign's queue via QueueClass::unpauseCampaign(), the
 * method behind the Queue screen's play/pause button. "Paused" is simply
 * campaign.active = 0: the queue processors skip rows whose campaign is
 * inactive, and the rows stay put.
 */
final class SetCampaignPausedTool extends AbstractTool
{
	use AcymailingBootTrait;

	public function getName(): string { return 'set_acym_campaign_paused'; }

	public function getDescription(): string
	{
		return 'Pause (paused: true) or resume (paused: false) the queued sending of an AcyMailing campaign via '
			. 'QueueClass::unpauseCampaign(), the Queue screen\'s play/pause button. Pausing keeps the queued rows; '
			. 'nothing sends for that campaign until resumed. Resuming lets the queue processor (admin page on '
			. 'Starter, cron on Essential+) continue sending, so it requires confirm: true and, on MCP for J 2.17.0+, '
			. '"Send mass mail" switched on in MCP for J\'s Options. A scheduled campaign that has not fired yet cannot be '
			. 'paused (AcyMailing would still send it on its date): cancel its schedule instead.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'required'   => ['campaign_id', 'paused'],
			'properties' => [
				'campaign_id' => ['type' => 'integer', 'minimum' => 1],
				'paused'      => ['type' => 'boolean'],
				'confirm'     => ['type' => 'boolean', 'description' => 'Required to resume.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->acyRequire($actor, 'queue');

		if ($this->acyAdminBase() === null) {
			return $this->notInstalledError();
		}
		if (!$this->ensureAcyLoaded()) {
			return ToolResult::error('Could not load the AcyMailing framework.');
		}

		$cid      = $this->requirePositiveInt($arguments, 'campaign_id');
		$campaign = $this->acyCampaignRow($cid);
		if (!$campaign) {
			return ToolResult::error('No AcyMailing campaign with id ' . $cid . '.');
		}
		$paused = (bool) ($arguments['paused'] ?? true);
		$queued = $this->acyQueuedCount((int) $campaign['mail_id']);

		if ($campaign['sending_type'] === 'auto') {
			return ToolResult::error('Campaign ' . $cid . ' is an automatic campaign; its active flag means "enabled", not "paused". That is an Enterprise feature.');
		}
		// AcyMailing fires a scheduled campaign on its date whatever `active`
		// says (QueueClass::scheduleReady() checks draft, not active), so
		// "pausing" one that hasn't fired would stop nothing.
		if ($paused && $queued === 0 && $campaign['sending_type'] === 'scheduled' && (int) $campaign['draft'] === 0 && (int) $campaign['sent'] === 0) {
			return ToolResult::error('Campaign ' . $cid . ' is scheduled and has not fired yet, so there is nothing queued to pause, and pausing would not stop it firing. Use cancel_acym_campaign_schedule (MCP for AcyMailing Pro) or cancel it in AcyMailing.');
		}

		if (!$paused) {
			if (($arguments['confirm'] ?? false) !== true) {
				return $this->acyConfirmRequired('Resuming lets ' . $queued . ' queued email(s) be sent.');
			}
			// Checked on every resume, whatever the count says: a count can miss
			// rows (as it did for translations) and resuming nothing is harmless.
			if (($refusal = $this->acyMassMailRefusal($actor, 'Resuming campaign ' . $cid . ' (' . $queued . ' queued)')) !== null) {
				return ToolResult::error($refusal);
			}
		}

		(new \AcyMailing\Classes\QueueClass())->unpauseCampaign($cid, $paused ? 0 : 1);
		$msgs  = $this->acyDrainMessages();
		$after = $this->acyCampaignRow($cid);

		return ToolResult::json([
			'ok'              => (int) $after['active'] === ($paused ? 0 : 1),
			'campaign_id'     => $cid,
			'paused'          => (int) $after['active'] === 0,
			'queued_rows'     => $queued,
			'vendor_messages' => $msgs,
		]);
	}
}
