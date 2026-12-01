<?php
/**
 * @package     MCP for Cybersalt Release Manager
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjreleasemanager\Tools\Dashboard;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjreleasemanager\Tools\ReleaseManagerTrait;
use Joomla\CMS\User\User;

/**
 * The Dashboard's "Link your account" panel: link this store's Release
 * Manager to a cybersalt.com account for its own updates, re-check it, or
 * unlink it. Goes through Release Manager's AccountLinkHelper, the code the
 * panel's buttons run, and needs what they need: core.admin on the component.
 */
final class SetReleaseManagerAccountLinkTool extends AbstractTool
{
	use ReleaseManagerTrait;

	public function getName(): string { return 'set_release_manager_account_link'; }

	public function getDescription(): string
	{
		return 'The Dashboard\'s "Link your account" panel, which gives this store\'s own Release Manager its updates from cybersalt.com. '
			. 'action "link" links it to the email of a cybersalt.com account that has Release Manager (email required); "refresh" asks '
			. 'cybersalt.com again now; "unlink" (needs confirm:true) forgets the link on this site, so Release Manager\'s own updates stop until it is linked again. Contacts cybersalt.com for link and refresh. '
			. 'Needs Release Manager\'s Configure ACL & Options permission (core.admin), as the panel\'s buttons do. Returns the panel\'s new state.';
	}

	public function getInputSchema(): array
	{
		return [
			'type' => 'object',
			'required' => ['action'],
			'properties' => [
				'action' => ['type' => 'string', 'enum' => ['link', 'refresh', 'unlink']],
				'email'   => ['type' => 'string', 'description' => 'For "link": the cybersalt.com account email.'],
				'confirm' => ['type' => 'boolean', 'description' => 'Needed for "unlink".'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => true]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		// The panel's buttons need core.admin (DashboardController::requireAdmin()).
		if ($refusal = $this->requireReleaseManager($actor, 'core.admin')) {
			return $refusal;
		}

		$helper = $this->csrmAccountLinkHelper();

		if ($helper === null) {
			return ToolResult::error('This Release Manager has no "Link your account" panel yet: update Release Manager.');
		}

		$action = (string) ($arguments['action'] ?? '');

		switch ($action) {
			case 'link':
				$email = strtolower(trim((string) ($arguments['email'] ?? '')));

				if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
					return ToolResult::error('action "link" needs a valid email.');
				}

				$result = $helper::link($email);

				return ToolResult::json([
					'ok'            => $result['state'] === 'active',
					'state'         => $result['state'],
					// The store's own text: kept as plain text, as the panel escapes it.
					'store_message' => $this->csrmCleanText($result['message']),
					'account_link'  => $this->csrmAccountLinkState(),
				], $result['state'] !== 'active');

			case 'refresh':
				$state = $helper::refresh();

				if ($state === '') {
					return ToolResult::error('Release Manager is not linked to an account yet: use action "link" first.');
				}

				return ToolResult::json(['ok' => $state === 'active', 'state' => $state, 'account_link' => $this->csrmAccountLinkState()], $state !== 'active');

			case 'unlink':
				// Unlinking drops this store's own download key: Release Manager's updates stop until it is linked again.
				if (empty($arguments['confirm'])) {
					return ToolResult::error('action "unlink" stops this store getting Release Manager updates until it is linked again. Send confirm:true to unlink.');
				}

				$helper::unlink();

				return ToolResult::json(['ok' => true, 'state' => 'unlinked', 'account_link' => $this->csrmAccountLinkState()]);
		}

		return ToolResult::error('action must be "link", "refresh" or "unlink".');
	}
}
