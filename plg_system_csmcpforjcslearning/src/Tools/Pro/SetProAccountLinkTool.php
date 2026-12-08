<?php
/**
 * @package     MCP for CS Continuous Learning
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcslearning\Tools\Pro;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjcslearning\Tools\CsLearningBootTrait;
use Joomla\CMS\User\User;

/**
 * CS Continuous Learning Pro's "Link your account" panel (Components → CS
 * Continuous Learning Pro → Link your account), which gives the site Pro's
 * updates from cybersalt.com.
 *
 * The panel's buttons post to AccountLinkHelper::handleRequest(), which needs
 * an administrator session and form token, so it can't be called from the API.
 * Its link / refresh / unlink steps are private in Pro 1.0.0, so they are
 * called by reflection: the same code the buttons run, behind the same check
 * (canManage(): core.admin on com_cslearningpro).
 */
final class SetProAccountLinkTool extends AbstractTool
{
	use CsLearningBootTrait;
	use ProSupportTrait;

	public function getName(): string { return 'set_cslearning_pro_account_link'; }

	public function getDescription(): string
	{
		return 'CS Continuous Learning Pro\'s "Link your account" panel, which gives this site Pro\'s updates from cybersalt.com. '
			. 'action "status" shows the link (no change); "link" links the site to the email of the cybersalt.com account that bought '
			. 'Pro (email required); "refresh" asks cybersalt.com again now; "unlink" (needs confirm:true) forgets the link on this site, '
			. 'so Pro\'s updates stop until it is linked again. link and refresh contact cybersalt.com. Needs CS Continuous Learning '
			. 'Pro\'s Configure ACL & Options permission (core.admin), as the panel does. Returns the panel\'s state.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'required'   => ['action'],
			'properties' => [
				'action'  => ['type' => 'string', 'enum' => ['status', 'link', 'refresh', 'unlink']],
				'email'   => ['type' => 'string', 'description' => 'For "link": the cybersalt.com account email.'],
				'confirm' => ['type' => 'boolean', 'description' => 'Needed for "unlink".'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => true];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		if ($error = $this->cslCheck()) {
			return $error;
		}

		$this->cslRefuseUnknownArguments($arguments, true);
		$this->cslRequireProComponent('The "Link your account" panel');
		$this->cslRequireProAccess($actor, 'core.admin');

		$helper = $this->cslProAccountHelper();

		if ($helper === null) {
			return ToolResult::error('This CS Continuous Learning Pro has no "Link your account" panel. Nothing was changed.');
		}

		$action = (string) ($arguments['action'] ?? '');

		switch ($action) {
			case 'status':
				return ToolResult::json(['ok' => true, 'account_link' => $this->cslProAccountState($actor)]);

			case 'link':
				$email = strtolower(trim((string) ($arguments['email'] ?? '')));

				if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
					return ToolResult::error('action "link" needs a valid email. Nothing was changed.');
				}

				$result = (array) $this->cslProAccountStep($helper, 'link', $email);
				$state  = (string) ($result['state'] ?? 'denied');

				// A transport failure's text (proxy host, TLS details) is the server's business, not the AI's.
				$message = $this->cslStoreText(mb_substr(trim(strip_tags((string) ($result['message'] ?? ''))), 0, 500));

				return ToolResult::json([
					'ok'            => $state === 'active',
					'state'         => $state,
					// The store's own text: kept as plain text, as the panel escapes it.
					'store_message' => $message,
					'account_link'  => $this->cslProAccountState($actor),
				], $state !== 'active');

			case 'refresh':
				$state = (string) $this->cslProAccountStep($helper, 'refresh');

				if ($state === '') {
					return ToolResult::error('CS Continuous Learning Pro is not linked to an account yet: use action "link" first.');
				}

				return ToolResult::json(['ok' => $state === 'active', 'state' => $state, 'account_link' => $this->cslProAccountState($actor)], $state !== 'active');

			case 'unlink':
				// Unlinking drops this site's download key: Pro's updates stop until it is linked again.
				if (!$this->cslBool($arguments, 'confirm', false)) {
					return ToolResult::error('action "unlink" stops this site getting CS Continuous Learning Pro updates until it is linked again. Send confirm:true to unlink. Nothing was changed.');
				}

				$this->cslProAccountStep($helper, 'unlink');

				return ToolResult::json(['ok' => true, 'state' => 'unlinked', 'account_link' => $this->cslProAccountState($actor)]);
		}

		return ToolResult::error('action must be "status", "link", "refresh" or "unlink".');
	}

	/** One of the panel's steps (private static in Pro 1.0.0, public in a later Pro). */
	private function cslProAccountStep(string $helper, string $step, string ...$args): mixed
	{
		if (!method_exists($helper, $step)) {
			throw new \RuntimeException('This CS Continuous Learning Pro\'s account panel has no "' . $step . '" step. Nothing was changed.');
		}

		$method = new \ReflectionMethod($helper, $step);

		if (!$method->isStatic() || $method->getNumberOfRequiredParameters() !== \count($args)) {
			throw new \RuntimeException('This CS Continuous Learning Pro\'s account panel works differently from the one this add-on knows. Nothing was changed.');
		}

		return $method->invoke(null, ...$args);
	}
}
