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
 * The one tool here that starts a real mailing: CampaignClass::send(), the
 * exact call behind the admin "Send" / "Add to queue" button
 * (Controllers/Campaigns/Actions.php::addQueue()).
 *
 * send() does not deliver anything itself. It INSERT IGNOREs one queue row per
 * eligible subscriber (the queue's PK collapses people on several lists to one
 * row), marks the campaign sent, and writes the mail_stat row. Delivery is then
 * whatever processes the queue: on Starter, an administrator keeping the
 * AcyMailing queue page open; on Essential/Enterprise, AcyMailing's cron.
 *
 * Rails: on MCP for J 2.17.0+ this is a restricted tool ("Send mass mail",
 * switched on by a person in Options, plus the "Use restricted tools"
 * permission); preview_acym_campaign_send gives the same dry run without it.
 * dry_run defaults to TRUE; a real queue needs dry_run: false AND confirm: true
 * AND expected_recipients equal to the live deduplicated count, so an approval
 * given for 12 people cannot silently become 1,200 because a list changed in
 * between. A mail with a BCC also needs allow_bcc: true.
 * cancel_acym_campaign_sending undoes a queue that has not been processed yet.
 */
final class QueueCampaignTool extends AbstractTool
{
	use AcymailingBootTrait;

	public function getName(): string { return 'queue_acym_campaign'; }

	public function getDescription(): string
	{
		return 'Queue a DRAFT AcyMailing campaign for sending to its lists via the vendor\'s CampaignClass::send() '
			. '(the admin Send button). Restricted tool: needs "Send mass mail" switched on in MCP for J\'s Options '
			. '(use preview_acym_campaign_send for the dry run without it). DRY RUN BY DEFAULT: returns the deduplicated '
			. 'recipient count, the per-list breakdown, the envelope (From, Reply-To, bounce address, BCC) and what will '
			. 'process the queue on this edition. To really queue: dry_run: false, confirm: true and expected_recipients '
			. 'set to the dry run\'s distinct_recipients (refused if the live count differs); a mail with a BCC also needs '
			. 'allow_bcc: true. Queueing is the irreversible-in-practice step: on Starter the emails go out when an admin '
			. 'processes the queue page, on Essential/Enterprise the cron sends them automatically. Recipients are '
			. 'active subscribers of the lists (confirmed ones only when require_confirmation is on), one email per '
			. 'person however many lists they are on. Only drafts with sending type "now" are accepted - scheduled '
			. 'sending is an Essential feature in the Pro add-on.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'required'   => ['campaign_id'],
			'properties' => [
				'campaign_id'         => ['type' => 'integer', 'minimum' => 1],
				'dry_run'             => ['type' => 'boolean', 'description' => 'Default TRUE.'],
				'confirm'             => ['type' => 'boolean'],
				'expected_recipients' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Must equal the dry run\'s distinct_recipients.'],
				'allow_bcc'           => ['type' => 'boolean', 'description' => 'Required when the mail has a BCC address (shown in the dry run\'s envelope).'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	/** MCP for J 2.17.0+: "Send mass mail" in Options → Restricted tools. Older cores ignore it. */
	public function requiresPrivilege(): ?string { return 'mass_mail'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => false, 'openWorldHint' => true];
	}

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
		$plan = $this->acyQueuePlan($cid);
		if (isset($plan['error'])) {
			return ToolResult::error($plan['error']);
		}
		$mailId  = (int) $plan['campaign']['mail_id'];
		$reach   = $plan['reach'];
		$summary = $plan['summary'];
		$t       = fn (string $s): string => $this->acyQn($this->acyTable($s));

		if (($arguments['dry_run'] ?? true) !== false) {
			return ToolResult::json(['ok' => true, 'dry_run' => true, 'queued' => 0] + $summary + [
				'to_send' => 'Re-run with dry_run: false, confirm: true, expected_recipients: ' . $reach['distinct_recipients']
					. (trim((string) ($plan['mail']['bcc'] ?? '')) !== '' ? ', allow_bcc: true' : '') . '.',
			]);
		}
		if (($arguments['confirm'] ?? false) !== true) {
			return $this->acyConfirmRequired('Queueing a campaign sends real email to ' . $reach['distinct_recipients'] . ' people.');
		}
		if ((int) ($arguments['expected_recipients'] ?? 0) !== $reach['distinct_recipients']) {
			return ToolResult::error('expected_recipients (' . (int) ($arguments['expected_recipients'] ?? 0) . ') does not match the live deduplicated count (' . $reach['distinct_recipients'] . '). Review the dry run again.');
		}
		if ($reach['distinct_recipients'] === 0) {
			return ToolResult::error('No eligible recipients.');
		}
		if (trim((string) ($plan['mail']['bcc'] ?? '')) !== '' && ($arguments['allow_bcc'] ?? false) !== true) {
			return ToolResult::error('This mail sends a blind copy of every personalised email to "' . ($plan['mail']['bcc'] ?? '') . '". Nothing was queued. If that is intended, re-run with allow_bcc: true; otherwise clear the BCC in AcyMailing first.');
		}

		$class  = $this->acyCampaignClass();
		$result = $this->withSiteRoot(fn () => $class->send($cid));
		$msgs   = array_merge($this->acyCleanVendorErrors((array) $class->errors, $actor), $this->acyDrainMessages());

		$after     = $this->acyCampaignRow($cid);
		$nowQueued = $this->acyQueuedCount($mailId);
		$stat      = $this->db->setQuery('SELECT total_subscribers, sent, send_date FROM ' . $t('mail_stat') . ' WHERE mail_id = ' . $mailId)->loadAssoc();

		return ToolResult::json([
			'ok'               => $result !== false && $nowQueued > 0,
			'queued'           => $nowQueued,
			'send_returned'    => $result,
			'campaign_after'   => ['draft' => (int) $after['draft'], 'sent' => (int) $after['sent'], 'active' => (int) $after['active'], 'sending_date' => $after['sending_date']],
			'mail_stat'        => $stat,
			'vendor_messages'  => $msgs,
			'undo'             => 'cancel_acym_campaign_sending with campaign_id ' . $cid . ' removes whatever has not been sent yet.',
		] + $summary);
	}
}
