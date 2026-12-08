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
use Kunena\Forum\Libraries\Log\KunenaLog;
use Kunena\Forum\Libraries\User\KunenaUserHelper;

/**
 * Kunena's profile form (admin UserController::saveInternal() / site
 * UserController::saveProfile()): the Kunena profile fields, saved through
 * KunenaUser::save(). Joomla account fields (name, email, password, groups)
 * are core MCP for J's update_user.
 */
final class UpdateUserTool extends AbstractTool
{
	use KunenaBootTrait;

	private const FIELDS = [
		'signature'     => 'signature',
		'personal_text' => 'personalText',
		'location'      => 'location',
		'website_name'  => 'websitename',
		'website_url'   => 'websiteurl',
		'gender'        => 'gender',
		'birthdate'     => 'birthdate',
		'rank'          => 'rank',
		'hide_email'    => 'hideEmail',
		'show_online'   => 'showOnline',
		'can_subscribe' => 'canSubscribe',
		'view'          => 'view',
		'status'        => 'status',
		'status_text'   => 'status_text',
	];

	public function getName(): string { return 'update_kunena_user'; }

	public function getDescription(): string
	{
		return 'Change a member\'s Kunena profile through Kunena\'s own user class: signature, personal text, location, website, '
			. 'gender, birthdate, special rank (a rank id from list_kunena_ranks, 0 = rank by post count), hide email, show '
			. 'online, may subscribe, layout, status and status text. Only fields given change. Your own profile (except the '
			. 'rank, and with Kunena\'s signature rules), or anyone\'s with Kunena admin rights (a Super User\'s only by a Super '
			. 'User). Joomla account fields are core\'s update_user.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'id'            => ['type' => 'integer', 'description' => 'Joomla user id.'],
				'signature'     => ['type' => 'string', 'description' => 'BBCode.'],
				'personal_text' => ['type' => 'string'],
				'location'      => ['type' => 'string', 'description' => 'Max 50.'],
				'website_name'  => ['type' => 'string', 'description' => 'Max 50.'],
				'website_url'   => ['type' => 'string', 'description' => 'Max 50.'],
				'gender'        => ['type' => 'integer', 'description' => '0 unknown, 1 male, 2 female.'],
				'birthdate'     => ['type' => 'string', 'description' => 'YYYY-MM-DD.'],
				'rank'          => ['type' => 'integer', 'description' => 'Special rank id; 0 = by post count.'],
				'hide_email'    => ['type' => 'boolean'],
				'show_online'   => ['type' => 'boolean'],
				'can_subscribe' => ['type' => 'integer', 'description' => '-1 forum default, 0 no, 1 yes.'],
				'view'          => ['type' => 'string', 'description' => 'Topic layout: flat, threaded, indented or "" for default.'],
				'status'        => ['type' => 'integer', 'description' => '0 online, 1 away, 2 busy, 3 invisible.'],
				'status_text'   => ['type' => 'string'],
			],
			'required'             => ['id'],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$this->kuInstalled()) {
			return $this->kuNotInstalledError();
		}

		$this->kuRequireUser($actor);

		$id = $this->requirePositiveInt($arguments, 'id');

		$self = $id === (int) $actor->id;

		if (!$self) {
			$this->kuRequireManage($actor, 'core.edit');
			$this->requireCanEditTargetUser($actor, $id);
		} elseif (\array_key_exists('rank', $arguments)) {
			// Kunena's own profile form has no rank field: a special rank is set by its administrators.
			$this->kuRequireManage($actor, 'core.edit');
		}

		$changes = [];

		foreach (self::FIELDS as $arg => $prop) {
			if (!\array_key_exists($arg, $arguments)) {
				continue;
			}

			$value = $arguments[$arg];
			$value = \is_bool($value) ? (int) $value : $value;

			if (\in_array($arg, ['location', 'website_name', 'website_url'], true) && mb_strlen((string) $value) > 50) {
				throw new \InvalidArgumentException($arg . ' holds at most 50 characters. Nothing was saved.');
			}

			if ($arg === 'birthdate' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $value)) {
				throw new \InvalidArgumentException('birthdate must be YYYY-MM-DD. Nothing was saved.');
			}

			if ($arg === 'rank' && (int) $value > 0 && !$this->kuCount('kunena_ranks', 'rankId = ' . (int) $value . ' AND rankSpecial = 1')) {
				throw new \InvalidArgumentException('rank ' . (int) $value . ' is not a special rank (list_kunena_ranks). Nothing was saved.');
			}

			$changes[$prop] = $value;
		}

		if ($changes === []) {
			throw new \InvalidArgumentException('Nothing to change.');
		}

		$this->kuRun($actor, function () use ($id, $changes, $self): void {
			$user = KunenaUserHelper::get($id, true);

			// The rules Kunena's own profile form applies to a member's signature.
			if ($self && isset($changes['signature']) && (string) $changes['signature'] !== (string) $user->signature) {
				if (!$this->kuSetting('signature', 1)) {
					throw new \InvalidArgumentException('Signatures are switched off in Kunena\'s settings, so its profile form would not save one. Nothing was saved.');
				}

				if (!$this->kuMe()->checkUserAllowedLinksImages() && preg_match('/\[(url|img)[=\]]|https?:\/\/|www\./i', (string) $changes['signature'])) {
					throw new \InvalidArgumentException('Kunena does not allow this account to use links or images yet (too few posts); its profile form would strip them. Nothing was saved.');
				}
			}

			foreach ($changes as $prop => $value) {
				$user->{$prop} = $value;
			}

			$user->save();

			if ((int) $this->kuMe()->userid !== $id) {
				$this->kuLog(KunenaLog::TYPE_MODERATION, KunenaLog::LOG_USER_EDIT, ['changes' => array_keys($changes)], null, null, $user);
			}
		});

		$row = $this->db->setQuery('SELECT * FROM ' . $this->db->quoteName('#__kunena_users') . ' WHERE userid = ' . $id)->loadAssoc() ?: [];
		$bad = [];

		foreach ($changes as $prop => $value) {
			if ((string) ($row[$prop] ?? '') !== (string) $value) {
				$bad[] = $prop;
			}
		}

		unset($row['socials']);

		return ToolResult::json(['ok' => $bad === [], 'user_id' => $id, 'changed' => array_keys($changes), 'not_saved' => $bad, 'kunena_profile' => $row], $bad !== []);
	}
}
