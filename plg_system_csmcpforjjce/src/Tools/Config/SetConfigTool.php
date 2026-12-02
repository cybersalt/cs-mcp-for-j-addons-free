<?php
/**
 * @package     MCP for JCE
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjjce\Tools\Config;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjjce\Tools\JceBootTrait;
use Cybersalt\Plugin\System\Csmcpforjjce\Tools\JceSafetyTrait;
use Cybersalt\Plugin\System\Csmcpforjjce\Tools\JceSettingsTrait;
use Joomla\CMS\User\User;

/**
 * Writes JCE's Options, its Global Configuration and the download key.
 *
 * Each value is checked against the field JCE's own form declares for it, so
 * a choice field only takes one of its choices and a group list only takes
 * groups that exist. Each screen needs what Joomla and JCE need to open it:
 * jce.config for Global Configuration (JCE's Dispatcher), plus core.admin or
 * core.options for Options (com_config), plus com_installer's core.manage for
 * the key, which lives on the Update Sites screen.
 *
 * Global Configuration's sanitize_html and verify_html follow the add-on's
 * one-way rule for the same switches in profiles: on is allowed, off is not.
 */
final class SetConfigTool extends AbstractTool
{
	use JceBootTrait;
	use JceSafetyTrait;
	use JceSettingsTrait;

	/** Global Configuration switches that may be turned on here but not off. */
	private const ONE_WAY_GLOBAL = [
		'sanitize_html' => 'run content through HTML Purifier',
		'verify_html'   => 'clean up content against the element schema',
	];

	/** custom_config names that change which HTML the editor lets through. */
	private const CONTENT_RULE_KEYS = ['valid_elements', 'extended_valid_elements', 'invalid_elements', 'valid_children',
		'protect', 'allow_script_urls', 'allow_html_in_named_anchor', 'allow_conditional_comments', 'allow_unsafe_link_target'];

	public function getName(): string { return 'set_jce_config'; }

	public function getDescription(): string
	{
		return 'Change any JCE setting outside the editor profiles: JCE\'s Options (help links, news feed, '
			. 'guest access to profiles, the profile group whitelist, and on Pro "replace media manager"), JCE\'s '
			. 'Global Configuration (HTML cleanup, sanitising, doctype, entity encoding, root block, editor CSS, '
			. 'compression, cookies, custom editor config, and on Pro the fallback editor) and the download key. '
			. 'get_jce_config lists every setting with its label, default and allowed choices; call it first. '
			. 'Each value is checked against the field JCE\'s own form declares, and nothing is written if any '
			. 'value fails. dry_run=true shows the change report without writing. '
			. 'Security settings: turning allow_profile_guests on lists the profiles visitors who are not logged '
			. 'in become eligible for, and whether they can upload through them. A new profile_groups_whitelist '
			. 'lists every profile whose groups would silently stop matching. sanitize_html and verify_html can '
			. 'be turned on but not off, the same rule as in the profiles. '
			. 'download_key is write-only: it is never shown back, only whether it is set. It goes on the JCE '
			. 'update site (System → Update Sites → Download Key), which is where JCE 3 reads it; an older key in '
			. 'com_jce\'s updates_key param is replaced too, because JCE reads that one first. "" removes the key. '
			. 'Permissions: Global Configuration needs JCE\'s Access Component and Editor Global Configuration; '
			. 'Options and the key also need Configure ACL & Options or Configure Options Only on JCE, and the '
			. 'key needs Access Component on Extensions - Manage (Update Sites). JCE\'s permissions themselves '
			. 'are changed with set_jce_permission.';
	}

	public function getInputSchema(): array
	{
		return [
			'type' => 'object',
			'properties' => [
				'options' => [
					'type' => 'object',
					'description' => 'JCE Options settings to change, name => value, e.g. {"allow_profile_guests": 0, "profile_groups_whitelist": [6, 7, 8]}.',
				],
				'global_configuration' => [
					'type' => 'object',
					'description' => 'JCE Global Configuration settings to change, name => value, e.g. {"schema": "html5", "entity_encoding": "raw"}.',
				],
				'download_key' => [
					'type' => 'string',
					'description' => 'The JCE Pro download key for this site, or "" to remove it. Never shown back.',
				],
				'dry_run' => [
					'type' => 'boolean',
					'description' => 'true to check everything and return the change report without writing. Default false.',
				],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->jceRequireRights($actor, ['core.manage', 'jce.config']);

		if ($this->jceAdminBase() === null) {
			return $this->jceNotInstalledError();
		}

		$unknownArguments = array_diff(array_keys($arguments), array_keys($this->getInputSchema()['properties']));

		if ($unknownArguments !== []) {
			return $this->refusal('Nothing was saved. set_jce_config has no argument named ' . implode(', ', $unknownArguments)
				. '. Settings go inside "options" or "global_configuration".');
		}

		$options = $arguments['options'] ?? [];
		$global  = $arguments['global_configuration'] ?? [];
		$hasKey  = \array_key_exists('download_key', $arguments);

		foreach (['options' => $options, 'global_configuration' => $global] as $argument => $value) {
			if (!\is_array($value) || ($value !== [] && array_is_list($value))) {
				return $this->refusal('Nothing was saved. "' . $argument . '" must be an object of setting name => value.');
			}
		}

		if ($options === [] && $global === [] && !$hasKey) {
			return $this->refusal('Nothing to do. Pass "options", "global_configuration" or "download_key". '
				. 'get_jce_config lists every setting and what it accepts.');
		}

		if ($options !== [] || $hasKey) {
			$this->jceRequireRights($actor, [['core.admin', 'core.options']]);
		}

		if ($hasKey) {
			$this->jceRequireRights($actor, ['core.manage'], 'com_installer');
		}

		if (($refusal = $this->jceRequireWritableVersion()) !== null) {
			return $refusal;
		}

		$component = $this->jceExtensionRow('component', 'com_jce');
		$editor    = $this->jceExtensionRow('plugin', 'jce', 'editors');

		if ($component === null || ($global !== [] && $editor === null)) {
			return $this->refusal('Nothing was saved. JCE\'s ' . ($component === null ? 'component' : 'editor plugin')
				. ' row is missing from #__extensions, so this JCE install is incomplete. Reinstall JCE.');
		}

		// ------------------------------------------------------------------
		// Check every value before anything is written.
		// ------------------------------------------------------------------

		$changes  = [];
		$warnings = [];
		$newOptions = $component['params'];
		$newGlobal  = $editor['params'] ?? [];

		foreach (['options' => [$options, $this->jceOptionsFields(), 'Options'], 'global_configuration' => [$global, $this->jceGlobalConfigFields(), 'Global Configuration']] as $screen => [$values, $fields, $screenLabel]) {
			foreach ($values as $name => $value) {
				$name = (string) $name;

				if (!isset($fields[$name])) {
					return $this->refusal('Nothing was saved. JCE\'s ' . $screenLabel . ' has no setting "' . $name . '". '
						. $this->hintFor($name) . 'Settings there: ' . implode(', ', array_keys($fields)) . '.');
				}

				$checked = $this->jceValidateSetting($name, $value, $fields[$name]);

				if (!$checked['ok']) {
					return $this->refusal('Nothing was saved. ' . $checked['error']);
				}

				$stored = $screen === 'options' ? $component['params'] : ($editor['params'] ?? []);
				$was    = \array_key_exists($name, $stored) ? $stored[$name] : null;

				if ($screen === 'global_configuration' && isset(self::ONE_WAY_GLOBAL[$name])
					&& $this->jceNormaliseFlag($checked['value']) === '0'
					&& $this->jceNormaliseFlag($was ?? $fields[$name]['default'] ?? '1') === '1') {
					return $this->refusal('REFUSED. Nothing was saved. Turning ' . $name . ' off would stop JCE from '
						. 'trying to ' . self::ONE_WAY_GLOBAL[$name] . ' for every profile that doesn\'t set it itself. '
						. 'These tools turn content-security switches on but never off, the same rule as for the '
						. 'profiles\' editor.' . $name . '. If it is really needed, change it in JCE\'s Global '
						. 'Configuration screen, where it is a deliberate act.');
				}

				if ($screen === 'options') {
					$newOptions[$name] = $checked['value'];
				} else {
					$newGlobal[$name] = $checked['value'];
				}

				$changes[] = [
					'screen'  => $screenLabel,
					'setting' => $name,
					'label'   => $fields[$name]['label'],
					'was'     => $was ?? $fields[$name]['default'],
					'was_default' => $was === null,
					'now'     => $checked['value'],
					'changed' => $this->differs($was ?? $fields[$name]['default'], $checked['value']),
				];
			}
		}

		$security = $this->securityReport($component['params'], $newOptions);

		if (isset($newGlobal['custom_config']) && \is_array($newGlobal['custom_config'])) {
			$touched = array_values(array_intersect(array_column($newGlobal['custom_config'], 'name'), self::CONTENT_RULE_KEYS));

			if ($touched !== [] && \array_key_exists('custom_config', $global)) {
				$warnings[] = 'custom_config sets ' . implode(', ', $touched) . ', which change which HTML the editor '
					. 'lets through for every profile. Check the result with audit_jce_profiles and in the editor.';
			}
		}

		// ------------------------------------------------------------------
		// The download key.
		// ------------------------------------------------------------------

		$keySites = [];
		$newKey   = null;

		if ($hasKey) {
			$newKey = $arguments['download_key'];

			if (!\is_string($newKey)) {
				return $this->refusal('Nothing was saved. download_key must be a string, or "" to remove it.');
			}

			$newKey = trim($newKey);

			if ($this->jceIsMaskedValue($newKey)) {
				return $this->refusal('Nothing was saved. That is the placeholder a read tool shows, not a key.');
			}

			if ($newKey !== '' && preg_match('/^[A-Za-z0-9_-]{8,128}$/', $newKey) !== 1) {
				return $this->refusal('Nothing was saved. A JCE download key is 8 to 128 letters and digits, such as the one '
					. 'shown in your joomlacontenteditor.net account. The value given has other characters.');
			}

			$keySites = $this->jceKeyUpdateSites();

			if ($keySites === []) {
				return $this->refusal('Nothing was saved. JCE has no update site on this site (System → Update Sites), so '
					. 'there is nowhere for Joomla to send the key. Run System → Update Sites → Rebuild first.');
			}

			$legacyWas = trim((string) ($component['params']['updates_key'] ?? ''));

			if ($legacyWas !== '') {
				$newOptions['updates_key'] = $newKey;
			}

			$changes[] = [
				'screen'  => 'Update Sites',
				'setting' => 'download_key',
				'label'   => 'Download Key',
				'was'     => $this->keyState(array_map(fn (array $s): string => $this->jceKeyFromExtraQuery($s['extra_query']), $keySites), $legacyWas),
				'now'     => $newKey === '' ? 'removed' : 'set (' . \strlen($newKey) . ' characters, not shown)',
				'changed' => true,
				'update_sites' => array_map(static fn (array $s): array => ['update_site_id' => $s['update_site_id'], 'name' => $s['name']], $keySites),
				'legacy_updates_key' => $legacyWas !== '' ? 'replaced too, because JCE reads it before the update site' : 'not set, left alone',
			];

			if (!$this->jceIsPro() && $newKey !== '') {
				$warnings[] = 'This site runs the free edition of JCE, which downloads without a key. The key is stored '
					. 'and will be used once JCE Pro is installed.';
			}
		}

		$response = [
			'ok'       => true,
			'changes'  => $changes,
			'component' => $this->jceEditionNotice(),
		];

		if ($security !== []) {
			$response['security'] = $security;
		}

		if ($warnings !== []) {
			$response['warnings'] = $warnings;
		}

		if ((bool) ($arguments['dry_run'] ?? false)) {
			$response['dry_run'] = true;
			$response['written'] = false;
			$response['message'] = 'Checked, not written. A real call with the same values will save exactly this.';

			return ToolResult::json($response);
		}

		// ------------------------------------------------------------------
		// Write, then read back.
		// ------------------------------------------------------------------

		if ($newOptions !== $component['params']) {
			$this->jceSaveExtensionParams($component['id'], $newOptions);
		}

		if ($editor !== null && $newGlobal !== $editor['params']) {
			$this->jceSaveExtensionParams($editor['id'], $newGlobal);
		}

		if ($newKey !== null) {
			foreach ($keySites as $site) {
				$extraQuery = $newKey === '' ? '' : 'key=' . $newKey;

				foreach (['#__update_sites', '#__updates'] as $table) {
					$this->db->setQuery(
						$this->db->getQuery(true)
							->update($this->db->quoteName($table))
							->set($this->db->quoteName('extra_query') . ' = ' . $this->db->quote($extraQuery))
							->where($this->db->quoteName('update_site_id') . ' = ' . $site['update_site_id'])
					)->execute();
				}
			}
		}

		$response['written']       = true;
		$response['cache_cleared'] = $this->jceCleanSettingsCache();
		$response['verified']      = $this->verify($newOptions, $newGlobal, $newKey);

		return ToolResult::json($response);
	}

	/**
	 * Before/after for the two Options settings that override every profile.
	 *
	 * @return array<string,mixed>
	 */
	private function securityReport(array $before, array $after): array
	{
		$report = [];

		$guestsBefore = (int) ($before['allow_profile_guests'] ?? 0) === 1;
		$guestsAfter  = (int) ($after['allow_profile_guests'] ?? 0) === 1;

		if ($guestsBefore !== $guestsAfter) {
			$report['allow_profile_guests'] = $guestsAfter
				? [
					'before'  => 'off',
					'after'   => 'ON',
					'warning' => 'Visitors who are not logged in become eligible for any published profile assigned to '
						. 'the Public or Guest group. With uploads allowed on such a profile, anyone on the internet '
						. 'can upload files to this site, the shape of the CVE-2026-48907 attacks. Only do this '
						. 'deliberately.',
					'profiles_visitors_could_get' => $this->jceGuestReachableProfiles(),
				]
				: [
					'before' => 'on',
					'after'  => 'off (the default)',
					'note'   => 'Visitors who are not logged in get no JCE profile at all; JCE stops before matching '
						. '(classes/application.php:331-337).',
				];
		}

		$whitelistBefore = $this->groupIds($before['profile_groups_whitelist'] ?? []);
		$whitelistAfter  = $this->groupIds($after['profile_groups_whitelist'] ?? []);

		if ($whitelistBefore !== $whitelistAfter) {
			$report['profile_groups_whitelist'] = [
				'before'  => $whitelistBefore === [] ? 'not set (no cap)' : $this->jceDescribeGroups($whitelistBefore),
				'after'   => $whitelistAfter === [] ? 'not set (no cap)' : $this->jceDescribeGroups($whitelistAfter),
				'meaning' => 'Only groups in this list can ever get a JCE profile. JCE applies it while matching and '
					. 'whenever a profile is saved in JCE, and says nothing either time.',
				'profiles_affected' => $this->jceWhitelistImpact($whitelistAfter),
			];
		}

		return $report;
	}

	/** @return array<int,int> */
	private function groupIds(mixed $raw): array
	{
		$ids = array_map('intval', \is_string($raw) ? $this->jceSplitList($raw) : (array) $raw);
		$ids = array_values(array_unique(array_filter($ids)));
		sort($ids);

		return $ids;
	}

	/** @param array<int,string> $siteKeys */
	private function keyState(array $siteKeys, string $legacy): string
	{
		$set = array_filter($siteKeys, static fn (string $k): bool => $k !== '');

		if ($set === [] && $legacy === '') {
			return 'not set';
		}

		return 'set (not shown)' . ($legacy !== '' ? ', also in com_jce\'s legacy updates_key param' : '');
	}

	private function differs(mixed $was, mixed $now): bool
	{
		if (\is_array($was) || \is_array($now)) {
			return json_encode(array_values((array) $was)) !== json_encode(array_values((array) $now));
		}

		return (string) $was !== (string) $now;
	}

	/** Re-reads every store and confirms it holds what was written. */
	private function verify(array $options, array $global, ?string $key): bool
	{
		$component = $this->jceExtensionRow('component', 'com_jce');
		$editor    = $this->jceExtensionRow('plugin', 'jce', 'editors');

		if ($component === null || json_encode($component['params']) !== json_encode($options)) {
			return false;
		}

		if ($editor !== null && $global !== [] && json_encode($editor['params']) !== json_encode($global)) {
			return false;
		}

		if ($key !== null) {
			foreach ($this->jceKeyUpdateSites() as $site) {
				if ($this->jceKeyFromExtraQuery($site['extra_query']) !== $key) {
					return false;
				}
			}
		}

		return true;
	}

	private function hintFor(string $name): string
	{
		return match ($name) {
			'rules'       => 'Permissions are changed with set_jce_permission. ',
			'updates_key' => 'Pass the key as download_key. ',
			default       => '',
		};
	}

	private function refusal(string $message): ToolResult
	{
		return ToolResult::json(['ok' => false, 'error' => $message], true);
	}
}
