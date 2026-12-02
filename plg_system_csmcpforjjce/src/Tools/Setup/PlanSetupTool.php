<?php
/**
 * @package     MCP for JCE
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjjce\Tools\Setup;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjjce\Tools\JceBootTrait;
use Cybersalt\Plugin\System\Csmcpforjjce\Tools\JceSafetyTrait;
use Cybersalt\Plugin\System\Csmcpforjjce\Tools\JceSettingsTrait;
use Joomla\CMS\User\User;

/**
 * Guided setup: turns "who writes, what they upload, where" into the exact
 * calls that set JCE up that way.
 *
 * It writes nothing. Applying a whole set of profiles in one call would be a
 * profile import by another name, which is the CVE-2026-48907 primitive this
 * add-on refuses to build. So the plan is a list of the ordinary field-level
 * tools, each with its arguments, and each still checks its own permission
 * and refusals when it runs. Steps the caller's account can't do are left out
 * and named, so the AI never offers what it can't carry out.
 *
 * Each new profile starts as a copy of one of JCE's own profiles, so its
 * toolbar is the vendor's, and only the upload switches are set on top.
 */
final class PlanSetupTool extends AbstractTool
{
	use JceBootTrait;
	use JceSafetyTrait;
	use JceSettingsTrait;

	/** JCE's seeded profiles to start from, best first. */
	private const BASES = [
		'simple'   => ['Blogger', 'Mobile', 'Default'],
		'standard' => ['Front End', 'Blogger', 'Default'],
		'full'     => ['Default'],
	];

	private const TOOLBAR_LABELS = ['simple' => 'Simple', 'standard' => 'Standard', 'full' => 'Full'];

	/** What each kind of upload allows. Nothing here is on the executable blocklist. */
	private const UPLOAD_TYPES = [
		'images'    => 'jpg,jpeg,png,gif,webp',
		'documents' => 'pdf,doc,docx,xls,xlsx,ppt,pptx,odt,ods,odp,rtf,txt,csv,zip',
		'media'     => 'mp4,webm,ogg,mp3,m4a,wav',
	];

	/** Upload-capable plugins and the kinds of upload each one serves. */
	private const UPLOADERS = [
		'imgmanager'      => ['images'],
		'imgmanager_ext'  => ['images'],
		'browser'         => ['documents', 'media'],
		'filemanager'     => ['documents', 'media'],
		'mediamanager'    => ['media'],
		'templatemanager' => [],
	];

	public function getName(): string { return 'plan_jce_setup'; }

	public function getDescription(): string
	{
		return 'Guided JCE setup. Call it with no arguments first: it returns the questions to ask the person '
			. '(which user groups write content, how much toolbar each needs, what they upload, front end or '
			. 'back end, whether visitors who are not logged in need an editor, and whether to limit JCE to '
			. 'those groups) along with the site\'s groups and current profiles. Ask them, then call it again '
			. 'with the answers. It returns a plan: the profiles it would create (each a copy of one of JCE\'s '
			. 'own profiles, so the toolbar is JCE\'s), the upload settings, the config changes and what they '
			. 'affect, and then the exact tool calls in order, ending with audit_jce_profiles and '
			. 'resolve_jce_profile_for to check the result. It writes NOTHING. Show the plan to the person and '
			. 'run the steps only after they confirm. Steps the connected account is not allowed to do are '
			. 'left out and listed under not_offered with the missing permission. Uploads are never planned '
			. 'for visitors who are not logged in.';
	}

	public function getInputSchema(): array
	{
		return [
			'type' => 'object',
			'properties' => [
				'editors' => [
					'type'  => 'array',
					'description' => 'One entry per user group that writes content. Groups with the same answers share one profile.',
					'items' => [
						'type' => 'object',
						'properties' => [
							'group_id' => ['type' => 'integer', 'description' => 'The user group id.'],
							'toolbar'  => ['type' => 'string', 'enum' => array_keys(self::BASES), 'description' => 'simple (text, links, lists), standard (plus tables, styles, media) or full (every button). Default standard.'],
							'uploads'  => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => array_keys(self::UPLOAD_TYPES)], 'description' => 'What they upload. [] for nothing.'],
							'where'    => ['type' => 'string', 'enum' => ['admin', 'site', 'both'], 'description' => 'admin = the back end, site = editing on the front end, both. Default both.'],
						],
						'required' => ['group_id'],
						'additionalProperties' => false,
					],
				],
				'guests_get_editor' => ['type' => 'boolean', 'description' => 'Whether visitors who are not logged in get an editor at all (for example a public submission form). Almost always false. Default false.'],
				'limit_jce_to_these_groups' => ['type' => 'boolean', 'description' => 'Set JCE\'s group whitelist to these groups plus Super Users, so no other group can ever get an editor profile. Default false.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'read'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->jceRequireRights($actor, ['core.manage', ['jce.profiles', 'jce.config']]);

		if ($this->jceAdminBase() === null) {
			return $this->jceNotInstalledError();
		}

		if (!$this->jceTableExists()) {
			return $this->jceMissingTableError();
		}

		$profileRights = $this->jceMissingRights($actor, ['jce.profiles']);
		$configRights  = array_merge(
			$this->jceMissingRights($actor, ['jce.config']),
			$this->jceMissingRights($actor, [['core.admin', 'core.options']])
		);

		if (empty($arguments['editors'])) {
			return $this->questions($profileRights, $configRights);
		}

		$profiles = $this->jceAllProfiles();
		$pro      = $this->jceIsPro();
		$catalog  = $this->jcePluginCatalog();
		$guestIds = $this->jceGuestGroupIds();
		$guests   = (bool) ($arguments['guests_get_editor'] ?? false);
		$notes    = [];

		// ------------------------------------------------------------------
		// Group the answers into profiles.
		// ------------------------------------------------------------------

		$bundles = [];

		foreach ((array) $arguments['editors'] as $editor) {
			$groupId = (int) ($editor['group_id'] ?? 0);
			$group   = $this->jceDescribeGroups([$groupId])[0] ?? null;

			if ($group === null || !$group['exists']) {
				return $this->refusal('No user group with id ' . $groupId . '. Call plan_jce_setup with no arguments for the list.');
			}

			$toolbar = (string) ($editor['toolbar'] ?? 'standard');
			$where   = (string) ($editor['where'] ?? 'both');
			$uploads = array_values(array_intersect(array_keys(self::UPLOAD_TYPES), (array) ($editor['uploads'] ?? [])));

			if (!isset(self::BASES[$toolbar]) || !\in_array($where, ['admin', 'site', 'both'], true)) {
				return $this->refusal('Group ' . $groupId . ': toolbar must be simple, standard or full, and where must be admin, site or both.');
			}

			if (\in_array($groupId, $guestIds, true)) {
				if (!$guests) {
					return $this->refusal('Group ' . $groupId . ' (' . $group['title'] . ') is the group visitors who are not '
						. 'logged in belong to. Pass guests_get_editor=true if they really should get an editor, or leave this group out.');
				}

				if ($uploads !== []) {
					$notes[] = 'Uploads were dropped for ' . $group['title'] . ': visitors who are not logged in are never '
						. 'given uploads by this plan. Anyone on the internet could use them.';
					$uploads = [];
				}
			}

			$key = $toolbar . '|' . implode(',', $uploads) . '|' . $where;

			$bundles[$key] ??= ['toolbar' => $toolbar, 'uploads' => $uploads, 'where' => $where, 'groups' => []];
			$bundles[$key]['groups'][$groupId] = $group['title'];
		}

		// ------------------------------------------------------------------
		// One profile per bundle.
		// ------------------------------------------------------------------

		$takenNames = array_map('strtolower', array_column($profiles, 'name'));
		$steps      = [];
		$proposed   = [];
		$newSteps   = [];
		$checks     = [];

		foreach ($bundles as $bundle) {
			$base = $this->pickBase($profiles, $bundle['toolbar']);

			if ($base === null) {
				return $this->refusal('There is no readable JCE profile to start from. Run repair in JCE\'s Profiles screen '
					. 'or reinstall JCE so its own profiles are back, then plan again.');
			}

			$name = $this->uniqueName(self::TOOLBAR_LABELS[$bundle['toolbar']] . ' editor: ' . implode(', ', $bundle['groups']), $takenNames);
			$takenNames[] = strtolower($name);

			// Plugins the uploads need that the starting profile lacks.
			$plugins = $base['plugins'];
			$added   = [];

			if (\in_array('images', $bundle['uploads'], true)
				&& !\in_array('imgmanager', $plugins, true) && !($pro && \in_array('imgmanager_ext', $plugins, true))) {
				$added[] = 'imgmanager';
			}

			if (array_intersect(['documents', 'media'], $bundle['uploads']) !== [] && !\in_array('browser', $plugins, true)) {
				$added[] = 'browser';
			}

			$plugins = array_values(array_unique(array_merge($plugins, $added)));

			// Upload switches for every uploader the profile ends up with.
			$set = [];

			foreach (self::UPLOADERS as $plugin => $serves) {
				if (!\in_array($plugin, $plugins, true)) {
					continue;
				}

				$kinds = array_values(array_intersect($serves, $bundle['uploads']));

				if ($kinds === []) {
					$set[$plugin . '.upload'] = '0';

					continue;
				}

				$extensions = implode(',', array_map(static fn (string $kind): string => self::UPLOAD_TYPES[$kind], $kinds));

				if (($refusal = $this->jceAssertNoExecutableExtensions($plugin . '.extensions', $extensions)) !== null) {
					return $refusal;
				}

				$set[$plugin . '.upload']     = '1';
				$set[$plugin . '.extensions'] = $extensions;
			}

			$first = \count($steps) + 1;

			$steps[] = $this->step('duplicate_jce_profile', ['id' => $base['id'], 'new_name' => $name], null,
				'Copy JCE\'s "' . $base['name'] . '" profile, so the new one starts with JCE\'s own toolbar. The copy starts unpublished.');

			$steps[] = $this->step('set_jce_profile_assignment', [
				'id'          => '<new id from step ' . $first . '>',
				'user_groups' => array_keys($bundle['groups']),
				'area'        => $bundle['where'],
			], $first, 'Give it to ' . implode(', ', $bundle['groups']) . ' (' . $this->whereLabel($bundle['where']) . ').');

			if ($added !== []) {
				$rows = $this->jceParseRows($base['rows']);

				// Buttons go on the last row; plugins without a button (browser) only join `plugins`.
				foreach ($added as $plugin) {
					if ((int) ($catalog[$plugin]['row'] ?? 0) < 1) {
						continue;
					}

					if ($rows === []) {
						$rows[] = [$plugin];
					} else {
						$rows[\count($rows) - 1][] = $plugin;
					}
				}

				$steps[] = $this->step('set_jce_profile_toolbar', [
					'id'      => '<new id from step ' . $first . '>',
					'rows'    => $rows,
					'plugins' => $plugins,
				], $first, 'Add ' . implode(', ', $added) . ', which the uploads need and "' . $base['name'] . '" doesn\'t have.');
			}

			if ($set !== []) {
				$steps[] = $this->step('set_jce_profile_params', ['id' => '<new id from step ' . $first . '>', 'set' => $set], $first,
					$bundle['uploads'] === [] ? 'Turn uploading off everywhere in this profile.' : 'Allow ' . implode(', ', $bundle['uploads'])
						. ' uploads and nothing else.');
			}

			$steps[] = $this->step('set_jce_profile_state', ['id' => '<new id from step ' . $first . '>', 'published' => true], $first, 'Publish it.');

			$newSteps[] = $first;
			$proposed[] = [
				'name'      => $name,
				'starts_as_copy_of' => ['id' => $base['id'], 'name' => $base['name']],
				'groups'    => $bundle['groups'],
				'toolbar'   => $bundle['toolbar'],
				'where'     => $this->whereLabel($bundle['where']),
				'uploads'   => $bundle['uploads'] === [] ? 'none' : array_intersect_key(self::UPLOAD_TYPES, array_flip($bundle['uploads'])),
				'plugins_added' => $added,
			];

			foreach ($set as $path => $value) {
				if (str_ends_with($path, '.extensions')) {
					$checks[] = ['profile' => $name, 'setting' => $path, 'executable_extensions' => 'none', 'warnings' => $this->jceExtensionWarnings($path, $value)];
				}
			}
		}

		// New profiles first, so an older profile for the same groups doesn't win.
		$steps[] = $this->step('reorder_jce_profiles', [
			'ids' => array_merge(array_map(static fn (int $s): string => '<new id from step ' . $s . '>', $newSteps), array_column($profiles, 'id')),
		], null, 'Put the new profiles first. JCE gives each user the first published profile that matches, so without '
			. 'this an existing profile such as "Default" would keep winning.');

		// ------------------------------------------------------------------
		// Options.
		// ------------------------------------------------------------------

		$options  = [];
		$editorGroups = array_values(array_unique(array_merge(...array_map(static fn (array $b): array => array_keys($b['groups']), array_values($bundles)))));

		if ($this->jceAllowProfileGuests() !== $guests) {
			$options['allow_profile_guests'] = $guests ? 1 : 0;
		}

		$whitelistImpact = [];

		if ((bool) ($arguments['limit_jce_to_these_groups'] ?? false)) {
			$superUsers = array_values(array_filter(
				$this->jceDescribeGroups([8]),
				static fn (array $g): bool => $g['exists']
			));
			$whitelist  = array_values(array_unique(array_merge($editorGroups, array_column($superUsers, 'id'))));
			sort($whitelist);

			$options['profile_groups_whitelist'] = $whitelist;
			$whitelistImpact = $this->jceWhitelistImpact($whitelist);
		}

		$configSteps = [];

		if ($options !== []) {
			$configSteps[] = $this->step('set_jce_config', ['options' => $options, 'dry_run' => true], null,
				'Preview the Options change first; the report lists every profile it affects.');
			$configSteps[] = $this->step('set_jce_config', ['options' => $options], null, 'Then save it.');
		}

		// ------------------------------------------------------------------
		// Checks after applying, and what this account may do.
		// ------------------------------------------------------------------

		$verify = [$this->step('audit_jce_profiles', [], null, 'Check every profile for unsafe upload settings and other problems.')];

		foreach ($editorGroups as $groupId) {
			$userId = $this->sampleUser($groupId);

			if ($userId !== null) {
				$verify[] = $this->step('resolve_jce_profile_for', ['user_id' => $userId], null,
					'Confirm a member of group ' . $groupId . ' now gets the new profile.');
			}
		}

		$offered    = [];
		$notOffered = [];

		if ($profileRights === []) {
			$offered = $steps;
		} else {
			$notOffered[] = ['steps' => 'creating and changing the profiles', 'missing_permission' => implode(' and ', $profileRights)];
		}

		if ($configSteps !== []) {
			if ($configRights === []) {
				$offered = array_merge($offered, $configSteps);
			} else {
				$notOffered[] = ['steps' => 'changing JCE\'s Options', 'missing_permission' => implode(' and ', $configRights), 'options' => $options];
			}
		}

		foreach ($offered as $i => $step) {
			$offered[$i]['step'] = $i + 1;
		}

		$response = [
			'ok'             => true,
			'writes_nothing' => true,
			'confirm_first'  => 'Show this plan to the person in plain words and run the steps only after they say yes. '
				. 'Run them in order; a step marked id_from_step needs the profile id returned by that step.',
			'profiles'       => $proposed,
			'options_changes' => $options === [] ? 'none' : $options,
			'steps'          => $offered,
			'after_applying' => $verify,
			'safety_checks'  => $checks,
			'component'      => $this->jceEditionNotice(),
		];

		if ($whitelistImpact !== []) {
			$response['whitelist_affects'] = $whitelistImpact;
		}

		if ($notOffered !== []) {
			$response['not_offered'] = $notOffered;
			$response['not_offered_note'] = 'The connected account can\'t do these, so they aren\'t in the steps. Someone with '
				. 'those JCE permissions (or a Super User) has to do them.';
		}

		if ($notes !== []) {
			$response['notes'] = $notes;
		}

		return ToolResult::json($response);
	}

	/**
	 * First call: the questions, and what the person needs to answer them.
	 *
	 * @param array<int,string> $profileRights
	 * @param array<int,string> $configRights
	 */
	private function questions(array $profileRights, array $configRights): ToolResult
	{
		$groups = $this->db->setQuery(
			$this->db->getQuery(true)
				->select([$this->db->quoteName('g.id'), $this->db->quoteName('g.title'), 'COUNT(' . $this->db->quoteName('m.user_id') . ') AS ' . $this->db->quoteName('members')])
				->from($this->db->quoteName('#__usergroups', 'g'))
				->join('LEFT', $this->db->quoteName('#__user_usergroup_map', 'm') . ' ON ' . $this->db->quoteName('m.group_id') . ' = ' . $this->db->quoteName('g.id'))
				->group([$this->db->quoteName('g.id'), $this->db->quoteName('g.title'), $this->db->quoteName('g.lft')])
				->order($this->db->quoteName('g.lft') . ' ASC')
		)->loadAssocList() ?: [];

		$current = [];

		foreach ($this->jceAllProfiles() as $profile) {
			$current[] = [
				'id'        => $profile['id'],
				'name'      => $profile['name'],
				'published' => $profile['published'],
				'groups'    => $this->jceDescribeGroups($profile['groups']),
				'where'     => $this->jceAreaLabel($profile['area']),
			];
		}

		return ToolResult::json([
			'ok'        => true,
			'questions' => [
				'Which user groups write or edit content with JCE? (group ids from user_groups below)',
				'For each group: a simple toolbar (text, links, lists), standard (also tables, styles, media) or full (every button)?',
				'For each group: what do they upload: images, documents (PDF, Office files), audio/video, or nothing?',
				'For each group: do they edit in the back end, on the front end of the site, or both?',
				'Do visitors who are NOT logged in need an editor (for example a public submission form)? Usually no.',
				'Should JCE be limited to just these groups (plus Super Users), so no other group can ever get an editor? '
					. 'Recommended on most sites; it is a defence JCE added after CVE-2026-48907.',
			],
			'then'        => 'Call plan_jce_setup again with editors (one entry per group), guests_get_editor and limit_jce_to_these_groups.',
			'user_groups' => array_map(static fn (array $g): array => ['id' => (int) $g['id'], 'title' => (string) $g['title'], 'members' => (int) $g['members']], $groups),
			'current_profiles' => $current,
			'current_options'  => [
				'allow_profile_guests'     => $this->jceAllowProfileGuests(),
				'profile_groups_whitelist' => $this->jceDescribeGroups($this->jceGroupsWhitelist()),
			],
			'this_account_can' => [
				'set_up_profiles' => $profileRights === [] ? true : 'no, missing ' . implode(' and ', $profileRights),
				'change_options'  => $configRights === [] ? true : 'no, missing ' . implode(' and ', $configRights),
			],
			'component' => $this->jceEditionNotice(),
		]);
	}

	/** JCE's own profile for this toolbar size, or the first readable one. */
	private function pickBase(array $profiles, string $toolbar): ?array
	{
		$readable = array_values(array_filter($profiles, fn (array $p): bool => $this->jceDecodeParams($p['params'])['ok']));

		foreach (self::BASES[$toolbar] as $wanted) {
			foreach ($readable as $profile) {
				if (strcasecmp($profile['name'], $wanted) === 0) {
					return $profile;
				}
			}
		}

		return $readable[0] ?? null;
	}

	/** @param array<int,string> $taken Lower-cased names in use. */
	private function uniqueName(string $name, array $taken): string
	{
		$name      = mb_substr($name, 0, 200);
		$candidate = $name;

		for ($i = 2; \in_array(strtolower($candidate), $taken, true); $i++) {
			$candidate = $name . ' (' . $i . ')';
		}

		return $candidate;
	}

	private function whereLabel(string $where): string
	{
		return match ($where) {
			'admin' => 'back end only',
			'site'  => 'front end only',
			default => 'front end and back end',
		};
	}

	private function sampleUser(int $groupId): ?int
	{
		$id = (int) $this->db->setQuery(
			$this->db->getQuery(true)
				->select('MIN(' . $this->db->quoteName('m.user_id') . ')')
				->from($this->db->quoteName('#__user_usergroup_map', 'm'))
				->join('INNER', $this->db->quoteName('#__users', 'u') . ' ON ' . $this->db->quoteName('u.id') . ' = ' . $this->db->quoteName('m.user_id'))
				->where($this->db->quoteName('m.group_id') . ' = ' . $groupId)
				->where($this->db->quoteName('u.block') . ' = 0')
		)->loadResult();

		return $id > 0 ? $id : null;
	}

	/** @return array<string,mixed> */
	private function step(string $tool, array $arguments, ?int $idFromStep, string $why): array
	{
		$step = ['tool' => $tool, 'arguments' => $arguments, 'why' => $why];

		if ($idFromStep !== null) {
			$step['id_from_step'] = $idFromStep;
		}

		return $step;
	}

	private function refusal(string $message): ToolResult
	{
		return ToolResult::json(['ok' => false, 'error' => $message], true);
	}
}
