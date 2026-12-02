<?php
/**
 * @package     MCP for JCE
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforjjce\Tools\Diagnostics;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforjjce\Tools\JceBootTrait;
use Cybersalt\Plugin\System\Csmcpforjjce\Tools\JceSettingsTrait;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\User\User;

/**
 * `com_jce`'s own component configuration — and, just as importantly, what is
 * NOT in it.
 *
 * The instinct when asked "what can users upload in JCE?" is to look at the
 * component configuration. There is nothing there. `config.xml` has three
 * fieldsets and eight fields: an ACL rules field, six presentation/help
 * settings, and two security settings. Every directory root, extension list,
 * size limit and file-management flag lives per-profile inside
 * `#__wf_profiles.params`.
 *
 * The two settings that ARE here both override profiles rather than being
 * overridden by them, which makes them worth reading before anything else:
 *
 *   `allow_profile_guests`     — when 0 (default), guests are refused a profile
 *                                before matching begins
 *                                (`classes/application.php:331-337`)
 *   `profile_groups_whitelist` — added in 2.9.99.7 as part of the
 *                                CVE-2026-48907 remediation; intersected with
 *                                the user's groups during matching
 *                                (`:386-387`) and with `types` on every save
 *                                (`models/profile.php:612-616`), silently
 */
final class GetConfigTool extends AbstractTool
{
	use JceBootTrait;
	use JceSettingsTrait;

	/** The ACL actions declared in `administrator/components/com_jce/access.xml` (2.9.99.16 and 3.0.7). */
	private const ACL_ACTIONS = [
		'core.admin'   => 'Configure JCE\'s permissions and Options.',
		'core.manage'  => 'Access the JCE administration area.',
		'jce.config'   => 'Edit JCE\'s Global Configuration (the editor plugin\'s settings).',
		'jce.profiles' => 'Create, edit, import, export and delete editor profiles. This is the action that CVE-2026-48907\'s profiles.import task was missing.',
		'jce.browser'  => 'Use the file browser.',
		'jce.mediabox' => 'Edit the JCE Mediabox settings.',
	];

	public function getName(): string { return 'get_jce_config'; }

	public function getDescription(): string
	{
		return 'Return every JCE setting outside the editor profiles, with its current value, label, default '
			. 'and allowed choices, from two screens: JCE\'s Options (com_jce\'s component settings: help links, '
			. 'news feed, the two security settings below, and on Pro "replace media manager") and JCE\'s Global '
			. 'Configuration (stored in the JCE editor plugin: HTML cleanup, sanitising, doctype, entity '
			. 'encoding, root block, editor CSS, compression, cookies, custom editor config, and on Pro the '
			. 'fallback editor). Change any of them with set_jce_config. '
			. 'There are NO global file, folder, upload or extension restrictions here. Every directory, '
			. 'allowed-extension list, maximum upload size and upload/delete/rename switch is per profile, '
			. 'inside #__wf_profiles.params: use get_jce_profile_params, or audit_jce_profiles for the whole site. '
			. 'allow_profile_guests: when 0 (the default), visitors who are not logged in get no profile at all, '
			. 'checked before any profile is evaluated (classes/application.php:331-337). When 1, they are '
			. 'eligible for any profile matching the Public group, which with an upload permission is an '
			. 'upload endpoint for anyone. '
			. 'profile_groups_whitelist: a hard cap on which user groups can ever get a JCE profile, added in '
			. '2.9.99.7 in response to CVE-2026-48907. When set, JCE intersects it with the user\'s groups while '
			. 'matching and with a profile\'s groups whenever the profile is saved in JCE, silently both times. '
			. 'Also reports whether the download key is set (never the key itself), and JCE\'s six permissions '
			. 'from access.xml with what each governs; get_jce_permissions shows who has them. '
			. 'Read-only.';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'properties' => [], 'additionalProperties' => false];
	}

	public function getRequiredPermission(): string { return 'read'; }
	public function getMcpAnnotations(): array { return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->jceRequire($actor, 'jce.config');

		if ($this->jceAdminBase() === null) {
			return $this->jceNotInstalledError();
		}

		$params = ComponentHelper::getParams('com_jce');

		$whitelist = $this->jceGroupsWhitelist();
		$guests    = $this->jceAllowProfileGuests();

		$optionsFields = $this->jceOptionsFields();
		$globalFields  = $this->jceGlobalConfigFields();
		$editorRow     = $this->jceExtensionRow('plugin', 'jce', 'editors');
		$globalValues  = [];

		foreach ($globalFields as $name => $spec) {
			$globalValues[$name] = $editorRow !== null && \array_key_exists($name, $editorRow['params'])
				? $editorRow['params'][$name]
				: $spec['default'];
		}

		$response = [
			'ok'      => true,
			'component' => $this->jceEditionNotice(),
			'security' => [
				'allow_profile_guests' => [
					'value' => $guests,
					'default' => false,
					'meaning' => $guests
						? 'ON. Unauthenticated visitors are eligible for any profile matching the '
							. 'Public group. Combined with an upload permission on such a profile this '
							. 'is an unauthenticated upload endpoint — the exact shape of the '
							. 'CVE-2026-48907 exploitation. Verify this is deliberate.'
						: 'OFF (the default). WFApplication::getProfiles() returns null immediately for '
							. 'a guest (classes/application.php:331-337), so no profile is evaluated and '
							. 'no editor is rendered for unauthenticated visitors regardless of any '
							. 'profile\'s assignment.',
				],
				'profile_groups_whitelist' => [
					'value'  => $whitelist,
					'groups' => $this->jceDescribeGroups($whitelist),
					'meaning' => $whitelist === []
						? 'Not set, so no cap applies and any group named in a profile\'s `types` can '
							. 'receive it. This parameter was added in 2.9.99.7 as part of the '
							. 'CVE-2026-48907 remediation and is worth setting on any site where only a '
							. 'few groups should ever have an editor profile — it is a defence that '
							. 'holds even if a profile row is tampered with.'
						: 'SET. This is a hard cap. It is intersected with the user\'s groups during '
							. 'profile matching (application.php:386-387) AND with incoming `types` on '
							. 'every profile save (models/profile.php:612-616). Both are silent: a save '
							. 'requesting a group outside this list appears to succeed and stores '
							. 'something narrower.',
				],
			],
			'download_key' => $this->jceDownloadKeyStatus() + [
				'set_with' => 'set_jce_config download_key (write-only)',
			],
			'standard' => [
				'custom_help'  => $params->get('custom_help', '0'),
				'help_url'     => $params->get('help_url', ''),
				'help_method'  => $params->get('help_method', 'reference'),
				'help_pattern' => $params->get('help_pattern', ''),
				'feed'         => $params->get('feed', '0'),
				'feed_limit'   => $params->get('feed_limit', '2'),
				'inline_help'  => $params->get('inline_help', '1'),
			],
			'options' => [
				'screen'   => 'JCE → Options (com_jce\'s component settings)',
				'values'   => array_map(fn (string $name): mixed => $params->get($name, $optionsFields[$name]['default']), array_combine(array_keys($optionsFields), array_keys($optionsFields))),
				'settings' => $this->jceDescribeFields($optionsFields),
				'set_with' => 'set_jce_config options. Needs Configure ACL & Options or Configure Options Only on JCE as well.',
			],
			'global_configuration' => [
				'screen'   => 'JCE → Global Configuration (stored in the JCE editor plugin, plg_editors_jce)',
				'values'   => $globalValues,
				'settings' => $this->jceDescribeFields($globalFields),
				'set_with' => 'set_jce_config global_configuration. sanitize_html and verify_html can be turned on there but not off.',
			],
			'acl_actions' => self::ACL_ACTIONS,
			'acl_note'    => 'Every task in JceControllerProfiles now checks jce.profiles on top of the '
				. 'CSRF token — import at controller/profiles.php:30-36, repair :61-67, copy :83-89, '
				. 'export :113-119. That authorisation check is precisely what CVE-2026-48907 was: the '
				. 'import task had the token check but no ACL check, and the token is embedded in every '
				. 'public page. The front end additionally hard-allowlists only plugin.* and editor.* '
				. 'tasks before MVC dispatch (components/com_jce/jce.php:23-26), so profiles.import is '
				. 'now unreachable from the site whatever the ACL says.',
			'where_the_real_settings_live' => 'com_jce has NO global file, folder, upload or extension '
				. 'restrictions. Every one of them — browser.dir, browser.extensions, browser.max_size, '
				. 'browser.upload, imgmanager.*, editor.allow_php, editor.validate_mimetype and the '
				. 'rest — is per-profile inside #__wf_profiles.params. Use get_jce_profile_params for '
				. 'one profile, or audit_jce_profiles for all of them at once.',
		];

		return ToolResult::json($response);
	}
}
