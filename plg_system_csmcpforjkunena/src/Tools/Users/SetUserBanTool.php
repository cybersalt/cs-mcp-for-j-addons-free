<?php
/**
 * @package     MCP for Kunena
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjkunena\Tools\Users;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjkunena\Tools\KunenaBootTrait;
use Joomla\CMS\User\User;
use Joomla\CMS\User\UserHelper;
use Kunena\Forum\Libraries\Forum\KunenaForum;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Log\KunenaLog;
use Kunena\Forum\Libraries\User\KunenaBan;

/**
 * Kunena's moderator Ban form (site UserController::ban()): KunenaBan::canBan()
 * (a moderator; never yourself, an administrator, or a moderator unless you are
 * an administrator), ban() / unBan() / setExpiration(), save(), the moderation
 * log, and the optional clean-ups (trash the user's posts, clear signature).
 *
 * Deliberately different from Kunena's form: it reports the user to
 * stopforumspam.com on every new ban and mails the user when
 * sendMailUserBanned is on. Here neither happens unless asked
 * (report_to_stopforumspam is not offered at all: it posts the user's name,
 * email and IP to an outside service; Kunena's form remains for that).
 */
final class SetUserBanTool extends AbstractTool
{
	use KunenaBootTrait;

	public function getName(): string { return 'set_kunena_user_ban'; }

	public function getDescription(): string
	{
		return 'Ban or unban a forum member with Kunena\'s own ban class: "ban" (may read, may not post) or "block" (also logged out '
			. 'and cannot sign in), with expiry (empty = forever), public and private reasons and a comment; "unban" ends it. '
			. 'Optional: trash all their posts, clear their signature. Kunena\'s rules: moderators only, never administrators. '
			. 'Sends NO mail unless notify: true (Kunena\'s ban/unban mail, when its sendMailUserBanned setting is on).';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'user_id'         => ['type' => 'integer'],
				'action'          => ['type' => 'string', 'enum' => ['ban', 'block', 'unban']],
				'expiration'      => ['type' => 'string', 'description' => 'YYYY-MM-DD HH:MM:SS (UTC); empty = never.'],
				'reason_public'   => ['type' => 'string', 'description' => 'Shown to the user.'],
				'reason_private'  => ['type' => 'string', 'description' => 'Moderators only.'],
				'comment'         => ['type' => 'string'],
				'ip'              => ['type' => 'string', 'description' => 'Also record this IP with the ban.'],
				'trash_posts'     => ['type' => 'boolean', 'description' => 'Trash (restorably) every post by this user.'],
				'clear_signature' => ['type' => 'boolean'],
				'notify'          => ['type' => 'boolean', 'description' => 'Default false. True: Kunena\'s ban/unban mail to the user (if sendMailUserBanned is on).'],
			],
			'required'             => ['user_id', 'action'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->kuInstalled()) {
			return $this->kuNotInstalledError();
		}

		$this->kuRequireUser($actor);

		$userId = $this->requirePositiveInt($arguments, 'user_id');
		$action = (string) ($arguments['action'] ?? '');

		if (!\in_array($action, ['ban', 'block', 'unban'], true)) {
			throw new \InvalidArgumentException('action must be ban, block or unban.');
		}

		$this->requireCanEditTargetUser($actor, $userId);

		if (($arguments['ip'] ?? '') !== '' && filter_var((string) $arguments['ip'], FILTER_VALIDATE_IP) === false) {
			throw new \InvalidArgumentException('ip is not an IPv4 or IPv6 address. Nothing was changed.');
		}

		$result = $this->kuRun($actor, function () use ($arguments, $userId, $action): array {
			$user = $this->kuMember($userId);

			if (!$user) {
				return ['error' => 'No user with id ' . $userId . '.'];
			}

			$ban = KunenaBan::getInstanceByUserid($userId, true);
			$ban->canBan();

			$expiration = trim((string) ($arguments['expiration'] ?? ''));
			$comment    = (string) ($arguments['comment'] ?? '');
			$level      = $action === 'block' ? 1 : 0;
			$extra      = [];

			if ($action === 'unban') {
				if (!$ban->id || !$ban->isEnabled()) {
					return ['note' => 'This user has no active ban.', 'active' => false];
				}

				$ban->unBan($comment);
			} elseif (!$ban->id) {
				$ban->ban($userId, (string) ($arguments['ip'] ?? ''), $level, $expiration, (string) ($arguments['reason_private'] ?? ''), (string) ($arguments['reason_public'] ?? ''), $comment);
			} else {
				$ban->blocked = $level;
				$ban->setExpiration($expiration, $comment);
				$ban->setReason($arguments['reason_public'] ?? null, $arguments['reason_private'] ?? null);
			}

			// save() also writes the member's banned date and Joomla block. Not
			// KunenaUserHelper::recountBanned(): in Kunena 7.1.1 its subquery has
			// no SELECT, so it fails on every database.
			$ban->save();

			if ($action === 'block' && $ban->isEnabled()) {
				// Sign the member out everywhere (site and administrator), not only
				// the administrator client this code runs in.
				UserHelper::destroyUserSessions($userId);
				$extra['sessions_ended'] = true;
			}

			$log = $action === 'unban'
				? ($level ? KunenaLog::LOG_USER_UNBLOCK : KunenaLog::LOG_USER_UNBAN)
				: ($level ? KunenaLog::LOG_USER_BLOCK : KunenaLog::LOG_USER_BAN);
			$this->kuLog(KunenaLog::TYPE_MODERATION, $log, ['expiration' => $action === 'unban' ? 'NOW' : $expiration, 'reason_private' => $arguments['reason_private'] ?? '', 'reason_public' => $arguments['reason_public'] ?? '', 'comment' => $comment], null, null, $user);

			if (!empty($arguments['clear_signature'])) {
				$user->signature = '';
				$user->save();
				$extra['signature_cleared'] = true;
			}

			if (!empty($arguments['trash_posts'])) {
				[, $messages] = KunenaMessageHelper::getLatestMessages(false, 0, 0, ['starttime' => '-1', 'nolimit' => -1, 'user' => $userId]);
				$n            = 0;
				$discuss      = $this->kuDiscussMap();

				foreach ($messages as $mes) {
					if (isset($discuss[(int) $mes->thread]) && (int) $mes->getTopic()->first_post_id === (int) $mes->id) {
						continue;
					}

					$mes->publish(KunenaForum::DELETED);
					$n++;
				}

				$extra['posts_trashed'] = $n;
			}

			if (($arguments['notify'] ?? false) === true && $this->kuSetting('sendMailUserBanned', 0)) {
				$mail = \Joomla\CMS\Factory::getContainer()->get(\Joomla\CMS\Mail\MailerFactoryInterface::class)->createMailer();
				$mail->setSubject(\Joomla\CMS\Language\Text::_($ban->isEnabled() ? 'COM_KUNENA_USER_BANNED_MAIL_TITLE' : 'COM_KUNENA_USER_UNBANNED_MAIL_TITLE'));
				$mail->setSender([$this->kuConfig()->email, $this->kuSetting('emailSenderName', '') ?: $this->kuSetting('boardTitle', '')]);
				$mail->setBody((string) $this->kuSetting($ban->isEnabled() ? 'mailBodyUserBanned' : 'mailBodyUserUnBanned', ''));
				\Kunena\Forum\Libraries\Email\KunenaEmail::send($mail, [$user->email]);
				$extra['mail'] = 'sent the ban/unban mail to the user';
			} else {
				$extra['mail'] = 'none sent';
			}

			$this->kuClearCache();

			return ['ban_id' => (int) $ban->id, 'active' => $ban->isEnabled(), 'expiration' => (string) $ban->expiration] + $extra;
		});

		if (isset($result['error'])) {
			return ToolResult::json(['ok' => false] + $result, true);
		}

		$ok = $action === 'unban' ? empty($result['active']) : !empty($result['active']);

		return ToolResult::json(['ok' => $ok, 'user_id' => $userId, 'action' => $action] + $result, !$ok);
	}
}
