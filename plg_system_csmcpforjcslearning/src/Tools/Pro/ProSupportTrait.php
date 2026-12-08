<?php
/**
 * @package     MCP for CS Continuous Learning
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjcslearning\Tools\Pro;

\defined('_JEXEC') or die;

use Joomla\CMS\User\User;

/**
 * CS Continuous Learning Pro's own admin screens (com_cslearningpro 1.0.0):
 * Written Answers (essays waiting to be marked) and Link your account.
 *
 * Its dispatcher asks for core.manage on com_cslearningpro; marking asks for
 * cslearningpro.review (ReviewController::mark); the account panel asks for
 * core.admin (AccountLinkHelper::canManage). core.admin passes everything, as
 * in Joomla.
 */
trait ProSupportTrait
{
	private const CSLP_COMPONENT = 'com_cslearningpro';

	private const CSLP_ACL_LABELS = [
		'core.manage'          => 'Access Administration Interface',
		'cslearningpro.review' => 'Mark Written Answers',
		'core.admin'           => 'Configure ACL & Options',
	];

	/** Refuse unless Pro's component is installed and on. */
	protected function cslRequireProComponent(string $what): void
	{
		$db      = $this->db;
		$enabled = $db->setQuery(
			$db->createQuery()
				->select($db->quoteName('enabled'))
				->from($db->quoteName('#__extensions'))
				->where($db->quoteName('type') . ' = ' . $db->quote('component'))
				->where($db->quoteName('element') . ' = ' . $db->quote(self::CSLP_COMPONENT))
		)->loadResult();

		if ($enabled === null) {
			throw new \RuntimeException($what . ' needs CS Continuous Learning Pro, whose component (com_cslearningpro) is not installed on this site. Nothing was read or changed.');
		}

		if ((int) $enabled !== 1) {
			throw new \RuntimeException($what . ' needs CS Continuous Learning Pro\'s component (com_cslearningpro), which is switched off in System → Manage → Extensions. Nothing was read or changed.');
		}
	}

	/**
	 * Every action must pass on com_cslearningpro (core.admin always does), after
	 * Pro's own core.manage. Pro's screens ask for nothing on com_cslearning, so
	 * neither do these tools.
	 */
	protected function cslRequireProAccess(User $actor, string ...$actions): void
	{
		if ($actor->guest || (int) $actor->id === 0) {
			throw new \RuntimeException('CS Continuous Learning Pro tools require an authenticated user.');
		}

		$where = ' (the Permissions tab in CS Continuous Learning Pro\'s Options, or System → Global Configuration → Permissions). Nothing was read or changed.';

		foreach (array_merge(['core.manage'], $actions) as $action) {
			if (!$actor->authorise($action, self::CSLP_COMPONENT) && !$actor->authorise('core.admin', self::CSLP_COMPONENT)) {
				throw new \RuntimeException('You need \'' . (self::CSLP_ACL_LABELS[$action] ?? $action) . '\' (' . $action
					. ') permission on CS Continuous Learning Pro to do this' . $where);
			}
		}
	}

	/** May the actor mark written answers (Pro's Mark buttons)? */
	protected function cslCanReview(User $actor): bool
	{
		return $actor->authorise('cslearningpro.review', self::CSLP_COMPONENT) || $actor->authorise('core.admin', self::CSLP_COMPONENT);
	}

	/** The store's message as text, with a transport failure's details (proxy host, TLS) replaced by a plain sentence. */
	protected function cslStoreText(string $message): string
	{
		if (preg_match('/curl|ssl|tls|timed? ?out|connection|resolve|proxy|socket|http error|stream/i', $message)) {
			return 'cybersalt.com could not be reached from this site. Try again later; if it keeps failing, the site\'s host may block outgoing connections.';
		}

		return $message;
	}

	/** Pro's AccountLinkHelper class, or null when this Pro has none. */
	protected function cslProAccountHelper(): ?string
	{
		try {
			$this->bootComponent(self::CSLP_COMPONENT);
		} catch (\Throwable $e) {
			return null;
		}

		$helper = '\\CSLearning\\Component\\CSLearningPro\\Administrator\\Helper\\AccountLinkHelper';

		return class_exists($helper) && method_exists($helper, 'read') ? $helper : null;
	}

	/**
	 * The "Link your account" panel's state. The installation id and email hash
	 * are never returned: together they are this site's download key for Pro.
	 * The email only goes to someone who may manage the link (core.admin).
	 *
	 * @return array<string,mixed>
	 */
	protected function cslProAccountState(User $actor): array
	{
		$helper = $this->cslProAccountHelper();

		if ($helper === null) {
			return ['available' => false, 'note' => 'This CS Continuous Learning Pro has no "Link your account" panel.'];
		}

		$account = $helper::read();
		$linked  = $account['installation_id'] !== '' && $account['email_hash'] !== '';
		$text    = static fn (string $s): string => mb_substr(trim(strip_tags($s)), 0, 500);
		$url     = static fn (string $u): string => preg_match('#^https?://[^\s"\'<>]+$#i', $u) ? $u : '';

		return [
			'available'         => true,
			'linked'            => $linked,
			'status'            => $linked ? ($account['status'] ?: 'denied') : 'unlinked',
			'email'             => $actor->authorise('core.admin', self::CSLP_COMPONENT) ? $account['email'] : '(hidden: needs Configure ACL & Options on CS Continuous Learning Pro)',
			'message'           => $this->cslStoreText($text($account['message'])),
			'package_title'     => $text($account['package_title']),
			'renewal_url'       => $url($account['renewal_url']),
			'signup_url'        => $url($account['signup_url']),
			'last_verified_utc' => $account['last_verified'] > 0 ? gmdate('Y-m-d H:i:s', $account['last_verified']) : null,
		];
	}
}
